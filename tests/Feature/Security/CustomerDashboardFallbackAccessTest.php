<?php

namespace Tests\Feature\Security;

use App\Services\Orders\CreateOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CustomerDashboardFallbackAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_verified_customer_can_save_an_unpaid_brand_draft_without_confirming_it(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'package_type' => 'PUTERI_MANIS',
            'source' => 'WABOT',
            'wabot_channel' => 'royalicious',
            'customer_phone' => '60123456789',
        ]);
        $order->update(['customer_reference' => 'RYL261230-001']);
        config()->set('services.billplz.secret_key', 'test-secret');
        config()->set('services.billplz.collection_id', 'test-collection');
        config()->set('services.billplz.base_url', 'https://www.billplz.com/api');
        Http::fake(['https://www.billplz.com/api/v3/bills/TestBill' => Http::response([
            'id' => 'TestBill', 'collection_id' => 'test-collection', 'state' => 'due',
            'paid' => false, 'amount' => 5000, 'paid_amount' => 0,
        ])]);
        $payment = $order->payments()->create([
            'payment_type' => 'BOOKING_DEPOSIT', 'provider' => 'BILLPLZ',
            'provider_reference' => 'TestBill', 'public_reference' => 'test-booking-reference',
            'amount' => '50.00', 'currency' => 'MYR', 'status' => 'PENDING',
            'metadata' => ['billplz' => ['checkout_url' => 'https://www.billplz.com/bills/TestBill']],
        ]);

        $this->get(route('payments.booking.return', ['reference' => $payment->public_reference]))
            ->assertOk()->assertSee('Royalicious')->assertSee('Continue to Billplz')
            ->assertSee('https://www.billplz.com/bills/TestBill');

        $this->get(route('orders.dashboard', ['orderId' => $order->order_id]))
            ->assertRedirect(route('orders.access.create', ['order_id' => $order->order_id]));
        $this->post(route('brand-pages.royalicious.access.store'), [
            'customer_reference' => 'RYL261230-001',
            'customer_phone' => '0199999999',
        ])->assertSessionHasErrors('customer_reference');
        $this->post(route('brand-pages.cetaking.access.store'), [
            'customer_reference' => 'RYL261230-001',
            'customer_phone' => '012-345 6789',
        ])->assertSessionHasErrors('customer_reference');

        $this->post(route('brand-pages.royalicious.access.store'), [
            'customer_reference' => 'RYL261230-001',
            'customer_phone' => '012-345 6789',
        ])->assertRedirect(route('orders.dashboard', ['orderId' => $order->order_id]));

        $this->get(route('orders.dashboard', ['orderId' => $order->order_id]))
            ->assertOk()->assertSee('Booking payment is pending')->assertSee('single_package_side', false)
            ->assertSee('Check booking payment')->assertDontSee('View Order Summary & Continue');
        $this->get(route('brand-pages.royalicious.home'))
            ->assertOk()->assertSee('Booking payment pending')->assertSee('Complete Order Details');
        $this->postJson(route('orders.draft.update', ['orderId' => $order->order_id]), [
            'single_package_side' => 'LELAKI',
            'couple' => ['groom_name' => 'Test Groom', 'bride_name' => 'Test Bride'],
        ])->assertOk()->assertJson(['saved' => true]);

        $this->assertDatabaseHas('order_couples', ['order_id' => $order->id, 'groom_name' => 'Test Groom']);
        $this->assertSame('PENDING', $order->fresh()->booking_payment_status);
        $this->post(route('orders.confirm.store', ['orderId' => $order->order_id]), [
            'responsibility_acknowledged' => true,
            'post_confirmation_liability_acknowledged' => true,
        ])->assertNotFound();
        $this->post(route('orders.access.destroy', ['orderId' => $order->order_id]))
            ->assertRedirect(route('orders.access.create'));
        $this->get(route('orders.dashboard', ['orderId' => $order->order_id]))
            ->assertRedirect(route('orders.access.create', ['order_id' => $order->order_id]));
    }

    public function test_progress_link_prefills_the_order_id_on_the_branded_access_page(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_phone' => '60123456789',
        ]);

        $this->get(route('orders.access.create', ['order_id' => $order->order_id]))
            ->assertSee('Akses Tempahan Anda')
            ->assertSee('lang="ms"', false)
            ->assertSee('KingKadKahwin')
            ->assertSee('class="brand-customer-page"', false)
            ->assertSee('brand-order-access', false)
            ->assertSee('css/landing.css', false)
            ->assertSee('css/customer-theme.css', false)
            ->assertSee('css/customer-service.css', false)
            ->assertSee('css/customer-brand.css', false)
            ->assertSee('Beautiful cards, meaningful memories')
            ->assertSee('Back to Home')
            ->assertSee('Book Now')
            ->assertSee('Track Progress')
            ->assertSee('value="'.$order->order_id.'"', false)
            ->assertSee('Buka Halaman Tempahan')
            ->assertDontSee('validation.regex');
    }

    public function test_customer_can_establish_dashboard_session_with_order_id_and_normalized_phone(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 2,
            'package_type' => 'PUTERI_MANIS',
            'package_format' => 'SEPARATE',
            'first_event_side' => 'LELAKI',
            'customer_phone' => '60123456789',
        ]);
        $order->update(['booking_payment_status' => 'PAID']);

        $this->post(route('orders.access.store'), [
            'customer_reference' => strtolower($order->order_id),
            'customer_phone' => '012-345 6789',
        ])->assertRedirect(route('orders.dashboard', ['orderId' => $order->order_id]));

        $this->get(route('orders.dashboard', ['orderId' => $order->order_id]))
            ->assertSee('Order Progress', false);
        $this->assertDatabaseHas('customer_access_logs', [
            'order_id' => $order->id,
            'attempted_reference' => $order->order_id,
            'result' => 'SUCCESS',
        ]);
    }

    public function test_invalid_order_identifier_shows_a_malay_validation_message(): void
    {
        $this->from(route('orders.access.create'))
            ->post(route('orders.access.store'), [
                'customer_reference' => 'BUKAN-ID',
                'customer_phone' => '0123456789',
            ])
            ->assertRedirect(route('orders.access.create'))
            ->assertSessionHasErrors([
                'customer_reference' => 'Format ID tempahan atau rujukan pelanggan tidak sah.',
            ]);
    }

    public function test_customer_can_establish_dashboard_session_with_reference_and_normalized_phone(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_name' => 'Fallback Customer',
            'customer_phone' => '60123456789',
        ]);
        $order->update(['customer_reference' => 'KKK261014-001']);
        $order->update(['booking_payment_status' => 'PAID']);

        $this->post(route('orders.access.store'), [
            'customer_reference' => 'kkk261014-001',
            'customer_phone' => '012-345 6789',
        ])->assertRedirect(route('orders.dashboard', ['orderId' => $order->order_id]));

        $this->get(route('orders.dashboard', ['orderId' => $order->order_id]))->assertOk();
        $this->assertDatabaseHas('customer_access_logs', [
            'order_id' => $order->id,
            'result' => 'SUCCESS',
        ]);
        $this->assertDatabaseMissing('customer_access_logs', ['phone_fingerprint' => '60123456789']);
    }

    public function test_wrong_phone_is_generic_audited_and_temporarily_locked(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_name' => 'Fallback Customer',
            'customer_phone' => '60123456789',
        ]);
        $order->update(['customer_reference' => 'KKK261014-002']);

        foreach (range(1, 5) as $attempt) {
            $this->post(route('orders.access.store'), [
                'customer_reference' => 'KKK261014-002',
                'customer_phone' => '0199999999',
            ])->assertSessionHasErrors('customer_reference');
        }

        $this->post(route('orders.access.store'), [
            'customer_reference' => 'KKK261014-002',
            'customer_phone' => '0123456789',
        ])->assertSessionHasErrors('customer_reference');

        $this->assertDatabaseCount('customer_access_logs', 6);
        $this->assertDatabaseHas('customer_access_logs', ['result' => 'LOCKED']);
    }
}
