<?php

namespace Database\Seeders;

use App\Models\PriceCatalogItem;
use App\Services\Orders\OrderAddOnCatalogService;
use Illuminate\Database\Seeder;

class StaffPostOrderAddOnCatalogSeeder extends Seeder
{
    public function run(OrderAddOnCatalogService $catalog): void
    {
        foreach ($catalog->options() as $code => $option) {
            PriceCatalogItem::query()->updateOrCreate(
                ['code' => $code],
                [
                    'item_type' => 'ADDON',
                    'name' => $option['label'],
                    'description' => $option['description'],
                    'calculation_method' => 'UNIT',
                    'unit_price' => $catalog->formatCents($option['unit_price_cents']),
                    'unit_label' => $option['min_quantity'] > 1 ? 'pcs' : 'unit',
                    'is_active' => true,
                    'metadata' => [
                        'source' => 'POST_ORDER_CS_CATALOG',
                        'base_unit_price' => $catalog->formatCents($option['base_unit_price_cents']),
                        'postage' => $catalog->formatCents($option['postage_cents']),
                        'minimum_quantity' => $option['min_quantity'],
                        'option_label' => $option['option_label'],
                    ],
                ],
            );
        }
    }
}
