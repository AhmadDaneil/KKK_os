<?php

namespace Tests\Feature\Staff;

use App\Models\DesignJob;
use App\Models\MergeJob;
use App\Models\Order;
use App\Models\PrintJob;
use App\Models\User;
use App\Services\DigitalDesigner\AssignDigitalDesignerForOrderService;
use App\Services\Orders\CreateOrderService;
use App\Services\Workflow\ResolveAutomaticAssigneeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffBulkOrderCompletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_designer_completes_selected_orders_and_hands_them_to_production(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $production = $this->staff(User::ROLE_PRODUCTION);
        $first = $this->orderWithJob($designer, 'DESIGN_IN_PROGRESS');
        $second = $this->orderWithJob($designer, 'DESIGN_IN_PROGRESS');

        $this->actingAs($designer, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'design']))
            ->assertOk()
            ->assertSee('Select')
            ->assertSee('Mark as done')
            ->assertSee('data-bulk-choice', false)
            ->assertSee('data-bulk-select-all', false);

        $this->postJson(route('staff.orders.bulk-complete'), [
            'order_ids' => [$first->id, $second->id],
        ])->assertOk()->assertJsonCount(2, 'completed_order_ids');

        foreach ([$first, $second] as $order) {
            $this->assertSame('READY_FOR_PRINT', $order->fresh()->status);
            $this->assertSame('DESIGN_APPROVED', $order->designJobs()->sole()->status);
            $this->assertSame($production->id, $order->fresh()->printing_assigned_user_id);
            $this->assertSame($production->id, $order->printJobs()->sole()->assigned_user_id);
        }
    }

    public function test_production_completes_selected_orders_and_auto_assigns_packing(): void
    {
        $production = $this->staff(User::ROLE_PRODUCTION);
        $firstOm = $this->staff(User::ROLE_OM);
        $this->staff(User::ROLE_OM);
        $first = $this->orderWithJob($production, 'PRINTING');
        $second = $this->orderWithJob($production, 'PRINTING');

        $this->actingAs($production, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'printing']))
            ->assertOk()
            ->assertSee('Select')
            ->assertSee('Mark as done')
            ->assertSee('data-bulk-choice', false)
            ->assertSee('data-bulk-select-all', false);

        $this->postJson(route('staff.orders.bulk-complete'), [
            'order_ids' => [$first->id, $second->id],
        ])->assertOk()->assertJsonCount(2, 'completed_order_ids');

        foreach ([$first, $second] as $order) {
            $this->assertSame('PRINTED', $order->fresh()->status);
            $this->assertSame('PRINTED', $order->printJobs()->sole()->status);
            $this->assertSame($firstOm->id, $order->fresh()->packing_assigned_user_id);
            $this->assertSame($firstOm->id, $order->packingJob()->sole()->assigned_user_id);
        }
    }

    public function test_designer_sees_why_bulk_selection_is_unavailable_before_design_starts(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $order = $this->orderWithJob($designer, 'DESIGN_IN_PROGRESS');
        $order->designJobs()->update(['status' => 'READY_FOR_DESIGN']);
        $order->update(['status' => 'READY_FOR_DESIGN']);

        $this->actingAs($designer, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'design']))
            ->assertSee('data-bulk-select-all', false)
            ->assertSee('type="checkbox" disabled data-bulk-unavailable', false)
            ->assertSee('Not in progress')
            ->assertSee('Only orders with active work can be selected.')
            ->assertDontSee('data-bulk-choice', false);
    }

    public function test_production_staff_sees_why_bulk_selection_is_unavailable_before_printing_starts(): void
    {
        $production = $this->staff(User::ROLE_PRODUCTION);
        $order = $this->orderWithJob($production, 'PRINTING');
        $order->printJobs()->update(['status' => 'READY_FOR_PRINT']);
        $order->update(['status' => 'READY_FOR_PRINT']);

        $this->actingAs($production, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'printing']))
            ->assertSee('data-bulk-select-all', false)
            ->assertSee('type="checkbox" disabled data-bulk-unavailable', false)
            ->assertSee('Not in progress')
            ->assertSee('Only orders with active work can be selected.')
            ->assertDontSee('data-bulk-choice', false);
    }

    public function test_invalid_selection_rolls_back_all_selected_orders(): void
    {
        $production = $this->staff(User::ROLE_PRODUCTION);
        $other = $this->staff(User::ROLE_PRODUCTION);
        $owned = $this->orderWithJob($production, 'PRINTING');
        $notOwned = $this->orderWithJob($other, 'PRINTING');

        $this->actingAs($production, 'staff')
            ->postJson(route('staff.orders.bulk-complete'), [
                'order_ids' => [$owned->id, $notOwned->id],
            ])->assertNotFound();

        $this->assertSame('PRINTING', $owned->printJobs()->sole()->status);
        $this->assertSame('PRINTING', $notOwned->printJobs()->sole()->status);
        $this->assertDatabaseMissing('packing_jobs', ['order_id' => $owned->id]);
    }

    public function test_production_completes_only_the_remaining_package_in_a_partly_printed_order(): void
    {
        $production = $this->staff(User::ROLE_PRODUCTION);
        $this->staff(User::ROLE_OM);
        $order = $this->orderWithJob($production, 'PRINTING', 2);
        $alreadyPrinted = $order->printJobs()->orderBy('id')->firstOrFail();
        $alreadyPrinted->update(['status' => 'PRINTED', 'printed_at' => now()]);

        $this->actingAs($production, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'printing']))
            ->assertSee('Select');

        $this->postJson(route('staff.orders.bulk-complete'), [
            'order_ids' => [$order->id],
        ])->assertOk();

        $this->assertSame('PRINTED', $order->fresh()->status);
        $this->assertSame(0, $alreadyPrinted->events()->where('event_type', 'PRINTING_COMPLETED')->count());
        $this->assertSame(1, $order->printJobs()->orderByDesc('id')->firstOrFail()->events()->where('event_type', 'PRINTING_COMPLETED')->count());
        $this->assertNotNull($order->fresh()->packing_assigned_user_id);
    }

    public function test_digital_designer_can_complete_only_their_automatically_assigned_paid_orders(): void
    {
        $digitalDesigner = $this->staff(User::ROLE_DIGITAL_DESIGNER);
        $other = $this->staff(User::ROLE_DIGITAL_DESIGNER);
        $first = $this->paidOrder();
        $second = $this->paidOrder();
        $otherOrder = $this->paidOrder();
        $otherOrder->update(['digital_designer_assigned_user_id' => $other->id]);

        $this->actingAs($digitalDesigner, 'staff')
            ->get(route('staff.digital-designer.orders.index'))
            ->assertOk()
            ->assertSee($first->order_id)
            ->assertSee($second->order_id)
            ->assertDontSee($otherOrder->order_id)
            ->assertSee('Select');

        $this->assertSame($digitalDesigner->id, $first->fresh()->digital_designer_assigned_user_id);
        $this->postJson(route('staff.digital-designer.orders.bulk-complete'), [
            'order_ids' => [$first->id, $second->id],
        ])->assertOk()->assertJsonCount(2, 'completed_order_ids');

        foreach ([$first, $second] as $order) {
            $this->assertNotNull($order->fresh()->digital_design_completed_at);
            $this->assertSame('DETAILS_INCOMPLETE', $order->fresh()->status);
        }

        $this->postJson(route('staff.digital-designer.orders.bulk-complete'), [
            'order_ids' => [$otherOrder->id],
        ])->assertNotFound();
    }

    public function test_digital_assignment_is_idempotent_and_physical_design_goes_to_physical_designer(): void
    {
        $digitalDesigner = $this->staff(User::ROLE_DIGITAL_DESIGNER);
        $physicalDesigner = $this->staff(User::ROLE_DESIGNER);
        $order = $this->paidOrder();

        $service = app(AssignDigitalDesignerForOrderService::class);
        $service->assign($order);
        $service->assign($order);

        $this->assertSame($digitalDesigner->id, $order->fresh()->digital_designer_assigned_user_id);
        $this->assertSame(1, $order->statusEvents()->where('event_type', 'DIGITAL_DESIGNER_AUTO_ASSIGNED')->count());
        $this->assertSame($physicalDesigner->id, app(ResolveAutomaticAssigneeService::class)->designLead()->id);
    }

    private function staff(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function paidOrder(): Order
    {
        return Order::create([
            'order_id' => 'BULK-DIGITAL-'.uniqid(),
            'package_count' => 1,
            'customer_name' => 'Bulk Digital Customer',
            'booking_payment_status' => 'PAID',
            'status' => 'DETAILS_INCOMPLETE',
        ]);
    }

    private function orderWithJob(User $assignee, string $status, int $packageCount = 1): Order
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => $packageCount,
            'side' => 'LELAKI',
            'package_type' => 'PUTERI_MANIS',
            'customer_name' => 'Bulk Workflow Customer',
        ]);
        $order->update([
            'status' => $status,
            'booking_payment_status' => 'PAID',
            'card_quantity' => 100,
        ]);
        foreach ($order->packageSides as $side) {
            $side->update(['card_quantity' => 100]);
            $merge = MergeJob::create([
                'job_id' => 'BULK-'.$side->id,
                'order_id' => $order->id,
                'order_package_side_id' => $side->id,
                'side' => $side->side,
                'canonical_payload' => [],
                'generated_at' => now(),
            ]);
            $design = DesignJob::create([
                'merge_job_id' => $merge->id,
                'order_id' => $order->id,
                'order_package_side_id' => $side->id,
                'side' => $side->side,
                'status' => $status === 'PRINTING' ? 'DESIGN_APPROVED' : 'DESIGN_IN_PROGRESS',
                'assigned_user_id' => $status === 'PRINTING' ? null : $assignee->id,
            ]);

            if ($status === 'PRINTING') {
                PrintJob::create([
                    'order_id' => $order->id,
                    'order_package_side_id' => $side->id,
                    'design_job_id' => $design->id,
                    'side' => $side->side,
                    'status' => 'PRINTING',
                    'assigned_user_id' => $assignee->id,
                    'quantity' => 100,
                ]);
            }
        }

        if ($status !== 'PRINTING') {
            $order->pricingSnapshot()->create([
                'currency' => 'MYR',
                'subtotal' => 188,
                'total_amount' => 188,
                'booking_amount' => 50,
                'paid_amount' => 188,
                'outstanding_amount' => 0,
                'calculation_snapshot' => [],
            ]);
        }

        return $order->fresh();
    }
}
