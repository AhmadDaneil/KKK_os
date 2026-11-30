<?php

namespace Tests\Feature;

use App\Models\ArtworkVersion;
use App\Models\DesignJob;
use App\Models\MergeJob;
use App\Models\Order;
use App\Models\PrintJob;
use App\Models\User;
use App\Services\Orders\CreateOrderService;
use App\Services\Packing\InitializePackingJobForOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OmLeaderWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_an_om_leader_from_staff_access(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $this->actingAs($admin, 'admin')->get(route('admin.staff.index'))->assertSee('OM Leader');

        $this->post(route('admin.staff.store'), [
            'name' => 'New OM Leader', 'email' => 'new-om-lead@example.test', 'role' => User::ROLE_OM,
            'password' => 'Password123!', 'password_confirmation' => 'Password123!', 'is_om_lead' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $leader = User::where('email', 'new-om-lead@example.test')->sole();
        $this->assertTrue($leader->isOmLeader());
        $this->assertFalse($leader->isAdmin());
        $this->assertDatabaseHas('staff_audit_logs', ['target_user_id' => $leader->id, 'event_type' => 'STAFF_ACCOUNT_CREATED']);
    }

    public function test_promoting_an_om_replaces_the_previous_leader(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $previous = $this->leader();
        $target = User::factory()->create(['role' => User::ROLE_OM, 'is_active' => true]);

        $this->actingAs($admin, 'admin')->put(route('admin.staff.update', $target), [
            'name' => $target->name, 'email' => $target->email, 'role' => User::ROLE_OM, 'is_active' => '1', 'is_om_lead' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertFalse($previous->fresh()->is_om_lead);
        $this->assertTrue($target->fresh()->isOmLeader());
        $this->assertSame(1, User::where('role', User::ROLE_OM)->where('is_om_lead', true)->count());
        $this->actingAs($target->fresh(), 'staff')->get(route('staff.dashboard'))->assertSee('OM Leader');
    }

    #[DataProvider('invalidLeaderStates')]
    public function test_only_an_active_om_can_be_marked_as_leader(string $role, bool $active): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $target = $this->leader();

        $this->actingAs($admin, 'admin')->put(route('admin.staff.update', $target), [
            'name' => $target->name, 'email' => $target->email, 'role' => $role, 'is_active' => $active ? '1' : '0', 'is_om_lead' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertFalse($target->fresh()->is_om_lead);
        $this->assertFalse($target->fresh()->isOmLeader());
    }

    public static function invalidLeaderStates(): array
    {
        return [[User::ROLE_OM, false], [User::ROLE_PRODUCTION, true], [User::ROLE_DESIGNER, true]];
    }

    public function test_om_cannot_promote_staff_through_admin_routes(): void
    {
        $om = User::factory()->create(['role' => User::ROLE_OM, 'is_active' => true]);

        $this->actingAs($om, 'admin')->put(route('admin.staff.update', $om), [
            'name' => $om->name, 'email' => $om->email, 'role' => User::ROLE_OM, 'is_active' => '1', 'is_om_lead' => '1',
        ])->assertForbidden();

        $this->assertFalse($om->fresh()->isOmLeader());
    }

    public function test_finishing_printing_assigns_packing_and_fulfilment_to_the_om_leader(): void
    {
        [$order, $production] = $this->orderWithPrintJobs();
        User::factory()->create(['role' => User::ROLE_OM, 'is_active' => true]);
        $leader = $this->leader();
        $order->update(['status' => 'PRINTING']);
        $order->printJobs()->update(['status' => 'PRINTING', 'started_at' => now()]);

        $this->actingAs($production, 'staff')->post(route('staff.orders.print-jobs.mark-both-printed', $order))
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame($leader->id, $order->fresh()->packing_assigned_user_id);
        $packing = $order->packingJob()->sole();
        $this->assertSame($leader->id, $packing->assigned_user_id);
        $this->assertSame('READY_FOR_PACKING', $packing->status);
        $this->assertNotNull($packing->assigned_at);
        $event = $order->statusEvents()->where('event_type', 'PACKING_FULFILMENT_STAFF_AUTO_ASSIGNED')->sole();
        $this->assertSame($leader->id, $event->metadata['assigned_user_id']);
    }

    public function test_manual_assignment_is_preserved_when_packing_is_created(): void
    {
        [$order] = $this->orderWithPrintJobs();
        $this->leader();
        $assigned = User::factory()->create(['role' => User::ROLE_OM, 'is_active' => true]);
        $order->update(['status' => 'PRINTED', 'packing_assigned_user_id' => $assigned->id]);
        $order->printJobs()->update(['status' => 'PRINTED']);

        $job = app(InitializePackingJobForOrderService::class)->initialize($order);

        $this->assertSame($assigned->id, $job->assigned_user_id);
        $this->assertSame($assigned->id, $order->fresh()->packing_assigned_user_id);
        $this->assertDatabaseMissing('order_status_events', ['order_id' => $order->id, 'event_type' => 'PACKING_FULFILMENT_STAFF_AUTO_ASSIGNED']);
    }

    public function test_orders_remain_unassigned_when_no_active_om_leader_is_configured(): void
    {
        [$order] = $this->orderWithPrintJobs();
        $this->leader()->update(['is_active' => false]);
        User::factory()->create(['role' => User::ROLE_PRODUCTION, 'is_active' => true, 'is_om_lead' => true]);
        User::factory()->create(['role' => User::ROLE_OM, 'is_active' => true]);
        $order->update(['status' => 'PRINTED']);
        $order->printJobs()->update(['status' => 'PRINTED']);

        $job = app(InitializePackingJobForOrderService::class)->initialize($order);

        $this->assertNull($job->assigned_user_id);
        $this->assertNull($order->fresh()->packing_assigned_user_id);
    }

    public function test_leader_can_delegate_packing_to_another_om_and_reinitialization_preserves_it(): void
    {
        [$order] = $this->orderWithPrintJobs();
        $leader = $this->leader();
        $worker = User::factory()->create(['role' => User::ROLE_OM, 'is_active' => true]);
        $order->update(['status' => 'PRINTED']);
        $order->printJobs()->update(['status' => 'PRINTED']);
        app(InitializePackingJobForOrderService::class)->initialize($order);

        $this->actingAs($leader, 'staff')->post(route('staff.orders.assign-packing-fulfilment', $order), ['assigned_user_id' => $worker->id])
            ->assertRedirect()->assertSessionHasNoErrors();
        $job = app(InitializePackingJobForOrderService::class)->initialize($order->fresh());

        $this->assertSame($worker->id, $order->fresh()->packing_assigned_user_id);
        $this->assertSame($worker->id, $job->assigned_user_id);
        $this->assertSame(1, $order->statusEvents()->where('event_type', 'PACKING_FULFILMENT_STAFF_AUTO_ASSIGNED')->count());
        $this->assertSame(1, $job->events()->where('event_type', 'PACKING_JOB_CREATED')->count());
    }

    private function leader(): User
    {
        return User::factory()->create(['role' => User::ROLE_OM, 'is_active' => true, 'is_om_lead' => true]);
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
