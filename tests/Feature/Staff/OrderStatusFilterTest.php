<?php

namespace Tests\Feature\Staff;

use App\Models\FulfilmentJob;
use App\Models\Order;
use App\Models\OrderFulfilment;
use App\Models\PackingJob;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderStatusFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_and_admin_can_filter_by_second_bridal_couple(): void
    {
        $secondCouple = $this->order('KKK-SECOND-COUPLE', 'DETAILS_CONFIRMED', 'Second Couple');
        $secondCouple->update(['has_second_couple' => true]);
        $singleCouple = $this->order('KKK-SINGLE-COUPLE', 'DETAILS_CONFIRMED', 'Single Couple');
        $singleCouple->update(['package_count' => 2]);

        foreach ([User::ROLE_CUSTOMER_SERVICE, User::ROLE_ADMIN] as $role) {
            $user = User::factory()->create(['role' => $role, 'is_active' => true]);
            $guard = $role === User::ROLE_ADMIN ? 'admin' : 'staff';
            $route = $role === User::ROLE_ADMIN ? 'admin.orders.index' : 'staff.orders.index';

            $this->actingAs($user, $guard)->get(route($route))
                ->assertOk()->assertSee($secondCouple->order_id)->assertSee($singleCouple->order_id)
                ->assertSee('Two bridal couples');
            $this->get(route($route, ['couple_type' => 'second']))
                ->assertOk()->assertSee($secondCouple->order_id)->assertDontSee($singleCouple->order_id)
                ->assertSee('value="second" selected', false)->assertSee('Two bridal couples');
            $this->get(route($route, ['couple_type' => 'single']))
                ->assertOk()->assertSee($singleCouple->order_id)->assertDontSee($secondCouple->order_id)
                ->assertSee('value="single" selected', false);
            auth()->guard($guard)->logout();
        }
    }

    public function test_order_list_distinguishes_active_sort_from_filters(): void
    {
        $staff = User::factory()->create(['role' => User::ROLE_CUSTOMER_SERVICE, 'is_active' => true]);

        $this->actingAs($staff, 'staff')->get(route('staff.orders.index', ['search' => '', 'status' => '', 'sort' => 'newest']))
            ->assertOk()->assertSee('Active sort:')->assertSee('Newest first')->assertSee('Clear sort')
            ->assertDontSee('Active filters:');

        $this->get(route('staff.orders.index', ['search' => 'Customer', 'sort' => 'newest']))
            ->assertOk()->assertSee('Active filters:')->assertSee('Active sort:')->assertSee('Clear all');

        $this->get(route('staff.orders.index', ['search' => '', 'status' => '', 'sort' => '']))
            ->assertOk()->assertDontSee('Active filters:')->assertSee('Active sort:')->assertSee('Priority first')
            ->assertSee('value="priority" selected', false)->assertDontSee('Clear sort');

        $this->get(route('staff.orders.index', ['search' => 'Customer', 'sort' => 'priority']))
            ->assertOk()->assertSee('Active filters:')->assertSee('Active sort:')->assertSee('Priority first')
            ->assertSee('Clear filters');
    }

    public function test_newest_sort_places_recent_order_before_older_priority_order(): void
    {
        $staff = User::factory()->create(['role' => User::ROLE_CUSTOMER_SERVICE, 'is_active' => true]);
        $older = $this->order('KKK-OLDER-PRIORITY', 'DETAILS_INCOMPLETE', 'Older Customer');
        $older->items()->create(['item_type' => 'ADDON', 'item_code' => 'PRIORITY_PROCESSING', 'description' => 'Priority', 'quantity' => 1, 'unit_price' => 80, 'line_total' => 80]);
        $newer = $this->order('KKK-NEWER-ORDER', 'DETAILS_INCOMPLETE', 'Newer Customer');
        $this->actingAs($staff, 'staff')->get(route('staff.orders.index', ['sort' => 'newest']))
            ->assertOk()->assertSee('value="newest" selected', false)->assertSeeInOrder([$newer->order_id, $older->order_id]);
        $this->get(route('staff.orders.index'))->assertOk()->assertSeeInOrder([$older->order_id, $newer->order_id]);
    }

    public function test_staff_and_admin_queues_support_newest_sort(): void
    {
        $older = $this->order('KKK-OLDER-PACKING', 'PRINTED', 'Older Customer');
        $older->items()->create(['item_type' => 'ADDON', 'item_code' => 'PRIORITY_PROCESSING', 'description' => 'Priority', 'quantity' => 1, 'unit_price' => 80, 'line_total' => 80]);
        $newer = $this->order('KKK-NEWER-PACKING', 'PRINTED', 'Newer Customer');
        foreach ([$older, $newer] as $order) {
            PackingJob::query()->create(['order_id' => $order->id, 'status' => 'READY_FOR_PACKING']);
        }

        foreach ([User::ROLE_OM, User::ROLE_ADMIN] as $role) {
            $user = User::factory()->create(['role' => $role, 'is_active' => true]);
            $guard = $role === User::ROLE_ADMIN ? 'admin' : 'staff';
            $route = $role === User::ROLE_ADMIN ? 'admin.orders.index' : 'staff.orders.index';
            $this->actingAs($user, $guard)->get(route($route, ['workstream' => 'packing', 'sort' => 'newest']))
                ->assertOk()->assertSee('value="newest" selected', false)
                ->assertSeeInOrder([$newer->order_id, $older->order_id]);
            $this->get(route($route, ['workstream' => 'packing']))
                ->assertOk()->assertSeeInOrder([$older->order_id, $newer->order_id]);
            auth()->guard($guard)->logout();
        }
    }

    public function test_legacy_not_completed_filter_excludes_completed_orders(): void
    {
        $manager = User::factory()->create([
            'role' => User::ROLE_OM,
            'is_active' => true,
        ]);

        $activeOrder = $this->order('KKK-FILTER-ACTIVE', 'DETAILS_CONFIRMED', 'Active Customer');
        $completedOrder = $this->order('KKK-FILTER-DONE', 'COMPLETED', 'Completed Customer');

        $this->actingAs($manager, 'staff')
            ->get(route('staff.orders.index', [
                'status' => Order::STATUS_FILTER_NOT_COMPLETED,
            ]))
            ->assertOk()
            ->assertDontSee('value="NOT_COMPLETED"', false)
            ->assertSee($activeOrder->order_id)
            ->assertDontSee($completedOrder->order_id);
    }

    public function test_all_orders_offers_ready_for_production_and_hides_retired_options(): void
    {
        $manager = User::factory()->create(['role' => User::ROLE_OM, 'is_active' => true]);
        $ready = $this->order('KKK-FILTER-READY', 'READY_FOR_PRINT', 'Ready Customer');
        $other = $this->order('KKK-FILTER-OTHER', 'DETAILS_INCOMPLETE', 'Other Customer');

        $this->actingAs($manager, 'staff')
            ->get(route('staff.orders.index', ['status' => 'READY_FOR_PRINT']))
            ->assertOk()
            ->assertSee('value="READY_FOR_PRINT" selected', false)
            ->assertSee('Ready for Production')
            ->assertDontSee('value="COMPLETED"', false)
            ->assertSee('value="DETAILS_INCOMPLETE"', false)
            ->assertDontSee('value="NOT_COMPLETED"', false)
            ->assertSee($ready->order_id)
            ->assertDontSee($other->order_id);
    }

    public function test_all_orders_filters_incomplete_details_for_staff_and_admin(): void
    {
        $draft = $this->order('KKK-FILTER-DRAFT', 'DETAILS_INCOMPLETE', 'Draft Customer');
        $other = $this->order('KKK-FILTER-PRINT', 'READY_FOR_PRINT', 'Other Customer');

        foreach ([User::ROLE_OM, User::ROLE_DESIGNER, User::ROLE_PRODUCTION, User::ROLE_CUSTOMER_SERVICE, User::ROLE_ADMIN] as $role) {
            $user = User::factory()->create(['role' => $role, 'is_active' => true]);
            $guard = $role === User::ROLE_ADMIN ? 'admin' : 'staff';
            $route = $role === User::ROLE_ADMIN ? 'admin.orders.index' : 'staff.orders.index';
            $this->actingAs($user, $guard)->get(route($route, ['status' => 'DETAILS_INCOMPLETE']))
                ->assertOk()->assertSee('value="DETAILS_INCOMPLETE" selected', false)
                ->assertSee($draft->order_id)->assertDontSee($other->order_id);
            auth()->guard($guard)->logout();
        }
    }

    public function test_om_can_open_every_department_queue_for_monitoring(): void
    {
        $manager = User::factory()->create([
            'role' => User::ROLE_OM,
            'is_active' => true,
        ]);

        foreach ([
            'design' => 'Senarai Design',
            'printing' => 'Senarai Pengeluaran',
            'packing' => 'Senarai Pembungkusan',
            'fulfilment' => 'Senarai Pemenuhan Tempahan',
        ] as $workstream => $heading) {
            $this->actingAs($manager, 'staff')
                ->get(route('staff.orders.index', ['workstream' => $workstream]))
                ->assertOk()
                ->assertSee($heading);
        }
    }

    public function test_admin_portal_uses_the_same_not_completed_filter(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $activeOrder = $this->order('KKK-ADMIN-ACTIVE', 'PRINTING', 'Admin Active Customer');
        $completedOrder = $this->order('KKK-ADMIN-DONE', 'COMPLETED', 'Admin Completed Customer');

        $this->actingAs($admin, 'admin')
            ->get(route('admin.orders.index', [
                'status' => Order::STATUS_FILTER_NOT_COMPLETED,
            ]))
            ->assertOk()
            ->assertSee($activeOrder->order_id)
            ->assertDontSee($completedOrder->order_id);
    }

    public function test_staff_order_links_preserve_production_queue_filters(): void
    {
        $productionStaff = User::factory()->create([
            'role' => User::ROLE_PRODUCTION,
            'is_active' => true,
        ]);
        $order = $this->order('KKK-QUEUE-RETURN', 'PRINTING', 'Production Queue Customer');
        $order->update(['printing_assigned_user_id' => $productionStaff->id]);
        $returnQuery = [
            'workstream' => 'printing',
            'search' => $order->order_id,
            'status' => 'PRINTING',
        ];
        $orderDetailUrl = route('staff.orders.show', array_merge(['orderId' => $order->order_id], $returnQuery));
        $ordersUrl = route('staff.orders.index', $returnQuery);

        $this->actingAs($productionStaff, 'staff')
            ->get($ordersUrl)
            ->assertSee('href="'.e($orderDetailUrl).'"', false);

        $this->get($orderDetailUrl)
            ->assertSee('href="'.e($ordersUrl).'"', false);
    }

    public function test_staff_order_opened_from_all_orders_returns_to_all_orders(): void
    {
        $productionStaff = User::factory()->create([
            'role' => User::ROLE_PRODUCTION,
            'is_active' => true,
        ]);
        $order = $this->order('KKK-ALL-ORDERS-RETURN', 'PRINTING', 'All Orders Customer');
        $order->update(['printing_assigned_user_id' => $productionStaff->id]);
        $orderDetailUrl = route('staff.orders.show', $order->order_id);
        $ordersUrl = route('staff.orders.index');

        $this->actingAs($productionStaff, 'staff')
            ->get($ordersUrl)
            ->assertSee('href="'.e($orderDetailUrl).'"', false);

        $this->get($orderDetailUrl)
            ->assertSee('href="'.e($ordersUrl).'"', false);
    }

    public function test_incomplete_customer_drafts_are_available_to_admin_and_operation_management(): void
    {
        $manager = User::factory()->create([
            'role' => User::ROLE_OM,
            'is_active' => true,
        ]);
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $draft = $this->order('KKK-DRAFT-HIDDEN', 'DETAILS_INCOMPLETE', 'Draft Customer');
        $confirmed = $this->order('KKK-CONFIRMED-VISIBLE', 'DETAILS_CONFIRMED', 'Confirmed Customer');

        $this->actingAs($manager, 'staff')
            ->get(route('staff.orders.index'))
            ->assertOk()
            ->assertSee($confirmed->order_id)
            ->assertSee($draft->order_id)
            ->assertSee('Delete order');

        $this->actingAs($manager, 'staff')
            ->get(route('staff.orders.show', $draft->order_id))
            ->assertOk()
            ->assertSee('Delete order');

        $this->actingAs($admin, 'admin')
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee($confirmed->order_id)
            ->assertSee($draft->order_id)
            ->assertSee('Delete order');
    }

    public function test_admin_packing_queue_only_lists_orders_with_active_packing_work(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $activeOrder = $this->order('KKK-PACKING-ACTIVE', 'PACKING', 'Active Packing Customer');
        $packedOrder = $this->order('KKK-PACKING-DONE', 'PACKED', 'Packed Customer');

        PackingJob::query()->create([
            'order_id' => $activeOrder->id,
            'status' => 'READY_FOR_PACKING',
        ]);
        PackingJob::query()->create([
            'order_id' => $packedOrder->id,
            'status' => 'PACKED',
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.orders.index', ['workstream' => 'packing']))
            ->assertOk()
            ->assertSee('Packing Queue')
            ->assertSee($activeOrder->order_id)
            ->assertDontSee($packedOrder->order_id);
    }

    public function test_admin_fulfilment_queue_only_lists_orders_with_active_fulfilment_work(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $activeOrder = $this->order('KKK-FULFIL-ACTIVE', 'PACKED', 'Active Fulfilment Customer');
        $collectedOrder = $this->order('KKK-FULFIL-DONE', 'PACKED', 'Collected Customer');

        $this->fulfilmentJob($activeOrder, 'READY');
        $this->fulfilmentJob($collectedOrder, 'COLLECTED');

        $this->actingAs($admin, 'admin')
            ->get(route('admin.orders.index', ['workstream' => 'fulfilment']))
            ->assertOk()
            ->assertSee('Order Fulfilment')
            ->assertSee($activeOrder->order_id)
            ->assertDontSee($collectedOrder->order_id);
    }

    public function test_operations_can_filter_fulfilment_by_shipping_and_completed_orders(): void
    {
        $manager = User::factory()->create(['role' => User::ROLE_OM, 'is_active' => true]);
        $shipping = $this->order('KKK-FULFIL-SHIP', 'PACKED', 'Shipping Customer');
        $pickup = $this->order('KKK-FULFIL-PICKUP', 'READY_FOR_PICKUP', 'Pickup Customer');
        $completed = $this->order('KKK-FULFIL-COMPLETE', 'COMPLETED', 'Completed Customer');
        $other = $this->order('KKK-OTHER-COMPLETE', 'COMPLETED', 'Other Customer');
        $this->fulfilmentJob($shipping, 'READY', 'COURIER');
        $this->fulfilmentJob($pickup, 'READY');
        $this->fulfilmentJob($completed, 'COLLECTED');

        $this->actingAs($manager, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'fulfilment', 'status' => 'READY_TO_SHIP']))
            ->assertOk()->assertSee('value="READY_TO_SHIP" selected', false)->assertSee('Ready to Ship')
            ->assertSee('Order Complete')->assertSee($shipping->order_id)->assertDontSee($pickup->order_id)
            ->assertDontSee('value="DESIGN_APPROVED"', false)
            ->assertDontSee('value="PRINTED"', false)
            ->assertDontSee('value="DESIGN_IN_PROGRESS"', false)
            ->assertDontSee('value="READY_FOR_DESIGN"', false)
            ->assertDontSee('value="READY_FOR_PRINT"', false);

        $this->get(route('staff.orders.index', ['workstream' => 'fulfilment', 'status' => 'COMPLETED']))
            ->assertOk()->assertSee('value="COMPLETED" selected', false)
            ->assertSee($completed->order_id)->assertDontSee($shipping->order_id)->assertDontSee($other->order_id);
    }

    private function order(string $orderId, string $status, string $customerName): Order
    {
        return Order::query()->create([
            'order_id' => $orderId,
            'package_count' => 1,
            'customer_name' => $customerName,
            'status' => $status,
        ]);
    }

    private function fulfilmentJob(Order $order, string $status, string $method = 'PICKUP'): FulfilmentJob
    {
        $fulfilment = OrderFulfilment::query()->create([
            'order_id' => $order->id,
            'method' => $method,
        ]);
        $packingJob = PackingJob::query()->create([
            'order_id' => $order->id,
            'status' => 'PACKED',
        ]);

        return FulfilmentJob::query()->create([
            'order_id' => $order->id,
            'order_fulfilment_id' => $fulfilment->id,
            'packing_job_id' => $packingJob->id,
            'method' => $method,
            'status' => $status,
        ]);
    }
}
