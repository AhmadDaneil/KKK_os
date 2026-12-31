<?php

namespace Tests\Feature\Staff;

use App\Models\Order;
use App\Models\User;
use App\Services\Orders\ActivateCustomerDashboardService;
use App\Services\Orders\AdvancePaidConfirmedOrderToDesignService;
use App\Services\Orders\ResolveBookingAmountService;
use App\Services\Payments\SynchronizeOrderFinancialsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ManualPaymentApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_payment_date_is_compared_in_the_display_timezone(): void
    {
        Storage::fake('local');
        config()->set('app.display_timezone', 'Asia/Kuala_Lumpur');
        $this->travelTo(Carbon::parse('2026-12-30 12:30:30', 'UTC'));
        $staff = User::factory()->create(['role' => User::ROLE_CUSTOMER_SERVICE, 'is_active' => true]);
        $order = Order::query()->create(['order_id' => 'KKK-MANUAL-TIME', 'package_count' => 1, 'customer_name' => 'Test Customer', 'status' => 'DETAILS_CONFIRMED']);
        $payload = ['payment_type' => 'BOOKING_DEPOSIT', 'method' => 'QR Payment', 'payment_date' => '2026-12-30T20:31',
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf')];

        $this->actingAs($staff, 'staff')->post(route('staff.payments.manual.store', $order->id), $payload)
            ->assertSessionHasErrors('payment_date');
        $this->assertSame(0, $order->payments()->count());

        $this->mock(ResolveBookingAmountService::class)->shouldReceive('resolve')->once()->andReturn(['amount' => '50.00', 'currency' => 'MYR']);
        $this->mock(ActivateCustomerDashboardService::class)->shouldReceive('activate')->once()->andReturn('unused');
        $this->mock(SynchronizeOrderFinancialsService::class)->shouldReceive('synchronize')->once()->andReturn(null);
        $this->mock(AdvancePaidConfirmedOrderToDesignService::class)->shouldReceive('advance')->once()->andReturn($order);
        $payload['payment_date'] = '2026-12-30T20:30';
        $payload['receipt'] = UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf');
        $this->post(route('staff.payments.manual.store', $order->id), $payload)
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('2026-12-30 12:30:00', $order->payments()->firstOrFail()->paid_at->format('Y-m-d H:i:s'));
    }

    public function test_customer_service_can_approve_a_booking_and_view_its_receipt(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create(['role' => User::ROLE_CUSTOMER_SERVICE, 'is_active' => true]);
        $order = Order::query()->create(['order_id' => 'KKK-MANUAL-TEST', 'package_count' => 1, 'customer_name' => 'Test Customer', 'status' => 'DETAILS_CONFIRMED']);
        $this->mock(ResolveBookingAmountService::class)->shouldReceive('resolve')->once()->andReturn(['amount' => '50.00', 'currency' => 'MYR']);
        $this->mock(ActivateCustomerDashboardService::class)->shouldReceive('activate')->once()->andReturn('unused');
        $this->mock(SynchronizeOrderFinancialsService::class)->shouldReceive('synchronize')->once()->andReturn(null);
        $this->mock(AdvancePaidConfirmedOrderToDesignService::class)->shouldReceive('advance')->once()->andReturn($order);

        $this->actingAs($staff, 'staff')->post(route('staff.payments.manual.store', $order->id), [
            'payment_type' => 'BOOKING_DEPOSIT',
            'method' => 'QR Payment',
            'payment_date' => '2020-01-01 10:00',
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
        ])->assertRedirect();

        $payment = $order->payments()->firstOrFail();
        $this->assertSame('PAID', $payment->status);
        $this->assertSame('QR Payment', $payment->metadata['manual_method']);
        $this->assertSame('PAID', $order->fresh()->booking_payment_status);
        Storage::disk('local')->assertExists($payment->metadata['receipt_path']);
        $this->get(route('staff.payments.manual.receipt', $payment))->assertOk();
    }

    public function test_customer_service_can_approve_balance_before_design_starts(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create(['role' => User::ROLE_CUSTOMER_SERVICE, 'is_active' => true]);
        $order = Order::query()->create(['order_id' => 'KKK-MANUAL-EARLY', 'package_count' => 1, 'customer_name' => 'Test Customer', 'status' => 'READY_FOR_DESIGN', 'booking_payment_status' => 'PAID']);
        $order->pricingSnapshot()->create(['currency' => 'MYR', 'subtotal' => '120.00', 'postage_amount' => '0.00', 'discount_amount' => '0.00', 'total_amount' => '120.00', 'booking_amount' => '50.00', 'paid_amount' => '50.00', 'outstanding_amount' => '70.00', 'calculation_snapshot' => []]);
        $order->payments()->create(['payment_type' => 'BOOKING_DEPOSIT', 'provider' => 'TEST', 'amount' => '50.00', 'currency' => 'MYR', 'status' => 'PAID']);

        $this->actingAs($staff, 'staff')->get(route('staff.orders.show', $order->order_id))->assertOk()->assertSee('Manual Payment Approval')->assertSee('Balance Payment');
        $this->post(route('staff.payments.manual.store', $order->id), [
            'payment_type' => 'BALANCE', 'method' => 'Online Transaction', 'payment_date' => '2020-01-01 10:00',
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
        ])->assertRedirect();

        $this->assertSame('READY_FOR_DESIGN', $order->fresh()->status);
        $this->assertSame('0.00', $order->pricingSnapshot()->firstOrFail()->outstanding_amount);
        $this->assertSame('PAID', $order->payments()->where('payment_type', 'BALANCE')->firstOrFail()->status);
        $this->assertSame(0, $order->printJobs()->count());
    }

    public function test_customer_service_can_record_a_new_addon_balance_after_production(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create(['role' => User::ROLE_CUSTOMER_SERVICE, 'is_active' => true]);
        $order = Order::query()->create(['order_id' => 'KKK-MANUAL-ADDON', 'package_count' => 1, 'customer_name' => 'Test Customer', 'status' => 'PRINTING', 'booking_payment_status' => 'PAID']);
        $order->pricingSnapshot()->create(['currency' => 'MYR', 'subtotal' => '150.00', 'postage_amount' => '0.00', 'discount_amount' => '0.00', 'total_amount' => '150.00', 'booking_amount' => '50.00', 'paid_amount' => '120.00', 'outstanding_amount' => '30.00', 'calculation_snapshot' => []]);
        $order->payments()->create(['payment_type' => 'BOOKING_DEPOSIT', 'provider' => 'TEST', 'amount' => '50.00', 'currency' => 'MYR', 'status' => 'PAID']);
        $order->payments()->create(['payment_type' => 'BALANCE', 'provider' => 'TEST', 'amount' => '70.00', 'currency' => 'MYR', 'status' => 'PAID']);

        $this->actingAs($staff, 'staff')->get(route('staff.orders.show', $order->order_id))->assertOk()->assertSee('Manual Payment Approval');
        $payload = ['payment_type' => 'BALANCE', 'method' => 'QR Payment', 'payment_date' => '2020-01-01 10:00', 'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf')];
        $this->post(route('staff.payments.manual.store', $order->id), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('PRINTING', $order->fresh()->status);
        $this->assertSame('0.00', $order->pricingSnapshot()->firstOrFail()->outstanding_amount);
        $this->assertSame(2, $order->payments()->where('payment_type', 'BALANCE')->where('status', 'PAID')->count());
        $payload['receipt'] = UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf');
        $this->post(route('staff.payments.manual.store', $order->id), $payload)->assertStatus(422);
    }

    public function test_pending_online_balance_must_be_resolved_before_manual_approval(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create(['role' => User::ROLE_CUSTOMER_SERVICE, 'is_active' => true]);
        $order = Order::query()->create(['order_id' => 'KKK-MANUAL-PENDING', 'package_count' => 1, 'customer_name' => 'Test Customer', 'status' => 'PRINTING', 'booking_payment_status' => 'PAID']);
        $order->pricingSnapshot()->create(['currency' => 'MYR', 'subtotal' => '80.00', 'postage_amount' => '0.00', 'discount_amount' => '0.00', 'total_amount' => '80.00', 'booking_amount' => '50.00', 'paid_amount' => '50.00', 'outstanding_amount' => '30.00', 'calculation_snapshot' => []]);
        $payment = $order->payments()->create(['payment_type' => 'BALANCE', 'provider' => 'BILLPLZ', 'amount' => '30.00', 'currency' => 'MYR', 'status' => 'PENDING']);
        $this->actingAs($staff, 'staff')->post(route('staff.payments.manual.store', $order->id), [
            'payment_type' => 'BALANCE', 'method' => 'QR Payment', 'payment_date' => '2020-01-01 10:00',
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
        ])->assertRedirect()->assertSessionHasErrors('payment');
        $this->assertSame('PENDING', $payment->fresh()->status);
        $this->assertCount(0, Storage::disk('local')->allFiles('manual-payment-receipts'));
    }

    public function test_full_payment_after_a_deposit_must_match_the_outstanding_balance(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create(['role' => User::ROLE_CUSTOMER_SERVICE, 'is_active' => true]);
        $order = Order::query()->create(['order_id' => 'KKK-MANUAL-FULL-BALANCE', 'package_count' => 1, 'customer_name' => 'Test Customer', 'status' => 'READY_FOR_DESIGN', 'booking_payment_status' => 'PAID']);
        $order->pricingSnapshot()->create(['currency' => 'MYR', 'subtotal' => '120.00', 'postage_amount' => '0.00', 'discount_amount' => '0.00', 'total_amount' => '120.00', 'booking_amount' => '50.00', 'paid_amount' => '50.00', 'outstanding_amount' => '70.00', 'calculation_snapshot' => []]);
        $order->payments()->create(['payment_type' => 'BOOKING_DEPOSIT', 'provider' => 'TEST', 'amount' => '50.00', 'currency' => 'MYR', 'status' => 'PAID']);

        $this->actingAs($staff, 'staff')->get(route('staff.orders.show', $order->order_id))
            ->assertOk()->assertSee('Full Payment')->assertSee('Balance Payment');

        $payload = [
            'payment_type' => 'FULL_PAYMENT',
            'full_payment_amount' => '69.00',
            'method' => 'QR Payment',
            'payment_date' => '2020-01-01 10:00',
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
        ];
        $this->post(route('staff.payments.manual.store', $order->id), $payload)
            ->assertSessionHasErrors('full_payment_amount');
        $this->assertSame(1, $order->payments()->count());

        $payload['full_payment_amount'] = '70.00';
        $payload['receipt'] = UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf');
        $this->post(route('staff.payments.manual.store', $order->id), $payload)
            ->assertRedirect()->assertSessionHasNoErrors();
        $payment = $order->payments()->where('payment_type', 'BALANCE')->firstOrFail();
        $this->assertSame('PAID', $payment->status);
        $this->assertSame('FULL_PAYMENT', $payment->metadata['manual_payment_selection']);
        $this->assertSame('0.00', $order->pricingSnapshot()->firstOrFail()->outstanding_amount);
    }

    public function test_designer_cannot_approve_or_view_manual_payments(): void
    {
        $designer = User::factory()->create(['role' => User::ROLE_DESIGNER, 'is_active' => true]);
        $order = Order::query()->create(['order_id' => 'KKK-MANUAL-DENIED', 'package_count' => 1, 'customer_name' => 'Test Customer', 'status' => 'DETAILS_CONFIRMED']);
        $payment = $order->payments()->create(['payment_type' => 'BOOKING_DEPOSIT', 'provider' => 'MANUAL', 'amount' => '50.00', 'currency' => 'MYR', 'status' => 'PAID']);

        $this->actingAs($designer, 'staff')->post(route('staff.payments.manual.store', $order->id))->assertForbidden();
        $this->get(route('staff.payments.manual.receipt', $payment))->assertForbidden();
    }
}
