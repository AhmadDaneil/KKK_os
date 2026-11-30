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

class OmAssignmentPermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_regular_om_can_view_orders_without_any_assignment_controls(): void
    {
        [$order] = $this->orderWithPrintJobs();
        $om = User::factory()->create(['role' => User::ROLE_OM, 'is_active' => true, 'is_om_lead' => false]);
        $order->update(['status' => 'READY_FOR_DESIGN']);
        $order->designJobs()->update(['status' => 'READY_FOR_DESIGN']);

        $this->actingAs($om, 'staff')->get(route('staff.orders.show', $order->order_id))
            ->assertSee('Order Summary')->assertDontSee('Assign Design')->assertDontSee('Assign design to');
        $order->update(['status' => 'READY_FOR_PRINT']);
        $order->designJobs()->update(['status' => 'DESIGN_APPROVED']);
        $this->get(route('staff.orders.show', $order->order_id))
            ->assertSee('Order Summary')
            ->assertDontSee('id="order-printing-assignee"', false)
            ->assertDontSee('id="order-packing-assignee"', false);
    }

    #[DataProvider('assignmentKinds')]
    public function test_regular_om_cannot_submit_a_stale_assignment_form(string $kind): void
    {
        [$order, $production] = $this->orderWithPrintJobs();
        $om = User::factory()->create(['role' => User::ROLE_OM, 'is_active' => true, 'is_om_lead' => false]);
        [$route, $target, $record, $field] = $this->assignment($kind, $order, $om);
        $previous = $record->getAttribute($field);

        $this->actingAs($om, 'staff')->post($route, ['assigned_user_id' => $target->id])->assertForbidden();

        $this->assertSame($previous, $record->fresh()->getAttribute($field));
        $this->assertDatabaseMissing('order_status_events', ['order_id' => $order->id, 'event_type' => 'PRINTING_STAFF_ASSIGNED']);
        $this->assertDatabaseMissing('order_status_events', ['order_id' => $order->id, 'event_type' => 'PACKING_FULFILMENT_STAFF_ASSIGNED']);
        $this->assertDatabaseMissing('design_job_events', ['event_type' => 'DESIGNER_ASSIGNED']);
        $this->assertDatabaseMissing('print_job_events', ['event_type' => 'PRINT_JOB_ASSIGNED']);
        $this->assertDatabaseMissing('packing_job_events', ['event_type' => 'PACKING_JOB_ASSIGNED']);
    }

    public static function assignmentKinds(): array
    {
        return [['design'], ['printing-order'], ['printing-job'], ['packing-order'], ['packing-job']];
    }

    #[DataProvider('authorizedManagers')]
    public function test_admin_and_om_leader_retain_assignment_permissions(string $portal, string $role, string $kind): void
    {
        [$order] = $this->orderWithPrintJobs();
        $actor = User::factory()->create(['role' => $role, 'is_active' => true, 'is_om_lead' => $role === User::ROLE_OM]);
        [$route, $target, $record, $field] = $this->assignment($kind, $order, $actor, $portal);

        $this->actingAs($actor, $portal)->post($route, ['assigned_user_id' => $target->id])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame($target->id, $record->fresh()->getAttribute($field));
    }

    public static function authorizedManagers(): array
    {
        $cases = [];
        foreach ([['admin', User::ROLE_ADMIN], ['staff', User::ROLE_OM]] as [$portal, $role]) {
            foreach (['design', 'printing-order', 'printing-job', 'packing-order', 'packing-job'] as $kind) {
                $cases[$portal.' '.$kind] = [$portal, $role, $kind];
            }
        }

        return $cases;
    }

    /** @return array{string, User, Order|DesignJob|PrintJob|PackingJob, string} */
    private function assignment(string $kind, Order $order, User $actor, string $portal = 'staff'): array
    {
        $print = $order->printJobs()->firstOrFail();
        $design = $order->designJobs()->firstOrFail();
        $packing = PackingJob::create(['order_id' => $order->id, 'status' => 'READY_FOR_PACKING', 'assigned_user_id' => $actor->id]);
        $order->update(['packing_assigned_user_id' => $actor->id]);
        $role = match ($kind) {
            'design' => User::ROLE_DESIGNER,
            'printing-order', 'printing-job' => User::ROLE_PRODUCTION,
            default => User::ROLE_OM,
        };
        $target = User::factory()->create(['role' => $role, 'is_active' => true]);
        if ($kind === 'design') {
            $order->update(['status' => 'READY_FOR_DESIGN']);
            $design->update(['status' => 'READY_FOR_DESIGN']);
        }
        [$name, $record, $field] = match ($kind) {
            'design' => ['design-jobs.assign', $design, 'assigned_user_id'],
            'printing-order' => ['orders.assign-printing', $order, 'printing_assigned_user_id'],
            'printing-job' => ['print-jobs.assign', $print, 'assigned_user_id'],
            'packing-order' => ['orders.assign-packing-fulfilment', $order, 'packing_assigned_user_id'],
            'packing-job' => ['packing-jobs.assign', $packing, 'assigned_user_id'],
        };

        return [route($portal.'.'.$name, $record), $target, $record, $field];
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
