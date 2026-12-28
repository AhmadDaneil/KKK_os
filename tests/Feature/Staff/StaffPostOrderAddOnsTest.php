<?php

namespace Tests\Feature\Staff;

use App\Models\Order;
use App\Models\PriceCatalogItem;
use App\Models\User;
use App\Services\Invoices\BuildInvoiceLineItemsService;
use App\Services\Orders\CreateOrderService;
use App\Services\Orders\GenerateOrderAccessLinkService;
use App\Services\Payments\SynchronizeOrderFinancialsService;
use Database\Seeders\StaffPostOrderAddOnCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class StaffPostOrderAddOnsTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_post_order_add_on_catalog_uses_the_requested_prices_and_options(): void
    {
        $this->seed(StaffPostOrderAddOnCatalogSeeder::class);

        $this->assertSame(19, PriceCatalogItem::query()->where('item_type', 'ADDON')->count());
        $this->assertDatabaseHas('price_catalog_items', [
            'code' => 'BANTING_2X4',
            'unit_price' => '19.00',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('price_catalog_items', [
            'code' => 'WEDDING_BOX_READY_MADE',
            'unit_price' => '0.39',
            'is_active' => true,
        ]);

        $welcomeBoard = PriceCatalogItem::query()->where('code', 'WELCOME_BOARD_CRYSTAL_TRANSPARENT')->firstOrFail();
        $this->assertSame('74.00', $welcomeBoard->unit_price);
        $this->assertSame('59.00', $welcomeBoard->metadata['base_unit_price']);
        $this->assertSame('15.00', $welcomeBoard->metadata['postage']);
        $this->assertStringContainsString('RM 15.00 postage', $welcomeBoard->metadata['option_label']);

        $buttonBadge = PriceCatalogItem::query()->where('code', 'BUTTON_BADGE_READY_MADE')->firstOrFail();
        $this->assertSame('1.50', $buttonBadge->unit_price);
        $this->assertSame(10, $buttonBadge->metadata['minimum_quantity']);
    }

    public function test_seeding_the_staff_catalog_preserves_existing_prices_and_availability(): void
    {
        $existingItem = $this->addOn('BANTING_2X4', 'Banting 2x4', '22.00');
        $existingItem->update(['is_active' => false]);

        $this->seed(StaffPostOrderAddOnCatalogSeeder::class);

        $this->assertSame('22.00', $existingItem->refresh()->unit_price);
        $this->assertFalse($existingItem->is_active);
        $this->assertSame(19, PriceCatalogItem::query()->where('item_type', 'ADDON')->count());
    }

    public function test_customer_service_sees_seeded_add_ons_in_the_order_dropdown(): void
    {
        $this->seed(StaffPostOrderAddOnCatalogSeeder::class);
        [$order, $customerService] = $this->pricedOrder();

        $this->actingAs($customerService, 'staff')
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee('post-order-addon-catalog-item')
            ->assertSee('Banting 2x4')
            ->assertSee('Welcome Board - Crystal Transparent')
            ->assertSee('Button Badge Ready Made (MOQ 10 pcs)')
            ->assertDontSee('No active catalog add-ons are available.');
    }

    public function test_button_badge_add_on_enforces_its_ten_piece_minimum(): void
    {
        $this->seed(StaffPostOrderAddOnCatalogSeeder::class);
        [$order, $customerService] = $this->pricedOrder();
        $buttonBadge = PriceCatalogItem::query()->where('code', 'BUTTON_BADGE_READY_MADE')->firstOrFail();

        $this->actingAs($customerService, 'staff')
            ->post(route('staff.orders.post-order-add-ons.store', $order), [
                'add_on_mode' => 'catalog',
                'catalog_item_id' => $buttonBadge->id,
                'catalog_quantity' => '9',
            ])
            ->assertSessionHasErrors('catalog_quantity');

        $this->assertSame(0, $order->items()->where('item_type', 'ADDON')->count());

        $this->actingAs($customerService, 'staff')
            ->post(route('staff.orders.post-order-add-ons.store', $order), [
                'add_on_mode' => 'catalog',
                'catalog_item_id' => $buttonBadge->id,
                'catalog_quantity' => '10',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Add-ons saved. RM 15.00 added; total is RM 135.00 and balance due is RM 85.00.');

        $item = $order->items()->where('item_type', 'ADDON')->sole();
        $this->assertSame(10, $item->quantity);
        $this->assertSame('1.50', $item->unit_price);
        $this->assertSame('15.00', $item->line_total);
    }

    public function test_customer_service_can_add_catalog_priced_add_ons_and_update_order_financials(): void
    {
        [$order, $customerService] = $this->pricedOrder();
        $catalogItem = $this->addOn('GUEST_BOOK_A4', 'Guest Book A4', '12.50');

        $this->actingAs($customerService, 'staff')
            ->get(route('staff.orders.show', $order->order_id))
            ->assertSee('post-order-addon-catalog-item')
            ->assertSee('post-order-addon-name')
            ->assertSee('Subtotal');

        $this->actingAs($customerService, 'staff')
            ->post(route('staff.orders.post-order-add-ons.store', $order), [
                'add_on_mode' => 'catalog',
                'catalog_item_id' => $catalogItem->id,
                'catalog_quantity' => '3',
                'request_notes' => 'Customer asked for a guest book with this add-on.',
                'unit_price' => '0.01',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Add-ons saved. RM 37.50 added; total is RM 157.50 and balance due is RM 107.50.');

        $item = $order->items()->where('item_type', 'ADDON')->sole();
        $this->assertSame($catalogItem->id, $item->price_catalog_item_id);
        $this->assertSame('12.50', $item->unit_price);
        $this->assertSame('37.50', $item->line_total);
        $this->assertSame('Customer asked for a guest book with this add-on.', $item->metadata['customer_request_notes']);
        $this->assertSame('137.50', $order->pricingSnapshot()->value('subtotal'));
        $this->assertSame('157.50', $order->pricingSnapshot()->value('total_amount'));
        $this->assertSame('50.00', $order->pricingSnapshot()->value('paid_amount'));
        $this->assertSame('107.50', $order->pricingSnapshot()->value('outstanding_amount'));

        $invoice = $order->invoice()->firstOrFail();
        $this->assertSame('157.50', $invoice->total_amount);
        $this->assertSame('50.00', $invoice->amount_paid);
        $this->assertSame('107.50', $invoice->balance_due);

        $event = $order->statusEvents()->where('event_type', 'ADDON_ADDED')->sole();
        $this->assertSame($customerService->id, $event->actor_user_id);
        $this->assertSame('STAFF', $event->source);
        $this->assertSame('120.00', $event->metadata['total_before']);
        $this->assertSame('157.50', $event->metadata['total_after']);
        $this->assertSame('70.00', $event->metadata['outstanding_before']);
        $this->assertSame('107.50', $event->metadata['outstanding_after']);
        $this->assertSame($item->id, $event->metadata['order_item_id']);
        $this->assertSame('Customer asked for a guest book with this add-on.', $event->metadata['customer_request_notes']);
        $this->assertStringContainsString('Guest Book A4 × 3 (RM 37.50)', $event->reason);

        $this->actingAs($customerService, 'staff')
            ->get(route('staff.orders.show', $order->order_id))
            ->assertSee('Order add-ons added')
            ->assertSee('Guest Book A4 × 3 (RM 37.50)')
            ->assertSee('Customer request: Customer asked for a guest book with this add-on.');
    }

    public function test_customer_service_can_add_a_manual_add_on_and_customers_see_it_in_their_order_summary(): void
    {
        [$order, $customerService] = $this->pricedOrder();
        $description = 'Mockup Cheque - Gold / Rosegold / Silver';

        $this->actingAs($customerService, 'staff')
            ->post(route('staff.orders.post-order-add-ons.store', $order), [
                'add_on_mode' => 'manual',
                'manual_add_on' => [
                    'name' => $description,
                    'quantity' => '1',
                    'unit_price' => '49.00',
                ],
                'request_notes' => 'Customer requested the gold finish.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Add-ons saved. RM 49.00 added; total is RM 169.00 and balance due is RM 119.00.');

        $item = $order->items()->where('item_type', 'ADDON')->sole();
        $this->assertNull($item->price_catalog_item_id);
        $this->assertStringStartsWith('CS-MANUAL-', $item->item_code);
        $this->assertSame($description, $item->description);
        $this->assertSame(1, $item->quantity);
        $this->assertSame('49.00', $item->unit_price);
        $this->assertSame('49.00', $item->line_total);
        $this->assertSame('POST_ORDER_CS_MANUAL', $item->metadata['source']);
        $this->assertSame('Customer requested the gold finish.', $item->metadata['customer_request_notes']);
        $this->assertSame('169.00', $order->pricingSnapshot()->value('total_amount'));
        $this->assertSame('119.00', $order->pricingSnapshot()->value('outstanding_amount'));

        $invoice = $order->invoice()->firstOrFail();
        $this->assertSame('169.00', $invoice->total_amount);
        $this->assertSame('119.00', $invoice->balance_due);

        $invoiceRows = app(BuildInvoiceLineItemsService::class)->build(
            $order->fresh()->load(['items', 'packageSides']),
            $invoice,
        );
        $manualInvoiceRow = collect($invoiceRows)->firstWhere('description', $description);
        $this->assertNotNull($manualInvoiceRow);
        $this->assertSame(49.0, $manualInvoiceRow['unit_price']);
        $this->assertSame(49.0, $manualInvoiceRow['line_total']);

        $accessUrl = app(GenerateOrderAccessLinkService::class)->generate($order->fresh());
        $this->get($accessUrl)
            ->assertRedirect(route('orders.dashboard', ['orderId' => $order->order_id]));
        $this->get(route('orders.dashboard', ['orderId' => $order->order_id]))
            ->assertSee('Additional items added by Customer Service')
            ->assertSee($description)
            ->assertSee('RM 49.00');
    }

    public function test_manual_add_on_requires_a_name_positive_quantity_and_valid_unit_price(): void
    {
        [$order, $customerService] = $this->pricedOrder();

        $this->actingAs($customerService, 'staff')
            ->post(route('staff.orders.post-order-add-ons.store', $order), [
                'add_on_mode' => 'manual',
                'manual_add_on' => [
                    'name' => '',
                    'quantity' => '0',
                    'unit_price' => '0',
                ],
            ])
            ->assertSessionHasErrors([
                'manual_add_on.name',
                'manual_add_on.quantity',
                'manual_add_on.unit_price',
            ]);

        $this->assertSame(0, $order->items()->where('item_type', 'ADDON')->count());
        $this->assertSame('120.00', $order->pricingSnapshot()->value('total_amount'));
    }

    public function test_customer_request_notes_over_500_characters_are_rejected(): void
    {
        [$order, $customerService] = $this->pricedOrder();
        $catalogItem = $this->addOn('GUEST_BOOK_A4', 'Guest Book A4', '12.50');

        $this->actingAs($customerService, 'staff')
            ->post(route('staff.orders.post-order-add-ons.store', $order), [
                'add_ons' => [$catalogItem->id => ['selected' => '1', 'quantity' => '1']],
                'request_notes' => str_repeat('x', 501),
            ])
            ->assertSessionHasErrors('request_notes');

        $this->assertSame(0, $order->items()->where('item_type', 'ADDON')->count());
    }

    public function test_inactive_or_non_add_on_catalog_items_cannot_be_added(): void
    {
        [$order, $customerService] = $this->pricedOrder();
        $inactiveAddOn = $this->addOn('INACTIVE_ADDON', 'Inactive Add-on', '5.00', false);
        $packageItem = $this->addOn('PACKAGE_ITEM', 'Package Item', '5.00', true, 'PACKAGE');

        foreach ([$inactiveAddOn, $packageItem] as $catalogItem) {
            $this->actingAs($customerService, 'staff')
                ->post(route('staff.orders.post-order-add-ons.store', $order), [
                    'add_ons' => [$catalogItem->id => ['selected' => '1', 'quantity' => '1']],
                ])
                ->assertSessionHasErrors('add_ons');
        }

        $this->assertSame(0, $order->items()->where('item_type', 'ADDON')->count());
        $this->assertSame('120.00', $order->pricingSnapshot()->value('total_amount'));
        $this->assertSame(0, $order->statusEvents()->where('event_type', 'ADDON_ADDED')->count());
    }

    public function test_only_customer_service_can_submit_post_order_add_ons(): void
    {
        [$order] = $this->pricedOrder();
        $operationManagement = User::factory()->create([
            'role' => User::ROLE_OM,
            'is_active' => true,
        ]);

        $this->actingAs($operationManagement, 'staff')
            ->post(route('staff.orders.post-order-add-ons.store', $order), [
                'add_on_mode' => 'manual',
                'manual_add_on' => [
                    'name' => 'Manual add-on',
                    'quantity' => '1',
                    'unit_price' => '5.00',
                ],
            ])
            ->assertForbidden();

        $this->assertSame(0, $order->items()->where('item_type', 'ADDON')->count());
    }

    public function test_operation_management_can_view_post_order_add_ons_without_add_controls(): void
    {
        [$order] = $this->pricedOrder();
        $order->items()->create([
            'item_type' => 'ADDON',
            'item_code' => 'CS-MANUAL-READONLY',
            'description' => 'Mockup Cheque',
            'quantity' => 1,
            'unit_price' => '49.00',
            'line_total' => '49.00',
            'metadata' => ['source' => 'POST_ORDER_CS_MANUAL'],
        ]);
        $operationManagement = User::factory()->create([
            'role' => User::ROLE_OM,
            'is_active' => true,
        ]);

        $this->actingAs($operationManagement, 'staff')
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee('Post-order Add-ons')
            ->assertSee('Total amount')
            ->assertSee('Previously added')
            ->assertSee('Mockup Cheque')
            ->assertDontSee('manual_add_on[name]')
            ->assertDontSee('+ Tambah Add-on')
            ->assertDontSee('Add-On item')
            ->assertDontSee('Add Add-On');

        $this->post('/staff/orders/'.$order->order_id.'/add-ons', [
            'code' => 'BANTING_2X4',
            'quantity' => 1,
            'request_id' => (string) Str::uuid(),
        ])->assertNotFound();

        $this->delete('/staff/orders/'.$order->order_id.'/add-ons/1')->assertNotFound();
        $this->post('/admin/orders/'.$order->order_id.'/add-ons')->assertNotFound();
    }

    public function test_customer_service_sees_an_empty_state_when_the_active_add_on_catalog_is_empty(): void
    {
        [$order, $customerService] = $this->pricedOrder();

        $this->actingAs($customerService, 'staff')
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee('Post-order Add-ons')
            ->assertSee('No active catalog add-ons are available.')
            ->assertSee('manual_add_on[name]')
            ->assertSee('manual_add_on[unit_price]')
            ->assertSee('+ Tambah Add-on');
    }

    /** @return array{Order, User} */
    private function pricedOrder(): array
    {
        $customerService = User::factory()->create([
            'role' => User::ROLE_CUSTOMER_SERVICE,
            'is_active' => true,
        ]);
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'package_type' => 'PUTERI_MANIS',
            'customer_name' => 'Post-order Add-on Customer',
            'customer_email' => 'post-order-addon@example.test',
            'customer_phone' => '0123456789',
        ]);
        $order->forceFill([
            'status' => 'READY_FOR_DESIGN',
            'booking_payment_status' => 'PAID',
            'card_quantity' => 200,
        ])->save();
        $order->pricingSnapshot()->create([
            'currency' => 'MYR',
            'subtotal' => '100.00',
            'postage_amount' => '20.00',
            'discount_amount' => '0.00',
            'total_amount' => '120.00',
            'booking_amount' => '50.00',
            'paid_amount' => '0.00',
            'outstanding_amount' => '120.00',
            'calculation_snapshot' => ['package_amount' => '100.00'],
        ]);
        $order->payments()->create([
            'payment_type' => 'BOOKING_DEPOSIT',
            'provider' => 'TEST',
            'amount' => '50.00',
            'currency' => 'MYR',
            'status' => 'PAID',
        ]);
        app(SynchronizeOrderFinancialsService::class)->synchronize($order);

        return [$order->fresh(), $customerService];
    }

    private function addOn(
        string $code,
        string $name,
        string $unitPrice,
        bool $isActive = true,
        string $itemType = 'ADDON',
    ): PriceCatalogItem {
        return PriceCatalogItem::query()->create([
            'code' => $code,
            'item_type' => $itemType,
            'name' => $name,
            'description' => $name.' description',
            'calculation_method' => 'UNIT',
            'unit_price' => $unitPrice,
            'unit_label' => 'unit',
            'is_active' => $isActive,
        ]);
    }
}
