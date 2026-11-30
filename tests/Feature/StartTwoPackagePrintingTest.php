<?php

namespace Tests\Feature;

use App\Models\ArtworkVersion;
use App\Models\DesignJob;
use App\Models\MergeJob;
use App\Models\Order;
use App\Models\PrintJob;
use App\Models\User;
use App\Services\Orders\CreateOrderService;
use App\Services\Printing\StartPrintingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StartTwoPackagePrintingTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('sides')]
    public function test_clicking_either_package_starts_both_owned_jobs(string $side): void
    {
        [$order, $staff] = $this->orderWithPrintJobs();
        $clicked = $order->printJobs()->where('side', $side)->sole();

        $this->actingAs($staff, 'staff')->post(route('staff.print-jobs.start', $clicked))
            ->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Production started successfully for both packages.');

        $this->assertSame('PRINTING', $order->fresh()->status);
        foreach ($order->printJobs()->get() as $job) {
            $this->assertSame('PRINTING', $job->status);
            $this->assertNotNull($job->started_at);
            $this->assertSame($staff->id, $job->events()->where('event_type', 'PRINTING_STARTED')->sole()->actor_user_id);
        }
    }

    public static function sides(): array
    {
        return [['LELAKI'], ['PEREMPUAN']];
    }

    public function test_starting_the_second_package_preserves_the_first_start_time_and_repeat_clicks_are_idempotent(): void
    {
        [$order, $staff] = $this->orderWithPrintJobs();
        $jobs = $order->printJobs()->orderBy('id')->get();
        $this->travelTo(now()->subMinutes(15));
        app(StartPrintingService::class)->start($jobs[0], $staff);
        $originalTime = $jobs[0]->fresh()->started_at->toIso8601String();
        $this->travelBack();

        $this->actingAs($staff, 'staff')->post(route('staff.print-jobs.start', $jobs[1]))->assertSessionHasNoErrors();
        $secondTime = $jobs[1]->fresh()->started_at->toIso8601String();
        $this->post(route('staff.print-jobs.start', $jobs[0]))->assertSessionHasNoErrors();

        $this->assertSame($originalTime, $jobs[0]->fresh()->started_at->toIso8601String());
        $this->assertSame($secondTime, $jobs[1]->fresh()->started_at->toIso8601String());
        foreach ($jobs as $job) {
            $this->assertSame('PRINTING', $job->fresh()->status);
            $this->assertSame(1, $job->events()->where('event_type', 'PRINTING_STARTED')->count());
        }
    }

    public function test_separately_assigned_packages_only_start_the_clicked_owned_job(): void
    {
        [$order, $staff] = $this->orderWithPrintJobs();
        $jobs = $order->printJobs()->orderBy('id')->get();
        $other = User::factory()->create(['role' => User::ROLE_PRODUCTION, 'is_active' => true]);
        $jobs[1]->update(['assigned_user_id' => $other->id]);

        $this->actingAs($staff, 'staff')->post(route('staff.print-jobs.start', $jobs[0]))->assertSessionHasNoErrors();

        $this->assertSame('PRINTING', $jobs[0]->fresh()->status);
        $this->assertSame('READY_FOR_PRINT', $jobs[1]->fresh()->status);
        $this->assertNull($jobs[1]->fresh()->started_at);
        $this->assertDatabaseMissing('print_job_events', ['print_job_id' => $jobs[1]->id, 'event_type' => 'PRINTING_STARTED']);
    }

    public function test_starting_another_staffs_job_does_not_start_either_package(): void
    {
        [$order] = $this->orderWithPrintJobs();
        $other = User::factory()->create(['role' => User::ROLE_PRODUCTION, 'is_active' => true]);

        $this->actingAs($other, 'staff')->post(route('staff.print-jobs.start', $order->printJobs()->firstOrFail()))->assertNotFound();

        $this->assertSame(2, $order->printJobs()->where('status', 'READY_FOR_PRINT')->count());
        $this->assertSame('READY_FOR_PRINT', $order->fresh()->status);
        $this->assertDatabaseMissing('print_job_events', ['event_type' => 'PRINTING_STARTED']);
    }

    public function test_one_package_still_starts_normally(): void
    {
        [$order, $staff] = $this->orderWithPrintJobs(1);

        $this->actingAs($staff, 'staff')->post(route('staff.print-jobs.start', $order->printJobs()->sole()))
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Production started successfully.');

        $this->assertSame('PRINTING', $order->printJobs()->sole()->status);
        $this->assertSame('PRINTING', $order->fresh()->status);
    }

    public function test_unpaid_packages_cannot_be_started_together(): void
    {
        [$order, $staff] = $this->orderWithPrintJobs();
        $order->update(['status' => 'DESIGN_APPROVED']);
        $order->printJobs()->update(['status' => 'WAITING_FOR_PAYMENT']);

        $this->actingAs($staff, 'staff')->post(route('staff.print-jobs.start', $order->printJobs()->firstOrFail()))
            ->assertSessionHasErrors('print_job');

        $this->assertSame(2, $order->printJobs()->where('status', 'WAITING_FOR_PAYMENT')->count());
        $this->assertSame('DESIGN_APPROVED', $order->fresh()->status);
        $this->assertDatabaseMissing('print_job_events', ['event_type' => 'PRINTING_STARTED']);
    }

    public function test_completed_second_package_is_not_reopened(): void
    {
        [$order, $staff] = $this->orderWithPrintJobs();
        $jobs = $order->printJobs()->orderBy('id')->get();
        $jobs[1]->update(['status' => 'PRINTED', 'printed_at' => now()]);

        $this->actingAs($staff, 'staff')->post(route('staff.print-jobs.start', $jobs[0]))->assertSessionHasNoErrors();

        $this->assertSame('PRINTING', $jobs[0]->fresh()->status);
        $this->assertSame('PRINTED', $jobs[1]->fresh()->status);
        $this->assertDatabaseMissing('print_job_events', ['print_job_id' => $jobs[1]->id, 'event_type' => 'PRINTING_STARTED']);
    }

    public function test_closed_orders_cannot_start_printing(): void
    {
        [$order, $staff] = $this->orderWithPrintJobs();
        $order->update(['status' => 'CANCELLED']);

        $this->actingAs($staff, 'staff')->post(route('staff.print-jobs.start', $order->printJobs()->firstOrFail()))
            ->assertSessionHasErrors('print_job');

        $this->assertSame(2, $order->printJobs()->where('status', 'READY_FOR_PRINT')->count());
        $this->assertSame('CANCELLED', $order->fresh()->status);
        $this->assertDatabaseMissing('print_job_events', ['event_type' => 'PRINTING_STARTED']);
    }

    /** @return array{Order, User} */
    private function orderWithPrintJobs(int $count = 2): array
    {
        $staff = User::factory()->create(['role' => User::ROLE_PRODUCTION, 'is_active' => true]);
        $order = app(CreateOrderService::class)->create([
            'package_count' => $count, 'side' => 'LELAKI', 'package_type' => 'PUTERI_MANIS',
            'customer_name' => 'Two Package Printing Customer',
        ]);
        $order->forceFill(['status' => 'READY_FOR_PRINT', 'booking_payment_status' => 'PAID', 'card_quantity' => 200])->save();
        foreach ($order->packageSides as $side) {
            $side->update(['card_quantity' => 100]);
            $merge = MergeJob::create(['job_id' => 'START-BOTH-'.$side->id, 'order_id' => $order->id, 'order_package_side_id' => $side->id, 'side' => $side->side, 'canonical_payload' => [], 'generated_at' => now()]);
            $design = DesignJob::create(['merge_job_id' => $merge->id, 'order_id' => $order->id, 'order_package_side_id' => $side->id, 'side' => $side->side, 'status' => 'DESIGN_APPROVED']);
            $artwork = ArtworkVersion::create(['design_job_id' => $design->id, 'version_number' => 1, 'storage_disk' => 'local', 'storage_path' => 'artwork.pdf', 'original_filename' => 'artwork.pdf', 'mime_type' => 'application/pdf']);
            PrintJob::create(['order_id' => $order->id, 'order_package_side_id' => $side->id, 'design_job_id' => $design->id, 'artwork_version_id' => $artwork->id, 'side' => $side->side, 'status' => 'READY_FOR_PRINT', 'assigned_user_id' => $staff->id, 'quantity' => 100]);
        }

        return [$order->fresh(), $staff];
    }
}
