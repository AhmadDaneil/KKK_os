<?php

namespace Tests\Feature;

use App\Models\ArtworkVersion;
use App\Models\DesignJob;
use App\Models\MergeJob;
use App\Models\Order;
use App\Models\PrintJob;
use App\Models\User;
use App\Services\Orders\CreateOrderService;
use App\Services\Payments\SynchronizeOrderFinancialsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductionLeaderReadOnlyOrdersTest extends TestCase
{
    use RefreshDatabase;

    public function test_leader_lists_other_orders_and_accesses_their_invoices(): void
    {
        [$order] = $this->orderWithPrintJobs();
        $leader = $this->leader();
        $draft = app(CreateOrderService::class)->create(['package_count' => 1, 'side' => 'LELAKI', 'customer_name' => 'Visible Unfinished Draft']);
        $this->actingAs($leader, 'staff')->get(route('staff.orders.index'))
            ->assertSee($order->order_id)->assertSee($draft->order_id)
            ->assertSee('View all orders in read-only mode')
            ->assertSee('View Invoice')->assertSee('Download Invoice');

        $this->get(route('staff.orders.show', $order->order_id))
            ->assertSee('These order details are read-only.')
            ->assertSee('View Invoice')->assertSee('Download Invoice')
            ->assertSee('Production')
            ->assertDontSee('Start Printing')
            ->assertDontSee('Mark Printing Complete')
            ->assertDontSee('Mark Both as Complete')
            ->assertDontSee('Reassign Production Staff')
            ->assertDontSee('Assign Design')
            ->assertDontSee('Add Add-On')
            ->assertDontSee('Cancel Order')
            ->assertDontSee('Save Update');
        $this->get(route('staff.invoices.print', $order->invoice))->assertOk()->assertSee('INVOICE');
        $this->get(route('staff.invoices.download', $order->invoice))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('staff.orders.show', $draft->order_id))->assertOk()->assertDontSee('Download Invoice');
    }

    public function test_read_only_access_does_not_allow_operating_another_workers_order(): void
    {
        [$order, $worker] = $this->orderWithPrintJobs();
        $leader = $this->leader();
        $job = $order->printJobs()->firstOrFail();
        $this->actingAs($leader, 'staff')->post(route('staff.print-jobs.start', $job))->assertNotFound();
        $this->post(route('staff.print-jobs.mark-printed', $job))->assertNotFound();
        $this->post(route('staff.orders.print-jobs.mark-both-printed', $order))->assertNotFound();
        $this->post(route('staff.print-jobs.claim', $order->printJobs()->firstOrFail()))
            ->assertRedirect()
            ->assertSessionHasErrors('claim');
        $this->post(route('staff.orders.progress-updates.store', $order), ['message' => 'Not allowed'])->assertNotFound();
        $this->post(route('staff.orders.add-ons.store', $order), ['code' => 'BANTING_2X4', 'quantity' => 1, 'request_id' => (string) Str::uuid()])->assertForbidden();

        $this->assertSame($worker->id, $order->fresh()->printing_assigned_user_id);
        $this->assertSame(2, $order->printJobs()->where('status', 'READY_FOR_PRINT')->count());
        $this->assertDatabaseMissing('print_job_events', ['event_type' => 'PRINTING_STARTED']);
        $this->assertDatabaseMissing('order_progress_updates', ['order_id' => $order->id]);
        $this->assertSame('188.00', $order->invoice()->value('total_amount'));
    }

    public function test_regular_production_can_monitor_claimed_department_work_without_invoice_access(): void
    {
        [$order] = $this->orderWithPrintJobs();
        $regular = User::factory()->create(['role' => User::ROLE_PRODUCTION, 'is_active' => true, 'is_primary_production' => false]);

        $this->actingAs($regular, 'staff')->get(route('staff.orders.index', ['workstream' => 'printing']))
            ->assertOk()
            ->assertSee($order->order_id);
        $this->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee($order->order_id)
            ->assertDontSee('Claim Production Task')
            ->assertDontSee('Start Printing');
        $this->get(route('staff.invoices.print', $order->invoice))->assertNotFound();
        $this->get(route('staff.invoices.download', $order->invoice))->assertNotFound();
    }

    public function test_production_leader_can_monitor_all_department_work_but_only_operate_claimed_jobs(): void
    {
        [$foreign] = $this->orderWithPrintJobs();
        $leader = $this->leader();
        [$own] = $this->orderWithPrintJobs(1);
        $own->update(['printing_assigned_user_id' => $leader->id]);
        $own->printJobs()->update(['assigned_user_id' => $leader->id]);

        $this->actingAs($leader, 'staff')->get(route('staff.orders.index', ['workstream' => 'printing']))
            ->assertSee($own->order_id)->assertSee($foreign->order_id);
        $this->get(route('staff.orders.index'))->assertSee($foreign->order_id)->assertSee($own->order_id);
        $this->get(route('staff.orders.show', $own->order_id))->assertSee('Start Printing');
    }

    public function test_leader_can_search_and_filter_all_orders_including_completed_orders(): void
    {
        [$order] = $this->orderWithPrintJobs();
        $order->update(['status' => 'COMPLETED', 'customer_name' => 'Completed Lookup Customer']);
        $leader = $this->leader();

        $this->actingAs($leader, 'staff')->get(route('staff.orders.index', ['search' => 'Completed Lookup Customer', 'status' => 'COMPLETED']))
            ->assertSee($order->order_id);
        $this->get(route('staff.orders.show', $order->order_id))
            ->assertSee('View Invoice')->assertDontSee('Start Printing');
    }

    public function test_inactive_production_leader_cannot_use_expanded_access(): void
    {
        [$order] = $this->orderWithPrintJobs();
        $leader = $this->leader();
        $leader->update(['is_active' => false]);

        $this->actingAs($leader, 'staff')->get(route('staff.orders.index'))->assertForbidden();
        $this->get(route('staff.orders.show', $order->order_id))->assertForbidden();
        $this->get(route('staff.invoices.print', $order->invoice))->assertForbidden();
    }

    private function leader(): User
    {
        return User::factory()->create(['role' => User::ROLE_PRODUCTION, 'is_active' => true, 'is_primary_production' => true]);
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

        $order->update(['printing_assigned_user_id' => $staff->id]);
        $order->pricingSnapshot()->create([
            'currency' => 'MYR', 'subtotal' => '188.00', 'total_amount' => '188.00', 'booking_amount' => '50.00',
            'paid_amount' => '50.00', 'outstanding_amount' => '138.00', 'calculation_snapshot' => [],
        ]);
        $order->payments()->create(['payment_type' => 'BOOKING_DEPOSIT', 'provider' => 'TEST', 'amount' => '50.00', 'currency' => 'MYR', 'status' => 'PAID']);
        app(SynchronizeOrderFinancialsService::class)->synchronize($order);

        return [$order->fresh(), $staff];
    }
}
