<?php

namespace Tests\Feature\Staff;

use App\Models\Order;
use App\Models\PriceCatalogItem;
use App\Models\User;
use App\Services\Orders\CreateOrderService;
use App\Services\Payments\SynchronizeOrderFinancialsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class StaffPostOrderAddOnsTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_service_can_add_catalog_priced_add_ons_and_update_order_financials(): void
    {
        [$order, $customerService] = $this->pricedOrder();
        $catalogItem = $this->addOn('GUEST_BOOK_A4', 'Guest Book A4', '12.50');

        $this->actingAs($customerService, 'staff')
            ->get(route('staff.orders.show', $order->order_id))
            ->assertSee('post-order-addon-notes')
            ->assertSee('Customer request notes (optional)');

        $this->actingAs($customerService, 'staff')
            ->post(route('staff.orders.post-order-add-ons.store', $order), [
                'add_ons' => [
                    $catalogItem->id => [
                        'selected' => '1',
                        'quantity' => '3',
                    ],
                ],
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
        $catalogItem = $this->addOn('CS_ONLY_ADDON', 'CS Only Add-on', '5.00');
        $operationManagement = User::factory()->create([
            'role' => User::ROLE_OM,
            'is_active' => true,
        ]);

        $this->actingAs($operationManagement, 'staff')
            ->post(route('staff.orders.post-order-add-ons.store', $order), [
                'add_ons' => [$catalogItem->id => ['selected' => '1', 'quantity' => '1']],
            ])
            ->assertForbidden();

        $this->assertSame(0, $order->items()->where('item_type', 'ADDON')->count());
    }

    public function test_operation_management_cannot_see_or_use_the_legacy_add_on_controls(): void
    {
        [$order] = $this->pricedOrder();
        $operationManagement = User::factory()->create([
            'role' => User::ROLE_OM,
            'is_active' => true,
        ]);

        $this->actingAs($operationManagement, 'staff')
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertDontSee('Post-order Add-ons')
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
            ->assertSee('No active add-ons are configured in the price catalog.')
            ->assertDontSee('Add Selected Add-ons');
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
