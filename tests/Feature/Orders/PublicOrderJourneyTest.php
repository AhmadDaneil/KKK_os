<?php

namespace Tests\Feature\Orders;

use App\Models\Order;
use App\Services\Orders\CreateOrderService;
use App\Services\Orders\GenerateOrderAccessLinkService;
use Carbon\Carbon;
use Database\Seeders\KkkPackagePriceCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PublicOrderJourneyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(KkkPackagePriceCatalogSeeder::class);
        config()->set('app.url', 'https://order.kingkadkahwin.com');
        config()->set('services.billplz.enabled', true);
        config()->set('services.billplz.secret_key', 'sandbox-secret');
        config()->set('services.billplz.base_url', 'https://www.billplz-sandbox.com/api');
        config()->set('services.billplz.collection_id', 'sandbox-collection');
        Http::fake(['www.billplz-sandbox.com/*' => function ($request) {
            if (config('services.billplz.test_reject_create')) {
                return Http::response(['error' => ['type' => 'InvalidCollection']], 422);
            }

            $amount = (int) $request->data()['amount'];

            return Http::response([
                'id' => 'public-bill-'.uniqid(),
                'collection_id' => 'sandbox-collection',
                'amount' => $amount,
                'url' => 'https://www.billplz-sandbox.com/bills/public-checkout',
            ]);
        }]);
    }

    public function test_landing_page_links_to_order_and_progress_flows(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('KingKadKahwin')
            ->assertSee('Chat to Book')
            ->assertSee('Follow us')
            ->assertSee('Instagram')
            ->assertSee('Facebook')
            ->assertSee('WhatsApp')
            ->assertSee(route('public.orders.create'))
            ->assertSee(route('public.orders.progress'))
            ->assertDontSee('Complete Order Details');
    }

    public function test_kingkadkahwin_domain_routes_book_now_to_its_booking_form(): void
    {
        config()->set('services.billplz.base_url', 'https://www.billplz.com/api');
        $bookingUrl = 'https://order.kingkadkahwin.com/tempahan/kingkadkahwin';

        $this->get('https://order.kingkadkahwin.com/')
            ->assertOk()
            ->assertSee('<span>Book Now</span>', false)
            ->assertSee('href="'.$bookingUrl.'"', false);

        $this->get($bookingUrl)
            ->assertOk()
            ->assertSee('KKK');
    }

    public function test_kingkadkahwin_domain_keeps_its_booking_form_in_sandbox(): void
    {
        $bookingUrl = 'https://order.kingkadkahwin.com/tempahan/kingkadkahwin';

        $this->get('https://order.kingkadkahwin.com/')
            ->assertOk()
            ->assertSee('<span>Book Now</span>', false)
            ->assertSee('href="'.$bookingUrl.'"', false);
    }

    public function test_landing_page_displays_all_four_animated_card_examples(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('images/landing/card-nostalgia-ckn-008.jpg', false)
            ->assertSee('images/landing/card-desa-ckd-008.jpg', false)
            ->assertSee('images/landing/card-garden-purple.png', false)
            ->assertSee('images/landing/card-islamic-gold.png', false)
            ->assertSee('card-runner-garden', false)
            ->assertSee('card-runner-islamic', false);
    }

    public function test_landing_page_faq_questions_are_collapsed_by_default(): void
    {
        $this->get(route('home'))
            ->assertSee('<details><summary>How do payments work?</summary>', false)
            ->assertDontSee('<details open', false);
    }

    public function test_landing_page_renders_social_icons_without_floating_customer_support(): void
    {
        config()->set('kingkadkahwin.social.instagram', 'https://instagram.example/kkk');
        config()->set('kingkadkahwin.social.facebook', 'https://facebook.example/kkk');

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('social-instagram', false)
            ->assertSee('social-facebook', false)
            ->assertDontSee('social-whatsapp', false)
            ->assertDontSee('customer-service-button', false)
            ->assertSee('<svg', false);
    }

    public function test_progress_page_has_a_back_button_to_the_landing_page(): void
    {
        $this->get(route('public.orders.progress'))
            ->assertOk()
            ->assertSee('Back')
            ->assertSee('header-link nav-progress', false)
            ->assertSee('href="'.route('home').'"', false);
    }

    public function test_order_cta_goes_to_whatsapp_before_any_order_is_created(): void
    {
        $this->get(route('public.orders.create'))
            ->assertRedirectContains('https://wa.me/601165656968');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_each_brand_link_opens_its_own_whatsapp_account(): void
    {
        $channels = [
            'kingkadkahwin' => ['601165656968', 'KingKadKahwin'],
            'destinasi-raja-sehari' => ['60177197596', 'Destinasi Raja Sehari'],
            'cetaking' => ['60175863239', 'Cetaking'],
            'royalicious' => ['601135623239', 'Royalicious'],
        ];

        foreach ($channels as $slug => [$number, $brand]) {
            $url = route('public.orders.create.brand', ['brand' => $slug]);

            $this->get($url)
                ->assertRedirectContains('https://wa.me/'.$number)
                ->assertRedirectContains(rawurlencode('Hello '.$brand));
            $this->get($url.'?purpose=support')
                ->assertRedirectContains('https://wa.me/'.$number)
                ->assertRedirectContains(rawurlencode('Hello '.$brand));
        }

        $this->get(route('public.orders.create'))
            ->assertRedirectContains('https://wa.me/601165656968');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_unknown_brand_link_returns_not_found_without_creating_an_order(): void
    {
        $this->get('/tempah/unknown-brand')->assertNotFound();

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_unpaid_draft_cannot_be_opened_from_the_landing_page(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_name' => 'Draft Resume Customer',
            'customer_email' => 'draft@example.com',
            'customer_phone' => '0123456789',
        ]);

        $this->get(route('public.orders.create'))
            ->assertRedirectContains('https://wa.me/');
        $this->get(route('orders.dashboard', ['orderId' => $order->order_id]))->assertNotFound();
    }

    public function test_public_order_form_can_no_longer_create_a_booking(): void
    {
        $this->post('/tempah', [
            'package_count' => 1,
            'package_type' => 'PUTERI_MANIS',
            'side' => 'LELAKI',
            'customer_name' => 'Pelanggan Baharu',
            'customer_email' => 'pelanggan@example.com',
            'customer_phone' => '0123456789',
        ])->assertStatus(405);

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_public_order_form_cannot_create_two_package_booking(): void
    {
        $this->post('/tempah', [
            'package_count' => 2,
            'package_type' => 'PUTERI_MANIS',
            'package_format' => 'FOLDED',
            'first_event_side' => 'PEREMPUAN',
            'customer_name' => 'Dua Majlis',
            'customer_email' => 'dua@example.com',
            'customer_phone' => '0122222222',
        ])->assertStatus(405);

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_sandbox_booking_page_remains_accessible_after_repeated_views(): void
    {
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $this->get(route('public.orders.test.create'));
        }

        $this->get(route('public.orders.test.create'))
            ->assertOk()
            ->assertSee('Bilangan pakej');
    }

    public function test_sandbox_order_rejects_folded_cards_before_starting_payment(): void
    {
        Http::preventStrayRequests();

        $this->post(route('public.orders.test.store'), [
            'package_count' => 2,
            'package_type' => 'PUTERI_MANIS',
            'package_format' => 'FOLDED',
            'first_event_side' => 'PEREMPUAN',
            'customer_name' => 'Folded Sandbox Customer',
            'customer_email' => 'folded@example.test',
            'customer_phone' => '0123456789',
        ])->assertSessionHasErrors([
            'package_format' => 'The selected package format is invalid.',
        ]);

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payment_transactions', 0);
        Http::assertNothingSent();
    }

    public function test_sandbox_booking_without_payment_plan_opens_payment_page(): void
    {
        Http::preventStrayRequests();

        $this->post(route('public.orders.test.store'), [
            'package_count' => 1,
            'side' => 'LELAKI',
            'package_type' => 'PUTERI_MANIS',
            'customer_name' => 'Sandbox Customer',
            'customer_email' => 'sandbox@example.test',
            'customer_phone' => '0123456789',
        ])->assertRedirect('https://www.billplz-sandbox.com/bills/public-checkout')
            ->assertSessionHasNoErrors();

        $this->assertSame('DEPOSIT', Order::query()->sole()->payment_plan);
        $this->assertDatabaseCount('payment_transactions', 1);
        Http::assertSentCount(1);
    }

    public function test_sandbox_two_package_order_defaults_to_separate_packages_without_a_format_selection(): void
    {
        Http::preventStrayRequests();
        $this->get(route('public.orders.test.create'))
            ->assertDontSee('<option value="FOLDED"', false)
            ->assertDontSee('<select id="test-package-format"', false)
            ->assertSee('name="package_format" type="hidden" value="SEPARATE"', false);

        $this->post(route('public.orders.test.store'), [
            'package_count' => 2,
            'package_type' => 'PUTERI_MANIS',
            'first_event_side' => 'PEREMPUAN',
            'customer_name' => 'Separate Sandbox Customer',
            'customer_email' => 'separate@example.test',
            'customer_phone' => '0123456789',
        ])->assertRedirect('https://www.billplz-sandbox.com/bills/public-checkout')
            ->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame('SEPARATE', $order->package_format);
        $this->assertSame(2, $order->packageSides()->count());
        $this->assertDatabaseCount('payment_transactions', 1);
        Http::assertSentCount(1);
    }

    public function test_progress_lookup_shows_public_status_without_customer_details(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_name' => 'Nama Sulit',
            'customer_email' => 'sulit@example.com',
            'customer_phone' => '0199999999',
        ]);

        $order->update(['status' => 'DESIGN_IN_PROGRESS', 'booking_payment_status' => 'PAID']);

        $this->post(route('public.orders.progress.lookup'), [
            'order_id' => strtolower($order->order_id),
            'customer_phone' => $order->customer_phone,
        ])
            ->assertOk()
            ->assertSee($order->order_id)
            ->assertSee('50%')
            ->assertSee('Design in Progress')
            ->assertDontSee('Nama Sulit')
            ->assertDontSee('sulit@example.com')
            ->assertDontSee('0199999999');
    }

    public function test_approved_design_progress_hides_redundant_status_copy(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_phone' => '0123456789',
        ]);
        $order->update(['status' => 'DESIGN_APPROVED', 'booking_payment_status' => 'PAID']);

        $this->post(route('public.orders.progress.lookup'), [
            'order_id' => $order->order_id,
        ])
            ->assertOk()
            ->assertSee('70%')
            ->assertSee('Balance payment after design approval')
            ->assertDontSee('Hasil Design Diluluskan')
            ->assertDontSee('The design has been approved internally.');
    }

    public function test_printed_order_shows_completed_printing_progress(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_phone' => '0123456789',
        ]);
        $order->update(['status' => 'PRINTED', 'booking_payment_status' => 'PAID']);

        $response = $this->post(route('public.orders.progress.lookup'), [
            'order_id' => $order->order_id,
            'customer_phone' => $order->customer_phone,
        ])
            ->assertOk()
            ->assertSee('88%')
            ->assertSee('Printing Completed')
            ->assertSee('Printing is complete and your order will proceed to packing.');

        $this->assertSame(
            1,
            preg_match(
                '/<li class="is-complete"[^>]*>\\s*<span class="order-lifecycle-marker"[^>]*>✓<\\/span>\\s*<strong>Printing<\\/strong>/s',
                $response->getContent(),
            ),
        );
    }

    public function test_printing_progress_shows_working_days_without_a_design_stage(): void
    {
        $this->travelTo(Carbon::parse('2026-11-06 12:00:00'));
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_phone' => '0123456789',
        ]);
        $order->update(['status' => 'PRINTING', 'booking_payment_status' => 'PAID']);
        $order->payments()->create([
            'payment_type' => 'BALANCE',
            'provider' => 'TEST',
            'amount' => '100.00',
            'currency' => 'MYR',
            'status' => 'PAID',
            'paid_at' => '2026-11-02 09:00:00',
        ]);

        $this->post(route('public.orders.progress.lookup'), ['order_id' => $order->order_id])
            ->assertSee('Printing progress')
            ->assertSee('Working day 5')
            ->assertSee('aria-valuenow="5"', false)
            ->assertSee('style="left: 36%"', false)
            ->assertDontSee('<strong>Design</strong>', false);
    }

    public function test_printing_order_opens_proofing_without_granting_private_dashboard_access(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_phone' => '0123456789',
        ]);
        $order->update(['status' => 'PRINTING', 'booking_payment_status' => 'PAID']);

        $progress = $this->post(route('public.orders.progress.lookup'), [
            'order_id' => $order->order_id,
        ])
            ->assertOk()
            ->assertSee('View progress')
            ->assertSee('signature=', false);

        $this->assertSame(
            1,
            preg_match('/href="([^"]+)"[^>]*>\s*View progress/', $progress->getContent(), $proofingLink),
        );
        $proofingUrl = html_entity_decode($proofingLink[1], ENT_QUOTES);

        $this->flushSession()
            ->get($proofingUrl)
            ->assertOk()
            ->assertSee('Customer proofing')
            ->assertSee($order->order_id)
            ->assertSee('No proof has been shared yet');

        $this->get(route('public.orders.proofing', ['orderId' => $order->order_id]))
            ->assertNotFound();

        $this->get(route('orders.dashboard', ['orderId' => $order->order_id]))
            ->assertNotFound();
    }

    public function test_expired_signed_proofing_link_is_rejected(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_phone' => '0123456789',
        ]);
        $order->update(['status' => 'PRINTING', 'booking_payment_status' => 'PAID']);
        $expiredUrl = URL::temporarySignedRoute(
            'public.orders.proofing',
            now()->subMinute(),
            ['orderId' => $order->order_id],
            false,
        );

        $this->flushSession()
            ->get($expiredUrl)
            ->assertNotFound();
    }

    public function test_customer_with_an_active_two_package_session_can_open_progress_directly(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 2,
            'package_type' => 'PUTERI_MANIS',
            'package_format' => 'SEPARATE',
            'first_event_side' => 'LELAKI',
            'customer_phone' => '0123456789',
        ]);
        $order->update(['status' => 'COMPLETED', 'booking_payment_status' => 'PAID']);

        $secureLink = app(GenerateOrderAccessLinkService::class)->generate($order);
        $this->get($secureLink)
            ->assertRedirect(route('orders.dashboard', ['orderId' => $order->order_id]));

        $this->post(route('public.orders.progress.lookup'), [
            'order_id' => $order->order_id,
        ])
            ->assertOk()
            ->assertSee('View progress')
            ->assertSee('signature=', false);

        $this->get(route('public.orders.proofing', ['orderId' => $order->order_id]))
            ->assertOk()
            ->assertSee($order->order_id);
    }

    public function test_proofing_page_cannot_be_opened_without_a_progress_lookup_session(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_phone' => '0123456789',
        ]);
        $order->update(['status' => 'PRINTING', 'booking_payment_status' => 'PAID']);

        $this->get(route('public.orders.proofing', ['orderId' => $order->order_id]))
            ->assertNotFound();
    }

    public function test_unknown_order_id_returns_a_clear_error(): void
    {
        $this->from(route('public.orders.progress'))
            ->post(route('public.orders.progress.lookup'), [
                'order_id' => 'KKK-260917-9999',
                'customer_phone' => '0123456789',
            ])
            ->assertRedirect(route('public.orders.progress'))
            ->assertSessionHasErrors('order_id');
    }

    public function test_public_progress_does_not_expose_private_artwork_link(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_name' => 'Customer Artwork',
            'customer_email' => 'artwork@example.com',
            'customer_phone' => '0123456789',
        ]);
        $order->update(['status' => 'DESIGN_READY', 'booking_payment_status' => 'PAID']);

        $secureLink = app(GenerateOrderAccessLinkService::class)->generate($order);
        $this->get($secureLink)->assertRedirect(route('orders.dashboard', $order->order_id));

        $this->post(route('public.orders.progress.lookup'), [
            'order_id' => $order->order_id,
            'customer_phone' => $order->customer_phone,
        ])
            ->assertOk()
            ->assertDontSee('Open Full Review');
    }

    public function test_order_id_lookup_does_not_grant_direct_artwork_review_access(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_name' => 'Customer Artwork',
            'customer_email' => 'artwork@example.com',
            'customer_phone' => '0123456789',
        ]);
        $order->update(['status' => 'DESIGN_READY', 'booking_payment_status' => 'PAID']);

        $this->post(route('public.orders.progress.lookup'), [
            'order_id' => $order->order_id,
            'customer_phone' => $order->customer_phone,
        ])
            ->assertOk()
            ->assertDontSee('Open Full Review');

        $this->get(route('orders.artwork.review', $order->order_id))->assertNotFound();
    }

    public function test_progress_lookup_does_not_open_private_order_with_order_id_only(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_name' => 'Pelanggan Selamat',
            'customer_email' => 'selamat@example.com',
            'customer_phone' => '0123456789',
        ]);
        $order->update(['status' => 'DESIGN_READY', 'booking_payment_status' => 'PAID']);

        $this->post(route('public.orders.progress.lookup'), [
            'order_id' => $order->order_id,
        ])->assertOk();

        $this->get(route('orders.artwork.review', $order->order_id))->assertNotFound();
    }
}
