<?php

namespace Tests\Feature\Staff;

use App\Models\Order;
use App\Models\User;
use App\Services\Orders\ActivateCustomerDashboardService;
use App\Services\Orders\AdvancePaidConfirmedOrderToDesignService;
use App\Services\Orders\ResolveBookingAmountService;
use App\Services\Payments\BillplzPaymentException;
use App\Services\Payments\BillplzPaymentGateway;
use App\Services\Payments\HandlePaymentCallbackService;
use App\Services\Payments\SynchronizeOrderFinancialsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ManualPaymentApprovalTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_customer_service_can_cancel_a_verified_unpaid_bill(): void
    {
        $staff = User::factory()->create(['role' => User::ROLE_CUSTOMER_SERVICE, 'is_active' => true]);
        $order = Order::query()->create(['order_id' => 'KKK-CANCEL-BILL', 'package_count' => 1, 'status' => 'PRINTING']);
        $payment = $order->payments()->create(['payment_type' => 'BALANCE', 'provider' => 'BILLPLZ', 'provider_reference' => 'bill-1', 'amount' => '30.00', 'currency' => 'MYR', 'status' => 'PENDING']);
        $gateway = $this->mock(BillplzPaymentGateway::class);
        $gateway->shouldReceive('retrievePaymentStatus')->twice()->andReturn(['status' => 'PENDING'], ['status' => 'CANCELLED']);
        $gateway->shouldReceive('cancelUnpaidPayment')->once();
        $this->actingAs($staff, 'staff')->get(route('staff.orders.show', $order->order_id))->assertOk()->assertSee('Cancel Pending Online Payment');
        $this->post(route('staff.payments.manual.cancel-billplz', $payment))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('FAILED', $payment->fresh()->status);
        $this->assertSame('PRINTING', $order->fresh()->status);
        $this->assertTrue($payment->events()->where('event_type', 'BILLPLZ_CANCELLED_BY_STAFF')->exists());
    }

    public function test_paid_bill_is_reconciled_instead_of_cancelled(): void
    {
        $staff = User::factory()->create(['role' => User::ROLE_CUSTOMER_SERVICE, 'is_active' => true]);
        $order = Order::query()->create(['order_id' => 'KKK-PAID-BILL', 'package_count' => 1, 'status' => 'PRINTING']);
        $payment = $order->payments()->create(['payment_type' => 'BALANCE', 'provider' => 'BILLPLZ', 'provider_reference' => 'bill-paid', 'amount' => '30.00', 'currency' => 'MYR', 'status' => 'PENDING']);
        $verified = ['provider' => 'BILLPLZ', 'provider_reference' => 'bill-paid', 'status' => 'PAID'];
        $gateway = $this->mock(BillplzPaymentGateway::class);
        $gateway->shouldReceive('retrievePaymentStatus')->once()->andReturn($verified);
        $gateway->shouldNotReceive('cancelUnpaidPayment');
        $this->mock(HandlePaymentCallbackService::class)->shouldReceive('handle')->once()->with($verified)->andReturn($payment);
        $this->actingAs($staff, 'staff')->post(route('staff.payments.manual.cancel-billplz', $payment))->assertRedirect()->assertSessionHas('status', 'The Billplz payment was already paid and has been recorded.');
    }

    public function test_failed_billplz_check_does_not_cancel_the_local_payment(): void
    {
        $staff = User::factory()->create(['role' => User::ROLE_CUSTOMER_SERVICE, 'is_active' => true]);
        $order = Order::query()->create(['order_id' => 'KKK-FAILED-BILL', 'package_count' => 1, 'status' => 'PRINTING']);
        $payment = $order->payments()->create(['payment_type' => 'BALANCE', 'provider' => 'BILLPLZ', 'provider_reference' => 'bill-fail', 'amount' => '30.00', 'currency' => 'MYR', 'status' => 'PENDING']);
        $gateway = $this->mock(BillplzPaymentGateway::class);
        $gateway->shouldReceive('retrievePaymentStatus')->once()->andThrow(new BillplzPaymentException('Unavailable', 'connection_failed'));
        $this->actingAs($staff, 'staff')->post(route('staff.payments.manual.cancel-billplz', $payment))->assertRedirect()->assertSessionHasErrors('payment');
        $this->assertSame('PENDING', $payment->fresh()->status);
    }

    public function test_designer_cannot_approve_or_view_manual_payments(): void
    {
        $designer = User::factory()->create(['role' => User::ROLE_DESIGNER, 'is_active' => true]);
        $order = Order::query()->create(['order_id' => 'KKK-MANUAL-DENIED', 'package_count' => 1, 'customer_name' => 'Test Customer', 'status' => 'DETAILS_CONFIRMED']);
        $payment = $order->payments()->create(['payment_type' => 'BOOKING_DEPOSIT', 'provider' => 'MANUAL', 'amount' => '50.00', 'currency' => 'MYR', 'status' => 'PAID']);

        $this->actingAs($designer, 'staff')->post(route('staff.payments.manual.store', $order->id))->assertForbidden();
        $this->get(route('staff.payments.manual.receipt', $payment))->assertForbidden();
        $this->post(route('staff.payments.manual.cancel-billplz', $payment))->assertForbidden();
    }
}
