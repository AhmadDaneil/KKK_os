<?php

namespace Tests\Feature\Staff;

use App\Models\DesignerName;
use App\Models\Order;
use App\Models\User;
use App\Services\Design\ApproveArtworkService;
use App\Services\Design\AssignDesignJobService;
use App\Services\Design\CreateArtworkVersionService;
use App\Services\Design\InitializeDesignJobsForOrderService;
use App\Services\Design\MarkDesignReadyService;
use App\Services\Design\StartDesignJobService;
use App\Services\Fulfilment\InitializeFulfilmentJobForOrderService;
use App\Services\Merge\GenerateMergeJobsForOrderService;
use App\Services\Orders\ConfirmOrderDetailsService;
use App\Services\Orders\CreateOrderService;
use App\Services\Orders\SaveOrderDraftService;
use App\Services\Packing\AssignPackingJobService;
use App\Services\Packing\InitializePackingJobForOrderService;
use App\Services\Payments\CreateBalancePaymentService;
use App\Services\Payments\HandlePaymentCallbackService;
use App\Services\Photoshop\LaunchPhotoshopService;
use App\Services\Printing\AssignPrintJobService;
use App\Services\Printing\InitializePrintJobsForOrderService;
use App\Services\Printing\MarkPrintJobPrintedService;
use App\Services\Printing\StartPrintingService;
use App\Services\Printing\SyncOrderPrintStatusService;
use Database\Seeders\KkkPackagePriceCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class StaffOrderVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_designer_and_production_see_full_payment_status_without_payment_controls(): void
    {
        $order = $this->confirmedOrder();
        $snapshot = $order->pricingSnapshot()->create([
            'currency' => 'MYR', 'subtotal' => '100.00', 'postage_amount' => '0.00',
            'discount_amount' => '0.00', 'total_amount' => '100.00',
            'booking_amount' => '50.00', 'paid_amount' => '100.00',
            'outstanding_amount' => '0.00', 'calculation_snapshot' => [],
        ]);

        foreach ([User::ROLE_DESIGNER, User::ROLE_PRODUCTION] as $role) {
            $staff = $this->staff($role);
            $order->update(['booking_payment_status' => 'PAID']);
            $snapshot->update(['outstanding_amount' => '0.00']);
            $this->actingAs($staff)->get(route('staff.orders.show', $order->order_id))
                ->assertOk()->assertSee('Full payment status')->assertSee('Fully paid')
                ->assertDontSee('Manual Payment Approval');

            $snapshot->update(['outstanding_amount' => '25.00']);
            $this->get(route('staff.orders.show', $order->order_id))
                ->assertOk()->assertSee('Payment outstanding');
            auth()->guard('staff')->logout();
        }
    }

    public function test_order_details_show_priority_processing_for_admin_and_staff_only_when_added(): void
    {
        $order = $this->confirmedOrder();
        $item = $order->items()->create([
            'item_type' => 'ADDON', 'item_code' => 'PRIORITY_PROCESSING_LELAKI',
            'description' => 'Priority processing', 'quantity' => 1, 'unit_price' => '80.00', 'line_total' => '80.00',
        ]);
        foreach ([User::ROLE_ADMIN, User::ROLE_CUSTOMER_SERVICE] as $role) {
            $user = User::factory()->create(['role' => $role, 'is_active' => true]);
            $guard = $role === User::ROLE_ADMIN ? 'admin' : 'staff';
            $route = $role === User::ROLE_ADMIN ? 'admin.orders.show' : 'staff.orders.show';
            $this->actingAs($user, $guard)->get(route($route, $order->order_id))
                ->assertOk()->assertSee('Priority processing');
            auth()->guard($guard)->logout();
        }
        $item->delete();
        $user = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $this->actingAs($user, 'admin')->get(route('admin.orders.show', $order->order_id))
            ->assertOk()->assertDontSee('Priority processing');
    }

    public function test_designer_can_view_payment_details_and_paid_billplz_receipt(): void
    {
        $order = $this->confirmedOrder();
        $order->payments()->create([
            'payment_type' => 'BOOKING_DEPOSIT', 'provider' => 'BILLPLZ', 'provider_reference' => 'DesignerBill123',
            'amount' => '50.00', 'currency' => 'MYR', 'status' => 'PAID', 'paid_at' => '2026-12-29 12:12:00',
            'metadata' => ['billplz' => ['checkout_url' => 'https://www.billplz.com/bills/DesignerBill123']],
        ]);
        $staff = $this->staff(User::ROLE_DESIGNER);
        $this->actingAs($staff)->get(route('staff.orders.show', $order->order_id))
            ->assertOk()->assertSee('Full payment status')->assertSee('BOOKING_DEPOSIT')
            ->assertSee('MYR 50.00')->assertSee('BILLPLZ')->assertSee('2026-12-29 20:12')
            ->assertSee('https://www.billplz.com/bills/DesignerBill123')->assertSee('View Billplz E-Receipt')
            ->assertDontSee('Manual Payment Approval');
    }

    public function test_admin_and_customer_service_see_billplz_receipts_for_paid_bills(): void
    {
        config()->set('services.billplz.base_url', 'https://www.billplz.com/api');
        $order = Order::query()->create([
            'order_id' => 'KKK-BILL-RECEIPT',
            'package_count' => 1,
            'customer_name' => 'Receipt Customer',
            'status' => 'DETAILS_INCOMPLETE',
        ]);

        foreach ([
            ['BILLPLZ', 'PAID', 'PaidBill123', null],
            ['BILLPLZ', 'PAID', 'Sandbox123', 'https://www.billplz-sandbox.com/bills/Sandbox123?auto_submit=true'],
            ['BILLPLZ', 'PENDING', 'Pending123', null],
            ['MANUAL_QR', 'PAID', 'Manual123', null],
            ['BILLPLZ', 'PAID', 'Invalid123', 'https://example.com/bills/Invalid123'],
        ] as [$provider, $status, $reference, $checkoutUrl]) {
            $order->payments()->create([
                'payment_type' => 'BALANCE',
                'provider' => $provider,
                'provider_reference' => $reference,
                'amount' => '50.00',
                'currency' => 'MYR',
                'status' => $status,
                'metadata' => $checkoutUrl ? ['billplz' => ['checkout_url' => $checkoutUrl]] : null,
            ]);
        }

        foreach ([User::ROLE_ADMIN, User::ROLE_CUSTOMER_SERVICE] as $role) {
            $user = User::factory()->create(['role' => $role, 'is_active' => true]);
            $guard = $role === User::ROLE_ADMIN ? 'admin' : 'staff';
            $route = $role === User::ROLE_ADMIN ? 'admin.orders.show' : 'staff.orders.show';
            $this->actingAs($user, $guard)->get(route($route, $order->order_id))
                ->assertOk()
                ->assertSee('https://www.billplz.com/bills/PaidBill123')
                ->assertSee('https://www.billplz-sandbox.com/bills/Sandbox123')
                ->assertDontSee('/bills/Pending123')
                ->assertDontSee('/bills/Manual123')
                ->assertDontSee('/bills/Invalid123');
            auth()->guard($guard)->logout();
        }

        $staff = User::factory()->create(['role' => User::ROLE_OM, 'is_active' => true]);
        $this->actingAs($staff, 'staff')->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertDontSee('View Billplz E-Receipt');
    }

    public function test_order_details_show_the_selected_package_for_staff_and_admin(): void
    {
        $order = Order::query()->create(['order_id' => 'KKK-PACKAGE-NAME', 'package_count' => 1, 'package_type' => 'PUTERI_MANIS', 'customer_name' => 'Package Customer', 'status' => 'DETAILS_INCOMPLETE']);
        foreach ([User::ROLE_OM, User::ROLE_CUSTOMER_SERVICE, User::ROLE_ADMIN] as $role) {
            $user = User::factory()->create(['role' => $role, 'is_active' => true]);
            $guard = $role === User::ROLE_ADMIN ? 'admin' : 'staff';
            $route = $role === User::ROLE_ADMIN ? 'admin.orders.show' : 'staff.orders.show';
            $this->actingAs($user, $guard)->get(route($route, $order->order_id))->assertOk()
                ->assertSee('Package · Puteri Manis')->assertSee('No package side has been selected yet.');
            $order->update(['package_type' => 'JELATA']);
            $this->get(route($route, $order->order_id))->assertOk()->assertSee('Package · Jelata');
            $order->update(['package_type' => 'PUTERI_MANIS']);
            auth()->guard($guard)->logout();
        }
    }

    public function test_admin_can_see_all_orders(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);

        $first = $this->confirmedOrder(
            1,
            'LELAKI',
            'Admin Visible One'
        );

        $second = $this->confirmedOrder(
            1,
            'PEREMPUAN',
            'Admin Visible Two'
        );

        $response = $this
            ->actingAs($admin, 'staff')
            ->get(route('staff.orders.index'));

        $response->assertOk();

        $response->assertSee($first->order_id);
        $response->assertSee($second->order_id);
    }

    public function test_admin_operation_management_and_customer_service_can_see_orders_with_incomplete_details(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);
        $operationManagement = $this->staff(User::ROLE_OM);
        $customerService = $this->staff(User::ROLE_CUSTOMER_SERVICE);
        $draft = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_name' => 'Needs Reminder',
            'customer_phone' => '0123456789',
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee($draft->order_id)
            ->assertSee('Delete order');

        $this->actingAs($operationManagement)
            ->get(route('staff.orders.index'))
            ->assertOk()
            ->assertSee($draft->order_id)
            ->assertSee('Delete order');

        $this->actingAs($customerService)
            ->get(route('staff.orders.index'))
            ->assertOk()
            ->assertSee($draft->order_id)
            ->assertSee('Details incomplete');
    }

    public function test_operation_management_can_see_all_orders(): void
    {
        $operationManagement = $this->staff(User::ROLE_OM);

        $first = $this->confirmedOrder(
            1,
            'LELAKI',
            'OM Visible One'
        );

        $second = $this->confirmedOrder(
            1,
            'PEREMPUAN',
            'OM Visible Two'
        );

        $response = $this
            ->actingAs($operationManagement)
            ->get(route('staff.orders.index'));

        $response->assertOk();
        $response->assertSee($first->order_id);
        $response->assertSee($second->order_id);
    }

    public function test_admin_can_search_orders_by_customer(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);
        $matching = $this->confirmedOrder(1, 'LELAKI', 'Nur Aisyah Searchable');
        $other = $this->confirmedOrder(1, 'PEREMPUAN', 'Customer Lain');

        $this->actingAs($admin, 'staff')
            ->get(route('staff.orders.index', ['search' => 'Nur Aisyah']))
            ->assertOk()
            ->assertSee($matching->order_id)
            ->assertDontSee($other->order_id);
    }

    public function test_admin_can_search_an_order_id_without_hyphens(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);
        $matching = $this->confirmedOrder(1, 'LELAKI', 'Order ID Without Hyphens');
        $other = $this->confirmedOrder(1, 'PEREMPUAN', 'Order ID Not Matching');
        $search = str_replace('-', '', $matching->order_id);

        $this->actingAs($admin, 'staff')
            ->get(route('staff.orders.index', ['search' => $search]))
            ->assertSee($matching->order_id)
            ->assertDontSee($other->order_id);
    }

    public function test_designer_attention_opens_ready_to_design_with_relevant_statuses(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $ready = $this->confirmedOrder(1, 'LELAKI', 'Ready Design Customer');
        $progress = $this->confirmedOrder(1, 'LELAKI', 'Progress Design Customer');
        $this->initializeDesignJobs($ready);
        $this->initializeDesignJobs($progress)->firstOrFail()->update(['status' => 'DESIGN_IN_PROGRESS']);

        $this->actingAs($designer, 'staff')->get(route('staff.dashboard'))
            ->assertOk()->assertSee(route('staff.orders.index', ['workstream' => 'design', 'status' => 'READY_FOR_DESIGN']));
        $this->get(route('staff.orders.index', ['workstream' => 'design', 'status' => 'READY_FOR_DESIGN']))
            ->assertOk()->assertSee($ready->order_id)->assertDontSee($progress->order_id)
            ->assertSee('value="READY_FOR_DESIGN" selected', false)
            ->assertDontSee('value="DETAILS_INCOMPLETE"', false)
            ->assertDontSee('value="NOT_COMPLETED"', false)
            ->assertDontSee('value="PACKED"', false)
            ->assertDontSee('value="PRINTED"', false)
            ->assertDontSee('value="READY_FOR_PICKUP"', false);
        $this->get(route('staff.orders.index', ['workstream' => 'design', 'status' => 'DESIGN_IN_PROGRESS']))
            ->assertOk()->assertSee($progress->order_id)->assertDontSee($ready->order_id);
    }

    public function test_designer_queue_removes_the_correction_required_filter(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);

        $this->actingAs($designer, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'design']))
            ->assertOk()
            ->assertSee('value="READY_FOR_DESIGN"', false)
            ->assertSee('value="DESIGN_IN_PROGRESS"', false)
            ->assertDontSee('value="CORRECTION_REQUESTED"', false);

        $this->get(route('staff.orders.index', [
            'workstream' => 'design',
            'status' => 'CORRECTION_REQUESTED',
            'search' => 'customer',
        ]))->assertRedirect(route('staff.orders.index', ['workstream' => 'design', 'search' => 'customer']));
    }

    public function test_designer_can_filter_completed_design_orders(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $completed = $this->confirmedOrder(1, 'LELAKI', 'Completed Design Customer');
        $active = $this->confirmedOrder(1, 'LELAKI', 'Active Design Customer');
        $this->initializeDesignJobs($completed)->firstOrFail()->update(['status' => 'DESIGN_APPROVED']);
        $completed->update(['status' => 'DESIGN_APPROVED']);
        $this->initializeDesignJobs($active);

        $this->actingAs($designer, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'design', 'status' => 'DESIGN_APPROVED']))
            ->assertOk()
            ->assertSee('Design Complete')
            ->assertSee($completed->order_id)
            ->assertDontSee($active->order_id);
    }

    public function test_designer_queue_shows_active_work_across_the_department(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $otherDesigner = $this->staff(User::ROLE_DESIGNER);
        $admin = $this->staff(User::ROLE_ADMIN);

        $mine = $this->confirmedOrder(
            1,
            'LELAKI',
            'Designer Mine'
        );

        $other = $this->confirmedOrder(
            1,
            'PEREMPUAN',
            'Designer Other'
        );

        $mineJob = $this->initializeDesignJobs($mine)->first();
        $otherJob = $this->initializeDesignJobs($other)->first();

        app(AssignDesignJobService::class)
            ->assign($mineJob, $designer, $admin);

        app(AssignDesignJobService::class)
            ->assign($otherJob, $otherDesigner, $admin);

        $response = $this
            ->actingAs($designer)
            ->get(route('staff.orders.index', ['workstream' => 'design']));

        $response->assertOk();
        $response->assertSee($mine->order_id);
        $response->assertSee($other->order_id);
    }

    public function test_operations_dashboard_pulses_for_active_production_packing_and_fulfilment(): void
    {
        $operations = $this->staff(User::ROLE_OM);
        $links = [
            route('staff.orders.index', ['workstream' => 'printing']),
            route('staff.orders.index', ['workstream' => 'packing', 'attention' => 'unassigned_packing']),
            route('staff.orders.index', ['attention' => 'packing_fulfilment']),
        ];
        $patternFor = fn (string $url): string => '/<a href="'.preg_quote(e($url), '/').'" class="staff-attention-card has-alert is-pulsing">/';

        $empty = $this->actingAs($operations, 'staff')->get(route('staff.dashboard'))->assertOk();
        foreach ($links as $link) {
            $this->assertDoesNotMatchRegularExpression($patternFor($link), $empty->getContent());
        }

        $production = $this->paidOrder('Production Attention');
        app(InitializePrintJobsForOrderService::class)->initialize($production);
        $packing = $this->printedOrder('Packing Attention');
        $packingJob = app(InitializePackingJobForOrderService::class)->initialize($packing);

        $active = $this->get(route('staff.dashboard'))->assertOk();
        foreach ($links as $link) {
            $this->assertMatchesRegularExpression($patternFor($link), $active->getContent());
        }

        $packingJob->update(['status' => 'PACKED']);
        $packing->update(['status' => 'PACKED']);
        $packing->fulfilment()->updateOrCreate([], ['method' => 'PICKUP']);
        app(InitializeFulfilmentJobForOrderService::class)->initialize($packing);

        $handover = $this->get(route('staff.dashboard'))->assertOk();
        $this->assertDoesNotMatchRegularExpression($patternFor($links[1]), $handover->getContent());
        $this->assertMatchesRegularExpression($patternFor($links[2]), $handover->getContent());
    }

    public function test_operations_dashboard_hides_design_queue_navigation(): void
    {
        $operations = $this->staff(User::ROLE_OM);
        $designer = $this->staff(User::ROLE_DESIGNER);
        $designQueue = route('staff.orders.index', ['workstream' => 'design']);

        $this->actingAs($operations, 'staff')->get(route('staff.dashboard'))
            ->assertOk()->assertDontSee('Design Tasks')->assertDontSee($designQueue)
            ->assertSee(route('staff.orders.index', ['workstream' => 'printing']));

        $this->actingAs($designer, 'staff')->get(route('staff.dashboard'))
            ->assertOk()->assertSee($designQueue);
    }

    public function test_operations_can_filter_completed_production_in_the_production_queue(): void
    {
        $operations = $this->staff(User::ROLE_OM);
        $completed = $this->paidOrder('Completed Production');
        $active = $this->paidOrder('Active Production');
        app(InitializePrintJobsForOrderService::class)->initialize($completed)->each->update(['status' => 'PRINTED']);
        app(InitializePrintJobsForOrderService::class)->initialize($active);
        $completed->update(['status' => 'READY_FOR_PACKING']);

        $this->actingAs($operations, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'printing', 'status' => 'PRINTED']))
            ->assertOk()->assertSee('value="PRINTED" selected', false)
            ->assertSee('Production Complete')->assertSee($completed->order_id)->assertDontSee($active->order_id)
            ->assertDontSee('value="READY_FOR_PICKUP"', false);

        $this->get(route('staff.orders.index', ['workstream' => 'packing']))
            ->assertOk()
            ->assertDontSee('value="DESIGN_APPROVED"', false)
            ->assertDontSee('value="DESIGN_IN_PROGRESS"', false)
            ->assertDontSee('value="READY_FOR_DESIGN"', false);
    }

    public function test_production_attention_and_filters_show_relevant_orders(): void
    {
        $production = $this->staff(User::ROLE_PRODUCTION);
        $ready = $this->paidOrder('Ready Production');
        $printing = $this->paidOrder('Printing Progress');
        app(InitializePrintJobsForOrderService::class)->initialize($ready);
        app(InitializePrintJobsForOrderService::class)->initialize($printing)->each->update(['status' => 'PRINTING']);

        $this->actingAs($production, 'staff')->get(route('staff.dashboard'))
            ->assertOk()->assertSee(route('staff.orders.index', ['workstream' => 'printing', 'status' => 'READY_FOR_PRINT']));

        $this->get(route('staff.orders.index', ['workstream' => 'printing', 'status' => 'READY_FOR_PRINT']))
            ->assertOk()
            ->assertSee('value="READY_FOR_PRINT" selected', false)
            ->assertSee($ready->order_id)
            ->assertDontSee($printing->order_id)
            ->assertSee('value="PRINTED"', false)
            ->assertDontSee('value="READY_FOR_PACKING"', false)
            ->assertDontSee('value="READY_FOR_PICKUP"', false)
            ->assertDontSee('value="DETAILS_INCOMPLETE"', false)
            ->assertDontSee('value="NOT_COMPLETED"', false);

        $ready->update(['status' => 'PRINTED']);
        $ready->printJobs()->update(['status' => 'PRINTED']);
        $printing->update(['status' => 'READY_FOR_PACKING']);
        $this->get(route('staff.orders.index', ['workstream' => 'printing', 'status' => 'PRINTED']))
            ->assertOk()->assertSee('value="PRINTED" selected', false)
            ->assertSee($ready->order_id)->assertDontSee($printing->order_id);
        $this->get(route('staff.orders.index', ['status' => 'PRINTED']))
            ->assertOk()->assertSee('Production Complete')->assertSee($ready->order_id)->assertDontSee($printing->order_id);
        $this->get(route('staff.orders.index', ['status' => 'READY_FOR_PACKING']))
            ->assertOk()->assertSee('Ready for Packing')->assertSee($printing->order_id)->assertDontSee($ready->order_id);
    }

    public function test_production_queue_shows_active_work_across_the_department(): void
    {
        $production = $this->staff(User::ROLE_PRODUCTION);
        $otherProduction = $this->staff(User::ROLE_PRODUCTION);
        $admin = $this->staff(User::ROLE_ADMIN);

        $mine = $this->paidOrder('Printing Mine');
        $other = $this->paidOrder('Printing Other');

        $mineJob = app(InitializePrintJobsForOrderService::class)
            ->initialize($mine)
            ->first();

        $otherJob = app(InitializePrintJobsForOrderService::class)
            ->initialize($other)
            ->first();

        app(AssignPrintJobService::class)
            ->assign($mineJob, $production, $admin);

        app(AssignPrintJobService::class)
            ->assign($otherJob, $otherProduction, $admin);

        $response = $this
            ->actingAs($production)
            ->get(route('staff.orders.index', ['workstream' => 'printing']));

        $response->assertOk();
        $response->assertSee($mine->order_id);
        $response->assertSee($other->order_id);
    }

    public function test_operations_can_filter_packing_statuses(): void
    {
        $operations = $this->staff(User::ROLE_OM);
        $ready = $this->printedOrder('Ready to Pack');
        $packed = $this->printedOrder('Packing Complete');
        app(InitializePackingJobForOrderService::class)->initialize($ready);
        app(InitializePackingJobForOrderService::class)->initialize($packed)->update(['status' => 'PACKED']);
        $packed->update(['status' => 'PACKED']);

        $this->actingAs($operations, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'packing', 'status' => 'READY_FOR_PACKING']))
            ->assertOk()->assertSee('value="READY_FOR_PACKING" selected', false)
            ->assertSee('Ready to Pack')->assertSee('Packing Complete')
            ->assertDontSee('value="READY_FOR_PICKUP"', false)
            ->assertDontSee('value="PRINTED"', false)
            ->assertDontSee('value="READY_FOR_PRINT"', false)
            ->assertSee($ready->order_id)->assertDontSee($packed->order_id);

        $this->get(route('staff.orders.index', ['workstream' => 'packing', 'status' => 'PACKED']))
            ->assertOk()->assertSee('value="PACKED" selected', false)
            ->assertSee($packed->order_id)->assertDontSee($ready->order_id);
    }

    public function test_operations_can_filter_packing_queue_by_ready_fulfilment_method(): void
    {
        $operations = $this->staff(User::ROLE_OM);
        $pickup = $this->printedOrder('Ready to Pickup');
        $shipping = $this->printedOrder('Ready to Ship');

        foreach ([[$pickup, 'PICKUP'], [$shipping, 'COURIER']] as [$order, $method]) {
            $packingJob = app(InitializePackingJobForOrderService::class)->initialize($order);
            $packingJob->update(['status' => 'PACKED']);
            $order->update(['status' => 'PACKED']);
            $fulfilment = $order->fulfilment()->updateOrCreate([], ['method' => $method]);
            $order->fulfilmentJob()->create([
                'order_fulfilment_id' => $fulfilment->id,
                'packing_job_id' => $packingJob->id,
                'method' => $method,
                'status' => 'READY',
            ]);
        }

        $this->actingAs($operations, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'packing', 'status' => 'READY_TO_PICKUP']))
            ->assertOk()->assertSee('value="READY_TO_PICKUP" selected', false)
            ->assertSee('Ready to Ship')->assertSee($pickup->order_id)->assertDontSee($shipping->order_id);

        $this->get(route('staff.orders.index', ['workstream' => 'packing', 'status' => 'READY_TO_SHIP']))
            ->assertOk()->assertSee('value="READY_TO_SHIP" selected', false)
            ->assertSee($shipping->order_id)->assertDontSee($pickup->order_id);

        $shipping->fulfilmentJob()->update(['status' => 'SHIPPED']);
        $this->get(route('staff.orders.index', ['workstream' => 'packing', 'status' => 'READY_TO_SHIP']))
            ->assertOk()->assertDontSee($shipping->order_id);
    }

    public function test_operation_management_sees_all_packing_orders(): void
    {
        $operationManagement = $this->staff(User::ROLE_OM);
        $otherOperationManagement = $this->staff(User::ROLE_OM);
        $admin = $this->staff(User::ROLE_ADMIN);

        $mine = $this->printedOrder('Packing Mine');
        $other = $this->printedOrder('Packing Other');

        $mineJob = app(InitializePackingJobForOrderService::class)
            ->initialize($mine);

        $otherJob = app(InitializePackingJobForOrderService::class)
            ->initialize($other);

        app(AssignPackingJobService::class)
            ->assign($mineJob, $operationManagement, $admin);

        app(AssignPackingJobService::class)
            ->assign($otherJob, $otherOperationManagement, $admin);

        $response = $this
            ->actingAs($operationManagement)
            ->get(route('staff.orders.index', ['workstream' => 'packing']));

        $response->assertOk();
        $response->assertSee($mine->order_id);
        $response->assertSee($other->order_id);
    }

    public function test_unassigned_design_work_is_visible_and_can_be_claimed(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);

        $order = $this->confirmedOrder(
            1,
            'LELAKI',
            'Unassigned Design'
        );

        $this->initializeDesignJobs($order);

        $response = $this
            ->actingAs($designer)
            ->get(route('staff.orders.index', ['workstream' => 'design']));

        $response->assertOk();
        $response->assertSee($order->order_id);
        $this->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee('Claim Design Task');
    }

    public function test_all_orders_shows_every_stage_while_department_queues_only_show_their_stage(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $production = $this->staff(User::ROLE_PRODUCTION);
        $operationManagement = $this->staff(User::ROLE_OM);

        $designOrder = $this->confirmedOrder(1, 'LELAKI', 'All Orders Design Stage');
        $this->initializeDesignJobs($designOrder);

        $productionOrder = $this->paidOrder('All Orders Production Stage');
        $packingOrder = $this->printedOrder('All Orders Packing Stage');
        app(InitializePackingJobForOrderService::class)->initialize($packingOrder);

        foreach ([$designer, $production, $operationManagement] as $staffMember) {
            $response = $this->actingAs($staffMember, 'staff')
                ->get(route('staff.orders.index'));

            $response->assertOk()
                ->assertSee($designOrder->order_id)
                ->assertSee($productionOrder->order_id)
                ->assertSee($packingOrder->order_id);
        }

        $this->actingAs($designer, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'design']))
            ->assertOk()
            ->assertSee($designOrder->order_id)
            ->assertDontSee($productionOrder->order_id)
            ->assertDontSee($packingOrder->order_id);

        $this->actingAs($production, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'printing']))
            ->assertOk()
            ->assertSee($productionOrder->order_id)
            ->assertDontSee($designOrder->order_id)
            ->assertDontSee($packingOrder->order_id);

        $this->actingAs($operationManagement, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'packing']))
            ->assertOk()
            ->assertSee($packingOrder->order_id)
            ->assertDontSee($designOrder->order_id)
            ->assertDontSee($productionOrder->order_id);
    }

    public function test_two_package_order_appears_only_once_for_assigned_designer(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $admin = $this->staff(User::ROLE_ADMIN);

        $order = $this->confirmedOrder(
            2,
            null,
            'Two Package Designer'
        );

        $jobs = $this->initializeDesignJobs($order);

        $this->assertCount(2, $jobs);

        foreach ($jobs as $job) {
            app(AssignDesignJobService::class)
                ->assign($job, $designer, $admin);
        }

        $response = $this
            ->actingAs($designer)
            ->get(route('staff.orders.index'));

        $response->assertOk();
        file_put_contents(
            storage_path('logs/staff-order-visibility-debug.html'),
            $response->getContent()
        );

        $response->assertSee($order->order_id);
        $response->assertSee(
            route('staff.orders.show', $order->order_id),
            false
        );

        $this->assertSame(
            1,
            substr_count(
                $response->getContent(),
                'class="staff-order-card"'
            )
        );
    }

    public function test_admin_can_open_any_order_detail(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);

        $order = $this->confirmedOrder(
            1,
            'LELAKI',
            'Admin Detail'
        );

        $this->actingAs($admin, 'staff')
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee($order->order_id);
    }

    public function test_operation_management_can_open_any_order_detail(): void
    {
        $operationManagement = $this->staff(User::ROLE_OM);

        $order = $this->confirmedOrder(
            1,
            'LELAKI',
            'OM Detail'
        );

        $this->actingAs($operationManagement)
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee($order->order_id);
    }

    public function test_designer_can_open_order_assigned_to_them(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $admin = $this->staff(User::ROLE_ADMIN);

        $order = $this->confirmedOrder(
            1,
            'LELAKI',
            'Designer Detail Mine'
        );

        $job = $this->initializeDesignJobs($order)->first();

        app(AssignDesignJobService::class)
            ->assign($job, $designer, $admin);

        $this->actingAs($designer)
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee($order->order_id);
    }

    public function test_digital_designer_can_open_order_assigned_to_them(): void
    {
        $designer = $this->staff(User::ROLE_DIGITAL_DESIGNER);
        $admin = $this->staff(User::ROLE_ADMIN);
        $order = $this->confirmedOrder(1, 'LELAKI', 'Digital Designer Detail Mine');
        $order->update([
            'customer_email' => 'digital-customer@example.com',
            'customer_phone' => '0123456789',
        ]);
        $job = $this->initializeDesignJobs($order)->first();

        app(AssignDesignJobService::class)->assign($job, $designer, $admin);

        $this->actingAs($designer)
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee($order->order_id)
            ->assertSee('Order Summary')
            ->assertSee('Total Cards')
            ->assertSee('Order Payment')
            ->assertSee('Customer Reference')
            ->assertSee('<h2>Customer</h2>', false)
            ->assertSee('Digital Designer Detail Mine')
            ->assertSee('digital-customer@example.com')
            ->assertSee('0123456789');
    }

    public function test_digital_designer_gets_404_for_order_assigned_to_another_designer(): void
    {
        $designer = $this->staff(User::ROLE_DIGITAL_DESIGNER);
        $otherDesigner = $this->staff(User::ROLE_DESIGNER);
        $admin = $this->staff(User::ROLE_ADMIN);
        $order = $this->confirmedOrder(1, 'LELAKI', 'Digital Designer Detail Other');
        $job = $this->initializeDesignJobs($order)->first();

        app(AssignDesignJobService::class)->assign($job, $otherDesigner, $admin);

        $this->actingAs($designer)
            ->get(route('staff.orders.show', $order->order_id))
            ->assertNotFound();
    }

    public function test_designer_can_monitor_an_order_claimed_by_another_designer(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $otherDesigner = $this->staff(User::ROLE_DESIGNER);
        $admin = $this->staff(User::ROLE_ADMIN);

        $order = $this->confirmedOrder(
            1,
            'LELAKI',
            'Designer Detail Other'
        );

        $job = $this->initializeDesignJobs($order)->first();

        app(AssignDesignJobService::class)
            ->assign($job, $otherDesigner, $admin);

        $this->actingAs($designer)
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee($otherDesigner->name)
            ->assertDontSee('Claim Design Task');
    }

    public function test_designer_can_open_two_package_order_when_only_one_side_is_assigned_to_them(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $otherDesigner = $this->staff(User::ROLE_DESIGNER);
        $admin = $this->staff(User::ROLE_ADMIN);

        $order = $this->confirmedOrder(
            2,
            null,
            'Two Package Detail'
        );

        $jobs = $this->initializeDesignJobs($order);

        $this->assertCount(2, $jobs);

        $lelakiJob = $jobs->firstWhere('side', 'LELAKI');
        $perempuanJob = $jobs->firstWhere('side', 'PEREMPUAN');

        $this->assertNotNull($lelakiJob);
        $this->assertNotNull($perempuanJob);

        app(AssignDesignJobService::class)
            ->assign($lelakiJob, $designer, $admin);

        app(AssignDesignJobService::class)
            ->assign($perempuanJob, $otherDesigner, $admin);

        $this->actingAs($designer)
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee($order->order_id);
    }

    public function test_production_can_open_order_assigned_to_them(): void
    {
        $production = $this->staff(User::ROLE_PRODUCTION);
        $admin = $this->staff(User::ROLE_ADMIN);

        $order = $this->paidOrder('Printing Detail Mine');

        $job = app(InitializePrintJobsForOrderService::class)
            ->initialize($order)
            ->first();

        app(AssignPrintJobService::class)
            ->assign($job, $production, $admin);

        $this->actingAs($production, 'staff')
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee($order->order_id);
    }

    public function test_production_can_monitor_an_order_claimed_by_another_production_staff(): void
    {
        $production = $this->staff(User::ROLE_PRODUCTION);
        $otherProduction = $this->staff(User::ROLE_PRODUCTION);
        $admin = $this->staff(User::ROLE_ADMIN);

        $order = $this->paidOrder('Printing Detail Other');

        $job = app(InitializePrintJobsForOrderService::class)
            ->initialize($order)
            ->first();

        app(AssignPrintJobService::class)
            ->assign($job, $otherProduction, $admin);

        $this->actingAs($production)
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee($otherProduction->name)
            ->assertDontSee('Claim Production Task');
    }

    public function test_operation_management_can_open_order_with_packing_assignment(): void
    {
        $operationManagement = $this->staff(User::ROLE_OM);
        $admin = $this->staff(User::ROLE_ADMIN);

        $order = $this->printedOrder('Packing Detail Mine');

        $job = app(InitializePackingJobForOrderService::class)
            ->initialize($order);

        app(AssignPackingJobService::class)
            ->assign($job, $operationManagement, $admin);

        $this->actingAs($operationManagement)
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee($order->order_id);
    }

    public function test_operation_management_can_open_order_assigned_to_another_manager(): void
    {
        $operationManagement = $this->staff(User::ROLE_OM);
        $otherOperationManagement = $this->staff(User::ROLE_OM);
        $admin = $this->staff(User::ROLE_ADMIN);

        $order = $this->printedOrder('Packing Detail Other');

        $job = app(InitializePackingJobForOrderService::class)
            ->initialize($order);

        app(AssignPackingJobService::class)
            ->assign($job, $otherOperationManagement, $admin);

        $this->actingAs($operationManagement)
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk();
    }

    public function test_guest_is_redirected_before_opening_order_detail(): void
    {
        $this->staff(User::ROLE_ADMIN);

        $order = $this->confirmedOrder(
            1,
            'LELAKI',
            'Guest Detail Blocked'
        );

        $this->get(route('staff.orders.show', $order->order_id))
            ->assertRedirect(route('staff.login'));
    }

    public function test_designer_can_monitor_both_sides_on_two_package_order_detail(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $otherDesigner = $this->staff(User::ROLE_DESIGNER);
        $admin = $this->staff(User::ROLE_ADMIN);

        $order = $this->confirmedOrder(
            2,
            null,
            'Designer Side Isolation'
        );

        $jobs = $this->initializeDesignJobs($order)
            ->keyBy('side');

        $lelakiJob = $jobs->get('LELAKI');
        $perempuanJob = $jobs->get('PEREMPUAN');

        $this->assertNotNull($lelakiJob);
        $this->assertNotNull($perempuanJob);

        app(AssignDesignJobService::class)
            ->assign($lelakiJob, $designer, $admin);

        app(AssignDesignJobService::class)
            ->assign($perempuanJob, $otherDesigner, $admin);

        $this->actingAs($designer)
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertViewHas('order', function (Order $viewOrder) use ($designer, $otherDesigner): bool {
                return $viewOrder->designJobs->count() === 2
                    && $viewOrder->designJobs->firstWhere('side', 'LELAKI')->assigned_user_id === $designer->id
                    && $viewOrder->designJobs->firstWhere('side', 'PEREMPUAN')->assigned_user_id === $otherDesigner->id;
            });
    }

    public function test_admin_receives_both_sides_on_two_package_order_detail(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);
        $designerLelaki = $this->staff(User::ROLE_DESIGNER);
        $designerPerempuan = $this->staff(User::ROLE_DESIGNER);

        $order = $this->confirmedOrder(
            2,
            null,
            'Admin Both Sides'
        );

        $jobs = $this->initializeDesignJobs($order)
            ->keyBy('side');

        $lelakiJob = $jobs->get('LELAKI');
        $perempuanJob = $jobs->get('PEREMPUAN');

        $this->assertNotNull($lelakiJob);
        $this->assertNotNull($perempuanJob);

        app(AssignDesignJobService::class)
            ->assign($lelakiJob, $designerLelaki, $admin);

        app(AssignDesignJobService::class)
            ->assign($perempuanJob, $designerPerempuan, $admin);

        $this->actingAs($admin, 'staff')
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertViewHas('order', function (Order $viewOrder): bool {
                return $viewOrder->designJobs->count() === 2
                    && $viewOrder->designJobs
                        ->pluck('side')
                        ->sort()
                        ->values()
                        ->all() === ['LELAKI', 'PEREMPUAN'];
            });
    }

    public function test_designer_detail_renders_design_work_but_not_printing_or_packing_work(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $admin = $this->staff(User::ROLE_ADMIN);

        $order = $this->confirmedOrder(
            1,
            'LELAKI',
            'Designer Render Contract'
        );

        $job = $this->initializeDesignJobs($order)->first();

        app(AssignDesignJobService::class)
            ->assign($job, $designer, $admin);

        $this->actingAs($designer, 'staff')
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee('Package')
            ->assertSee('Kerja Design')
            ->assertDontSee('Order Summary')
            ->assertDontSee('<h2>Customer</h2>', false)
            ->assertDontSee('Order progress')
            ->assertDontSee('Pembayaran')
            ->assertDontSee('Order Fulfilment')
            ->assertDontSee('Production')
            ->assertDontSee('Packing');
    }

    public function test_production_detail_renders_printing_work_but_not_design_or_packing_work(): void
    {
        $production = $this->staff(User::ROLE_PRODUCTION);
        $admin = $this->staff(User::ROLE_ADMIN);

        $order = $this->paidOrder('Printing Render Contract');

        $job = app(InitializePrintJobsForOrderService::class)
            ->initialize($order)
            ->first();

        app(AssignPrintJobService::class)
            ->assign($job, $production, $admin);

        $this->actingAs($production)
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee('Package')
            ->assertSee('Printing')
            ->assertDontSee('Order Summary')
            ->assertDontSee('<h2>Customer</h2>', false)
            ->assertDontSee('Timeline Order')
            ->assertDontSee('Payment')
            ->assertDontSee('Order Fulfilment')
            ->assertDontSee('Kerja Design')
            ->assertDontSee('Packing');
    }

    public function test_operation_management_detail_renders_packing_and_design_work(): void
    {
        $operationManagement = $this->staff(User::ROLE_OM);
        $admin = $this->staff(User::ROLE_ADMIN);

        $order = $this->printedOrder('Packing Render Contract');

        $job = app(InitializePackingJobForOrderService::class)
            ->initialize($order);

        app(AssignPackingJobService::class)
            ->assign($job, $operationManagement, $admin);

        $this->actingAs($operationManagement, 'staff')
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee('Packing')
            ->assertSee('Kerja Design')
            ->assertDontSee('Printing');
    }

    public function test_customer_service_can_monitor_every_department_and_message_the_customer(): void
    {
        $customerService = $this->staff(User::ROLE_CUSTOMER_SERVICE);
        $order = $this->printedOrder('Customer Service Monitoring');

        app(InitializePackingJobForOrderService::class)->initialize($order);

        $order->update([
            'customer_phone' => '012-345 6789',
        ]);

        $this->actingAs($customerService, 'staff')
            ->get(route('staff.dashboard'))
            ->assertOk()
            ->assertSee('All Orders')
            ->assertSee('Senarai Design')
            ->assertSee('Production')
            ->assertSee('Packing')
            ->assertSee('Order Fulfilment');

        $this->actingAs($customerService)
            ->get(route('staff.orders.index'))
            ->assertOk()
            ->assertSee($order->order_id);

        $this->actingAs($customerService)
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee('Order Summary')
            ->assertSee('<h2>Customer</h2>', false)
            ->assertSee('Order progress')
            ->assertSee('Kerja Design')
            ->assertSee('Production')
            ->assertSee('Packing')
            ->assertSee('Order Fulfilment')
            ->assertSee('Mesej')
            ->assertSee('Payment Reminder')
            ->assertSee('https://wa.me/60123456789', false)
            ->assertDontSee('Assign Production Staff');
    }

    public function test_assigned_designer_sees_start_design_action_when_job_is_ready(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $admin = $this->staff(User::ROLE_ADMIN);

        $order = $this->confirmedOrder(
            1,
            'LELAKI',
            'Designer Start UI'
        );

        $job = $this->initializeDesignJobs($order)->first();

        app(AssignDesignJobService::class)
            ->assign($job, $designer, $admin);

        $this->actingAs($designer)
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee('Mulakan Design')
            ->assertSee(
                route('staff.design-jobs.start', $job),
                false
            )
            ->assertDontSee('Upload Design Version')
            ->assertDontSee('Resume Correction');
    }

    public function test_assigned_designer_sees_artwork_upload_form_when_design_is_in_progress(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $admin = $this->staff(User::ROLE_ADMIN);

        $order = $this->confirmedOrder(
            1,
            'LELAKI',
            'Designer Upload UI'
        );

        $job = $this->initializeDesignJobs($order)->first();

        app(AssignDesignJobService::class)
            ->assign($job, $designer, $admin);

        app(StartDesignJobService::class)
            ->start($job, $designer);

        $this->actingAs($designer)
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee('Upload Design Version')
            ->assertSee('Design Source Files')
            ->assertSee('preview pelanggan')
            ->assertSee('Nota Dalaman')
            ->assertSee(
                route('staff.design-jobs.artwork.store', $job),
                false
            )
            ->assertSee('name="source_artwork[]"', false)
            ->assertSee('accept=".psd,.pdf,image/vnd.adobe.photoshop,application/photoshop,application/x-photoshop,application/pdf"', false)
            ->assertSee('name="customer_preview[]"', false)
            ->assertSee('+ Tambah Fail')
            ->assertSee('staff-file-delete', false)
            ->assertDontSee('Mulakan Design')
            ->assertDontSee('Resume Correction');
    }

    public function test_admin_portal_shows_order_without_designer_workflow_controls(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);
        $designer = $this->staff(User::ROLE_DESIGNER);

        $order = $this->confirmedOrder(
            1,
            'LELAKI',
            'Admin Monitor Only UI'
        );

        $job = $this->initializeDesignJobs($order)->first();

        app(AssignDesignJobService::class)
            ->assign($job, $designer, $admin);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.orders.show', $order->order_id))
            ->assertOk()
            ->assertDontSee('Assign Designer')
            ->assertDontSee('Mulakan Design')
            ->assertDontSee(
                route('admin.design-jobs.start', $job),
                false
            )
            ->assertSee('Operasi Admin')
            ->assertSee('admin-operations-mode', false)
            ->assertDontSee('Upload Design Version')
            ->assertDontSee('Resume Correction');
    }

    public function test_two_package_designer_ui_only_contains_operational_controls_for_assigned_side(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $otherDesigner = $this->staff(User::ROLE_DESIGNER);
        $admin = $this->staff(User::ROLE_ADMIN);

        $order = $this->confirmedOrder(
            2,
            null,
            'Designer UI Side Isolation'
        );

        $jobs = $this->initializeDesignJobs($order)
            ->keyBy('side');

        $lelakiJob = $jobs->get('LELAKI');
        $perempuanJob = $jobs->get('PEREMPUAN');

        $this->assertNotNull($lelakiJob);
        $this->assertNotNull($perempuanJob);

        app(AssignDesignJobService::class)
            ->assign($lelakiJob, $designer, $admin);

        app(AssignDesignJobService::class)
            ->assign($perempuanJob, $otherDesigner, $admin);

        $response = $this
            ->actingAs($designer)
            ->get(route('staff.orders.show', $order->order_id));

        $response
            ->assertOk()
            ->assertSee('LELAKI')
            ->assertSee(
                route('staff.design-jobs.start', $lelakiJob),
                false
            )
            ->assertDontSee(
                route('staff.design-jobs.start', $perempuanJob),
                false
            );

        $this->assertSame(
            1,
            substr_count(
                $response->getContent(),
                'Mulakan Design'
            )
        );
    }

    public function test_admin_can_filter_orders_by_design_workstream(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);

        $designOrder = $this->confirmedOrder(
            1,
            'LELAKI',
            'Admin Design Filter'
        );

        $plainOrder = $this->confirmedOrder(
            1,
            'PEREMPUAN',
            'Admin No Design Filter'
        );

        $this->initializeDesignJobs($designOrder);

        $this->actingAs($admin, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'design']))
            ->assertOk()
            ->assertSee($designOrder->order_id)
            ->assertDontSee($plainOrder->order_id);
    }

    public function test_admin_can_filter_orders_by_printing_workstream(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);

        $printingOrder = $this->paidOrder('Admin Printing Filter');

        $plainOrder = $this->confirmedOrder(
            1,
            'LELAKI',
            'Admin No Printing Filter'
        );

        app(InitializePrintJobsForOrderService::class)
            ->initialize($printingOrder);

        $this->actingAs($admin, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'printing']))
            ->assertOk()
            ->assertSee($printingOrder->order_id)
            ->assertDontSee($plainOrder->order_id);
    }

    public function test_admin_can_filter_orders_by_packing_workstream(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);

        $packingOrder = $this->printedOrder('Admin Packing Filter');

        $plainOrder = $this->confirmedOrder(
            1,
            'LELAKI',
            'Admin No Packing Filter'
        );

        app(InitializePackingJobForOrderService::class)
            ->initialize($packingOrder);

        $this->actingAs($admin, 'staff')
            ->get(route('staff.orders.index', ['workstream' => 'packing']))
            ->assertOk()
            ->assertSee($packingOrder->order_id)
            ->assertDontSee($plainOrder->order_id);
    }

    public function test_assigned_designer_sees_photoshop_csv_tool_without_server_launcher(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $admin = $this->staff(User::ROLE_ADMIN);
        $order = $this->confirmedOrder(1, 'LELAKI', 'Photoshop Tools UI');
        $job = $this->initializeDesignJobs($order)->firstOrFail();

        app(AssignDesignJobService::class)->assign($job, $designer, $admin);

        $this->actingAs($designer, 'staff')
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee('Photoshop Auto Merge V35')
            ->assertSee('Download Customer CSV')
            ->assertSee(route('staff.orders.photoshop.csv', $order), false)
            ->assertDontSee(route('staff.orders.photoshop.launch', $order), false);
    }

    #[TestWith([null, null])]
    #[TestWith(['RYL261130-001', 'RYL261130-001'])]
    #[TestWith(['RYC261130-001', 'RYL261130-001'])]
    #[TestWith(['DRS261130-001', 'DRS261130-001'])]
    #[TestWith(['CK261130-001', 'CK261130-001'])]
    public function test_assigned_designer_can_download_photoshop_ready_csv(?string $reference, ?string $expectedReference): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $admin = $this->staff(User::ROLE_ADMIN);
        $order = $this->confirmedOrder(1, 'LELAKI', 'Photoshop CSV Download');
        $order->update(['customer_reference' => $reference]);
        $job = $this->initializeDesignJobs($order)->firstOrFail();

        app(AssignDesignJobService::class)->assign($job, $designer, $admin);

        $this->actingAs($designer, 'staff')
            ->get(route('staff.orders.show', ['orderId' => $order->order_id]))
            ->assertOk()
            ->assertSee('data-save-filename="'.($expectedReference ?? $order->order_id).'_READY_TO_MERGE.csv"', false);

        $response = $this->actingAs($designer, 'staff')
            ->get(route('staff.orders.photoshop.csv', $order));

        $response
            ->assertOk()
            ->assertDownload(($expectedReference ?? $order->order_id).'_READY_TO_MERGE.csv');

        $contents = file_get_contents($response->baseResponse->getFile()->getPathname());

        $this->assertIsString($contents);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $contents);
        $this->assertStringContainsString('noinvoice,qtykad,tema,designcode', $contents);
        $this->assertStringContainsString($expectedReference ?? $order->order_id, $contents);
    }

    public function test_assigned_designer_can_launch_photoshop_but_other_designer_cannot(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $otherDesigner = $this->staff(User::ROLE_DESIGNER);
        $admin = $this->staff(User::ROLE_ADMIN);
        $order = $this->confirmedOrder(1, 'LELAKI', 'Photoshop Launch');
        $job = $this->initializeDesignJobs($order)->firstOrFail();

        app(AssignDesignJobService::class)->assign($job, $designer, $admin);

        $launcher = $this->mock(LaunchPhotoshopService::class);
        $launcher->shouldReceive('launch')->once();

        $this->actingAs($designer, 'staff')
            ->post(route('staff.orders.photoshop.launch', $order))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->actingAs($otherDesigner, 'staff')
            ->post(route('staff.orders.photoshop.launch', $order))
            ->assertNotFound();
    }

    #[TestWith([31, 1, 30])]
    #[TestWith([31, 2, 1])]
    #[TestWith([9, 1, 9])]
    public function test_design_batch_starts_only_exported_orders(int $count, int $page, int $expected): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $admin = $this->staff(User::ROLE_ADMIN);
        $orders = [];
        for ($index = 0; $index < $count; $index++) {
            $order = $this->confirmedOrder(1, 'LELAKI', 'Batch Customer '.$index);
            $job = $this->initializeDesignJobs($order)->firstOrFail();
            app(AssignDesignJobService::class)->assign($job, $designer, $admin);
            $orders[] = $order;
        }
        $response = $this->actingAs($designer, 'staff')->post(route('staff.orders.photoshop.batch-csv'), ['workstream' => 'design', 'page' => $page]);
        $response->assertDownload(sprintf('DESIGN_QUEUE_PAGE_%d_%d_CUSTOMERS_READY_TO_MERGE.csv', $page, $expected));
        $selected = array_slice(array_reverse($orders), ($page - 1) * 30, 30);
        $ids = array_map(fn ($order) => $order->id, $selected);
        foreach ($orders as $order) {
            $this->assertSame(in_array($order->id, $ids) ? 'DESIGN_IN_PROGRESS' : 'DETAILS_CONFIRMED', $order->fresh()->status);
        }
        unlink($response->baseResponse->getFile()->getPathname());
    }

    public function test_design_batch_warns_before_exporting_tasks_not_claimed_by_the_designer(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $order = $this->confirmedOrder(1, 'LELAKI', 'Unclaimed CSV Customer');
        $job = $this->initializeDesignJobs($order)->firstOrFail();
        $context = ['workstream' => 'design', 'page' => 1];

        $this->actingAs($designer, 'staff')
            ->post(route('staff.orders.photoshop.batch-csv'), $context)
            ->assertRedirect(route('staff.orders.index', $context))
            ->assertSessionHas('design_csv_confirmation.count', 1);

        $this->get(route('staff.orders.index', $context))
            ->assertOk()
            ->assertSee('1 order contains a task you have not claimed')
            ->assertSee('Continue CSV Download')
            ->assertSee('Cancel');

        $response = $this->post(route('staff.orders.photoshop.batch-csv'), $context + ['confirmed' => 1]);
        $response->assertDownload('DESIGN_QUEUE_PAGE_1_1_CUSTOMERS_READY_TO_MERGE.csv');
        $this->assertNull($job->fresh()->assigned_user_id);
        $this->assertSame('READY_FOR_DESIGN', $job->fresh()->status);
        unlink($response->baseResponse->getFile()->getPathname());
    }

    public function test_automatically_assigned_design_warns_until_designer_name_is_assigned(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $order = $this->confirmedOrder(1, 'LELAKI', 'Automatic Assignment');
        $job = $this->initializeDesignJobs($order)->firstOrFail();
        $job->update(['assigned_user_id' => $designer->id, 'assigned_at' => now()]);
        $job->events()->create(['event_type' => 'DESIGNER_AUTO_ASSIGNED', 'occurred_at' => now()]);
        $context = ['workstream' => 'design', 'page' => 1];
        $designerName = DesignerName::create(['name' => 'Aina']);

        $this->actingAs($designer, 'staff')
            ->get(route('staff.orders.index', $context))
            ->assertOk()->assertSee('Assign Task')->assertDontSee('Claim Task');
        $this->post(route('staff.orders.photoshop.batch-csv'), $context)
            ->assertRedirect(route('staff.orders.index', $context))
            ->assertSessionHas('design_csv_confirmation.count', 1);
        $this->post(route('staff.orders.assign-designer', $order), ['designer_name_id' => $designerName->id])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $job->events()->where('event_type', 'DESIGNER_CLAIMED')->count());
        $response = $this->post(route('staff.orders.photoshop.batch-csv'), $context);
        $response->assertDownload();
        unlink($response->baseResponse->getFile()->getPathname());
    }

    private function staff(string $role): User
    {
        return User::factory()->create([
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function initializeDesignJobs($order)
    {
        User::factory()->create([
            'role' => User::ROLE_DESIGNER,
            'is_active' => true,
            'is_design_lead' => true,
        ]);

        app(GenerateMergeJobsForOrderService::class)
            ->generate($order);

        return app(InitializeDesignJobsForOrderService::class)
            ->initialize($order->fresh());
    }

    private function confirmedOrder(
        int $packageCount = 1,
        ?string $singleSide = 'LELAKI',
        string $customerName = 'Staff Visibility Test'
    ) {
        $this->seed(KkkPackagePriceCatalogSeeder::class);

        $data = [
            'package_count' => $packageCount,
            'package_type' => 'PUTERI_MANIS',
            'customer_name' => $customerName,
        ];

        if ($packageCount === 1) {
            $data['side'] = $singleSide;
        }

        $order = app(CreateOrderService::class)->create($data);

        $sides = [];

        foreach ($order->packageSides()->get() as $side) {
            $sides[$side->side] = [
                'card_quantity' => $packageCount === 1 ? 200 : 100,
                'design' => [
                    'theme' => $side->side === 'LELAKI'
                        ? 'SONGKET'
                        : 'ISLAMIC',
                    'design_code' => $side->side === 'LELAKI'
                        ? 'L101'
                        : 'P202',
                ],
                'parents' => [
                    'father_name' => 'Bapa '.$side->side,
                    'mother_name' => 'Ibu '.$side->side,
                ],
                'event' => [
                    'event_date' => '2026-12-20',
                    'meal_time' => '12:00',
                    'meal_end_time' => '16:00',
                    'venue_name' => 'Dewan '.$side->side,
                    'full_address' => 'Alamat '.$side->side,
                    'google_maps_url' => 'https://maps.app.goo.gl/example',
                    'contacts' => [
                        1 => [
                            'contact_name' => 'Contact 1',
                            'contact_phone' => '0111111111',
                        ],
                        2 => [
                            'contact_name' => 'Contact 2',
                            'contact_phone' => '0122222222',
                        ],
                        3 => [
                            'contact_name' => 'Contact 3',
                            'contact_phone' => '0133333333',
                        ],
                    ],
                ],
            ];
        }

        app(SaveOrderDraftService::class)->save($order, [
            'card_quantity' => 200,
            ...($packageCount === 2 ? ['jumlah_hantaran' => 'RM 8,000.00'] : []),
            'couple' => [
                'groom_name' => 'Muhammad Syafiq',
                'bride_name' => 'Nur Awanis',
            ],
            'sides' => $sides,
            'fulfilment' => [
                'method' => 'PICKUP',
            ],
        ]);

        return app(ConfirmOrderDetailsService::class)
            ->confirm($order->fresh());
    }

    private function approvedOrder(
        string $customerName = 'Approved Visibility Test'
    ) {
        $order = $this->confirmedOrder(
            1,
            'LELAKI',
            $customerName
        );

        $designJobs = $this->initializeDesignJobs($order);

        foreach ($designJobs as $designJob) {
            $designJob = app(StartDesignJobService::class)
                ->start($designJob);

            app(CreateArtworkVersionService::class)->create(
                $designJob,
                [
                    'storage_path' => "artworks/{$designJob->side}/v1.pdf",
                    'preview_storage_path' => "artworks/{$designJob->side}/v1-preview.png",
                    'original_filename' => "{$designJob->side}-v1.pdf",
                    'mime_type' => 'application/pdf',
                ]
            );

            $designJob = app(MarkDesignReadyService::class)
                ->markReady($designJob->fresh());

            app(ApproveArtworkService::class)
                ->approve($designJob);
        }

        $order->update([
            'status' => 'DESIGN_APPROVED',
        ]);

        return $order->fresh();
    }

    private function paidOrder(
        string $customerName = 'Paid Visibility Test'
    ) {
        $order = $this->approvedOrder($customerName);

        User::factory()->create([
            'role' => User::ROLE_PRODUCTION,
            'is_active' => true,
            'is_primary_production' => true,
        ]);

        $payment = app(CreateBalancePaymentService::class)
            ->create($order->fresh(), '250.00');

        $payment->update([
            'provider' => 'TEST',
            'provider_reference' => 'VISIBILITY-REF-'.$payment->id,
        ]);

        app(HandlePaymentCallbackService::class)->handle([
            'provider' => 'TEST',
            'provider_reference' => $payment->provider_reference,
            'provider_event_id' => 'VISIBILITY-EVENT-'.$payment->id,
            'status' => 'PAID',
        ]);

        return $order->fresh();
    }

    private function printedOrder(
        string $customerName = 'Printed Visibility Test'
    ) {
        $order = $this->paidOrder($customerName);

        $printJobs = app(InitializePrintJobsForOrderService::class)
            ->initialize($order);

        foreach ($printJobs as $printJob) {
            $printJob = app(StartPrintingService::class)
                ->start($printJob);

            app(MarkPrintJobPrintedService::class)
                ->markPrinted($printJob);
        }

        app(SyncOrderPrintStatusService::class)
            ->sync($order->fresh());

        return $order->fresh();
    }
}
