<?php

namespace Tests\Feature;

use App\Models\ArtworkVersion;
use App\Models\DesignJob;
use App\Models\MergeJob;
use App\Models\Order;
use App\Models\PrintJob;
use App\Models\User;
use App\Services\Orders\CreateOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CompleteBothPrintingTest extends TestCase
{
    use RefreshDatabase;

    public function test_both_owned_print_jobs_complete_and_packing_is_created_once(): void
    {
        [$order, $staff] = $this->orderWithPrintJobs();
        $this->actingAs($staff, 'staff')->get(route('staff.orders.show', $order->order_id))
            ->assertSee('Mark Both as Complete')->assertSee('Mark Printing Complete');

        $this->post($this->batchRoute($order))->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Production completed successfully for both packages.');

        $this->assertSame('PRINTED', $order->fresh()->status);
        foreach ($order->printJobs()->get() as $job) {
            $this->assertSame('PRINTED', $job->status);
            $this->assertNotNull($job->printed_at);
            $this->assertSame($staff->id, $job->events()->where('event_type', 'PRINTING_COMPLETED')->sole()->actor_user_id);
        }
        $packing = $order->packingJob()->sole();
        $this->assertSame('READY_FOR_PACKING', $packing->status);
        $this->assertCount(2, $packing->items);
        $this->assertSame(1, $packing->events()->where('event_type', 'PACKING_JOB_CREATED')->count());
        $times = $order->printJobs()->pluck('printed_at', 'id')->map(fn ($time) => $time?->toIso8601String())->all();
        $order->update(['status' => 'PACKING']);

        $this->post($this->batchRoute($order))->assertSessionHasNoErrors();

        $this->assertSame('PACKING', $order->fresh()->status);
        $this->assertSame($times, $order->printJobs()->pluck('printed_at', 'id')->map(fn ($time) => $time?->toIso8601String())->all());
        $this->assertSame(1, $order->packingJob()->count());
        $this->assertSame(1, $packing->events()->where('event_type', 'PACKING_JOB_CREATED')->count());
        foreach ($order->printJobs()->get() as $job) {
            $this->assertSame(1, $job->events()->where('event_type', 'PRINTING_COMPLETED')->count());
        }
    }

    public function test_split_assignments_cannot_be_completed_as_a_batch(): void
    {
        [$order, $staff] = $this->orderWithPrintJobs();
        $other = User::factory()->create(['role' => User::ROLE_PRODUCTION, 'is_active' => true]);
        $order->printJobs()->orderByDesc('id')->firstOrFail()->update(['assigned_user_id' => $other->id]);
        $this->actingAs($staff, 'staff')->get(route('staff.orders.show', $order->order_id))->assertDontSee('Mark Both as Complete');

        $this->post($this->batchRoute($order))->assertNotFound();

        $this->assertUnchangedPrinting($order);
    }

    public function test_unassigned_production_cannot_complete_another_orders_jobs(): void
    {
        [$order] = $this->orderWithPrintJobs();
        $other = User::factory()->create(['role' => User::ROLE_PRODUCTION, 'is_active' => true]);

        $this->actingAs($other, 'staff')->post($this->batchRoute($order))->assertNotFound();

        $this->assertUnchangedPrinting($order);
    }

    #[DataProvider('invalidStates')]
    public function test_neither_package_changes_when_one_is_not_printing(string $state): void
    {
        [$order, $staff] = $this->orderWithPrintJobs();
        $job = $order->printJobs()->orderByDesc('id')->firstOrFail();
        $job->update(['status' => $state]);
        $this->actingAs($staff, 'staff')->get(route('staff.orders.show', $order->order_id))->assertDontSee('Mark Both as Complete');

        $this->post($this->batchRoute($order))->assertSessionHasErrors('print_job');

        $this->assertSame($state, $job->fresh()->status);
        $this->assertSame('PRINTING', $order->printJobs()->orderBy('id')->firstOrFail()->status);
        $this->assertDatabaseMissing('print_job_events', ['event_type' => 'PRINTING_COMPLETED']);
        $this->assertDatabaseMissing('packing_jobs', ['order_id' => $order->id]);
    }

    public static function invalidStates(): array
    {
        return [['READY_FOR_PRINT'], ['WAITING_FOR_PAYMENT'], ['PRINTED']];
    }

    public function test_one_package_order_uses_its_individual_button(): void
    {
        [$order, $staff] = $this->orderWithPrintJobs(1);
        $this->actingAs($staff, 'staff')->get(route('staff.orders.show', $order->order_id))->assertDontSee('Mark Both as Complete');

        $this->post($this->batchRoute($order))->assertSessionHasErrors('print_job');

        $this->assertSame('PRINTING', $order->printJobs()->sole()->status);
        $this->assertDatabaseMissing('packing_jobs', ['order_id' => $order->id]);
    }

    public function test_closed_order_cannot_be_completed(): void
    {
        [$order, $staff] = $this->orderWithPrintJobs();
        $order->update(['status' => 'CANCELLED']);

        $this->actingAs($staff, 'staff')->post($this->batchRoute($order))->assertSessionHasErrors('print_job');

        $this->assertSame('CANCELLED', $order->fresh()->status);
        $this->assertSame(2, $order->printJobs()->where('status', 'PRINTING')->count());
        $this->assertDatabaseMissing('packing_jobs', ['order_id' => $order->id]);
    }

    public function test_individual_completion_keeps_the_other_package_in_progress(): void
    {
        [$order, $staff] = $this->orderWithPrintJobs();
        $jobs = $order->printJobs()->orderBy('id')->get();

        $this->actingAs($staff, 'staff')->post(route('staff.print-jobs.mark-printed', $jobs[0]))->assertSessionHasNoErrors();

        $this->assertSame('PRINTED', $jobs[0]->fresh()->status);
        $this->assertSame('PRINTING', $jobs[1]->fresh()->status);
        $this->assertSame('PRINTING', $order->fresh()->status);
        $this->assertDatabaseMissing('packing_jobs', ['order_id' => $order->id]);
    }

    #[DataProvider('otherRoles')]
    public function test_other_staff_roles_cannot_complete_print_jobs(string $role): void
    {
        [$order] = $this->orderWithPrintJobs();
        $actor = User::factory()->create(['role' => $role, 'is_active' => true]);

        $this->actingAs($actor, 'staff')->post($this->batchRoute($order))->assertForbidden();

        $this->assertUnchangedPrinting($order);
    }

    public static function otherRoles(): array
    {
        return [[User::ROLE_OM], [User::ROLE_DESIGNER]];
    }

    private function assertUnchangedPrinting(Order $order): void
    {
        $this->assertSame(2, $order->printJobs()->where('status', 'PRINTING')->count());
        $this->assertSame('PRINTING', $order->fresh()->status);
        $this->assertDatabaseMissing('print_job_events', ['event_type' => 'PRINTING_COMPLETED']);
        $this->assertDatabaseMissing('packing_jobs', ['order_id' => $order->id]);
    }

    private function batchRoute(Order $order): string
    {
        return route('staff.orders.print-jobs.mark-both-printed', $order);
    }

    /** @return array{Order, User} */
    private function orderWithPrintJobs(int $count = 2): array
    {
        $staff = User::factory()->create(['role' => User::ROLE_PRODUCTION, 'is_active' => true]);
        $order = app(CreateOrderService::class)->create([
            'package_count' => $count, 'side' => 'LELAKI', 'package_type' => 'PUTERI_MANIS',
            'customer_name' => 'Two Package Printing Customer',
        ]);
        $order->forceFill(['status' => 'PRINTING', 'booking_payment_status' => 'PAID', 'card_quantity' => 200])->save();
        foreach ($order->packageSides as $side) {
            $side->update(['card_quantity' => 100]);
            $merge = MergeJob::create(['job_id' => 'START-BOTH-'.$side->id, 'order_id' => $order->id, 'order_package_side_id' => $side->id, 'side' => $side->side, 'canonical_payload' => [], 'generated_at' => now()]);
            $design = DesignJob::create(['merge_job_id' => $merge->id, 'order_id' => $order->id, 'order_package_side_id' => $side->id, 'side' => $side->side, 'status' => 'DESIGN_APPROVED']);
            $artwork = ArtworkVersion::create(['design_job_id' => $design->id, 'version_number' => 1, 'storage_disk' => 'local', 'storage_path' => 'artwork.pdf', 'original_filename' => 'artwork.pdf', 'mime_type' => 'application/pdf']);
            PrintJob::create(['order_id' => $order->id, 'order_package_side_id' => $side->id, 'design_job_id' => $design->id, 'artwork_version_id' => $artwork->id, 'side' => $side->side, 'status' => 'PRINTING', 'assigned_user_id' => $staff->id, 'quantity' => 100]);
        }

        return [$order->fresh(), $staff];
    }
}
