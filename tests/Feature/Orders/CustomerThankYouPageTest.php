<?php

namespace Tests\Feature\Orders;

use App\Models\Order;
use App\Models\User;
use App\Services\Invoices\BuildInvoiceLineItemsService;
use App\Services\Orders\CreateOrderService;
use App\Services\Orders\GenerateOrderAccessLinkService;
use App\Services\Orders\SaveOrderDraftService;
use Database\Seeders\KkkPackagePriceCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CustomerThankYouPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_form_supports_autosave_json_requests(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_name' => 'Autosave Customer',
        ]);
        $this->establishCustomerSession($order);

        $this->postJson(route('orders.draft.update', [
            'orderId' => $order->order_id,
        ]), [
            'couple' => [
                'groom_name' => 'Nama Autosave',
            ],
        ])
            ->assertOk()
            ->assertJson(['saved' => true]);

        $this->assertDatabaseHas('order_couples', [
            'order_id' => $order->id,
            'couple_number' => 1,
            'groom_name' => 'Nama Autosave',
        ]);
    }

    public function test_customer_can_save_and_remove_second_couple_and_additional_notes(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_name' => 'Second Couple Customer',
        ]);
        $this->establishCustomerSession($order);

        $this->postJson(route('orders.draft.update', ['orderId' => $order->order_id]), [
            'has_second_couple' => '1',
            'couple' => [
                'groom_name' => 'First Groom',
                'bride_name' => 'First Bride',
                'additional_note' => 'Use both couples on the card.',
            ],
            'second_couple' => [
                'groom_name' => 'Second Groom',
                'groom_abbreviation' => 'groom',
                'bride_name' => 'Second Bride',
                'bride_abbreviation' => 'bride',
            ],
            'sides' => [
                'LELAKI' => ['parents' => [
                    'father_name' => 'First Father',
                    'mother_name' => 'First Mother',
                    'second_father_name' => 'Second Father',
                    'second_mother_name' => 'Second Mother',
                    'additional_note' => 'Mention both families.',
                ]],
            ],
        ])->assertOk()->assertJson(['saved' => true]);

        $this->assertTrue($order->fresh()->has_second_couple);
        $this->assertDatabaseHas('order_couples', [
            'order_id' => $order->id,
            'couple_number' => 2,
            'groom_name' => 'Second Groom',
            'groom_abbreviation' => 'Groom',
            'bride_name' => 'Second Bride',
            'bride_abbreviation' => 'Bride',
        ]);
        $this->assertDatabaseHas('order_parents', [
            'second_father_name' => 'Second Father',
            'second_mother_name' => 'Second Mother',
            'additional_note' => 'Mention both families.',
        ]);

        $this->get(route('orders.dashboard', ['orderId' => $order->order_id]))
            ->assertOk()
            ->assertSee('Is there a second bridal couple?')
            ->assertSee('name="has_second_couple" value="1" checked', false)
            ->assertSee('Second Groom')
            ->assertSee('Second Father')
            ->assertSee('Use both couples on the card.')
            ->assertSee('Mention both families.');

        $this->postJson(route('orders.draft.update', ['orderId' => $order->order_id]), [
            'has_second_couple' => '0',
        ])->assertOk();

        $this->assertFalse($order->fresh()->has_second_couple);
        $this->assertNull($order->couples()->where('couple_number', 2)->value('groom_name'));
        $this->assertNull($order->packageSides()->first()->parents->fresh()->second_father_name);
        $this->assertSame('Use both couples on the card.', $order->couples()->where('couple_number', 1)->value('additional_note'));
    }

    public function test_customer_can_save_draft_without_creating_another_order(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_name' => 'Manual Draft Customer',
        ]);
        $this->establishCustomerSession($order);

        $response = $this->post(route('orders.draft.update', [
            'orderId' => $order->order_id,
        ]), [
            'couple' => [
                'groom_name' => 'Nama Simpan Draf',
            ],
        ]);

        $response
            ->assertRedirect(route('orders.dashboard', ['orderId' => $order->order_id]))
            ->assertSessionHas('draft_saved', true);

        $this->assertDatabaseHas('order_couples', [
            'order_id' => $order->id,
            'couple_number' => 1,
            'groom_name' => 'Nama Simpan Draf',
        ]);
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_customer_add_ons_flow_into_order_summary_and_invoice(): void
    {
        $order = $this->completeOrder();
        $this->establishCustomerSession($order);

        $this->get(route('orders.dashboard', ['orderId' => $order->order_id]))
            ->assertOk()
            ->assertSee('Add-Ons (Optional)')
            ->assertSee('Select an item to add')
            ->assertSee('data-add-on-selector', false)
            ->assertDontSee('Colour / customisation')
            ->assertSee('Welcome Board - Crystal Transparent');

        $this->postJson(route('orders.draft.update', ['orderId' => $order->order_id]), [
            'add_ons' => [
                'WELCOME_BOARD_CRYSTAL_TRANSPARENT' => ['quantity' => 1],
                'BUTTON_BADGE_READY_MADE' => ['quantity' => 10],
            ],
            'responsibility_acknowledged' => '1',
            'post_confirmation_liability_acknowledged' => '1',
        ])->assertOk()->assertJson(['saved' => true]);

        $this->assertSame('74.00', $order->items()->where('item_code', 'WELCOME_BOARD_CRYSTAL_TRANSPARENT')->value('line_total'));
        $this->assertSame('15.00', $order->items()->where('item_code', 'BUTTON_BADGE_READY_MADE')->value('line_total'));
        $this->get(route('orders.dashboard', ['orderId' => $order->order_id]))
            ->assertOk()
            ->assertSee('data-add-on-code="WELCOME_BOARD_CRYSTAL_TRANSPARENT"', false)
            ->assertSee('value="1" data-add-on-quantity', false);

        $this->get(route('orders.review.show', ['orderId' => $order->order_id]))
            ->assertOk()
            ->assertSee('Welcome Board - Crystal Transparent')
            ->assertSee('Button Badge Ready Made')
            ->assertSee('RM 277.00')
            ->assertSee('RM 227.00');

        $this->post(route('orders.confirm.store', ['orderId' => $order->order_id]), [
            'responsibility_acknowledged' => '1',
            'post_confirmation_liability_acknowledged' => '1',
        ])->assertRedirect(route('orders.thank-you.show', ['orderId' => $order->order_id]));

        $invoice = $order->fresh()->invoice;
        $this->assertSame('277.00', $invoice->total_amount);
        $this->assertSame('227.00', $invoice->balance_due);
        $rows = app(BuildInvoiceLineItemsService::class)->build($order->fresh(), $invoice);
        $this->assertContains('Welcome Board - Crystal Transparent (includes RM 15.00 postage)', array_column($rows, 'description'));
        $this->assertContains('Button Badge Ready Made (MOQ 10 pcs)', array_column($rows, 'description'));
    }

    public function test_customer_add_on_minimum_is_enforced_without_changing_the_order(): void
    {
        $order = $this->completeOrder();
        $this->establishCustomerSession($order);

        $this->postJson(route('orders.draft.update', ['orderId' => $order->order_id]), [
            'add_ons' => ['BUTTON_BADGE_READY_MADE' => ['quantity' => 9]],
        ])->assertUnprocessable()->assertJsonValidationErrors('add_ons.BUTTON_BADGE_READY_MADE.quantity');

        $this->assertSame(0, $order->items()->where('item_type', 'ADDON')->count());
    }

    public function test_successful_confirmation_redirects_to_thank_you_page(): void
    {
        $order = $this->completeOrder();
        User::factory()->create(['role' => User::ROLE_DESIGNER, 'is_active' => true]);
        $this->establishCustomerSession($order);

        $this->get(route('orders.review.show', ['orderId' => $order->order_id]))
            ->assertOk()
            ->assertSee('ORDER SUMMARY')
            ->assertSee('Partially Paid')
            ->assertSee('Pakej Puteri Manis')
            ->assertSee('White Envelope 4x6 200 pcs')
            ->assertSee('FREE Wooden Hanger 1 pc')
            ->assertSee('RM 188.00')
            ->assertSee('RM 50.00')
            ->assertSee('RM 138.00')
            ->assertSee('Booking payment has been confirmed.')
            ->assertDontSee('Final Review')
            ->assertDontSee('deposit_receipt', false)
            ->assertSee('post_confirmation_liability_acknowledged', false);

        $response = $this->post(route('orders.confirm.store', [
            'orderId' => $order->order_id,
        ]), [
            'responsibility_acknowledged' => '1',
            'post_confirmation_liability_acknowledged' => '1',
        ]);

        $response->assertRedirect(route('orders.thank-you.show', [
            'orderId' => $order->order_id,
        ]));

        $this->get(route('orders.thank-you.show', [
            'orderId' => $order->order_id,
        ]))
            ->assertOk()
            ->assertSee('Thank You')
            ->assertDontSee('Order Details')
            ->assertDontSee('Customer Thank You')
            ->assertDontSee('Muhammad Syafiq')
            ->assertDontSee('Nur Awanis')
            ->assertSee('Download Invoice')
            ->assertSee(route('orders.invoice.download', ['orderId' => $order->order_id]), false)
            ->assertSee('Track Order')
            ->assertSee(route('public.orders.progress', [
                'order_id' => $order->fresh()->displayCustomerReference() ?: $order->order_id,
            ]), false);

        $invoice = $order->fresh()->invoice;
        $download = $this->get(route('orders.invoice.download', ['orderId' => $order->order_id]));
        $download->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $download->getContent());
        $this->assertStringContainsString($invoice->invoice_number.'.pdf', $download->headers->get('content-disposition'));

        $payment = $order->fresh()->payments()->where('payment_type', 'BOOKING_DEPOSIT')->firstOrFail();
        $this->assertSame('PAID', $payment->status);
        $this->assertSame('BILLPLZ', $payment->provider);
        $this->assertSame('50.00', $payment->amount);
        $this->assertSame('MYR', $payment->currency);
        $this->assertDatabaseHas('order_pricing_snapshots', [
            'order_id' => $order->id,
            'subtotal' => '188.00',
            'total_amount' => '188.00',
            'booking_amount' => '50.00',
        ]);
        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'item_code' => 'PUTERI_MANIS_CARD_200',
            'line_total' => '188.00',
        ]);
        $this->assertSame('PAID', $order->fresh()->booking_payment_status);
        $this->assertSame('READY_FOR_DESIGN', $order->fresh()->status);
        config()->set('services.billplz.enabled', true);
        $this->get(route('public.orders.progress', [
            'order_id' => $order->fresh()->displayCustomerReference() ?: $order->order_id,
        ]))
            ->assertOk()
            ->assertViewHas('progress', fn (array $progress): bool => $progress['stages'][1]['state'] === 'complete'
                && $progress['stages'][2]['state'] === 'current')
            ->assertViewHas('canPayAdditionalBalance', true)
            ->assertSee('Pay remaining balance · RM 138.00 · Online Transfer');
        $this->assertDatabaseCount('merge_jobs', 1);
        $this->assertDatabaseCount('design_jobs', 1);
        $this->assertDatabaseHas('order_status_events', [
            'order_id' => $order->id,
            'event_type' => 'DETAILS_CONFIRMED_AFTER_PAYMENT',
            'from_status' => 'DETAILS_CONFIRMED',
            'to_status' => 'READY_FOR_DESIGN',
        ]);
        $this->assertTrue($order->fresh()->confirmation->confirmed_snapshot['post_confirmation_liability_acknowledged']);
        $this->assertSame('LIVE_PREVIEW_REFERENCE', $order->fresh()->confirmation->confirmed_snapshot['snapshot_type']);
    }

    public function test_confirmation_requires_both_acknowledgements(): void
    {
        $order = $this->completeOrder();
        $this->establishCustomerSession($order);

        $this->from(route('orders.review.show', ['orderId' => $order->order_id]))
            ->post(route('orders.confirm.store', ['orderId' => $order->order_id]), [])
            ->assertRedirect(route('orders.review.show', ['orderId' => $order->order_id]))
            ->assertSessionHasErrors([
                'responsibility_acknowledged',
                'post_confirmation_liability_acknowledged',
            ]);

        $this->assertSame('DETAILS_INCOMPLETE', $order->fresh()->status);
        $this->assertDatabaseCount('payment_transactions', 1);
    }

    public function test_unpaid_booking_can_resume_online_payment_from_order_summary(): void
    {
        $order = $this->completeOrder();
        $order->payments()->delete();
        $order->update(['booking_payment_status' => 'PENDING']);
        $this->establishCustomerSession($order);

        config()->set('services.billplz.enabled', true);
        config()->set('app.url', 'https://order.kingkadkahwin.com');
        config()->set('services.billplz.secret_key', 'sandbox-secret');
        config()->set('services.billplz.base_url', 'https://www.billplz-sandbox.com/api');
        config()->set('services.billplz.collection_id', 'sandbox-collection');
        Http::preventStrayRequests();
        Http::fake(['www.billplz-sandbox.com/*' => Http::response([
            'id' => 'resumed-booking',
            'collection_id' => 'sandbox-collection',
            'amount' => 5000,
            'url' => 'https://www.billplz-sandbox.com/bills/resumed-booking',
        ])]);

        $this->get(route('orders.review.show', ['orderId' => $order->order_id]))
            ->assertOk()
            ->assertSee('Deposit Payment')
            ->assertSee('Deposit Due Now')
            ->assertSee('Continue to Payment RM 50.00')
            ->assertDontSee('Booking payment has been confirmed.');

        $this->post(route('orders.booking-payment.store', ['orderId' => $order->order_id]))
            ->assertRedirect('https://www.billplz-sandbox.com/bills/resumed-booking');

        $this->assertDatabaseHas('payment_transactions', [
            'order_id' => $order->id,
            'payment_type' => 'BOOKING_DEPOSIT',
            'provider' => 'BILLPLZ',
            'amount' => '50.00',
            'status' => 'PENDING',
        ]);
    }

    public function test_legacy_order_id_and_review_urls_redirect_to_order_summary(): void
    {
        $order = $this->completeOrder();
        $this->establishCustomerSession($order);

        $this->get(route('orders.order-id.legacy', ['orderId' => $order->order_id]))
            ->assertRedirect(route('orders.review.show', ['orderId' => $order->order_id]));

        $this->get(route('orders.review.legacy', ['orderId' => $order->order_id]))
            ->assertRedirect(route('orders.review.show', ['orderId' => $order->order_id]));
    }

    public function test_jelata_order_summary_shows_its_package_contents(): void
    {
        $order = $this->completeOrder('JELATA');
        $this->establishCustomerSession($order);

        $this->get(route('orders.review.show', ['orderId' => $order->order_id]))
            ->assertOk()
            ->assertSee('ORDER SUMMARY')
            ->assertSee('Pakej Jelata')
            ->assertSee('Kad Kahwin 4x6 200 pcs')
            ->assertSee('Sampul 200 pcs')
            ->assertSee('Live Card')
            ->assertDontSee('FREE Wooden Hanger 1 pc');
    }

    public function test_unconfirmed_order_is_redirected_away_from_thank_you_page(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_name' => 'Belum Disahkan',
        ]);
        $this->establishCustomerSession($order);

        $this->get(route('orders.thank-you.show', [
            'orderId' => $order->order_id,
        ]))->assertRedirect(route('orders.dashboard', [
            'orderId' => $order->order_id,
        ]));

        $this->get(route('orders.invoice.download', [
            'orderId' => $order->order_id,
        ]))->assertNotFound();
    }

    public function test_thank_you_page_requires_authorized_customer_session(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'customer_name' => 'Session Guard',
        ]);
        $order->forceFill(['details_confirmed_at' => now()])->save();

        $this->get(route('orders.thank-you.show', [
            'orderId' => $order->order_id,
        ]))->assertNotFound();

        $this->get(route('orders.invoice.download', [
            'orderId' => $order->order_id,
        ]))->assertNotFound();
    }

    private function completeOrder(string $packageType = 'PUTERI_MANIS'): Order
    {
        $this->seed(KkkPackagePriceCatalogSeeder::class);
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'package_type' => $packageType,
            'side' => 'LELAKI',
            'customer_name' => 'Customer Thank You',
        ]);

        app(SaveOrderDraftService::class)->save($order, [
            'card_quantity' => 200,
            'couple' => [
                'groom_name' => 'Muhammad Syafiq',
                'bride_name' => 'Nur Awanis',
            ],
            'sides' => [
                'LELAKI' => [
                    'card_quantity' => 200,
                    'design' => ['design_code' => 'A101'],
                    'parents' => [
                        'father_name' => 'Abdullah bin Ali',
                        'mother_name' => 'Fatimah binti Omar',
                    ],
                    'event' => [
                        'event_date' => '2026-12-20',
                        'meal_time' => '12:00',
                        'meal_end_time' => '16:00',
                        'venue_name' => 'Dewan KKK',
                        'full_address' => 'Kuala Lumpur',
                        'google_maps_url' => 'https://maps.app.goo.gl/example',
                        'contacts' => [
                            1 => ['contact_name' => 'Ahmad', 'contact_phone' => '0123456789'],
                            2 => ['contact_name' => 'Ali', 'contact_phone' => '0133456789'],
                            3 => ['contact_name' => 'Abu', 'contact_phone' => '0143456789'],
                        ],
                    ],
                ],
            ],
            'fulfilment' => ['method' => 'PICKUP'],
        ]);

        $order->payments()->create([
            'payment_type' => 'BOOKING_DEPOSIT',
            'provider' => 'BILLPLZ',
            'provider_reference' => 'paid-booking-'.$order->id,
            'amount' => '50.00',
            'currency' => 'MYR',
            'status' => 'PAID',
            'paid_at' => now(),
        ]);
        $order->update(['booking_payment_status' => 'PAID']);

        return $order->fresh();
    }

    private function establishCustomerSession(Order $order): void
    {
        $url = app(GenerateOrderAccessLinkService::class)->generate($order);
        $path = (string) parse_url($url, PHP_URL_PATH);
        $query = (string) parse_url($url, PHP_URL_QUERY);

        $this->get($query === '' ? $path : $path.'?'.$query)->assertRedirect();
    }
}
