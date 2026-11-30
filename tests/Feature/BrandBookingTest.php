<?php

namespace Tests\Feature;

use App\Jobs\SendWabotBookingConfirmation;
use App\Models\Order;
use App\Services\Payments\HandlePaymentCallbackService;
use Database\Seeders\KkkPackagePriceCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BrandBookingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.url' => 'https://order.kingkadkahwin.com',
            'services.billplz.enabled' => true,
            'services.billplz.secret_key' => 'sandbox-secret',
            'services.billplz.base_url' => 'https://www.billplz-sandbox.com/api',
            'services.billplz.collection_id' => 'sandbox-collection',
        ]);
    }

    #[DataProvider('brands')]
    public function test_brand_link_opens_its_form_and_creates_the_matching_paid_reference(string $brand, string $name, string $prefix, string $number): void
    {
        $this->seed(KkkPackagePriceCatalogSeeder::class);
        $this->travelTo(now()->setDate(2026, 11, 30)->setTime(10, 0));
        Http::preventStrayRequests();
        Http::fake(['www.billplz-sandbox.com/*' => Http::response([
            'id' => 'brand-booking-bill', 'collection_id' => 'sandbox-collection',
            'amount' => 5000, 'url' => 'https://www.billplz-sandbox.com/bills/brand-booking-bill',
        ])]);
        Queue::fake([SendWabotBookingConfirmation::class]);

        $this->get('/tempahan/'.$brand)->assertOk()->assertSee($name)
            ->assertSee($prefix)->assertSee('Test payment environment');
        $this->assertDatabaseCount('orders', 0);
        $this->post('/tempahan/'.$brand, [
            ...$this->payload(), 'brand' => 'cetaking', 'wabot_channel' => 'cetaking',
            'source' => 'TEST', 'payment_plan' => 'FULL', 'amount' => '0.01',
        ])->assertRedirect('https://www.billplz-sandbox.com/bills/brand-booking-bill');
        $order = Order::query()->sole();
        $this->assertSame($brand, $order->wabot_channel);
        $this->assertSame($number, $order->serving_phone_number);
        $this->assertSame('WABOT', $order->source);
        $this->assertSame('DEPOSIT', $order->payment_plan);
        $this->assertNull($order->customer_reference);
        $this->assertSame('50.00', (string) $order->payments()->sole()->amount);
        Http::assertSentCount(1);

        app(HandlePaymentCallbackService::class)->handle([
            'provider' => 'BILLPLZ', 'provider_reference' => 'brand-booking-bill',
            'status' => 'PAID', 'amount_sen' => 5000, 'paid_at' => now()->toIso8601String(),
            'provider_event_id' => 'brand-booking-paid',
        ]);

        $this->assertStringStartsWith($prefix.'261130-', $order->fresh()->displayCustomerReference());
        Queue::assertPushed(SendWabotBookingConfirmation::class);
    }

    public static function brands(): array
    {
        return [
            ['royalicious', 'Royalicious', 'RYL', '601135623239'],
            ['kingkadkahwin', 'KingKadKahwin', 'KKK', '601165656968'],
            ['destinasi-raja-sehari', 'Destinasi Raja Sehari', 'DRS', '60177197596'],
            ['cetaking', 'Cetaking', 'CK', '60175863239'],
        ];
    }

    public function test_repeated_submit_reuses_pending_order_and_bill_in_the_same_session(): void
    {
        $this->seed(KkkPackagePriceCatalogSeeder::class);
        Http::preventStrayRequests();
        Http::fake(['www.billplz-sandbox.com/*' => Http::response([
            'id' => 'reused-bill', 'collection_id' => 'sandbox-collection', 'amount' => 10000,
            'url' => 'https://www.billplz-sandbox.com/bills/reused-bill',
        ])]);
        $payload = [...$this->payload(), 'package_count' => 2];

        $this->post('/tempahan/royalicious', $payload)->assertRedirect();
        $this->post('/tempahan/royalicious', $payload)->assertRedirect();

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('payment_transactions', 1);
        $this->assertSame('100.00', (string) Order::query()->sole()->payments()->sole()->amount);
        Http::assertSentCount(1);
    }

    public function test_unknown_brand_and_invalid_form_never_create_an_order(): void
    {
        Http::preventStrayRequests();
        $this->get('/tempahan/unknown')->assertNotFound();
        $this->post('/tempahan/unknown', $this->payload())->assertNotFound();
        $this->post('/tempahan/royalicious', [])->assertSessionHasErrors([
            'package_count', 'package_type', 'customer_name', 'customer_email', 'customer_phone',
        ]);
        Http::assertNothingSent();
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_disabled_checkout_does_not_create_orders(): void
    {
        config(['services.billplz.enabled' => false]);
        Http::preventStrayRequests();
        $this->get('/tempahan/royalicious')->assertStatus(503);
        $this->post('/tempahan/royalicious', $this->payload())->assertStatus(503);
        Http::assertNothingSent();
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_live_checkout_form_does_not_claim_to_use_sandbox(): void
    {
        config(['services.billplz.base_url' => 'https://www.billplz.com/api']);
        $this->get('/tempahan/royalicious')->assertOk()
            ->assertSee('Royalicious')->assertDontSee('Test payment environment')
            ->assertDontSee('Payments on this page are processed through Billplz Sandbox.');
    }

    /** @return array<string, int|string> */
    private function payload(): array
    {
        return [
            'package_count' => 1, 'package_type' => 'PUTERI_MANIS', 'side' => 'PEREMPUAN',
            'customer_name' => 'Pelanggan Ujian', 'customer_email' => 'test@example.com',
            'customer_phone' => '0123456789',
        ];
    }
}
