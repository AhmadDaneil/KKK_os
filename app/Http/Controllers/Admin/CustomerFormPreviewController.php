<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EventContact;
use App\Models\Order;
use App\Models\OrderCouple;
use App\Models\OrderDesign;
use App\Models\OrderEvent;
use App\Models\OrderFulfilment;
use App\Models\OrderPackageSide;
use App\Models\OrderParent;
use App\Services\Invoices\BuildInvoiceLineItemsService;
use App\Services\Orders\BuildCustomerProgressService;
use App\Services\Orders\BuildFinalReviewService;
use App\Services\Orders\BuildOrderPricingService;
use App\Services\Orders\BuildTestOrderQuantityOptionsService;
use App\Services\Orders\OrderAddOnCatalogService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class CustomerFormPreviewController extends Controller
{
    private const PREVIEW_BRANDS = ['kingkadkahwin', 'royalicious', 'destinasi-raja-sehari', 'cetaking'];

    private const PREVIEW_HEADERS = [
        'Cache-Control' => 'private, no-store',
        'Content-Security-Policy' => "sandbox allow-scripts allow-same-origin; form-action 'none'; object-src 'none'; frame-ancestors 'self'",
        'X-Robots-Tag' => 'noindex, nofollow',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'no-referrer',
    ];

    public function show(Request $request): View
    {
        return view('admin.customer-form-preview', $this->selection($request) + [
            'preview' => $request->query('view') === 'summary' ? 'summary' : 'form',
            'payment' => $request->query('payment') === 'pending' ? 'pending' : 'paid',
        ]);
    }

    public function document(
        Request $request,
        BuildCustomerProgressService $progress,
        BuildTestOrderQuantityOptionsService $quantityOptions,
        OrderAddOnCatalogService $addOns,
    ): Response {
        $selection = $this->selection($request);
        [$order, $quantities, $pairs] = $this->sampleData($request, $quantityOptions);

        return response()->view('orders.dashboard', [
            'order' => $order,
            'progress' => $progress->build($order),
            'quantityOptions' => $quantities,
            'validQuantityPairs' => $pairs,
            'customerAddOnOptions' => $addOns->customerOptions($order),
            'customerServiceAddOns' => collect(),
            'selectedAddOns' => collect(),
            'confirmationAcknowledgements' => [],
            'isAdminPreview' => true,
            'previewBrandName' => $selection['brandName'],
            'previewBrandLogo' => $selection['brandLogo'],
        ])->withHeaders(self::PREVIEW_HEADERS);
    }

    public function summary(
        Request $request,
        BuildTestOrderQuantityOptionsService $quantityOptions,
        BuildOrderPricingService $pricing,
        BuildFinalReviewService $review,
        BuildInvoiceLineItemsService $lineItems,
    ): Response {
        $selection = $this->selection($request);
        [$order] = $this->sampleData($request, $quantityOptions);
        $order->created_at = now();
        $order->booking_payment_status = $request->query('payment') === 'pending' ? 'PENDING' : 'PAID';
        $order->setRelation('items', collect());

        try {
            $quote = $pricing->quote($order);
        } catch (ValidationException) {
            return response()->view('admin.customer-form-preview-unavailable', [], 422)
                ->withHeaders(self::PREVIEW_HEADERS);
        }

        return response()->view('orders.order-summary', [
            'order' => $order,
            'review' => $review->buildFromQuote($order, $quote),
            'lineItems' => $lineItems->buildFromQuote($order, $quote),
            'depositPaid' => $order->booking_payment_status === 'PAID' ? (float) $quote['deposit_amount'] : 0.0,
            'confirmationAcknowledgements' => [
                'responsibility_acknowledged' => true,
                'post_confirmation_liability_acknowledged' => true,
            ],
            'isAdminPreview' => true,
            'previewBrandName' => $selection['brandName'],
            'previewBrandLogo' => $selection['brandLogo'],
        ])->withHeaders(self::PREVIEW_HEADERS);
    }

    /** @return array{Order, Collection, array} */
    private function sampleData(Request $request, BuildTestOrderQuantityOptionsService $quantityOptions): array
    {
        $selection = $this->selection($request);
        $order = new Order([
            'order_id' => 'ADMIN-FORM-PREVIEW',
            'customer_reference' => $selection['referencePrefix'].'-260529-001',
            'source' => 'DIRECT',
            'package_count' => $selection['packages'],
            'package_type' => $selection['package'],
            'package_format' => 'SEPARATE',
            'first_event_side' => $selection['side'],
            'customer_name' => 'Sample Customer',
            'customer_email' => 'preview@example.com',
            'customer_phone' => '0123456789',
            'status' => 'DETAILS_INCOMPLETE',
        ]);
        $order->setRelation('couples', collect([new OrderCouple([
            'couple_number' => 1,
            'groom_name' => 'Muhammad Syafiq Bin Rahim',
            'groom_abbreviation' => 'Syafiq',
            'bride_name' => 'Nur Awanis Binti Azman',
            'bride_abbreviation' => 'Awanis',
        ])]));

        $sides = $selection['packages'] === 2
            ? [$selection['side'], $selection['side'] === 'LELAKI' ? 'PEREMPUAN' : 'LELAKI']
            : [$selection['side']];

        $order->setRelation('packageSides', collect($sides)->map(function (string $side): OrderPackageSide {
            $package = new OrderPackageSide(['side' => $side, 'card_quantity' => 200]);
            $package->setRelation('design', new OrderDesign([
                'theme' => 'DESA',
                'design_code' => 'CKD-001',
                'card_title' => 'MAJLIS PERKAHWINAN',
            ]));
            $package->setRelation('parents', new OrderParent([
                'father_name' => 'Ahmad Bin Biro',
                'mother_name' => 'Safiyyah Binti Musa',
            ]));
            $event = new OrderEvent([
                'day_name' => 'Sabtu',
                'event_date' => '2027-03-27',
                'venue_name' => 'Sample Wedding Hall',
                'full_address' => 'Sample Address, Melaka',
                'meal_time' => '12:00',
                'meal_end_time' => '16:00',
                'bersanding_time' => '13:30',
            ]);
            $event->setRelation('contacts', collect([new EventContact([
                'contact_number' => 1,
                'contact_name' => 'Sample Contact',
                'contact_phone' => '0123456789',
            ])]));
            $package->setRelation('event', $event);

            return $package;
        }));

        $order->setRelation('fulfilment', new OrderFulfilment(['method' => 'PICKUP']));

        foreach (['invoice', 'pricingSnapshot', 'confirmation', 'fulfilmentJob', 'packingJob'] as $relation) {
            $order->setRelation($relation, null);
        }

        foreach (['payments', 'items', 'designJobs', 'progressUpdates'] as $relation) {
            $order->setRelation($relation, collect());
        }

        $catalog = $quantityOptions->build()[$selection['package']] ?? ['single' => [], 'pairs' => []];
        $quantities = collect($catalog['single'])->pluck('quantity')
            ->merge(collect($catalog['pairs'])->pluck('groom'))
            ->merge(collect($catalog['pairs'])->pluck('bride'))
            ->unique()->sort()->values();
        $pairs = $selection['packages'] === 1
            ? $quantities->map(fn (int $quantity): array => [$selection['side'] => $quantity])->all()
            : collect($catalog['pairs'])->map(fn (array $pair): array => [
                'LELAKI' => $pair['groom'],
                'PEREMPUAN' => $pair['bride'],
            ])->all();
        $samplePair = $selection['packages'] === 1
            ? [$selection['side'] => $catalog['single'][0]['quantity'] ?? null]
            : ($pairs[0] ?? []);
        foreach ($order->packageSides as $package) {
            $package->card_quantity = $samplePair[$package->side] ?? null;
        }

        $order->card_quantity = (int) $order->packageSides->sum('card_quantity');

        return [$order, $quantities, $pairs];
    }

    /** @return array{brand: string, brandName: string, brandLogo: string, referencePrefix: string, packages: int, side: string, package: string} */
    private function selection(Request $request): array
    {
        $requestedBrand = $request->query('brand');
        $brand = is_string($requestedBrand) && in_array($requestedBrand, self::PREVIEW_BRANDS, true)
            ? $requestedBrand
            : 'kingkadkahwin';
        $channels = config('kingkadkahwin.booking.whatsapp_channels');
        $assets = config('kingkadkahwin.booking.brand_assets');

        return [
            'brand' => $brand,
            'brandName' => $channels[$brand]['name'],
            'brandLogo' => $assets[$brand]['logo'],
            'referencePrefix' => config("kingkadkahwin.booking.reference_prefixes.{$brand}"),
            'package' => $request->query('package') === 'PUTERI_MANIS' ? 'PUTERI_MANIS' : 'JELATA',
            'packages' => $request->query('packages') === '2' ? 2 : 1,
            'side' => $request->query('side') === 'PEREMPUAN' ? 'PEREMPUAN' : 'LELAKI',
        ];
    }
}
