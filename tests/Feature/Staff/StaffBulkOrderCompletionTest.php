<?php

namespace Tests\Feature\Staff;

use App\Models\DesignJob;
use App\Models\MergeJob;
use App\Models\Order;
use App\Models\PrintJob;
use App\Models\User;
use App\Services\Orders\CreateOrderService;
use App\Services\Packing\InitializePackingJobForOrderService;
use App\Services\Printing\InitializePrintJobsForOrderService;
use App\Services\Workflow\ResolveAutomaticAssigneeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StaffBulkOrderCompletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_designer_completes_selected_orders_and_hands_them_to_production(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $this->staff(User::ROLE_PRODUCTION);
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
            $this->assertNull($order->fresh()->printing_assigned_user_id);
            $this->assertNull($order->printJobs()->sole()->assigned_user_id);
        }
    }

    public function test_production_completes_selected_orders_and_opens_packing_queue(): void
    {
        $production = $this->staff(User::ROLE_PRODUCTION);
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
            $this->assertNull($order->fresh()->packing_assigned_user_id);
            $this->assertNull($order->packingJob()->sole()->assigned_user_id);
        }
    }

    public function test_designer_can_start_selected_design_and_correction_work(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $readyOrder = $this->orderWithJob($designer, 'DESIGN_IN_PROGRESS');
        $readyOrder->designJobs()->update(['status' => 'READY_FOR_DESIGN']);
        $readyOrder->update(['status' => 'READY_FOR_DESIGN']);
        $correctionOrder = $this->orderWithJob($designer, 'DESIGN_IN_PROGRESS');
        $correctionOrder->designJobs()->update(['status' => 'CORRECTION_REQUESTED']);
        $correctionOrder->update(['status' => 'CORRECTION_REQUESTED']);

        $this->actingAs($designer, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'design']))
            ->assertOk()
            ->assertSee('Start Design')
            ->assertSee('data-bulk-can-start="true"', false);

        $this->postJson(route('staff.orders.bulk-start'), [
            'order_ids' => [$readyOrder->id, $correctionOrder->id],
        ])->assertOk()->assertJsonCount(2, 'started_order_ids');

        foreach ([$readyOrder, $correctionOrder] as $order) {
            $this->assertSame('DESIGN_IN_PROGRESS', $order->fresh()->status);
            $this->assertSame('DESIGN_IN_PROGRESS', $order->designJobs()->sole()->status);
        }
        $this->assertNotNull($readyOrder->designJobs()->sole()->started_at);
        $this->assertSame(1, $readyOrder->designJobs()->sole()->events()->where('event_type', 'DESIGN_STARTED')->count());
        $this->assertSame(1, $correctionOrder->designJobs()->sole()->events()->where('event_type', 'CORRECTION_WORK_STARTED')->count());
    }

    public function test_production_can_start_printing_for_selected_orders(): void
    {
        $production = $this->staff(User::ROLE_PRODUCTION);
        $first = $this->orderWithJob($production, 'PRINTING');
        $second = $this->orderWithJob($production, 'PRINTING');
        foreach ([$first, $second] as $order) {
            $order->printJobs()->update(['status' => 'READY_FOR_PRINT', 'started_at' => null]);
            $order->update(['status' => 'READY_FOR_PRINT']);
        }

        $this->actingAs($production, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'printing']))
            ->assertOk()
            ->assertSee('Start Printing')
            ->assertSee('data-bulk-can-start="true"', false);

        $this->postJson(route('staff.orders.bulk-start'), [
            'order_ids' => [$first->id, $second->id],
        ])->assertOk()->assertJsonCount(2, 'started_order_ids');

        foreach ([$first, $second] as $order) {
            $this->assertSame('PRINTING', $order->fresh()->status);
            $this->assertSame('PRINTING', $order->printJobs()->sole()->status);
            $this->assertNotNull($order->printJobs()->sole()->started_at);
            $this->assertSame(1, $order->printJobs()->sole()->events()->where('event_type', 'PRINTING_STARTED')->count());
        }
    }

    public function test_bulk_start_rolls_back_when_one_selected_order_is_not_assigned_to_the_user(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $otherDesigner = $this->staff(User::ROLE_DESIGNER);
        $owned = $this->orderWithJob($designer, 'DESIGN_IN_PROGRESS');
        $notOwned = $this->orderWithJob($otherDesigner, 'DESIGN_IN_PROGRESS');
        foreach ([$owned, $notOwned] as $order) {
            $order->designJobs()->update(['status' => 'READY_FOR_DESIGN']);
            $order->update(['status' => 'READY_FOR_DESIGN']);
        }

        $this->actingAs($designer, 'staff')
            ->postJson(route('staff.orders.bulk-start'), [
                'order_ids' => [$owned->id, $notOwned->id],
            ])->assertNotFound();

        $this->assertSame('READY_FOR_DESIGN', $owned->designJobs()->sole()->status);
        $this->assertSame(0, $owned->designJobs()->sole()->events()->where('event_type', 'DESIGN_STARTED')->count());
    }

    public function test_designer_can_select_assigned_design_work_before_it_starts(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $order = $this->orderWithJob($designer, 'DESIGN_IN_PROGRESS');
        $order->designJobs()->update(['status' => 'READY_FOR_DESIGN']);
        $order->update(['status' => 'READY_FOR_DESIGN']);

        $this->actingAs($designer, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'design']))
            ->assertSee('data-bulk-select-all', false)
            ->assertSee('Start Design')
            ->assertSee('data-bulk-choice', false)
            ->assertSee('data-bulk-can-start="true"', false)
            ->assertDontSee('data-bulk-unavailable', false);
    }

    public function test_production_staff_can_select_assigned_printing_work_before_it_starts(): void
    {
        $production = $this->staff(User::ROLE_PRODUCTION);
        $order = $this->orderWithJob($production, 'PRINTING');
        $order->printJobs()->update(['status' => 'READY_FOR_PRINT']);
        $order->update(['status' => 'READY_FOR_PRINT']);

        $this->actingAs($production, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'printing']))
            ->assertSee('data-bulk-select-all', false)
            ->assertSee('Start Printing')
            ->assertSee('data-bulk-choice', false)
            ->assertSee('data-bulk-can-start="true"', false)
            ->assertDontSee('data-bulk-unavailable', false);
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
        $this->assertNull($order->fresh()->packing_assigned_user_id);
        $this->assertNull($order->packingJob()->sole()->assigned_user_id);
    }

    public function test_digital_designer_can_claim_and_complete_only_their_paid_orders(): void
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
            ->assertSee($otherOrder->order_id)
            ->assertSee('Claim Task');

        foreach ([$first, $second] as $order) {
            $this->actingAs($digitalDesigner, 'staff')
                ->post(route('staff.digital-designer.orders.claim', $order))
                ->assertRedirect();
        }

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

    public function test_digital_claim_is_idempotent_and_does_not_auto_assign_physical_design(): void
    {
        $digitalDesigner = $this->staff(User::ROLE_DIGITAL_DESIGNER);
        $physicalDesigner = $this->staff(User::ROLE_DESIGNER);
        $order = $this->paidOrder();

        $this->actingAs($digitalDesigner, 'staff')
            ->post(route('staff.digital-designer.orders.claim', $order))
            ->assertRedirect();
        $this->actingAs($digitalDesigner, 'staff')
            ->post(route('staff.digital-designer.orders.claim', $order))
            ->assertRedirect();

        $this->assertSame($digitalDesigner->id, $order->fresh()->digital_designer_assigned_user_id);
        $this->assertSame(1, $order->statusEvents()->where('event_type', 'DIGITAL_DESIGNER_CLAIMED')->count());
        $this->assertSame($physicalDesigner->id, app(ResolveAutomaticAssigneeService::class)->designLead()->id);
    }

    public function test_open_design_work_is_visible_and_claimed_by_only_one_designer(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $otherDesigner = $this->staff(User::ROLE_DESIGNER);
        $order = $this->orderWithJob($designer, 'DESIGN_IN_PROGRESS');
        $order->designJobs()->update([
            'assigned_user_id' => null,
            'assigned_at' => null,
            'status' => 'READY_FOR_DESIGN',
        ]);
        $order->update(['status' => 'READY_FOR_DESIGN']);

        $this->actingAs($designer, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'design']))
            ->assertOk()
            ->assertSee($order->order_id);

        $this->postAs($designer, route('staff.design-jobs.claim', $order->designJobs()->sole()))
            ->assertRedirect();

        $this->assertSame($designer->id, $order->designJobs()->sole()->fresh()->assigned_user_id);
        $this->assertSame(1, $order->designJobs()->sole()->events()->where('event_type', 'DESIGNER_CLAIMED')->count());

        $this->postAs($otherDesigner, route('staff.design-jobs.claim', $order->designJobs()->sole()))
            ->assertSessionHasErrors('claim');

        $this->assertSame($designer->id, $order->designJobs()->sole()->fresh()->assigned_user_id);
    }

    public function test_paid_production_and_ready_packing_work_can_be_claimed_by_the_department(): void
    {
        $production = $this->staff(User::ROLE_PRODUCTION);
        $otherProduction = $this->staff(User::ROLE_PRODUCTION);
        $order = $this->orderWithJob($production, 'PRINTING');
        $printJob = $order->printJobs()->sole();
        $printJob->update(['assigned_user_id' => null, 'assigned_at' => null, 'status' => 'READY_FOR_PRINT']);
        $order->update(['status' => 'READY_FOR_PRINT']);

        $this->actingAs($production, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'printing']))
            ->assertOk()
            ->assertSee($order->order_id);

        $this->postAs($production, route('staff.print-jobs.claim', $printJob))->assertRedirect();
        $this->assertSame($production->id, $printJob->fresh()->assigned_user_id);

        $this->postAs($otherProduction, route('staff.print-jobs.claim', $printJob))
            ->assertSessionHasErrors('claim');
        $this->assertSame($production->id, $printJob->fresh()->assigned_user_id);

        $printJob->update(['status' => 'PRINTED']);
        $order->update(['status' => 'PRINTED']);
        $packingJob = app(InitializePackingJobForOrderService::class)->initialize($order->fresh());
        $operationManager = $this->staff(User::ROLE_OM);

        $this->actingAs($operationManager, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'packing']))
            ->assertOk()
            ->assertSee($order->order_id);

        $this->postAs($operationManager, route('staff.packing-jobs.claim', $packingJob))->assertRedirect();
        $this->assertSame($operationManager->id, $packingJob->fresh()->assigned_user_id);
        $this->assertSame($operationManager->id, $order->fresh()->packing_assigned_user_id);
    }

    public function test_manual_assignment_routes_are_removed(): void
    {
        foreach ([
            'admin.design-jobs.assign',
            'admin.orders.assign-printing',
            'admin.orders.assign-packing-fulfilment',
            'staff.design-jobs.assign',
            'staff.print-jobs.assign',
            'staff.packing-jobs.assign',
            'staff.orders.assign-printing',
            'staff.orders.assign-packing-fulfilment',
        ] as $routeName) {
            $this->assertNull(Route::getRoutes()->getByName($routeName));
        }
    }

    public function test_existing_order_level_assignments_are_preserved_when_jobs_are_initialized(): void
    {
        $production = $this->staff(User::ROLE_PRODUCTION);
        $operationManager = $this->staff(User::ROLE_OM);
        $order = $this->orderWithJob($production, 'PRINTING');
        $printJob = $order->printJobs()->sole();

        $order->update(['status' => 'PAID', 'printing_assigned_user_id' => $production->id]);
        $printJob->update(['status' => 'WAITING_FOR_PAYMENT', 'assigned_user_id' => null, 'assigned_at' => null]);
        app(InitializePrintJobsForOrderService::class)->initialize($order->fresh());

        $this->assertSame($production->id, $printJob->fresh()->assigned_user_id);
        $this->assertSame('READY_FOR_PRINT', $printJob->fresh()->status);

        $printJob->update(['status' => 'PRINTED']);
        $order->update([
            'status' => 'PRINTED',
            'packing_assigned_user_id' => $operationManager->id,
        ]);
        $packingJob = app(InitializePackingJobForOrderService::class)->initialize($order->fresh());

        $this->assertSame($operationManager->id, $packingJob->assigned_user_id);
        $this->assertSame($operationManager->id, $order->fresh()->packing_assigned_user_id);
    }

    private function postAs(User $user, string $uri): TestResponse
    {
        return $this->actingAs($user, 'staff')->post($uri);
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
