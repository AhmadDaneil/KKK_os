<?php

namespace Tests\Feature;

use App\Jobs\SendWabotBookingConfirmation;
use App\Models\Order;
use App\Models\PriceCatalogItem;
use App\Services\Orders\BuildOrderPricingService;
use App\Services\Orders\CreateOrderService;
use App\Services\Orders\GenerateOrderAccessLinkService;
use App\Services\Payments\HandlePaymentCallbackService;
use Database\Seeders\KkkPackagePriceCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BrandBookingTest extends TestCase
{
    use RefreshDatabase;

    public function test_brand_pages_keep_the_selected_brand_and_navigation(): void
    {
        config(['kingkadkahwin.brand_social.royalicious.instagram' => 'https://example.com/royalicious']);

        foreach (['royalicious' => 'Royalicious', 'destinasi-raja-sehari' => 'Destinasi Raja Sehari', 'cetaking' => 'Cetaking'] as $slug => $name) {
            $this->get('/'.$slug)->assertOk()->assertSee($name)
                ->assertSee(url('/'.$slug.'/akses-tempahan'), false)
                ->assertSee(url('/'.$slug.'/semak-progress'), false)
                ->assertSee(route('public.orders.brand-booking.create', ['brand' => $slug]), false)
                ->assertDontSee('puteri-manis-hangers.png', false);
            $this->get('/'.$slug.'/akses-tempahan')->assertOk()->assertSee($name)
                ->assertSee(url('/'.$slug.'/akses-tempahan'), false);
            $this->get('/'.$slug.'/semak-progress')->assertOk()->assertSee($name)
                ->assertSee(url('/'.$slug.'/semak-progress'), false);
            $this->from('/'.$slug.'/akses-tempahan')->post('/'.$slug.'/akses-tempahan', [])
                ->assertRedirect('/'.$slug.'/akses-tempahan');
            $this->from('/'.$slug.'/semak-progress')->post('/'.$slug.'/semak-progress', [])
                ->assertRedirect('/'.$slug.'/semak-progress');
        }

        $this->get('/royalicious')->assertSee('https://example.com/royalicious', false);
        $this->get('/cetaking')->assertDontSee('https://example.com/royalicious', false);
    }

    public function test_branded_order_access_and_progress_keep_the_order_brand(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'package_type' => 'PUTERI_MANIS',
            'side' => 'LELAKI',
            'customer_name' => 'Brand Customer',
            'customer_phone' => '0123456789',
            'wabot_channel' => 'royalicious',
        ]);

        $this->get('/royalicious/semak-progress?'.http_build_query(['order_id' => $order->order_id]))
            ->assertOk()->assertSee('Royalicious')->assertSee(url('/royalicious/semak-progress'), false);
        $this->post('/cetaking/akses-tempahan', [
            'customer_reference' => $order->order_id,
            'customer_phone' => '0123456789',
        ])->assertSessionHasErrors('customer_reference');
        $this->get(app(GenerateOrderAccessLinkService::class)->generate($order))->assertRedirect();
        $this->get(route('orders.dashboard', ['orderId' => $order->order_id]))
            ->assertOk()->assertSee('Royalicious')->assertSee(url('/royalicious'), false)
            ->assertSee(url('/royalicious/semak-progress'), false);
    }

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

        $this->get('/?brand='.$brand)->assertOk()
            ->assertSee(route('public.orders.brand-booking.create', ['brand' => $brand]), false)
            ->assertSee(route('public.orders.progress'), false);
        $this->get('/')->assertOk()
            ->assertSee(route('public.orders.brand-booking.create', ['brand' => $brand]), false);
        $this->get('/tempahan/'.$brand)->assertOk()->assertSee($name)
            ->assertSee($prefix)->assertSee('Test payment environment');
        $this->assertDatabaseCount('orders', 0);
        $this->submitBooking($brand, [
            ...$this->payload(), 'brand' => 'cetaking', 'wabot_channel' => 'cetaking',
            'source' => 'TEST', 'amount' => '0.01',
        ])->assertRedirect('https://www.billplz-sandbox.com/bills/brand-booking-bill');
        $order = Order::query()->sole();
        $this->assertSame($brand, $order->wabot_channel);
        if ($brand === 'kingkadkahwin') {
            $this->assertStringStartsWith('KKK-', $order->order_id);
        }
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
        $payload = [...$this->payload(), 'package_count' => 2, 'two_package_quantities' => '100:100', 'package_format' => 'SEPARATE', 'first_event_side' => 'PEREMPUAN'];

        $this->submitBooking('royalicious', $payload)->assertRedirect();
        $this->submitBooking('royalicious', $payload)->assertRedirect();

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
            'package_count', 'package_type', 'payment_plan', 'customer_name', 'customer_email', 'customer_phone',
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

    public function test_kingkadkahwin_form_uses_six_fields_and_continues_directly_to_billplz(): void
    {
        $this->seed(KkkPackagePriceCatalogSeeder::class);
        Http::preventStrayRequests();
        Http::fake(['www.billplz-sandbox.com/*' => Http::response([
            'id' => 'kingkadkahwin-booking-bill', 'collection_id' => 'sandbox-collection',
            'amount' => 5000, 'url' => 'https://www.billplz-sandbox.com/bills/kingkadkahwin-booking-bill',
        ])]);

        $this->get('/tempahan/kingkadkahwin')
            ->assertOk()
            ->assertSeeInOrder([
                'Number of packages', 'Card package', 'Package side',
                'Customer name', 'Email', 'Phone number', 'Pay Deposit & Create Order →',
            ])
            ->assertDontSee('<select id="test-payment-plan"', false)
            ->assertDontSee('Card quantity');

        $this->post('/tempahan/kingkadkahwin', [
            'package_count' => 1,
            'package_type' => 'PUTERI_MANIS',
            'side' => 'PEREMPUAN',
            'customer_name' => 'Pelanggan Ujian',
            'customer_email' => 'test@example.com',
            'customer_phone' => '0123456789',
        ])->assertRedirect('https://www.billplz-sandbox.com/bills/kingkadkahwin-booking-bill');

        $order = Order::query()->sole();
        $this->assertStringStartsWith('KKK-', $order->order_id);
        $this->assertSame('DEPOSIT', $order->payment_plan);
        $this->assertSame('50.00', (string) $order->payments()->sole()->amount);
        Http::assertSentCount(1);
    }

    public function test_live_checkout_form_does_not_claim_to_use_sandbox(): void
    {
        config(['services.billplz.base_url' => 'https://www.billplz.com/api']);
        $this->get('/tempahan/royalicious')->assertOk()
            ->assertSee('Royalicious')->assertDontSee('Test payment environment')
            ->assertDontSee('Payments on this page are processed through Billplz Sandbox.');
    }

    #[DataProvider('paymentChoices')]
    public function test_latest_form_charges_catalog_price_and_saves_quantities(string $plan, int $count, string $amount, int $sen): void
    {
        $this->seed(KkkPackagePriceCatalogSeeder::class);
        Http::preventStrayRequests();
        Http::fake(['www.billplz-sandbox.com/*' => Http::response([
            'id' => 'quantity-bill', 'collection_id' => 'sandbox-collection', 'amount' => $sen,
            'url' => 'https://www.billplz-sandbox.com/bills/quantity-bill',
        ])]);
        $payload = [...$this->payload(), 'payment_plan' => $plan, 'package_count' => $count,
            'two_package_quantities' => '100:100', 'package_format' => 'FOLDED', 'first_event_side' => 'PEREMPUAN'];

        $this->get('/tempahan/royalicious')->assertOk()->assertDontSee('Card quantity')
            ->assertSee('Full card package payment')->assertDontSee('Whose event is first?');
        $this->submitBooking('royalicious', $payload)->assertRedirect('https://www.billplz-sandbox.com/bills/quantity-bill');
        $order = Order::query()->sole();
        $this->assertSame($plan, $order->payment_plan);
        $this->assertSame($count * 100, $order->card_quantity);
        $this->assertSame($amount, (string) $order->payments()->sole()->amount);
        $this->assertSame(100, $order->packageSides()->firstWhere('side', 'PEREMPUAN')->card_quantity);
        if ($count === 2) {
            $this->assertSame('FOLDED', $order->package_format);
            $this->assertSame('PEREMPUAN', $order->first_event_side);
            $this->assertSame(100, $order->packageSides()->firstWhere('side', 'LELAKI')->card_quantity);
        }
        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => (int) $request['amount'] === $sen);
        $quote = app(BuildOrderPricingService::class)->quote($order);
        $this->assertSame($amount, $quote['deposit_amount']);
    }

    public static function paymentChoices(): array
    {
        return [['DEPOSIT', 1, '50.00', 5000], ['FULL', 1, '148.00', 14800], ['DEPOSIT', 2, '100.00', 10000], ['FULL', 2, '188.00', 18800]];
    }

    public function test_unlisted_quantity_and_underpriced_deposit_never_create_a_payment(): void
    {
        $this->seed(KkkPackagePriceCatalogSeeder::class);
        PriceCatalogItem::query()->where('code', 'JELATA_CARD_30')->update(['unit_price' => '49.00']);
        Http::preventStrayRequests();
        $this->submitBooking('royalicious', [...$this->payload(), 'card_quantity' => 999999])
            ->assertSessionHasErrors('card_quantity');
        $this->submitBooking('royalicious', [...$this->payload(), 'package_type' => 'JELATA', 'card_quantity' => 30])
            ->assertSessionHasErrors('payment_plan');
        Http::assertNothingSent();
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_first_step_does_not_create_an_order_or_payment_and_second_step_requires_its_session(): void
    {
        Http::preventStrayRequests();
        $this->get('/tempahan/royalicious/kuantiti')->assertRedirect('/tempahan/royalicious');
        $this->post('/tempahan/royalicious/bayar', $this->payload())->assertRedirect('/tempahan/royalicious');
        $payload = $this->payload();
        unset($payload['card_quantity']);
        $this->post('/tempahan/royalicious', $payload)->assertRedirect('/tempahan/royalicious/kuantiti');
        $this->get('/tempahan/royalicious/kuantiti')->assertOk()->assertSee('Card quantity');
        $this->get('/tempahan/cetaking/kuantiti')->assertRedirect('/tempahan/cetaking');
        $this->assertDatabaseCount('orders', 0);
        Http::assertNothingSent();
        $this->travel(3)->hours();
        $this->post('/tempahan/royalicious/bayar', $this->payload())->assertRedirect('/tempahan/royalicious');
    }

    public function test_checkout_preserves_first_step_details_when_request_is_tampered_with(): void
    {
        $this->seed(KkkPackagePriceCatalogSeeder::class);
        Http::preventStrayRequests();
        Http::fake(['www.billplz-sandbox.com/*' => Http::response([
            'id' => 'protected-bill', 'collection_id' => 'sandbox-collection', 'amount' => 5000,
            'url' => 'https://www.billplz-sandbox.com/bills/protected-bill',
        ])]);
        $this->post('/tempahan/royalicious', $this->payload())->assertRedirect('/tempahan/royalicious/kuantiti');
        $this->post('/tempahan/royalicious/bayar', [
            'card_quantity' => 100, 'package_type' => 'JELATA', 'payment_plan' => 'FULL',
            'customer_email' => 'changed@example.com', 'wabot_channel' => 'cetaking',
        ])->assertRedirect('https://www.billplz-sandbox.com/bills/protected-bill');
        $order = Order::query()->sole();
        $this->assertSame('PUTERI_MANIS', $order->package_type);
        $this->assertSame('DEPOSIT', $order->payment_plan);
        $this->assertSame('test@example.com', $order->customer_email);
        $this->assertSame('royalicious', $order->wabot_channel);
        Http::assertSentCount(1);
    }

    public function test_brand_legal_pages_and_landing_links_use_the_selected_brand(): void
    {
        foreach (['royalicious' => 'Royalicious', 'destinasi-raja-sehari' => 'Destinasi Raja Sehari', 'cetaking' => 'Cetaking'] as $brand => $name) {
            $privacy = route("brand-pages.{$brand}.privacy");
            $terms = route("brand-pages.{$brand}.terms");
            $this->get(route("brand-pages.{$brand}.home"))->assertOk()->assertSee($privacy, false)->assertSee($terms, false);
            $this->get($privacy)->assertOk()->assertSee($name)->assertSee(route("brand-pages.{$brand}.home"), false);
            $this->get($terms)->assertOk()->assertSee($name)->assertSee($privacy, false);
        }
    }

    public function test_legal_pages_use_the_correct_brand_whatsapp_number(): void
    {
        foreach (['royalicious' => '601135623239', 'destinasi-raja-sehari' => '60177197596', 'cetaking' => '60175863239'] as $brand => $number) {
            foreach (['privacy', 'terms'] as $page) {
                $this->get(route("brand-pages.{$brand}.{$page}"))
                    ->assertOk()->assertSee('https://wa.me/'.$number, false)
                    ->assertDontSee('https://wa.me/601165656968', false);
            }
        }
        $this->get(route('public.privacy'))->assertOk()->assertSee(config('kingkadkahwin.social.whatsapp'), false);
        $this->get(route('public.terms'))->assertOk()->assertSee(config('kingkadkahwin.social.whatsapp'), false);
    }

    public function test_brand_landing_pages_share_the_kingkadkahwin_animated_promotions(): void
    {
        foreach (['royalicious' => 'Royalicious', 'destinasi-raja-sehari' => 'Destinasi Raja Sehari', 'cetaking' => 'Cetaking'] as $brand => $name) {
            $this->get(route("brand-pages.{$brand}.home"))
                ->assertOk()->assertSee($name)
                ->assertSee('images/landing/puteri-manis-pricing.png', false)
                ->assertSee('images/landing/puteri-manis-hangers.png', false)
                ->assertSee('images/landing/puteri-manis-exclusive-cheque.png', false)
                ->assertSee('images/landing/puteri-manis-alive-card-motion-video.png', false)
                ->assertSee('images/landing/puteri-manis-jelata.png', false)
                ->assertSee('card-runner-garden', false)->assertSee('card-runner-islamic', false);
        }
    }

    public function test_landing_brand_switches_explicitly_and_rejects_unknown_brands(): void
    {
        Http::preventStrayRequests();
        $this->get('/?brand=royalicious')->assertOk()
            ->assertSee(route('public.orders.brand-booking.create', ['brand' => 'royalicious']), false);
        $this->get('/?brand=cetaking')->assertOk()
            ->assertSee(route('public.orders.brand-booking.create', ['brand' => 'cetaking']), false);
        $this->get('/')->assertOk()
            ->assertSee(route('public.orders.brand-booking.create', ['brand' => 'cetaking']), false);
        $this->get('/?brand=unknown')->assertNotFound();
        $this->get('/?brand[]=royalicious')->assertNotFound();
        $this->assertDatabaseCount('orders', 0);
        Http::assertNothingSent();
    }

    private function submitBooking(string $brand, array $payload): TestResponse
    {
        if ($brand === 'kingkadkahwin') {
            return $this->post('/tempahan/'.$brand, $payload);
        }

        $this->post('/tempahan/'.$brand, $payload)->assertRedirect('/tempahan/'.$brand.'/kuantiti');

        return $this->post('/tempahan/'.$brand.'/bayar', $payload);
    }

    /** @return array<string, int|string> */
    private function payload(): array
    {
        return [
            'package_count' => 1, 'package_type' => 'PUTERI_MANIS', 'side' => 'PEREMPUAN',
            'payment_plan' => 'DEPOSIT', 'card_quantity' => 100,
            'customer_name' => 'Pelanggan Ujian', 'customer_email' => 'test@example.com',
            'customer_phone' => '0123456789',
        ];
    }
}
