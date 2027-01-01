<?php

namespace Tests\Feature\Staff;

use App\Models\DesignerName;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DesignerAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_designer_account_can_manage_names_and_assign_orders(): void
    {
        $customerService = User::factory()->create(['role' => User::ROLE_CUSTOMER_SERVICE, 'is_active' => true]);
        $name = DesignerName::create(['name' => 'Aina']);
        $order = $this->readyOrder();

        $this->actingAs($customerService, 'staff')
            ->get(route('staff.designers.index'))->assertForbidden();
        $this->post(route('staff.designers.store'), ['name' => 'Other'])->assertForbidden();
        $this->delete(route('staff.designers.destroy', $name))->assertForbidden();
        $this->post(route('staff.orders.assign-designer', $order), ['designer_name_id' => $name->id])->assertForbidden();

        $this->assertNull($order->fresh()->designer_name_id);
        $this->assertDatabaseCount('designer_names', 1);
    }

    public function test_assigning_a_name_immediately_claims_both_packages_and_shows_the_name(): void
    {
        $designer = User::factory()->create(['role' => User::ROLE_DESIGNER, 'is_active' => true]);
        $order = $this->readyOrder(2);
        $this->actingAs($designer, 'staff');

        $this->post(route('staff.designers.store'), ['name' => 'Aina'])->assertRedirect();
        $name = DesignerName::query()->sole();
        $this->post(route('staff.orders.assign-designer', $order), ['designer_name_id' => $name->id])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull($order->fresh()->designer_claimed_at);
        $this->assertSame(2, $order->designJobs()->where('assigned_user_id', $designer->id)->count());
        $this->get(route('staff.orders.index', ['workstream' => 'design']))
            ->assertOk()->assertSee('Assigned to')->assertSee('Aina')->assertDontSee('Claim Task');

        $this->delete(route('staff.designers.destroy', $name))->assertRedirect();
        $this->assertSoftDeleted($name);
        $this->get(route('staff.orders.index', ['workstream' => 'design']))
            ->assertOk()->assertSee('Assigned to')->assertSee('Aina');
    }

    public function test_designer_name_can_be_changed_after_design_started_without_resetting_work(): void
    {
        $designer = User::factory()->create(['role' => User::ROLE_DESIGNER, 'is_active' => true]);
        $first = DesignerName::create(['name' => 'Aina']);
        $second = DesignerName::create(['name' => 'Sara']);
        $order = $this->readyOrder();
        $this->actingAs($designer, 'staff');

        $this->post(route('staff.orders.assign-designer', $order), ['designer_name_id' => $first->id]);
        $order->designJobs()->update(['status' => 'DESIGN_IN_PROGRESS', 'started_at' => now()]);
        $order->update(['status' => 'DESIGN_IN_PROGRESS']);
        $startedAt = $order->designJobs()->sole()->started_at;
        $this->get(route('staff.orders.index', ['workstream' => 'design']))
            ->assertOk()->assertSee('Change Designer')->assertSee('Aina');
        $this->post(route('staff.orders.assign-designer', $order), ['designer_name_id' => $second->id])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($second->id, $order->fresh()->designer_name_id);
        $this->assertSame('DESIGN_IN_PROGRESS', $order->designJobs()->sole()->status);
        $this->assertSame($designer->id, $order->designJobs()->sole()->assigned_user_id);
        $this->assertSame($startedAt->timestamp, $order->designJobs()->sole()->started_at->timestamp);
        $this->get(route('staff.orders.index', ['workstream' => 'design']))
            ->assertOk()->assertSee('Assigned to')->assertSee('Sara');
    }

    public function test_admin_design_queue_shows_assigned_designer_without_assignment_controls(): void
    {
        $designer = User::factory()->create(['role' => User::ROLE_DESIGNER, 'is_active' => true]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $name = DesignerName::create(['name' => 'Aina']);
        $assignedOrder = $this->readyOrder();
        $this->actingAs($designer, 'staff')->post(route('staff.orders.assign-designer', $assignedOrder), ['designer_name_id' => $name->id])
            ->assertSessionHasNoErrors();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.orders.index', ['workstream' => 'design']))
            ->assertOk()->assertSee('Assigned to')->assertSee('Aina')->assertDontSee('Change Designer');
    }

    public function test_legacy_design_in_progress_can_receive_its_first_designer_name(): void
    {
        $designer = User::factory()->create(['role' => User::ROLE_DESIGNER, 'is_active' => true]);
        $name = DesignerName::create(['name' => 'Aina']);
        $order = $this->readyOrder();
        $order->designJobs()->update([
            'status' => 'DESIGN_IN_PROGRESS',
            'assigned_user_id' => $designer->id,
            'started_at' => now(),
        ]);
        $order->update(['status' => 'DESIGN_IN_PROGRESS']);

        $this->actingAs($designer, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'design']))
            ->assertOk()->assertSee('Choose Designer')->assertDontSee('Add a Designer to assign tasks');
        $this->post(route('staff.orders.assign-designer', $order), ['designer_name_id' => $name->id])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($name->id, $order->fresh()->designer_name_id);
        $this->get(route('staff.orders.index', ['workstream' => 'design']))
            ->assertOk()->assertSee('Assigned to')->assertSee('Aina');
    }

    private function readyOrder(int $packageCount = 1): Order
    {
        $order = Order::create([
            'order_id' => 'KKK-TEST-DESIGN-'.$packageCount,
            'package_count' => $packageCount,
            'customer_name' => 'Test Customer',
            'booking_payment_status' => 'PAID',
            'status' => 'READY_FOR_DESIGN',
        ]);

        foreach (array_slice(['LELAKI', 'PEREMPUAN'], 0, $packageCount) as $sideName) {
            $side = $order->packageSides()->create(['side' => $sideName]);
            $merge = $order->mergeJobs()->create([
                'job_id' => 'MERGE-'.$order->id.'-'.$sideName,
                'order_package_side_id' => $side->id,
                'side' => $sideName,
                'canonical_payload' => [],
                'generated_at' => now(),
            ]);
            $order->designJobs()->create([
                'merge_job_id' => $merge->id,
                'order_package_side_id' => $side->id,
                'side' => $sideName,
                'status' => 'READY_FOR_DESIGN',
            ]);
        }

        return $order;
    }
}
