<?php

namespace Tests\Feature\CustomerData;

use App\Services\Invoices\BuildInvoiceLineItemsService;
use App\Services\Orders\BuildOrderPricingService;
use App\Services\Orders\CreateOrderService;
use App\Services\Orders\OrderAddOnCatalogService;
use App\Services\Orders\SaveOrderDraftService;
use Database\Seeders\KkkPackagePriceCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StickerPromoAddOnTest extends TestCase
{
    use RefreshDatabase;

    public function test_puteri_manis_sticker_prices_match_the_promo_and_appear_in_the_invoice(): void
    {
        $this->seed(KkkPackagePriceCatalogSeeder::class);
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'package_type' => 'PUTERI_MANIS',
        ]);
        $catalog = app(OrderAddOnCatalogService::class);
        $options = $catalog->customerOptions($order);
        $prices = [
            3 => [20, 30, 35, 40, 45, 50, 55, 60, 65, 70],
            5 => [35, 45, 55, 65, 75, 85, 95, 100, 105, 115],
        ];

        foreach ($prices as $size => $tierPrices) {
            foreach ($tierPrices as $index => $price) {
                $pieces = ($index + 1) * 100;
                $this->assertSame($price * 100, $options["STICKER_PROMO_{$size}CM_{$pieces}PCS"]['unit_price_cents']);
            }
        }

        app(SaveOrderDraftService::class)->save($order, [
            'sides' => ['LELAKI' => ['card_quantity' => 100]],
            'add_ons' => [
                'STICKER_PROMO_3CM_100PCS' => ['quantity' => 2],
                'STICKER_PROMO_5CM_1000PCS' => ['quantity' => 1],
            ],
        ]);
        $order->refresh();

        $quote = app(BuildOrderPricingService::class)->quote($order);
        $this->assertSame('155.00', $quote['add_on_amount']);
        $this->assertSame('303.00', $quote['subtotal_amount']);

        $invoiceRows = app(BuildInvoiceLineItemsService::class)->buildFromQuote($order, $quote);
        $this->assertTrue(collect($invoiceRows)->contains(fn (array $row): bool => $row['description'] === 'Sticker 3cm 100 pcs (square)' && $row['quantity'] === 2 && $row['line_total'] === 40.0));
        $this->assertTrue(collect($invoiceRows)->contains(fn (array $row): bool => $row['description'] === 'Sticker 5cm 1000 pcs (square)' && $row['quantity'] === 1 && $row['line_total'] === 115.0));
    }

    public function test_sticker_promo_cannot_be_added_to_other_packages(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'package_type' => 'JELATA',
        ]);

        $this->assertArrayNotHasKey('STICKER_PROMO_3CM_100PCS', app(OrderAddOnCatalogService::class)->customerOptions($order));
        $this->expectException(ValidationException::class);

        app(SaveOrderDraftService::class)->save($order, [
            'add_ons' => ['STICKER_PROMO_3CM_100PCS' => ['quantity' => 1]],
        ]);
    }
}
