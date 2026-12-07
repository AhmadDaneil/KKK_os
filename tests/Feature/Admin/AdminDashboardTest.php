<?php

namespace Tests\Feature\Admin;

use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\Workflow\ResolveAutomaticAssigneeService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_admin_login(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
    }

    public function test_admin_dashboard_includes_shared_light_and_dark_mode_control(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('operations-theme.css')
            ->assertSee('Switch to dark mode');
    }

    public function test_admin_operations_navigation_includes_the_combined_motion_and_alive_card_queue(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.dashboard'))
            ->assertSee('Work Queue')
            ->assertSee('Motion Video & Alive Card Premium')
            ->assertSee(route('admin.digital-designer.orders.index'), false)
            ->assertDontSee(route('admin.orders.index', ['workstream' => 'motion-card']), false)
            ->assertDontSee(route('admin.orders.index', ['workstream' => 'alive-card']), false);
    }

    public function test_only_active_admin_can_open_admin_dashboard(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);
        $designer = $this->staff(User::ROLE_DESIGNER);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        auth('admin')->logout();
        $this->actingAs($designer)
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('admin.login'));
    }

    public function test_dashboard_exposes_actionable_admin_work_queues(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Memerlukan Perhatian')
            ->assertDontSee('Payment Review')
            ->assertSee('Design Tasks')
            ->assertSee('Production Tasks')
            ->assertSee('Unassigned Packing')
            ->assertSee(route('admin.orders.index'), false);
    }

    public function test_dashboard_calculates_daily_monthly_and_yearly_sales_from_paid_transactions(): void
    {
        CarbonImmutable::setTestNow('2026-09-29 12:00:00');

        try {
            $admin = $this->staff(User::ROLE_ADMIN);
            $order = Order::create([
                'order_id' => 'KKK-SALES-0001',
                'package_count' => 1,
                'status' => 'DETAILS_CONFIRMED',
            ]);

            PaymentTransaction::create([
                'order_id' => $order->id,
                'payment_type' => 'BOOKING_DEPOSIT',
                'amount' => '50.00',
                'currency' => 'MYR',
                'status' => 'PAID',
                'paid_at' => now(),
            ]);
            PaymentTransaction::create([
                'order_id' => $order->id,
                'payment_type' => 'BALANCE',
                'amount' => '200.00',
                'currency' => 'MYR',
                'status' => 'PAID',
                'paid_at' => now(),
            ]);
            PaymentTransaction::create([
                'order_id' => $order->id,
                'payment_type' => 'ARTWORK_CORRECTION',
                'amount' => '10.00',
                'currency' => 'MYR',
                'status' => 'PENDING',
            ]);

            $this->actingAs($admin, 'admin')
                ->get(route('admin.dashboard'))
                ->assertOk()
                ->assertSee('Analisis Jualan')
                ->assertSee('RM 250.00')
                ->assertSee('RM 10.00')
                ->assertSee('Trend Harian')
                ->assertSee('Trend Bulanan')
                ->assertSee('Jualan Tahunan')
                ->assertSee('Collection Breakdown');
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_dashboard_shows_ledger_business_totals_and_package_breakdown(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);
        $onePackage = Order::create([
            'order_id' => 'KKK-BUSINESS-0001',
            'package_count' => 1,
            'status' => 'DETAILS_CONFIRMED',
        ]);
        Order::create([
            'order_id' => 'KKK-BUSINESS-0002',
            'package_count' => 2,
            'status' => 'DETAILS_CONFIRMED',
        ]);
        Invoice::create([
            'order_id' => $onePackage->id,
            'invoice_number' => 'KKK261014-001',
            'currency' => 'MYR',
            'subtotal' => '200.00',
            'postage_amount' => '10.00',
            'discount_amount' => '0.00',
            'total_amount' => '210.00',
            'amount_paid' => '50.00',
            'balance_due' => '160.00',
            'payment_status' => 'PARTIALLY_PAID',
            'issued_at' => now(),
        ]);
        PaymentTransaction::create([
            'order_id' => $onePackage->id,
            'payment_type' => 'BOOKING_DEPOSIT',
            'amount' => '50.00',
            'currency' => 'MYR',
            'status' => 'PAID',
            'paid_at' => now(),
        ]);
        OrderItem::create([
            'order_id' => $onePackage->id,
            'item_type' => 'ADDON',
            'item_code' => 'ADDON-TEST',
            'description' => 'Add-on test',
            'quantity' => 1,
            'unit_price' => '20.00',
            'line_total' => '20.00',
        ]);

        $this->actingAs($admin, 'admin')->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Gross Sales')
            ->assertSee('RM 210.00')
            ->assertSee('Collected')
            ->assertSee('Outstanding')
            ->assertSee('RM 160.00')
            ->assertSee('1 package: 1 · 2 packages: 1')
            ->assertSee('Booking Collected');
    }

    public function test_admin_can_open_a_confirmed_order_from_dashboard_quick_search(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);
        $order = Order::create([
            'order_id' => 'KKK-260925-0042',
            'package_count' => 1,
            'status' => 'DETAILS_CONFIRMED',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Quick Order ID Search')
            ->assertSee(route('admin.orders.find'), false);

        $this->get(route('admin.orders.find', ['order_id' => strtolower($order->order_id)]))
            ->assertRedirect(route('admin.orders.show', $order->order_id));
    }

    public function test_incomplete_drafts_are_not_shown_or_searchable_from_admin_dashboard(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);
        $draft = Order::create([
            'order_id' => 'KKK-DRAFT-DASHBOARD',
            'package_count' => 1,
            'status' => 'DETAILS_INCOMPLETE',
        ]);
        $confirmed = Order::create([
            'order_id' => 'KKK-CONFIRMED-DASHBOARD',
            'package_count' => 1,
            'status' => 'DETAILS_CONFIRMED',
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee($confirmed->order_id)
            ->assertDontSee($draft->order_id);

        $this->from(route('admin.dashboard'))
            ->get(route('admin.orders.find', ['order_id' => $draft->order_id]))
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionHasErrors(['order_id' => 'Order ID not found.']);
    }

    public function test_dashboard_quick_search_reports_missing_or_unknown_order_id(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);

        $this->actingAs($admin)
            ->from(route('admin.dashboard'))
            ->get(route('admin.orders.find'))
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionHasErrors(['order_id' => 'Please enter an order ID.']);

        $this->from(route('admin.dashboard'))
            ->get(route('admin.orders.find', ['order_id' => 'KKK-TIDAK-WUJUD']))
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionHasErrors(['order_id' => 'Order ID not found.'])
            ->assertSessionHasInput('order_id', 'KKK-TIDAK-WUJUD');
    }

    public function test_guest_cannot_use_admin_order_quick_search(): void
    {
        $this->get(route('admin.orders.find', ['order_id' => 'KKK-260925-0042']))
            ->assertRedirect(route('admin.login'));
    }

    public function test_admin_operations_keep_using_admin_session_when_staff_session_also_exists(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);
        $designer = $this->staff(User::ROLE_DESIGNER);
        $this->actingAs($designer, 'staff');
        $this->actingAs($admin, 'admin');

        $this->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('Operasi Admin')
            ->assertSee(route('admin.dashboard'), false)
            ->assertSee('Staf &amp; Akses', false)
            ->assertSee(route('admin.staff.index'), false)
            ->assertSee(route('admin.logout'), false)
            ->assertDontSee(route('staff.logout'), false);

        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertAuthenticatedAs($designer, 'staff');
    }

    public function test_legacy_pending_payment_filter_has_no_payment_review_heading(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.orders.index', ['attention' => 'pending_payment']))
            ->assertOk()
            ->assertSee('<title>Pending Payments - KKK OS</title>', false)
            ->assertSeeInOrder([
                'Admin Operations',
                'Pending Payments',
                'Deposits and balance payments awaiting confirmation.',
            ])
            ->assertDontSee('Payment Review');
    }

    public function test_staff_operations_do_not_fall_back_to_an_admin_session(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');

        $this->get(route('staff.orders.index'))
            ->assertRedirect(route('staff.login'));

        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertGuest('staff');
    }

    public function test_staff_operations_keep_using_staff_session_when_admin_session_also_exists(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);
        $designer = $this->staff(User::ROLE_DESIGNER);
        $this->actingAs($admin, 'admin');
        $this->actingAs($designer, 'staff');

        $this->get(route('staff.orders.index'))
            ->assertOk()
            ->assertSee('Operasi Staf')
            ->assertSee(route('staff.logout'), false)
            ->assertDontSee('Admin Operations');

        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertAuthenticatedAs($designer, 'staff');
    }

    public function test_admin_can_log_in_through_admin_portal(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN, ['password' => Hash::make('secure-password')]);

        $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'secure-password',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin, 'admin');
    }

    public function test_non_admin_cannot_log_in_through_admin_portal(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER, ['password' => Hash::make('secure-password')]);

        $this->from(route('admin.login'))->post(route('admin.login.store'), [
            'email' => $designer->email,
            'password' => 'secure-password',
        ])->assertRedirect(route('admin.login'))
            ->assertSessionHasErrors(['email' => 'This is a staff account. Please use the staff login page.']);

        $this->assertGuest('admin');
    }

    public function test_admin_and_staff_can_keep_separate_sessions_in_one_browser(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN, [
            'password' => Hash::make('admin-password'),
        ]);
        $designer = $this->staff(User::ROLE_DESIGNER, [
            'password' => Hash::make('staff-password'),
        ]);

        $this->post(route('staff.login.store'), [
            'email' => $designer->email,
            'password' => 'staff-password',
        ])->assertRedirect(route('staff.dashboard'));

        $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'admin-password',
        ])->assertRedirect(route('admin.dashboard'));

        $this->get(route('admin.dashboard'))->assertOk();
        $this->get(route('staff.dashboard'))->assertOk();

        $this->post(route('admin.logout'))
            ->assertRedirect(route('admin.login'));

        $this->get(route('admin.dashboard'))
            ->assertRedirect(route('admin.login'));
        $this->get(route('staff.dashboard'))->assertOk();
    }

    public function test_admin_can_create_and_manage_staff_account(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);

        $this->actingAs($admin)->post(route('admin.staff.store'), [
            'name' => 'Designer Test',
            'email' => 'designer@kkk.local',
            'role' => User::ROLE_DESIGNER,
            'password' => 'Admin8!x',
            'password_confirmation' => 'Admin8!x',
        ])->assertRedirect()->assertSessionHas('admin_success');

        $designer = User::where('email', 'designer@kkk.local')->firstOrFail();
        $this->assertTrue($designer->is_active);
        $this->assertSame(User::ROLE_DESIGNER, $designer->role);

        $this->actingAs($admin)->put(route('admin.staff.password.update', $designer), [
            'password' => 'Staff8!x',
            'password_confirmation' => 'Staff8!x',
        ])->assertRedirect()->assertSessionHas('admin_success');

        $this->assertTrue(Hash::check('Staff8!x', $designer->fresh()->password));

        $this->actingAs($admin)->put(route('admin.staff.update', $designer), [
            'name' => 'Designer Updated',
            'email' => 'designer@kkk.local',
            'role' => User::ROLE_DESIGNER,
            'is_active' => '0',
        ])->assertRedirect()->assertSessionHas('admin_success');

        $this->assertFalse($designer->fresh()->is_active);
    }

    public function test_admin_can_create_digital_designer_account(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);

        $this->actingAs($admin)->post(route('admin.staff.store'), [
            'name' => 'Digital Designer Test',
            'email' => 'digital-designer@kkk.local',
            'role' => User::ROLE_DIGITAL_DESIGNER,
            'password' => 'Admin8!x',
            'password_confirmation' => 'Admin8!x',
            'is_design_lead' => '1',
        ])->assertRedirect()->assertSessionHas('admin_success');

        $designer = User::where('email', 'digital-designer@kkk.local')->firstOrFail();
        $this->assertSame(User::ROLE_DIGITAL_DESIGNER, $designer->role);
        $this->assertFalse($designer->is_design_lead);
    }

    public function test_leader_options_are_removed_and_legacy_leader_flags_have_no_effect(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);
        $this->actingAs($admin)->get(route('admin.staff.index'))
            ->assertOk()->assertDontSee('Lead Designer')->assertDontSee('Lead Production Staff');

        foreach ([User::ROLE_DESIGNER, User::ROLE_DIGITAL_DESIGNER, User::ROLE_PRODUCTION] as $role) {
            $staff = User::factory()->create([
                'role' => $role,
                'is_active' => true,
                'is_design_lead' => true,
                'is_primary_production' => true,
            ]);
            $this->assertFalse($staff->isDesignLeader());
            $this->assertFalse($staff->isProductionLeader());
            $this->actingAs($admin)->put(route('admin.staff.update', $staff), [
                'name' => $staff->name,
                'email' => $staff->email,
                'role' => $role,
                'is_active' => '1',
                'is_design_lead' => '1',
                'is_primary_production' => '1',
            ])->assertRedirect()->assertSessionHas('admin_success');
            $this->assertFalse($staff->fresh()->is_design_lead);
            $this->assertFalse($staff->fresh()->is_primary_production);
        }
    }

    public function test_automatic_assignment_does_not_prioritise_legacy_leaders(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        User::factory()->create(['role' => User::ROLE_DESIGNER, 'is_active' => true, 'is_design_lead' => true]);
        $production = $this->staff(User::ROLE_PRODUCTION);
        User::factory()->create(['role' => User::ROLE_PRODUCTION, 'is_active' => true, 'is_primary_production' => true]);
        $assignees = app(ResolveAutomaticAssigneeService::class);

        $this->assertSame($designer->id, $assignees->designLead()->id);
        $this->assertSame($production->id, $assignees->productionStaff()->id);
    }

    public function test_admin_cannot_deactivate_own_account(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);

        $this->actingAs($admin)->from(route('admin.staff.index'))->put(route('admin.staff.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => User::ROLE_ADMIN,
            'is_active' => '0',
        ])->assertRedirect(route('admin.staff.index'))->assertSessionHasErrors('is_active');

        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_admin_can_delete_another_staff_account(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);
        $designer = $this->staff(User::ROLE_DESIGNER);

        $this->actingAs($admin)
            ->delete(route('admin.staff.destroy', $designer))
            ->assertRedirect(route('admin.staff.index'))
            ->assertSessionHas('admin_success');

        $this->assertDatabaseMissing('users', ['id' => $designer->id]);
        $this->assertDatabaseHas('staff_audit_logs', [
            'event_type' => 'STAFF_ACCOUNT_DELETED',
            'actor_user_id' => $admin->id,
        ]);
    }

    public function test_admin_cannot_delete_their_own_account(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);

        $this->actingAs($admin)
            ->from(route('admin.staff.index'))
            ->delete(route('admin.staff.destroy', $admin))
            ->assertRedirect(route('admin.staff.index'))
            ->assertSessionHasErrors('delete_staff');

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    private function staff(string $role, array $attributes = []): User
    {
        return User::factory()->create($attributes + [
            'role' => $role,
            'is_active' => true,
        ]);
    }
}
