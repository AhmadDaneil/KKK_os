<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\Orders\AddPostOrderAddOnsService;
use App\Services\Orders\CreateOrderService;
use App\Services\Orders\GenerateCustomerReferenceService;
use App\Services\Orders\GenerateOrderAccessLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class BillplzBalancePaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('app.url', 'https://order.kingkadkahwin.com');
        config()->set('services.billplz.enabled', true);
        config()->set('services.billplz.secret_key', 'billplz-sandbox-secret');
        config()->set('services.billplz.base_url', 'https://www.billplz-sandbox.com/api');
        config()->set('services.billplz.x_signature_key', 'billplz-sandbox-signature');
        config()->set('services.billplz.collection_id', 'sandbox-collection-001');
        config()->set('services.billplz.duitnow_qr_enabled', false);
    }

    public function test_balance_checkout_includes_a_post_order_add_on_after_the_deposit(): void
    {
        $order = $this->createApprovedOrder(1, '109.00', '50.00', '59.00');
        $actor = User::factory()->create(['role' => User::ROLE_CUSTOMER_SERVICE]);

        app(AddPostOrderAddOnsService::class)->add($order, $actor, [], manualAddOn: [
            'name' => 'Welcome Board',
            'quantity' => 1,
            'unit_price' => '114.00',
        ]);

        $snapshot = $order->pricingSnapshot()->firstOrFail();
        $this->assertSame('223.00', $snapshot->total_amount);
        $this->assertSame('50.00', $snapshot->paid_amount);
        $this->assertSame('173.00', $snapshot->outstanding_amount);
        $this->assertSame('173.00', $order->invoice()->value('balance_due'));

        $this->fakeBillCreation('bill-with-add-on', 17300);
        $this->lookupOrder($order)->assertOk();
        $this->post(route('orders.balance-payment.billplz.store', ['orderId' => $order->order_id]))
            ->assertRedirect('https://www.billplz-sandbox.com/bills/bill-with-add-on');

        Http::assertSent(fn (ClientRequest $request): bool => (int) $request->data()['amount'] === 17300);
        $this->assertSame('173.00', $order->payments()->where('payment_type', 'BALANCE')->value('amount'));
    }

    public function test_one_package_checkout_uses_snapshot_balance_as_sen(): void
    {
        $order = $this->createApprovedOrder(1, '300.00', '50.00', '250.00');
        $this->fakeBillCreation('bill-one-package', 25000);

        $this->lookupOrder($order)
            ->assertOk();

        $this->post(route('orders.balance-payment.billplz.store', ['orderId' => $order->order_id]), [
            'amount' => '1.00',
        ])->assertRedirect('https://www.billplz-sandbox.com/bills/bill-one-package');

        Http::assertSent(fn (ClientRequest $request): bool => (int) $request->data()['amount'] === 25000
            && $request->data()['collection_id'] === 'sandbox-collection-001'
            && $request->data()['reference_1'] === $order->displayCustomerReference());
        Http::assertSent(fn (ClientRequest $request): bool => $request->data()['callback_url'] === 'https://order.kingkadkahwin.com'.route('api.billplz.callback', [], false));
        Http::assertSent(fn (ClientRequest $request): bool => $request->data()['redirect_url'] === 'https://order.kingkadkahwin.com'.route('payments.balance.return', ['reference' => PaymentTransaction::query()
            ->where('order_id', $order->id)
            ->where('payment_type', 'BALANCE')
            ->value('public_reference')], false));
        Http::assertSent(fn (ClientRequest $request): bool => $request->hasHeader('Authorization', 'Basic '.base64_encode('billplz-sandbox-secret:')));

        $payment = PaymentTransaction::query()
            ->where('order_id', $order->id)
            ->where('payment_type', 'BALANCE')
            ->firstOrFail();

        $this->assertSame('BILLPLZ', $payment->provider);
        $this->assertSame('250.00', $payment->amount);
        $this->assertSame('bill-one-package', $payment->provider_reference);
        $this->assertSame('BALANCE_PENDING', $order->fresh()->status);
    }

    public function test_confirmed_deposit_order_can_pay_balance_before_design_approval(): void
    {
        $order = $this->createApprovedOrder(1, '300.00', '50.00', '250.00');
        $order->update(['status' => 'READY_FOR_DESIGN', 'details_confirmed_at' => now()]);
        $this->fakeBillCreation('bill-early-balance', 25000);

        $this->get(route('public.orders.progress', ['order_id' => $order->order_id]))
            ->assertOk()
            ->assertViewHas('progress', fn (array $progress): bool => $progress['stages'][1]['state'] === 'complete'
                && $progress['stages'][2]['state'] === 'current')
            ->assertSee('Pay remaining balance · RM 250.00 · Online Transfer');

        $this->post(route('orders.balance-payment.billplz.store', ['orderId' => $order->order_id]))
            ->assertRedirect('https://www.billplz-sandbox.com/bills/bill-early-balance');

        $payment = $order->payments()->where('payment_type', 'BALANCE')->firstOrFail();
        $this->assertTrue($payment->metadata['early_balance_payment']);
        $this->assertSame('READY_FOR_DESIGN', $order->fresh()->status);

        $this->postJson(route('api.billplz-sandbox.callback'), $this->signedPayload([
            'id' => 'bill-early-balance',
            'collection_id' => 'sandbox-collection-001',
            'paid' => 'true',
            'state' => 'paid',
            'amount' => '25000',
            'paid_amount' => '25000',
            'paid_at' => '2026-12-07 16:00:00 +0800',
        ]))->assertOk()->assertJsonPath('payment_status', 'PAID');

        $this->assertSame('READY_FOR_DESIGN', $order->fresh()->status);
        $this->assertSame('0.00', $order->pricingSnapshot()->value('outstanding_amount'));

        $this->get(route('public.orders.progress', ['order_id' => $order->order_id]))
            ->assertOk()
            ->assertViewHas('progress', fn (array $progress): bool => $progress['percentage'] === 80
                && $progress['stages'][2]['state'] === 'complete'
                && $progress['stages'][3]['state'] === 'current'
                && $progress['active_day_counter'] === null)
            ->assertSee('Awaiting Printing')
            ->assertSee('Balance paid')
            ->assertDontSee('Pay remaining balance · RM 250.00 · Online Transfer');
    }

    public function test_balance_checkout_waits_for_both_deposit_and_details_confirmation(): void
    {
        $order = $this->createApprovedOrder(1, '300.00', '50.00', '250.00');
        $order->update(['status' => 'READY_FOR_DESIGN']);
        Http::preventStrayRequests();

        $this->get(route('public.orders.progress', ['order_id' => $order->order_id]))
            ->assertOk()
            ->assertViewHas('canPayAdditionalBalance', false);
        $this->post(route('orders.balance-payment.billplz.store', ['orderId' => $order->order_id]))
            ->assertSessionHasErrors('billplz');

        $order->update(['details_confirmed_at' => now(), 'booking_payment_status' => 'PENDING']);
        $this->post(route('orders.balance-payment.billplz.store', ['orderId' => $order->order_id]))
            ->assertSessionHasErrors('billplz');
        Http::assertNothingSent();
        $this->assertDatabaseCount('payment_transactions', 1);
    }

    public function test_two_package_checkout_uses_snapshot_balance_as_sen(): void
    {
        $order = $this->createApprovedOrder(2, '500.00', '100.00', '400.00');
        $this->fakeBillCreation('bill-two-packages', 40000);

        $this->lookupOrder($order)
            ->assertOk();

        $this->post(route('orders.balance-payment.billplz.store', ['orderId' => $order->order_id]))
            ->assertRedirect('https://www.billplz-sandbox.com/bills/bill-two-packages');

        $payment = PaymentTransaction::query()
            ->where('order_id', $order->id)
            ->where('payment_type', 'BALANCE')
            ->firstOrFail();

        Http::assertSent(fn (ClientRequest $request): bool => (int) $request->data()['amount'] === 40000
            && $request->data()['redirect_url'] === 'https://order.kingkadkahwin.com'.route('payments.balance.return', [
                'reference' => $payment->public_reference,
            ], false));

        $payment->update(['status' => 'PAID', 'paid_at' => now()]);

        $this->get(route('payments.balance.return', ['reference' => $payment->public_reference]))
            ->assertOk()
            ->assertSee('Payment Successful')
            ->assertSee('View Billplz E-Receipt')
            ->assertSee('Return to Merchant');
    }

    public function test_balance_checkout_can_start_direct_duitnow_qr_when_enabled(): void
    {
        $order = $this->createApprovedOrder(1, '300.00', '50.00', '250.00');
        config()->set('services.billplz.duitnow_qr_enabled', true);
        $this->fakeBillCreation('bill-balance-qr', 25000);

        $this->lookupOrder($order)->assertOk();
        $this->get(route('public.orders.progress', ['order_id' => $order->order_id]))
            ->assertSee('Pay remaining balance · RM 250.00 · Online Transfer')
            ->assertDontSee('Pay remaining balance · RM 250.00 · DuitNow QR');

        $this->post(route('orders.balance-payment.billplz.store', ['orderId' => $order->order_id]), [
            'payment_method' => 'DUITNOW_QR',
        ])->assertRedirect('https://www.billplz-sandbox.com/bills/bill-balance-qr?auto_submit=true');

        Http::assertSent(fn (ClientRequest $request): bool => $request->data()['reference_1_label'] === 'Bank Code'
            && $request->data()['reference_1'] === 'BP-RHBQR');

        $payment = PaymentTransaction::query()
            ->where('order_id', $order->id)
            ->where('payment_type', 'BALANCE')
            ->firstOrFail();
        $this->assertSame('DUITNOW_QR', $payment->metadata['billplz']['payment_method']);
    }

    public function test_balance_checkout_refuses_to_switch_payment_method_while_bill_is_pending(): void
    {
        $order = $this->createApprovedOrder(1, '300.00', '50.00', '250.00');
        config()->set('services.billplz.duitnow_qr_enabled', true);
        $this->fakeBillCreation('bill-existing-standard', 25000);

        $this->lookupOrder($order)->assertOk();
        $this->post(route('orders.balance-payment.billplz.store', ['orderId' => $order->order_id]))
            ->assertRedirect('https://www.billplz-sandbox.com/bills/bill-existing-standard');

        $this->post(route('orders.balance-payment.billplz.store', ['orderId' => $order->order_id]), [
            'payment_method' => 'DUITNOW_QR',
        ])->assertSessionHasErrors('billplz');

        Http::assertSentCount(1);
        $this->assertDatabaseCount('payment_transactions', 2);
    }

    public function test_repeat_checkout_reuses_the_existing_bill_without_creating_another(): void
    {
        $order = $this->createApprovedOrder(1, '300.00', '50.00', '250.00');
        $this->fakeBillCreation('bill-reused', 25000);

        $this->lookupOrder($order)
            ->assertOk();

        $checkoutRoute = route('orders.balance-payment.billplz.store', ['orderId' => $order->order_id]);
        $this->post($checkoutRoute)->assertRedirect('https://www.billplz-sandbox.com/bills/bill-reused');
        $this->post($checkoutRoute)->assertRedirect('https://www.billplz-sandbox.com/bills/bill-reused');

        Http::assertSentCount(1);
        $this->assertDatabaseCount('payment_transactions', 2);
    }

    public function test_progress_shows_existing_billplz_link_only_to_customer_with_dashboard_access(): void
    {
        $order = $this->createApprovedOrder(1, '300.00', '50.00', '250.00');
        $this->fakeBillCreation('bill-progress', 25000);
        $checkoutUrl = 'https://www.billplz-sandbox.com/bills/bill-progress';

        $this->lookupOrder($order)->assertOk();
        $this->post(route('orders.balance-payment.billplz.store', ['orderId' => $order->order_id]))
            ->assertRedirect($checkoutUrl);
        $this->get(route('public.orders.progress', ['order_id' => $order->order_id]))
            ->assertSee($checkoutUrl, false)
            ->assertSee('Continue to Billplz Payment');

        $this->flushSession();
        $this->get(route('public.orders.progress', ['order_id' => $order->order_id]))
            ->assertDontSee($checkoutUrl, false);
    }

    public function test_checkout_does_not_create_a_second_payment_when_manual_balance_is_pending(): void
    {
        $order = $this->createApprovedOrder(1, '300.00', '50.00', '250.00');
        $order->payments()->create([
            'payment_type' => 'BALANCE',
            'provider' => 'MANUAL_QR',
            'amount' => '250.00',
            'currency' => 'MYR',
            'status' => 'PENDING',
        ]);
        Http::preventStrayRequests();

        $this->lookupOrder($order)
            ->assertOk();

        $this->post(route('orders.balance-payment.billplz.store', ['orderId' => $order->order_id]))
            ->assertSessionHasErrors('billplz');

        Http::assertNothingSent();
        $this->assertDatabaseCount('payment_transactions', 2);
    }

    public function test_billplz_api_error_leaves_no_active_gateway_payment(): void
    {
        $order = $this->createApprovedOrder(1, '300.00', '50.00', '250.00');
        Http::preventStrayRequests();
        Http::fake([
            'www.billplz-sandbox.com/*' => Http::response(['error' => 'Unauthorized'], 401),
        ]);

        $this->lookupOrder($order)
            ->assertOk();

        $this->post(route('orders.balance-payment.billplz.store', ['orderId' => $order->order_id]))
            ->assertSessionHasErrors('billplz');

        $payment = PaymentTransaction::query()
            ->where('order_id', $order->id)
            ->where('payment_type', 'BALANCE')
            ->firstOrFail();

        $this->assertSame('FAILED', $payment->status);
        $this->assertSame('FAILED', $payment->metadata['billplz']['checkout_status']);
        $this->assertSame('BALANCE_PENDING', $order->fresh()->status);
    }

    public function test_valid_signed_callback_marks_balance_and_order_paid(): void
    {
        $order = $this->createApprovedOrder(1, '300.00', '50.00', '250.00');
        $this->fakeBillCreation('bill-paid', 25000);

        $this->lookupOrder($order)
            ->assertOk();
        $this->post(route('orders.balance-payment.billplz.store', ['orderId' => $order->order_id]))
            ->assertRedirect('https://www.billplz-sandbox.com/bills/bill-paid');

        $payload = $this->signedPayload([
            'id' => 'bill-paid',
            'collection_id' => 'sandbox-collection-001',
            'paid' => 'true',
            'state' => 'paid',
            'amount' => '25000',
            'paid_amount' => '25000',
            'paid_at' => '2026-10-13 16:00:00 +0800',
        ]);

        $this->postJson(route('api.billplz-sandbox.callback'), $payload)
            ->assertOk()
            ->assertJsonPath('received', true)
            ->assertJsonPath('payment_status', 'PAID');

        $payment = PaymentTransaction::query()
            ->where('provider', 'BILLPLZ')
            ->where('provider_reference', 'bill-paid')
            ->firstOrFail();

        $this->assertSame('PAID', $payment->status);
        $this->assertSame('PAID', $order->fresh()->status);
        $this->assertSame('0.00', $order->pricingSnapshot()->value('outstanding_amount'));

        $this->get(route('payments.balance.return', ['reference' => $payment->public_reference]))
            ->assertOk()
            ->assertSee('Payment Successful')
            ->assertSee('View Billplz E-Receipt')
            ->assertSee('https://www.billplz-sandbox.com/bills/bill-paid', false)
            ->assertSee('Continue to Track Progress')
            ->assertSee('Return to Merchant')
            ->assertSee(route('public.orders.progress', ['order_id' => $order->order_id]), false);
    }

    public function test_progress_lookup_session_can_start_balance_checkout_without_dashboard_access(): void
    {
        $order = $this->createApprovedOrder(1, '300.00', '50.00', '250.00');
        $this->fakeBillCreation('bill-progress-session', 25000);

        $this->post(route('public.orders.progress.lookup'), [
            'order_id' => $order->order_id,
        ])->assertOk();

        $this->post(route('orders.balance-payment.billplz.store', ['orderId' => $order->order_id]))
            ->assertRedirect('https://www.billplz-sandbox.com/bills/bill-progress-session');

        $this->get(route('orders.dashboard', ['orderId' => $order->order_id]))
            ->assertNotFound();
    }

    public function test_balance_checkout_remains_blocked_without_an_order_access_session(): void
    {
        $order = $this->createApprovedOrder(1, '300.00', '50.00', '250.00');
        Http::preventStrayRequests();

        $this->post(route('orders.balance-payment.billplz.store', ['orderId' => $order->order_id]))
            ->assertNotFound();

        Http::assertNothingSent();
    }

    private function createApprovedOrder(int $packageCount, string $total, string $deposit, string $balance): Order
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => $packageCount,
            'side' => $packageCount === 1 ? 'LELAKI' : null,
            'customer_name' => 'Billplz Sandbox Customer',
            'customer_email' => 'billplz@example.test',
            'customer_phone' => '0123456789',
        ]);

        $order->update([
            'status' => 'DESIGN_APPROVED',
            'booking_payment_status' => 'PAID',
        ]);
        app(GenerateCustomerReferenceService::class)->generate($order);
        $order->pricingSnapshot()->create([
            'currency' => 'MYR',
            'subtotal' => $total,
            'postage_amount' => '0.00',
            'discount_amount' => '0.00',
            'total_amount' => $total,
            'booking_amount' => $deposit,
            'paid_amount' => $deposit,
            'outstanding_amount' => $balance,
            'calculation_snapshot' => [],
        ]);
        $order->payments()->create([
            'payment_type' => 'BOOKING_DEPOSIT',
            'provider' => 'MANUAL_QR',
            'amount' => $deposit,
            'currency' => 'MYR',
            'status' => 'PAID',
            'paid_at' => now(),
        ]);

        return $order->fresh();
    }

    private function lookupOrder(Order $order): TestResponse
    {
        $url = app(GenerateOrderAccessLinkService::class)->generate($order);
        $path = (string) parse_url($url, PHP_URL_PATH);
        $query = (string) parse_url($url, PHP_URL_QUERY);

        $this->get($query === '' ? $path : $path.'?'.$query)->assertRedirect();

        return $this->get(route('orders.dashboard', ['orderId' => $order->order_id]));
    }

    private function fakeBillCreation(string $billId, int $amountSen): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'www.billplz-sandbox.com/*' => Http::response([
                'id' => $billId,
                'collection_id' => 'sandbox-collection-001',
                'amount' => $amountSen,
                'url' => 'https://www.billplz-sandbox.com/bills/'.$billId,
            ], 200),
        ]);
    }

    private function signedPayload(array $payload): array
    {
        $parameters = $payload;
        uksort($parameters, static fn (string $left, string $right): int => strcasecmp($left, $right));
        $source = implode('|', array_map(
            static fn (string $key, mixed $value): string => $key.(string) $value,
            array_keys($parameters),
            array_values($parameters),
        ));
        $payload['x_signature'] = hash_hmac('sha256', $source, 'billplz-sandbox-signature');

        return $payload;
    }
}
