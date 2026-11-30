<?php

namespace Tests\Feature;

use App\Models\MergeJob;
use App\Models\Order;
use App\Models\User;
use App\Services\Design\InitializeDesignJobsForOrderService;
use App\Services\Orders\CreateOrderService;
use App\Services\Payments\SynchronizeOrderFinancialsService;
use App\Services\Printing\InitializePrintJobsForOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProductionLeaderWorkflowTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('designCompletionCases')]
    public function test_finishing_design_automatically_assigns_production_leader_for_full_and_deposit_orders(int $count, bool $paid): void
    {
        [$order, $designer, $leader] = $this->designOrder($count, $paid);
        $this->completeDesign($order, $designer)->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame($leader->id, $order->fresh()->printing_assigned_user_id);
        $this->assertSame($paid ? 'READY_FOR_PRINT' : 'DESIGN_APPROVED', $order->fresh()->status);
        $jobs = $order->printJobs()->get();
        $this->assertCount($count, $jobs);
        $this->assertTrue($jobs->every(fn ($job): bool => $job->assigned_user_id === $leader->id));
        $this->assertTrue($jobs->every(fn ($job): bool => $job->status === ($paid ? 'READY_FOR_PRINT' : 'WAITING_FOR_PAYMENT')));
        $this->assertTrue($jobs->every(fn ($job): bool => $job->artwork_version_id === null));
        $this->assertSame(1, $order->statusEvents()->where('event_type', 'PRINTING_STAFF_AUTO_ASSIGNED')->count());
        if (! $paid) {
            app(InitializePrintJobsForOrderService::class)->initialize($order->fresh());
            $this->assertSame($count, $order->printJobs()->count());
            $this->assertSame(1, $order->statusEvents()->where('event_type', 'PRINTING_STAFF_AUTO_ASSIGNED')->count());
            $this->actingAs($leader, 'staff')->post(route('staff.print-jobs.start', $jobs->first()))
                ->assertSessionHasErrors('print_job');
            $this->assertSame('WAITING_FOR_PAYMENT', $jobs->first()->fresh()->status);
        }
    }

    public static function designCompletionCases(): array
    {
        return [[1, true], [1, false], [2, true], [2, false]];
    }

    public function test_completed_design_keeps_a_previously_selected_production_assignee(): void
    {
        [$order, $designer, , $worker] = $this->designOrder(2);
        $order->update(['printing_assigned_user_id' => $worker->id]);

        $this->completeDesign($order, $designer)->assertSessionHasNoErrors();

        $this->assertSame($worker->id, $order->fresh()->printing_assigned_user_id);
        $this->assertTrue($order->printJobs()->get()->every(fn ($job): bool => $job->assigned_user_id === $worker->id));
    }

    public function test_production_leader_can_delegate_the_order_and_its_jobs_to_regular_production(): void
    {
        [$order, $designer, $leader, $worker] = $this->designOrder(2);
        $this->completeDesign($order, $designer)->assertSessionHasNoErrors();
        $this->actingAs($leader, 'staff')->get(route('staff.orders.show', $order->order_id))
            ->assertSee('View Invoice')->assertSee('Download Invoice')
            ->assertSee('Reassign Production Staff')
            ->assertSee('value="'.$worker->id.'"', false)
            ->assertDontSee('value="'.$leader->id.'"', false)
            ->assertDontSee('Assign OM');
        $this->get(route('staff.invoices.print', $order->invoice))->assertOk()->assertSee('INVOICE');
        $this->get(route('staff.invoices.download', $order->invoice))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->post(route('staff.orders.assign-printing', $order), ['assigned_user_id' => $worker->id])
            ->assertRedirect(route('staff.orders.index', ['workstream' => 'printing']))
            ->assertSessionHasNoErrors();

        $this->assertSame($worker->id, $order->fresh()->printing_assigned_user_id);
        $this->assertTrue($order->printJobs()->get()->every(fn ($job): bool => $job->assigned_user_id === $worker->id));
        $this->assertSame('READY_FOR_PRINT', $order->fresh()->status);
        $event = $order->statusEvents()->where('event_type', 'PRINTING_STAFF_ASSIGNED')->sole();
        $this->assertSame($leader->id, $event->actor_user_id);
        $this->assertSame($leader->id, $event->metadata['previous_assigned_user_id']);
        $this->assertSame($worker->id, $event->metadata['assigned_user_id']);
        $this->get(route('staff.invoices.print', $order->invoice))->assertNotFound();
        $this->post(route('staff.orders.assign-printing', $order), ['assigned_user_id' => $worker->id])->assertForbidden();
        $this->actingAs($worker, 'staff')->get(route('staff.orders.index', ['workstream' => 'printing']))->assertSee($order->order_id);
        $this->get(route('staff.orders.show', $order->order_id))
            ->assertSee('View Invoice')->assertSee('Download Invoice')->assertDontSee('Reassign Production Staff');
        $this->get(route('staff.invoices.print', $order->invoice))->assertOk();
        $this->get(route('staff.invoices.download', $order->invoice))->assertOk();
        $this->post(route('staff.orders.assign-printing', $order), ['assigned_user_id' => $leader->id])->assertForbidden();
    }

    public function test_production_cannot_view_or_download_another_orders_invoice(): void
    {
        [$order, $designer, , $worker] = $this->designOrder();
        $this->completeDesign($order, $designer)->assertSessionHasNoErrors();

        $this->actingAs($worker, 'staff')->get(route('staff.invoices.print', $order->invoice))->assertNotFound();
        $this->get(route('staff.invoices.download', $order->invoice))->assertNotFound();
    }

    public function test_production_with_an_individually_assigned_print_job_can_access_its_invoice(): void
    {
        [$order, $designer, , $worker] = $this->designOrder(2);
        $this->completeDesign($order, $designer)->assertSessionHasNoErrors();
        $order->printJobs()->firstOrFail()->update(['assigned_user_id' => $worker->id]);

        $this->actingAs($worker, 'staff')->get(route('staff.invoices.print', $order->invoice))->assertOk();
    }

    public function test_leader_can_only_choose_active_non_leader_production_staff(): void
    {
        [$order, $designer, $leader, $worker] = $this->designOrder();
        $inactive = User::factory()->create(['role' => User::ROLE_PRODUCTION, 'is_active' => false, 'is_primary_production' => false]);
        $otherLeader = User::factory()->create(['role' => User::ROLE_PRODUCTION, 'is_active' => true, 'is_primary_production' => true]);
        $this->completeDesign($order, $designer)->assertSessionHasNoErrors();
        $this->actingAs($leader, 'staff')->get(route('staff.orders.show', $order->order_id))
            ->assertDontSee('value="'.$inactive->id.'"', false)
            ->assertDontSee('value="'.$otherLeader->id.'"', false);

        foreach ([$inactive, $otherLeader, $designer] as $assignee) {
            $this->post(route('staff.orders.assign-printing', $order), ['assigned_user_id' => $assignee->id])
                ->assertSessionHasErrors('assigned_user_id');
            $this->assertSame($leader->id, $order->fresh()->printing_assigned_user_id);
        }
    }

    public function test_closed_or_unapproved_orders_cannot_be_delegated(): void
    {
        [$order, $designer, $leader, $worker] = $this->designOrder();
        $order->update(['printing_assigned_user_id' => $leader->id]);
        $this->actingAs($leader, 'staff')->post(route('staff.orders.assign-printing', $order), ['assigned_user_id' => $worker->id])->assertUnprocessable();
        $this->completeDesign($order, $designer)->assertSessionHasNoErrors();
        $order->update(['status' => 'COMPLETED']);

        $this->actingAs($leader, 'staff')->post(route('staff.orders.assign-printing', $order), ['assigned_user_id' => $worker->id])->assertUnprocessable();
        $this->assertSame($leader->id, $order->fresh()->printing_assigned_user_id);
    }

    public function test_production_leader_cannot_assign_packing_staff(): void
    {
        [$order, $designer, $leader] = $this->designOrder();
        $om = User::factory()->create(['role' => User::ROLE_OM, 'is_active' => true]);
        $this->completeDesign($order, $designer)->assertSessionHasNoErrors();

        $this->actingAs($leader, 'staff')->post(route('staff.orders.assign-packing-fulfilment', $order), ['assigned_user_id' => $om->id])->assertForbidden();

        $this->assertNull($order->fresh()->packing_assigned_user_id);
    }

    private function completeDesign(Order $order, User $designer): TestResponse
    {
        $this->actingAs($designer, 'staff');

        return (int) $order->package_count === 2
            ? $this->post(route('staff.orders.design-jobs.mark-ready', $order))
            : $this->post(route('staff.design-jobs.mark-ready', $order->designJobs()->sole()));
    }

    /** @return array{Order, User, User, User} */
    private function designOrder(int $count = 1, bool $paid = true): array
    {
        $designer = User::factory()->create(['role' => User::ROLE_DESIGNER, 'is_active' => true, 'is_design_lead' => true]);
        $worker = User::factory()->create(['role' => User::ROLE_PRODUCTION, 'is_active' => true, 'is_primary_production' => false]);
        $leader = User::factory()->create(['role' => User::ROLE_PRODUCTION, 'is_active' => true, 'is_primary_production' => true]);
        $order = app(CreateOrderService::class)->create([
            'package_count' => $count, 'side' => 'LELAKI', 'package_type' => 'PUTERI_MANIS',
            'customer_name' => 'Production Workflow Customer', 'customer_email' => 'production@example.test',
        ]);
        $order->forceFill(['status' => 'DETAILS_CONFIRMED', 'booking_payment_status' => 'PAID', 'card_quantity' => 100 * $count])->save();
        foreach ($order->packageSides as $side) {
            $side->update(['card_quantity' => 100]);
            MergeJob::create(['job_id' => 'PROD-FLOW-'.$side->id, 'order_id' => $order->id, 'order_package_side_id' => $side->id, 'side' => $side->side, 'canonical_payload' => [], 'generated_at' => now()]);
        }
        app(InitializeDesignJobsForOrderService::class)->initialize($order);
        $order->designJobs()->update(['status' => 'DESIGN_IN_PROGRESS', 'started_at' => now()]);
        $order->update(['status' => 'DESIGN_IN_PROGRESS']);
        $order->pricingSnapshot()->create([
            'currency' => 'MYR', 'subtotal' => 188 * $count, 'total_amount' => 188 * $count,
            'booking_amount' => 50 * $count, 'paid_amount' => ($paid ? 188 : 50) * $count,
            'outstanding_amount' => $paid ? 0 : 138 * $count, 'calculation_snapshot' => [],
        ]);
        $order->payments()->create(['payment_type' => 'BOOKING_DEPOSIT', 'provider' => 'TEST', 'amount' => 50 * $count, 'currency' => 'MYR', 'status' => 'PAID']);
        if ($paid) {
            $order->payments()->create(['payment_type' => 'BALANCE', 'provider' => 'TEST', 'amount' => 138 * $count, 'currency' => 'MYR', 'status' => 'PAID']);
        }
        app(SynchronizeOrderFinancialsService::class)->synchronize($order);

        return [$order->fresh(), $designer, $leader, $worker];
    }
}
