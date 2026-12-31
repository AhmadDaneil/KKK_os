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

    public function test_assigned_name_is_shown_after_claim_for_a_two_package_order(): void
    {
        $designer = User::factory()->create(['role' => User::ROLE_DESIGNER, 'is_active' => true]);
        $order = $this->readyOrder(2);
        $this->actingAs($designer, 'staff');

        $this->post(route('staff.designers.store'), ['name' => 'Aina'])->assertRedirect();
        $name = DesignerName::query()->sole();
        $this->post(route('staff.orders.assign-designer', $order), ['designer_name_id' => $name->id])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->get(route('staff.orders.index', ['workstream' => 'design']))
            ->assertOk()->assertSee('Assigned to')->assertSee('Aina');

        $this->post(route('staff.orders.claim-design', $order))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull($order->fresh()->designer_claimed_at);
        $this->assertSame(2, $order->designJobs()->where('assigned_user_id', $designer->id)->count());
        $this->get(route('staff.orders.index', ['workstream' => 'design']))
            ->assertOk()->assertSee('Claimed by')->assertSee('Aina');

        $this->delete(route('staff.designers.destroy', $name))->assertRedirect();
        $this->assertSoftDeleted($name);
        $this->get(route('staff.orders.index', ['workstream' => 'design']))
            ->assertOk()->assertSee('Claimed by')->assertSee('Aina');
    }

    public function test_claimed_order_cannot_be_reassigned_to_another_name(): void
    {
        $designer = User::factory()->create(['role' => User::ROLE_DESIGNER, 'is_active' => true]);
        $first = DesignerName::create(['name' => 'Aina']);
        $second = DesignerName::create(['name' => 'Sara']);
        $order = $this->readyOrder();
        $this->actingAs($designer, 'staff');

        $this->post(route('staff.orders.assign-designer', $order), ['designer_name_id' => $first->id]);
        $this->post(route('staff.orders.claim-design', $order))->assertSessionHasNoErrors();
        $this->post(route('staff.orders.assign-designer', $order), ['designer_name_id' => $second->id])
            ->assertSessionHasErrors('orders');
        $this->assertSame($first->id, $order->fresh()->designer_name_id);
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
