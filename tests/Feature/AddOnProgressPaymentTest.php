<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use App\Services\Orders\AddStaffOrderAddOnService;
use App\Services\Orders\CreateOrderService;
use App\Services\Payments\HandlePaymentCallbackService;
use App\Services\Payments\SynchronizeOrderFinancialsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AddOnProgressPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.url' => 'https://order.kingkadkahwin.com',
            'services.billplz.enabled' => true,
            'services.billplz.duitnow_qr_enabled' => true,
            'services.billplz.secret_key' => 'test-secret',
            'services.billplz.collection_id' => 'test-collection',
            'services.billplz.base_url' => 'https://www.billplz-sandbox.com/api',
        ]);
    }

    #[DataProvider('paymentMethods')]
    public function test_printed_order_can_pay_added_hanger_from_progress_without_rewinding_status(string $method, string $suffix): void
    {
        $order = $this->printedOrder();
        $this->addHanger($order);
        Http::preventStrayRequests();
        Http::fake(['www.billplz-sandbox.com/*' => Http::response([
            'id' => 'hanger-bill', 'collection_id' => 'test-collection', 'amount' => 1000,
            'url' => 'https://www.billplz-sandbox.com/bills/hanger-bill',
        ])]);

        $this->get(route('public.orders.progress', ['order_id' => $order->order_id]))
            ->assertSee('Printing Completed')
            ->assertSee('Pay remaining balance · RM 10.00 · Online Transfer')
            ->assertDontSee('Pay remaining balance · RM 10.00 · DuitNow QR')
            ->assertDontSee('Full payment confirmed')
            ->assertDontSee('customer-service-button', false);
        $this->post(route('orders.balance-payment.billplz.store', ['orderId' => $order->order_id]), [
            'payment_method' => $method, 'amount' => '0.01',
        ])->assertRedirect('https://www.billplz-sandbox.com/bills/hanger-bill'.$suffix);
        $payment = $order->payments()->where('provider_reference', 'hanger-bill')->sole();
        $this->assertSame('10.00', $payment->amount);
        $this->assertTrue($payment->metadata['preserve_workflow_status']);
        $this->assertSame('PRINTED', $order->fresh()->status);
        Http::assertSent(fn ($request): bool => (int) $request->data()['amount'] === 1000);
        Http::assertSentCount(1);

        config([
            'queue.default' => 'sync',
            'services.wabot.progress_notifications.enabled' => true,
            'services.wabot.progress_notifications.public_url' => 'https://order.kingkadkahwin.com',
            'services.wabot.progress_notifications.templates.royalicious' => 'order_progress_update',
            'services.wabot.channels.royalicious.instance_id' => 'test-bot',
            'services.wabot.channels.royalicious.access_token' => 'test-token',
            'services.wabot.base_url' => 'https://wabot.example.test',
        ]);
        $order->updateQuietly(['wabot_channel' => 'royalicious']);
        Http::fake(['wabot.example.test/api/send' => Http::response(['status' => 'success'])]);

        app(HandlePaymentCallbackService::class)->handle([
            'provider' => 'BILLPLZ', 'provider_reference' => 'hanger-bill', 'status' => 'PAID', 'amount_sen' => 1000,
        ]);
        $this->assertSame('PRINTED', $order->fresh()->status);
        $this->assertSame('0.00', $order->pricingSnapshot()->value('outstanding_amount'));
        $this->assertDatabaseHas('wabot_message_logs', [
            'payment_transaction_id' => $payment->id,
            'message_type' => 'ORDER_PROGRESS_ADDON_PAYMENT_COMPLETE',
            'status' => 'ACCEPTED',
        ]);
        $this->assertSame('198.00', $order->invoice()->value('amount_paid'));
        $this->get(route('public.orders.progress', ['order_id' => $order->order_id]))
            ->assertDontSee('Pay remaining balance');
    }

    public static function paymentMethods(): array
    {
        return [['BILLPLZ', ''], ['DUITNOW_QR', '?auto_submit=true']];
    }

    public function test_signed_progress_checkout_survives_a_lost_proofing_session(): void
    {
        $order = $this->printedOrder();
        $this->addHanger($order);
        Http::preventStrayRequests();
        Http::fake(['www.billplz-sandbox.com/*' => Http::response([
            'id' => 'signed-progress-bill', 'collection_id' => 'test-collection', 'amount' => 1000,
            'url' => 'https://www.billplz-sandbox.com/bills/signed-progress-bill',
        ])]);

        $progress = $this->get(route('public.orders.progress', ['order_id' => $order->order_id]));
        $progress->assertOk()->assertSee('signature=', false);
        $this->assertSame(1, preg_match('/<form method="POST" action="([^"]*balance-payment\/billplz[^"]*)">/', $progress->getContent(), $matches));
        $checkoutUrl = html_entity_decode($matches[1], ENT_QUOTES);

        $this->flushSession()
            ->post(route('orders.balance-payment.billplz.store', ['orderId' => $order->order_id]), ['payment_method' => 'BILLPLZ'])
            ->assertNotFound();

        $this->post($checkoutUrl.'&invalid=1', ['payment_method' => 'BILLPLZ'])
            ->assertNotFound();

        $this->post($checkoutUrl, ['payment_method' => 'BILLPLZ'])
            ->assertRedirect('https://www.billplz-sandbox.com/bills/signed-progress-bill');

        $this->assertSame('10.00', $order->payments()->where('provider_reference', 'signed-progress-bill')->value('amount'));
        Http::assertSentCount(1);
    }

    public function test_expired_signed_checkout_returns_to_progress_with_a_new_payment_link(): void
    {
        $order = $this->printedOrder();
        $this->addHanger($order);
        Http::preventStrayRequests();
        Http::fake(['www.billplz-sandbox.com/*' => Http::response([
            'id' => 'fresh-progress-bill', 'collection_id' => 'test-collection', 'amount' => 1000,
            'url' => 'https://www.billplz-sandbox.com/bills/fresh-progress-bill',
        ])]);

        $progress = $this->get(route('public.orders.progress', ['order_id' => $order->order_id]));
        $this->assertSame(1, preg_match('/<form method="POST" action="([^"]*balance-payment\/billplz[^"]*)">/', $progress->getContent(), $matches));
        $expiredCheckoutUrl = html_entity_decode($matches[1], ENT_QUOTES);

        $this->travel(3)->hours();
        $this->flushSession()
            ->post($expiredCheckoutUrl, ['payment_method' => 'BILLPLZ'])
            ->assertRedirect(route('public.orders.progress', ['order_id' => $order->order_id]))
            ->assertSessionHas('balance_payment_expired');

        Http::assertNothingSent();
        $this->assertDatabaseCount('payment_transactions', 2);

        $freshProgress = $this->get(route('public.orders.progress', ['order_id' => $order->order_id]));
        $freshProgress->assertOk()->assertSee('Your payment link expired. Please use the new payment button below.');
        $this->assertSame(1, preg_match('/<form method="POST" action="([^"]*balance-payment\/billplz[^"]*)">/', $freshProgress->getContent(), $freshMatches));
        $freshCheckoutUrl = html_entity_decode($freshMatches[1], ENT_QUOTES);
        $this->assertNotSame($expiredCheckoutUrl, $freshCheckoutUrl);

        $this->post($freshCheckoutUrl, ['payment_method' => 'BILLPLZ'])
            ->assertRedirect('https://www.billplz-sandbox.com/bills/fresh-progress-bill');
    }

    public function test_printed_order_resumes_its_existing_gateway_payment_without_creating_another(): void
    {
        $order = $this->printedOrder();
        $this->addHanger($order);
        $order->payments()->create([
            'payment_type' => 'BALANCE', 'provider' => 'BILLPLZ', 'amount' => '10.00',
            'currency' => 'MYR', 'status' => 'PENDING', 'public_reference' => Str::random(48),
            'metadata' => ['billplz' => ['checkout_url' => 'https://www.billplz-sandbox.com/bills/pending-hanger', 'payment_method' => 'BILLPLZ']],
        ]);
        Http::preventStrayRequests();

        $this->get(route('public.orders.progress', ['order_id' => $order->order_id]))
            ->assertSee('Pay remaining balance · RM 10.00 · Online Transfer')
            ->assertDontSee('Pay remaining balance · RM 10.00 · DuitNow QR')
            ->assertDontSee('Continue payment');
        $this->post(route('orders.balance-payment.billplz.store', ['orderId' => $order->order_id]))
            ->assertRedirect('https://www.billplz-sandbox.com/bills/pending-hanger');
        $this->assertSame(3, $order->payments()->count());
        Http::assertNothingSent();
    }

    public function test_pending_manual_payment_shows_pending_message_without_another_checkout(): void
    {
        $order = $this->printedOrder();
        $this->addHanger($order);
        $order->payments()->create([
            'payment_type' => 'BALANCE', 'provider' => 'MANUAL_QR', 'amount' => '10.00', 'currency' => 'MYR', 'status' => 'PENDING',
        ]);

        $this->get(route('public.orders.progress', ['order_id' => $order->order_id]))
            ->assertSee('Balance payment pending')
            ->assertDontSee('Pay remaining balance')
            ->assertDontSee('Continue payment');
    }

    public function test_order_with_no_balance_or_closed_status_does_not_show_checkout(): void
    {
        $order = $this->printedOrder();
        $this->get(route('public.orders.progress', ['order_id' => $order->order_id]))
            ->assertDontSee('Pay remaining balance')
            ->assertDontSee('Action required: pay the remaining balance');
        $this->addHanger($order);
        $order->update(['status' => 'CANCELLED']);

        $this->get(route('public.orders.progress', ['order_id' => $order->order_id]))
            ->assertDontSee('Pay remaining balance')
            ->assertDontSee('Action required: pay the remaining balance');
    }

    public function test_gateway_disabled_does_not_offer_checkout(): void
    {
        $order = $this->printedOrder();
        $this->addHanger($order);
        config(['services.billplz.enabled' => false]);

        $this->get(route('public.orders.progress', ['order_id' => $order->order_id]))
            ->assertSee('RM 10.00')
            ->assertDontSee('Pay remaining balance');
    }

    #[DataProvider('paymentMethods')]
    public function test_checkout_replaces_the_old_bill_with_one_combined_payment(string $method, string $suffix): void
    {
        $order = $this->pendingBalanceWithAddOn();
        Http::preventStrayRequests();
        Http::fake([
            'www.billplz-sandbox.com/api/v3/bills/original-balance' => Http::sequence()
                ->push($this->oldBillStatus('due'))->push([], 200),
            'www.billplz-sandbox.com/api/v3/bills' => Http::response([
                'id' => 'combined-bill', 'collection_id' => 'test-collection', 'amount' => 14800,
                'url' => 'https://www.billplz-sandbox.com/bills/combined-bill',
            ]),
        ]);

        $this->get(route('public.orders.progress', ['order_id' => $order->order_id]))
            ->assertSee('Pay remaining balance · RM 148.00 · Online Transfer')
            ->assertDontSee('Pay remaining balance · RM 148.00 · DuitNow QR')
            ->assertDontSee('Continue payment')
            ->assertDontSee('additional Add-On balance will be available');
        $this->post(route('orders.balance-payment.billplz.store', ['orderId' => $order->order_id]), ['payment_method' => $method, 'amount' => '0.01'])
            ->assertRedirect('https://www.billplz-sandbox.com/bills/combined-bill'.$suffix);

        $old = $order->payments()->where('provider_reference', 'original-balance')->sole();
        $this->assertSame('138.00', $old->amount);
        $this->assertSame('FAILED', $old->status);
        $this->assertSame('SUPERSEDED', data_get($old->metadata, 'billplz.checkout_status'));
        $this->assertSame('148.00', $order->payments()->where('provider_reference', 'combined-bill')->value('amount'));
        Http::assertSent(fn ($request): bool => $request->method() === 'DELETE' && str_ends_with($request->url(), '/original-balance'));
        Http::assertSent(fn ($request): bool => $request->method() === 'POST' && (int) $request->data()['amount'] === 14800);
        $this->assertSame('148.00', $order->invoice()->value('balance_due'));
        $this->post(route('orders.balance-payment.billplz.store', ['orderId' => $order->order_id]), ['payment_method' => $method])
            ->assertRedirect('https://www.billplz-sandbox.com/bills/combined-bill'.$suffix);
        Http::assertSentCount(3);

        app(HandlePaymentCallbackService::class)->handle(['provider' => 'BILLPLZ', 'provider_reference' => 'combined-bill', 'status' => 'PAID', 'amount_sen' => 14800]);
        $this->assertSame('0.00', $order->invoice()->value('balance_due'));
        $this->assertSame('198.00', $order->invoice()->value('amount_paid'));
    }

    public function test_cancellation_failure_does_not_create_another_bill(): void
    {
        $order = $this->pendingBalanceWithAddOn();
        Http::preventStrayRequests();
        Http::fake([
            'www.billplz-sandbox.com/api/v3/bills/original-balance' => Http::sequence()
                ->push($this->oldBillStatus('due'))->push([], 422),
        ]);
        $this->get(route('public.orders.progress', ['order_id' => $order->order_id]));

        $this->post(route('orders.balance-payment.billplz.store', ['orderId' => $order->order_id]))
            ->assertSessionHasErrors('billplz');

        Http::assertSentCount(2);
        $this->assertSame(2, $order->payments()->count());
        $this->assertSame('PENDING', $order->payments()->where('provider_reference', 'original-balance')->value('status'));
        $this->assertSame('148.00', $order->invoice()->value('balance_due'));
    }

    public function test_payment_received_before_replacement_is_deducted_from_the_combined_total(): void
    {
        $order = $this->pendingBalanceWithAddOn();
        Http::preventStrayRequests();
        Http::fake([
            'www.billplz-sandbox.com/api/v3/bills/original-balance' => Http::response($this->oldBillStatus('paid')),
            'www.billplz-sandbox.com/api/v3/bills' => Http::response([
                'id' => 'remaining-addon', 'collection_id' => 'test-collection', 'amount' => 1000,
                'url' => 'https://www.billplz-sandbox.com/bills/remaining-addon',
            ]),
        ]);
        $this->get(route('public.orders.progress', ['order_id' => $order->order_id]));

        $this->post(route('orders.balance-payment.billplz.store', ['orderId' => $order->order_id]))
            ->assertRedirect('https://www.billplz-sandbox.com/bills/remaining-addon');

        $this->assertSame('PAID', $order->payments()->where('provider_reference', 'original-balance')->value('status'));
        $this->assertSame('10.00', $order->payments()->where('provider_reference', 'remaining-addon')->value('amount'));
        $this->assertSame('188.00', $order->invoice()->value('amount_paid'));
        Http::assertSentCount(2);
        Http::assertNotSent(fn ($request): bool => $request->method() === 'DELETE');
    }

    public function test_switching_payment_method_replaces_the_unpaid_bill_without_changing_the_balance(): void
    {
        $order = $this->pendingBalanceWithAddOn();
        $order->payments()->where('provider_reference', 'original-balance')->update(['amount' => '148.00']);
        $bill = $this->oldBillStatus('due');
        $bill['amount'] = 14800;
        Http::preventStrayRequests();
        Http::fake([
            'www.billplz-sandbox.com/api/v3/bills/original-balance' => Http::sequence()->push($bill)->push([], 200),
            'www.billplz-sandbox.com/api/v3/bills' => Http::response([
                'id' => 'switched-qr', 'collection_id' => 'test-collection', 'amount' => 14800,
                'url' => 'https://www.billplz-sandbox.com/bills/switched-qr',
            ]),
        ]);
        $this->get(route('public.orders.progress', ['order_id' => $order->order_id]));

        $this->post(route('orders.balance-payment.billplz.store', ['orderId' => $order->order_id]), ['payment_method' => 'DUITNOW_QR'])
            ->assertRedirect('https://www.billplz-sandbox.com/bills/switched-qr?auto_submit=true');

        $this->assertSame(1, $order->payments()->where('status', 'PENDING')->count());
        $this->assertSame('148.00', $order->invoice()->value('balance_due'));
        Http::assertSentCount(3);
    }

    private function pendingBalanceWithAddOn(): Order
    {
        $order = $this->printedOrder();
        $order->update(['status' => 'BALANCE_PENDING']);
        $order->payments()->where('payment_type', 'BALANCE')->sole()->update([
            'provider' => 'BILLPLZ', 'provider_reference' => 'original-balance', 'status' => 'PENDING',
            'public_reference' => Str::random(48),
            'metadata' => ['billplz' => ['checkout_url' => 'https://www.billplz-sandbox.com/bills/original-balance', 'payment_method' => 'BILLPLZ']],
        ]);
        app(SynchronizeOrderFinancialsService::class)->synchronize($order);
        $this->addHanger($order);

        return $order->fresh();
    }

    /** @return array<string, mixed> */
    private function oldBillStatus(string $state): array
    {
        return [
            'id' => 'original-balance', 'collection_id' => 'test-collection', 'state' => $state,
            'paid' => $state === 'paid', 'amount' => 13800, 'paid_amount' => $state === 'paid' ? 13800 : 0,
        ];
    }

    private function addHanger(Order $order): void
    {
        $cs = User::factory()->create(['role' => User::ROLE_OM, 'is_active' => true]);
        app(AddStaffOrderAddOnService::class)->add($order, $cs, 'WOODEN_HANGER_ENGRAVED', 1, null, (string) Str::uuid());
    }

    private function printedOrder(): Order
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1, 'side' => 'LELAKI', 'package_type' => 'PUTERI_MANIS',
            'customer_name' => 'Progress Customer', 'customer_email' => 'progress@example.test', 'customer_phone' => '0123456789',
        ]);
        $order->forceFill(['status' => 'PRINTED', 'booking_payment_status' => 'PAID', 'card_quantity' => 200])->save();
        $order->packageSides()->update(['card_quantity' => 200]);
        $order->pricingSnapshot()->create([
            'currency' => 'MYR', 'subtotal' => '188.00', 'total_amount' => '188.00',
            'booking_amount' => '50.00', 'paid_amount' => '188.00', 'outstanding_amount' => '0.00', 'calculation_snapshot' => [],
        ]);
        $order->payments()->create(['payment_type' => 'BOOKING_DEPOSIT', 'provider' => 'TEST', 'amount' => '50.00', 'currency' => 'MYR', 'status' => 'PAID']);
        $order->payments()->create(['payment_type' => 'BALANCE', 'provider' => 'TEST', 'amount' => '138.00', 'currency' => 'MYR', 'status' => 'PAID']);
        app(SynchronizeOrderFinancialsService::class)->synchronize($order);

        return $order->fresh();
    }
}
