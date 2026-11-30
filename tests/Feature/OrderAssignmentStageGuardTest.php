<?php

namespace Tests\Feature;

use App\Models\ArtworkVersion;
use App\Models\DesignJob;
use App\Models\MergeJob;
use App\Models\Order;
use App\Models\PackingJob;
use App\Models\PrintJob;
use App\Models\User;
use App\Services\Orders\CreateOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrderAssignmentStageGuardTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('finishedProductionStages')]
    public function test_completed_production_cannot_be_reassigned(string $portal, string $role, string $orderStatus, string $jobStatus): void
    {
        [$order, $owner] = $this->orderWithPrintJobs();
        $actor = User::factory()->create(['role' => $role, 'is_active' => true, 'is_om_lead' => $role === User::ROLE_OM, 'is_primary_production' => $role === User::ROLE_PRODUCTION]);
        $target = User::factory()->create(['role' => User::ROLE_PRODUCTION, 'is_active' => true, 'is_primary_production' => false]);
        $order->update(['status' => $orderStatus, 'printing_assigned_user_id' => $actor->id]);
        $job = $order->printJobs()->firstOrFail();
        $job->update(['status' => $jobStatus]);

        $this->actingAs($actor, $portal)->get(route($portal.'.orders.show', $order->order_id))
            ->assertDontSee('id="order-printing-assignee"', false);
        $this->post(route($portal.'.orders.assign-printing', $order), ['assigned_user_id' => $target->id])->assertUnprocessable();

        $this->assertSame($actor->id, $order->fresh()->printing_assigned_user_id);
        $this->assertSame($owner->id, $job->fresh()->assigned_user_id);
        $this->assertDatabaseMissing('order_status_events', ['order_id' => $order->id, 'event_type' => 'PRINTING_STAFF_ASSIGNED']);
        $this->assertDatabaseMissing('print_job_events', ['print_job_id' => $job->id, 'event_type' => 'PRINT_JOB_ASSIGNED']);
    }

    public static function finishedProductionStages(): array
    {
        $cases = [];
        foreach ([['admin', User::ROLE_ADMIN], ['staff', User::ROLE_OM], ['staff', User::ROLE_PRODUCTION]] as [$portal, $role]) {
            foreach ([['PRINTED', 'PRINTED'], ['PACKING', 'READY_FOR_PRINT'], ['PRINTING', 'PRINTED']] as [$orderStatus, $jobStatus]) {
                $cases[$role.' '.$orderStatus] = [$portal, $role, $orderStatus, $jobStatus];
            }
        }

        return $cases;
    }

    #[DataProvider('finishedPackingStages')]
    public function test_completed_packing_cannot_be_reassigned(string $portal, string $role, string $orderStatus, string $jobStatus): void
    {
        [$order] = $this->orderWithPrintJobs();
        $actor = User::factory()->create(['role' => $role, 'is_active' => true, 'is_om_lead' => $role === User::ROLE_OM]);
        $target = User::factory()->create(['role' => User::ROLE_OM, 'is_active' => true]);
        $order->update(['status' => $orderStatus, 'packing_assigned_user_id' => $actor->id]);
        $job = PackingJob::create(['order_id' => $order->id, 'status' => $jobStatus, 'assigned_user_id' => $actor->id]);

        $this->actingAs($actor, $portal)->get(route($portal.'.orders.show', $order->order_id))
            ->assertDontSee('id="order-packing-assignee"', false);
        $this->post(route($portal.'.orders.assign-packing-fulfilment', $order), ['assigned_user_id' => $target->id])->assertUnprocessable();
        $this->post(route($portal.'.packing-jobs.assign', $job), ['assigned_user_id' => $target->id])->assertUnprocessable();

        $this->assertSame($actor->id, $order->fresh()->packing_assigned_user_id);
        $this->assertSame($actor->id, $job->fresh()->assigned_user_id);
        $this->assertDatabaseMissing('order_status_events', ['order_id' => $order->id, 'event_type' => 'PACKING_FULFILMENT_STAFF_ASSIGNED']);
        $this->assertDatabaseMissing('packing_job_events', ['packing_job_id' => $job->id, 'event_type' => 'PACKING_JOB_ASSIGNED']);
    }

    public static function finishedPackingStages(): array
    {
        $cases = [];
        foreach ([['admin', User::ROLE_ADMIN], ['staff', User::ROLE_OM]] as [$portal, $role]) {
            foreach ([['PACKED', 'PACKED'], ['SHIPPED', 'READY_FOR_PACKING'], ['COMPLETED', 'PACKED'], ['PACKING', 'PACKED']] as [$orderStatus, $jobStatus]) {
                $cases[$role.' '.$orderStatus.' '.$jobStatus] = [$portal, $role, $orderStatus, $jobStatus];
            }
        }

        return $cases;
    }

    public function test_direct_print_assignment_rejects_a_completed_job_without_changing_its_owner(): void
    {
        [$order, $owner] = $this->orderWithPrintJobs();
        $actor = User::factory()->create(['role' => User::ROLE_OM, 'is_active' => true, 'is_om_lead' => true]);
        $target = User::factory()->create(['role' => User::ROLE_PRODUCTION, 'is_active' => true]);
        $order->update(['status' => 'PRINTING']);
        $job = $order->printJobs()->firstOrFail();
        $job->update(['status' => 'PRINTED']);

        $this->actingAs($actor, 'staff')->post(route('staff.print-jobs.assign', $job), ['assigned_user_id' => $target->id])->assertUnprocessable();

        $this->assertSame($owner->id, $job->fresh()->assigned_user_id);
        $this->assertDatabaseMissing('print_job_events', ['print_job_id' => $job->id, 'event_type' => 'PRINT_JOB_ASSIGNED']);
    }

    #[DataProvider('activeProductionStages')]
    public function test_production_assignment_remains_available_during_active_work(string $orderStatus, string $jobStatus): void
    {
        [$order] = $this->orderWithPrintJobs();
        $actor = User::factory()->create(['role' => User::ROLE_OM, 'is_active' => true, 'is_om_lead' => true]);
        $target = User::factory()->create(['role' => User::ROLE_PRODUCTION, 'is_active' => true]);
        $order->update(['status' => $orderStatus]);
        $order->printJobs()->update(['status' => $jobStatus]);

        $this->actingAs($actor, 'staff')->get(route('staff.orders.show', $order->order_id))->assertSee('id="order-printing-assignee"', false);
        $this->post(route('staff.orders.assign-printing', $order), ['assigned_user_id' => $target->id])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame($target->id, $order->fresh()->printing_assigned_user_id);
        $this->assertSame(2, $order->printJobs()->where('assigned_user_id', $target->id)->count());
        $this->assertDatabaseHas('order_status_events', ['order_id' => $order->id, 'event_type' => 'PRINTING_STAFF_ASSIGNED']);
    }

    public static function activeProductionStages(): array
    {
        return [['DESIGN_APPROVED', 'WAITING_FOR_PAYMENT'], ['READY_FOR_PRINT', 'READY_FOR_PRINT'], ['PRINTING', 'PRINTING']];
    }

    #[DataProvider('activePackingStages')]
    public function test_packing_assignment_remains_available_after_production_until_packing_finishes(string $status, ?string $jobStatus): void
    {
        [$order] = $this->orderWithPrintJobs();
        $actor = User::factory()->create(['role' => User::ROLE_OM, 'is_active' => true, 'is_om_lead' => true]);
        $target = User::factory()->create(['role' => User::ROLE_OM, 'is_active' => true]);
        $order->update(['status' => $status]);
        if ($jobStatus !== null) {
            PackingJob::create(['order_id' => $order->id, 'status' => $jobStatus, 'assigned_user_id' => $actor->id]);
        }

        $this->actingAs($actor, 'staff')->get(route('staff.orders.show', $order->order_id))->assertSee('id="order-packing-assignee"', false);
        $this->post(route('staff.orders.assign-packing-fulfilment', $order), ['assigned_user_id' => $target->id])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame($target->id, $order->fresh()->packing_assigned_user_id);
        if ($jobStatus !== null) {
            $this->assertSame($target->id, $order->packingJob()->sole()->assigned_user_id);
        }
        $this->assertDatabaseHas('order_status_events', ['order_id' => $order->id, 'event_type' => 'PACKING_FULFILMENT_STAFF_ASSIGNED']);
    }

    public static function activePackingStages(): array
    {
        return [['DESIGN_APPROVED', null], ['PRINTED', 'READY_FOR_PACKING'], ['PACKING', 'PACKING']];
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
