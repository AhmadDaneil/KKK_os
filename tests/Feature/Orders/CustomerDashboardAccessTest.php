<?php

namespace Tests\Feature\Orders;

use App\Models\FulfilmentJob;
use App\Models\Order;
use App\Models\OrderFulfilment;
use App\Models\PackingJob;
use App\Services\Orders\CalculateOrderPostageService;
use App\Services\Orders\CreateOrderService;
use App\Services\Orders\GenerateOrderAccessLinkService;
use App\Services\Orders\SaveOrderDraftService;
use App\Services\Orders\ValidateOrderCompletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerDashboardAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_second_couple_names_are_required_only_when_selected(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_name' => 'Second Couple Validation',
        ]);

        app(SaveOrderDraftService::class)->save($order, ['has_second_couple' => '1']);

        $missing = app(ValidateOrderCompletionService::class)->validate($order->fresh())['missing'];
        $this->assertContains('Second groom name', $missing);
        $this->assertContains('Second bride name', $missing);
        $this->assertContains("Groom's package: Second father's name", $missing);
        $this->assertContains("Groom's package: Second mother's name", $missing);

        app(SaveOrderDraftService::class)->save($order->fresh(), ['has_second_couple' => '0']);

        $missing = app(ValidateOrderCompletionService::class)->validate($order->fresh())['missing'];
        $this->assertNotContains('Second groom name', $missing);
        $this->assertNotContains("Groom's package: Second father's name", $missing);
    }

    public function test_displayed_postage_tiers_match_the_calculated_rates(): void
    {
        $calculator = app(CalculateOrderPostageService::class);
        foreach (['PUTERI_MANIS', 'JELATA'] as $type) {
            foreach ([false, true] as $eastMalaysia) {
                foreach (CalculateOrderPostageService::priceTiers($type, $eastMalaysia) as $maximum => $price) {
                    $order = new Order(['package_type' => $type]);
                    $order->card_quantity = $maximum;
                    $order->setRelation('fulfilment', new OrderFulfilment(['method' => 'COURIER', 'shipping_address' => $eastMalaysia ? 'Sabah' : 'Selangor']));
                    $this->assertSame(number_format($price, 2, '.', ''), $calculator->quote($order)['amount']);
                }
            }
        }
    }

    public function test_courier_form_displays_postage_rates_for_both_package_counts_and_regions(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1, 'package_type' => 'PUTERI_MANIS', 'side' => 'LELAKI', 'customer_name' => 'Postage Customer',
        ]);
        $this->get(app(GenerateOrderAccessLinkService::class)->generate($order));

        $this->get(route('orders.dashboard', ['orderId' => $order->order_id]))
            ->assertOk()
            ->assertSeeInOrder(['List postage price', '1 package · Semenanjung', '1 package · Sabah &amp; Sarawak', '2 packages · Semenanjung', '2 packages · Sabah &amp; Sarawak', 'Courier Delivery Details'], false)
            ->assertSee('RM 25.00')->assertSee('RM 50.00')->assertSee('RM 150.00');
    }

    public function test_valid_token_opens_correct_dashboard(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_name' => 'Test Customer',
        ]);

        $url = app(GenerateOrderAccessLinkService::class)->generate($order);

        $response = $this->get($url);

        $response->assertRedirect(route('orders.dashboard', [
            'orderId' => $order->order_id,
        ]));

        $this->assertStringNotContainsString(
            'token=',
            (string) $response->headers->get('Location')
        );

        $this->get(route('orders.dashboard', [
            'orderId' => $order->order_id,
        ]))
            ->assertOk()
            ->assertSee($order->order_id)
            ->assertSee('Back to Home')
            ->assertSee('href="'.route('public.orders.progress', ['order_id' => $order->order_id]).'"', false)
            ->assertSee('Live Preview')
            ->assertSee('Order Form')
            ->assertSee('Product previews')
            ->assertSee('Banner, Bunting, Arrow Posters, Sticker &amp; Wooden Hanger', false)
            ->assertSee('data-preview-artwork-slot="wooden-hanger"', false)
            ->assertSee('Left Arrow Poster')
            ->assertSee('Right Arrow Poster')
            ->assertSee('Sticker')
            ->assertSee('data-card-preview="LELAKI"', false)
            ->assertSee('data-preview-face-target="front"', false)
            ->assertSee('data-preview-face-target="back"', false)
            ->assertSee('data-preview-field="card_title_malay"', false)
            ->assertDontSee('name="jumlah_hantaran"', false)
            ->assertDontSee('token=');
    }

    public function test_catalog_preview_artwork_is_available_and_keeps_live_names(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'package_type' => 'PUTERI_MANIS',
            'side' => 'LELAKI',
            'customer_name' => 'Desa Preview Customer',
        ]);

        $side = $order->packageSides()->firstOrFail();
        $side->design()->updateOrCreate([], [
            'theme' => 'DESA',
            'design_code' => 'CKD-003',
        ]);

        $this->get(app(GenerateOrderAccessLinkService::class)->generate($order));

        $this->get(route('orders.dashboard', ['orderId' => $order->order_id]))
            ->assertOk()
            ->assertSee('value="CKD-003"', false)
            ->assertSee('data-desa-card-artwork', false)
            ->assertSee('data-desa-card-name-overlay', false)
            ->assertSee('data-preview-field="groom_display"', false)
            ->assertSee('data-preview-field="bride_display"', false)
            ->assertSee('data-preview-artwork-slot="card-back"', false)
            ->assertDontSee('data-preview-artwork-slot="vip-card"', false)
            ->assertSee('CKD-008')
            ->assertSee('CKI-824')
            ->assertSee("const artworkThemes = new Set(['arch', 'cartoon', 'desa'", false)
            ->assertDontSee('CKQ-001');

        $slots = ['arrow-left', 'arrow-right', 'banner', 'bunting', 'card-back', 'card-front', 'sticker', 'wooden-hanger'];
        $designCodesByTheme = config('kingkadkahwin.design_codes', []);
        $missingArtwork = ['CKP-003' => 'banner'];

        foreach ($designCodesByTheme as $theme => $codes) {
            foreach ($codes as $code) {
                $directory = public_path('images/designs/'.strtolower($theme).'/'.$code);

                foreach ($slots as $slot) {
                    if (($missingArtwork[$code] ?? null) === $slot) {
                        continue;
                    }

                    $this->assertFileExists("{$directory}/{$slot}.webp");

                    if ($theme === 'PORTRAIT' && ! in_array($slot, ['card-back', 'wooden-hanger'], true)) {
                        $this->assertFileExists("{$directory}/{$slot}-photo-mask.webp");
                    }
                }
            }
        }
    }

    public function test_wooden_hanger_preview_renders_for_selected_codes_outside_puteri_manis(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'package_type' => 'JELATA',
            'side' => 'LELAKI',
            'customer_name' => 'Jelata Preview Customer',
        ]);

        $side = $order->packageSides()->firstOrFail();
        $side->design()->updateOrCreate([], [
            'theme' => 'DESA',
            'design_code' => 'CKD-003',
        ]);

        $this->get(app(GenerateOrderAccessLinkService::class)->generate($order));

        $this->get(route('orders.dashboard', ['orderId' => $order->order_id]))
            ->assertSee('value="CKD-003"', false)
            ->assertSee('class="live-product live-product--hanger"', false)
            ->assertSee('data-preview-artwork-slot="wooden-hanger"', false);
    }

    public function test_retired_akikah_design_requires_a_new_theme_selection(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
        ]);
        $order->packageSides()->firstOrFail()->design()->updateOrCreate([], [
            'theme' => 'AKIKAH',
            'design_code' => 'CKQ-001',
        ]);
        $this->get(app(GenerateOrderAccessLinkService::class)->generate($order));

        $this->get(route('orders.dashboard', ['orderId' => $order->order_id]))
            ->assertOk()
            ->assertDontSee('AKIKAH')
            ->assertDontSee('CKQ-001')
            ->assertSee('<option value="">-- Select theme --</option>', false);
    }

    public function test_retired_akikah_theme_and_code_are_rejected_when_saving_a_draft(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
        ]);
        $this->get(app(GenerateOrderAccessLinkService::class)->generate($order));

        $this->post(route('orders.draft.update', ['orderId' => $order->order_id]), [
            'sides' => [
                'LELAKI' => [
                    'design' => ['theme' => 'AKIKAH', 'design_code' => 'CKQ-001'],
                ],
            ],
        ])->assertSessionHasErrors([
            'sides.LELAKI.design.theme',
            'sides.LELAKI.design.design_code',
        ]);

        $design = $order->fresh('packageSides.design')->packageSides->firstWhere('side', 'LELAKI')->design;
        $this->assertNull($design->theme);
        $this->assertNull($design->design_code);
    }

    public function test_invalid_token_is_rejected(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_name' => 'Test Customer',
        ]);

        $this->get(route('orders.dashboard', [
            'orderId' => $order->order_id,
            'token' => 'invalid-token',
        ]))
            ->assertNotFound();
    }

    public function test_design_ready_dashboard_does_not_show_customer_artwork_review(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_name' => 'Test Customer',
        ]);

        $order->update(['status' => 'DESIGN_READY']);

        $url = app(GenerateOrderAccessLinkService::class)->generate($order);

        $this->get($url)->assertRedirect();

        $this->get(route('orders.dashboard', [
            'orderId' => $order->order_id,
        ]))
            ->assertOk()
            ->assertDontSee('Review Design')
            ->assertDontSee(url('/order/'.$order->order_id.'/artwork'), false);
    }

    public function test_two_package_dashboard_orders_majlis_and_keeps_designs_separate(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 2,
            'package_format' => 'SEPARATE',
            'first_event_side' => 'PEREMPUAN',
            'customer_name' => 'Two Events',
        ]);
        $this->get(app(GenerateOrderAccessLinkService::class)->generate($order));

        $this->get(route('orders.dashboard', ['orderId' => $order->order_id]))
            ->assertOk()
            ->assertSee('Back to Home')
            ->assertSee('href="'.route('public.orders.progress', ['order_id' => $order->order_id]).'"', false)
            ->assertSee('Two-Package Settings')
            ->assertDontSee('Combined Package – Folded Card')
            ->assertDontSee('<select id="package-format"', false)
            ->assertSee('name="package_format" type="hidden" value="SEPARATE"', false)
            ->assertSee("Event 1 – Bride's Side")
            ->assertSee("Event 2 – Groom's Side")
            ->assertSee('name="jumlah_hantaran"', false)
            ->assertSee('complimentary ceremonial cheque mockup')
            ->assertSee("Bride's Parents")
            ->assertSee("Groom's Parents")
            ->assertSee('data-folded-second-design="true"', false)
            ->assertSee('data-preview-field="card_title_malay"', false);
    }

    public function test_selected_event_title_is_saved_and_shown_for_each_package_side(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 2,
            'package_format' => 'SEPARATE',
            'first_event_side' => 'PEREMPUAN',
            'customer_name' => 'Event Title Customer',
        ]);
        $this->get(app(GenerateOrderAccessLinkService::class)->generate($order));

        $this->post(route('orders.draft.update', ['orderId' => $order->order_id]), [
            'sides' => [
                'LELAKI' => ['design' => ['card_title_choice' => 'MAJLIS PERKAHWINAN']],
                'PEREMPUAN' => ['design' => ['card_title_choice' => 'MAJLIS KESYUKURAN']],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $sides = $order->fresh('packageSides.design')->packageSides;
        $this->assertSame('MAJLIS PERKAHWINAN', $sides->firstWhere('side', 'LELAKI')->design->card_title);
        $this->assertSame('MAJLIS KESYUKURAN', $sides->firstWhere('side', 'PEREMPUAN')->design->card_title);

        $this->get(route('orders.dashboard', ['orderId' => $order->order_id]))
            ->assertSee('value="MAJLIS KESYUKURAN" selected', false)
            ->assertDontSee('<option value="WALIMATUL URUS"', false)
            ->assertSee('name="sides[PEREMPUAN][design][card_title]"', false)
            ->assertSee('data-preview-field="card_title_malay">MAJLIS KESYUKURAN</span>', false)
            ->assertSee('data-preview-field="card_title_malay">MAJLIS PERKAHWINAN</span>', false);
    }

    public function test_legacy_walimatul_urus_draft_shows_an_available_event_title(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
        ]);
        $order->packageSides()->firstOrFail()->design()->updateOrCreate([], [
            'card_title' => 'WALIMATUL URUS',
        ]);
        $this->get(app(GenerateOrderAccessLinkService::class)->generate($order));

        $this->get(route('orders.dashboard', ['orderId' => $order->order_id]))
            ->assertSee('<option value="MAJLIS PERKAHWINAN" selected', false)
            ->assertDontSee('<option value="WALIMATUL URUS"', false)
            ->assertSee('data-preview-field="card_title_malay">MAJLIS PERKAHWINAN</span>', false);
    }

    public function test_walimatul_urus_cannot_be_selected_for_a_new_draft(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
        ]);
        $this->get(app(GenerateOrderAccessLinkService::class)->generate($order));

        $this->post(route('orders.draft.update', ['orderId' => $order->order_id]), [
            'sides' => [
                'LELAKI' => [
                    'design' => ['card_title_choice' => 'WALIMATUL URUS'],
                ],
            ],
        ])->assertSessionHasErrors('sides.LELAKI.design.card_title_choice');

        $design = $order->fresh('packageSides.design')->packageSides->firstWhere('side', 'LELAKI')->design;
        $this->assertNull($design->card_title);
    }

    public function test_customer_cannot_change_a_separate_package_draft_to_a_folded_card(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 2,
            'package_format' => 'SEPARATE',
            'first_event_side' => 'LELAKI',
        ]);
        $this->get(app(GenerateOrderAccessLinkService::class)->generate($order));
        $this->get(route('orders.dashboard', ['orderId' => $order->order_id]))
            ->assertOk()
            ->assertSee('Two-Package Settings')
            ->assertDontSee('<option value="FOLDED"', false)
            ->assertDontSee('<select id="package-format"', false)
            ->assertSee('name="package_format" type="hidden" value="SEPARATE"', false);

        $this->post(route('orders.draft.update', ['orderId' => $order->order_id]), [
            'package_format' => 'FOLDED',
            'first_event_side' => 'PEREMPUAN',
        ])->assertSessionHasErrors([
            'package_format' => 'The selected package format is invalid.',
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'package_format' => 'SEPARATE',
            'first_event_side' => 'LELAKI',
        ]);
    }

    public function test_customer_can_save_an_existing_folded_card_draft_without_losing_its_format(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 2,
            'package_format' => 'FOLDED',
            'first_event_side' => 'LELAKI',
        ]);
        $this->get(app(GenerateOrderAccessLinkService::class)->generate($order));

        $this->post(route('orders.draft.update', ['orderId' => $order->order_id]), [
            'package_format' => 'FOLDED',
            'first_event_side' => 'PEREMPUAN',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'package_format' => 'FOLDED',
            'first_event_side' => 'PEREMPUAN',
        ]);
        $this->get(route('orders.dashboard', ['orderId' => $order->order_id]))
            ->assertSee('data-folded-card-preview="true"', false)
            ->assertSee('name="package_format" type="hidden" value="FOLDED"', false)
            ->assertDontSee('<select id="package-format"', false);
    }

    public function test_jumlah_hantaran_is_saved_only_for_two_package_orders(): void
    {
        $twoPackage = app(CreateOrderService::class)->create([
            'package_count' => 2,
            'customer_name' => 'Hantaran Test',
        ]);

        $this->assertContains(
            'Gift Amount',
            app(ValidateOrderCompletionService::class)->validate($twoPackage)['missing']
        );

        $this->get(app(GenerateOrderAccessLinkService::class)->generate($twoPackage));

        $this->post(route('orders.draft.update', ['orderId' => $twoPackage->order_id]), [
            'jumlah_hantaran' => '  10   dinar emas  ',
        ])->assertRedirect();

        $this->assertSame('10 dinar emas', $twoPackage->fresh()->jumlah_hantaran);
        $this->assertNotContains(
            'Gift Amount',
            app(ValidateOrderCompletionService::class)->validate($twoPackage->fresh())['missing']
        );

        $onePackage = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
        ]);

        $this->get(app(GenerateOrderAccessLinkService::class)->generate($onePackage));

        $this->post(route('orders.draft.update', ['orderId' => $onePackage->order_id]), [
            'jumlah_hantaran' => 'RM 1,000',
        ])->assertSessionHasErrors('jumlah_hantaran');

        $this->assertNull($onePackage->fresh()->jumlah_hantaran);
    }

    public function test_folded_card_preview_uses_the_first_event_for_front_and_orders_the_back_pages(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 2,
            'package_format' => 'FOLDED',
            'first_event_side' => 'PEREMPUAN',
            'customer_name' => 'Folded Card Customer',
        ]);

        $this->get(app(GenerateOrderAccessLinkService::class)->generate($order));

        $this->get(route('orders.dashboard', ['orderId' => $order->order_id]))
            ->assertOk()
            ->assertSee('data-folded-card-preview="true"', false)
            ->assertSee('Page 1 · Card Front')
            ->assertSee('Page 2 · Card Back · Bride')
            ->assertSee('Page 3 · Card Back · Groom')
            ->assertSee('data-preview-folded-side="PEREMPUAN" data-preview-folded-face="front"', false)
            ->assertSee('data-preview-folded-side="PEREMPUAN" data-preview-folded-face="back"', false)
            ->assertSee('data-preview-folded-side="LELAKI" data-preview-folded-face="back"', false)
            ->assertSee('name="sides[PEREMPUAN][design][design_code]"', false)
            ->assertSee('data-folded-second-design="true"', false)
            ->assertSee('data-preview-artwork-slot="card-back"', false);
    }

    public function test_folded_card_reuses_the_first_majlis_design_for_the_second_back_page(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 2,
            'package_format' => 'FOLDED',
            'first_event_side' => 'PEREMPUAN',
        ]);

        app(SaveOrderDraftService::class)->save($order, [
            'package_format' => 'FOLDED',
            'first_event_side' => 'PEREMPUAN',
            'sides' => [
                'PEREMPUAN' => [
                    'design' => [
                        'theme' => 'GARDEN',
                        'design_code' => 'FOLD-101',
                        'card_title' => 'Majlis Perkahwinan',
                    ],
                ],
            ],
        ]);

        $order->refresh()->load('packageSides.design');

        $this->assertSame(
            'FOLD-101',
            $order->packageSides->firstWhere('side', 'LELAKI')->design->design_code
        );
        $this->assertSame(
            'GARDEN',
            $order->packageSides->firstWhere('side', 'LELAKI')->design->theme
        );
    }

    public function test_design_in_progress_dashboard_does_not_show_artwork_review_cta(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_name' => 'Test Customer',
        ]);

        $order->update(['status' => 'DESIGN_IN_PROGRESS']);

        $url = app(GenerateOrderAccessLinkService::class)->generate($order);

        $this->get($url)->assertRedirect();

        $this->get(route('orders.dashboard', [
            'orderId' => $order->order_id,
        ]))
            ->assertOk()
            ->assertDontSee('Review Design')
            ->assertDontSee(url('/order/'.$order->order_id.'/artwork'), false);
    }

    public function test_correction_requested_dashboard_does_not_show_customer_artwork_review(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_name' => 'Test Customer',
        ]);

        $order->update(['status' => 'CORRECTION_REQUESTED']);

        $url = app(GenerateOrderAccessLinkService::class)->generate($order);

        $this->get($url)->assertRedirect();

        $this->get(route('orders.dashboard', [
            'orderId' => $order->order_id,
        ]))
            ->assertOk()
            ->assertDontSee('Lihat Status Hasil Design')
            ->assertDontSee(url('/order/'.$order->order_id.'/artwork'), false);
    }

    public function test_design_approved_dashboard_does_not_show_customer_artwork_review(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_name' => 'Test Customer',
        ]);

        $order->update(['status' => 'DESIGN_APPROVED']);

        $url = app(GenerateOrderAccessLinkService::class)->generate($order);

        $this->get($url)->assertRedirect();

        $this->get(route('orders.dashboard', [
            'orderId' => $order->order_id,
        ]))
            ->assertOk()
            ->assertDontSee('Lihat Hasil Design')
            ->assertDontSee(url('/order/'.$order->order_id.'/artwork'), false);
    }

    public function test_details_confirmed_dashboard_shows_artwork_waiting_state_without_review_cta(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_name' => 'Test Customer',
        ]);

        $order->update(['status' => 'DETAILS_CONFIRMED']);

        $url = app(GenerateOrderAccessLinkService::class)->generate($order);

        $this->get($url)->assertRedirect();

        $this->get(route('orders.dashboard', [
            'orderId' => $order->order_id,
        ]))
            ->assertOk()
            ->assertSee('Live Preview')
            ->assertSee('Details Received')
            ->assertSee('35%')
            ->assertSee('data-progress-tone="red"', false)
            ->assertDontSee('Review Design')
            ->assertDontSee(url('/order/'.$order->order_id.'/artwork'), false);
    }

    public function test_completed_courier_tracking_is_available_to_authorized_customer_dashboard(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_name' => 'Courier Customer',
        ]);

        $order->update(['status' => 'COMPLETED']);

        $packingJob = PackingJob::query()->create([
            'order_id' => $order->id,
            'status' => 'PACKED',
        ]);

        $fulfilmentJob = FulfilmentJob::query()->create([
            'order_id' => $order->id,
            'order_fulfilment_id' => $order->fulfilment->id,
            'packing_job_id' => $packingJob->id,
            'method' => 'COURIER',
            'status' => 'COMPLETED',
            'courier_provider' => 'Pos Laju',
            'tracking_number' => 'PL123456789MY',
            'shipped_at' => now(),
        ]);

        $url = app(GenerateOrderAccessLinkService::class)->generate($order);

        $this->get($url)->assertRedirect(route('orders.dashboard', [
            'orderId' => $order->order_id,
        ]));

        $this->get(route('orders.dashboard', [
            'orderId' => $order->order_id,
        ]))
            ->assertOk()
            ->assertViewHas('order', function ($dashboardOrder) use ($order, $fulfilmentJob) {
                return $dashboardOrder->order_id === $order->order_id
                    && $dashboardOrder->status === 'COMPLETED'
                    && $dashboardOrder->relationLoaded('fulfilmentJob')
                    && $dashboardOrder->fulfilmentJob !== null
                    && $dashboardOrder->fulfilmentJob->id === $fulfilmentJob->id
                    && $dashboardOrder->fulfilmentJob->method === 'COURIER'
                    && $dashboardOrder->fulfilmentJob->status === 'COMPLETED'
                    && $dashboardOrder->fulfilmentJob->courier_provider === 'Pos Laju'
                    && $dashboardOrder->fulfilmentJob->tracking_number === 'PL123456789MY'
                    && $dashboardOrder->fulfilmentJob->shipped_at !== null;
            })
            ->assertViewHas('progress', function ($progress) {
                return $progress['percentage'] === 100
                    && $progress['label'] === 'Order Completed';
            })
            ->assertSee('Shipping Information')
            ->assertSee('Pos Laju')
            ->assertSee('PL123456789MY');
    }

    public function test_ready_for_design_dashboard_shows_waiting_state_without_review_cta(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_name' => 'Test Customer',
        ]);

        $order->update(['status' => 'READY_FOR_DESIGN']);

        $url = app(GenerateOrderAccessLinkService::class)->generate($order);

        $this->get($url)->assertRedirect();

        $this->get(route('orders.dashboard', [
            'orderId' => $order->order_id,
        ]))
            ->assertOk()
            ->assertSee('Live Preview')
            ->assertSee('Waiting for Design')
            ->assertSee('40%')
            ->assertSee('data-progress-tone="yellow"', false)
            ->assertDontSee('Review Design')
            ->assertDontSee(url('/order/'.$order->order_id.'/artwork'), false);
    }
}
