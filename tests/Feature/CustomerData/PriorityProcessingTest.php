<?php

namespace Tests\Feature\CustomerData;

use App\Services\Invoices\BuildInvoiceLineItemsService;
use App\Services\Orders\BuildOrderPricingService;
use App\Services\Orders\CreateOrderService;
use App\Services\Orders\OrderAddOnCatalogService;
use App\Services\Orders\SaveOrderDraftService;
use Database\Seeders\KkkPackagePriceCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PriorityProcessingTest extends TestCase
{
    use RefreshDatabase;

    public function test_priority_fee_follows_card_quantity_and_is_in_the_invoice(): void
    {
        $this->seed(KkkPackagePriceCatalogSeeder::class);
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
            'package_type' => 'PUTERI_MANIS',
        ]);

        app(SaveOrderDraftService::class)->save($order, [
            'sides' => ['LELAKI' => ['card_quantity' => 100]],
            'priority_processing' => '1',
        ]);

        $item = $order->items()->where('item_code', OrderAddOnCatalogService::PRIORITY_PROCESSING_CODE)->firstOrFail();
        $this->assertSame('80.00', (string) $item->line_total);
        $quote = app(BuildOrderPricingService::class)->quote($order->fresh());
        $this->assertSame('80.00', $quote['add_on_amount']);
        $this->assertTrue(collect(app(BuildInvoiceLineItemsService::class)->buildFromQuote($order->fresh(), $quote))
            ->contains(fn (array $row): bool => $row['description'] === 'Priority processing' && $row['line_total'] === 80.0));

        app(SaveOrderDraftService::class)->save($order, ['sides' => ['LELAKI' => ['card_quantity' => 500]]]);
        $this->assertSame('100.00', (string) $item->fresh()->line_total);

        app(SaveOrderDraftService::class)->save($order, ['priority_processing' => '0']);
        $this->assertSame(0, $order->items()->where('item_code', OrderAddOnCatalogService::PRIORITY_PROCESSING_CODE)->count());
    }

    public function test_two_packages_are_charged_separately(): void
    {
        $this->seed(KkkPackagePriceCatalogSeeder::class);
        $order = app(CreateOrderService::class)->create([
            'package_count' => 2,
            'package_type' => 'PUTERI_MANIS',
        ]);

        app(SaveOrderDraftService::class)->save($order, [
            'sides' => [
                'LELAKI' => ['card_quantity' => 100],
                'PEREMPUAN' => ['card_quantity' => 500],
            ],
            'priority_processing' => '1',
        ]);

        $items = $order->items()->where('item_code', 'like', OrderAddOnCatalogService::PRIORITY_PROCESSING_CODE.'%')->get();
        $this->assertCount(2, $items);
        $this->assertSame('80.00', (string) $items->firstWhere('side', 'LELAKI')->line_total);
        $this->assertSame('100.00', (string) $items->firstWhere('side', 'PEREMPUAN')->line_total);
        $this->assertSame('180.00', app(BuildOrderPricingService::class)->quote($order->fresh())['add_on_amount']);
    }

    public function test_priority_price_tiers(): void
    {
        $catalog = app(OrderAddOnCatalogService::class);
        foreach ([30 => 8000, 400 => 8000, 500 => 10000, 600 => 12000, 800 => 16000, 1000 => 20000] as $quantity => $price) {
            $this->assertSame($price, $catalog->priorityProcessingPriceCents($quantity));
        }
        $this->assertNull($catalog->priorityProcessingPriceCents(1001));
    }
}
