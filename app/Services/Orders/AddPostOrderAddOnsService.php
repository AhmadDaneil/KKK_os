<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PriceCatalogItem;
use App\Models\User;
use App\Services\Payments\SynchronizeOrderFinancialsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AddPostOrderAddOnsService
{
    public function __construct(
        private SynchronizeOrderFinancialsService $financials,
    ) {}

    /**
     * @param  list<array{catalog_item_id: int, quantity: int}>  $addOns
     * @param  array{name: string, quantity: int, unit_price: string}|null  $manualAddOn
     * @return array{added_amount: string, total_amount: string, outstanding_amount: string}
     */
    public function add(
        Order $order,
        User $actor,
        array $addOns,
        ?string $requestNotes = null,
        ?array $manualAddOn = null,
    ): array {
        $requestNotes = filled($requestNotes) ? trim($requestNotes) : null;
        $manualAddOn = $this->normalizeManualAddOn($manualAddOn);

        if ($addOns === [] && $manualAddOn === null) {
            throw ValidationException::withMessages([
                'add_ons' => 'Select at least one add-on.',
            ]);
        }

        return DB::transaction(function () use ($order, $actor, $addOns, $requestNotes, $manualAddOn): array {
            $lockedOrder = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $lockedOrder->loadMissing('packingJob');

            if (
                $lockedOrder->status === 'DETAILS_INCOMPLETE'
                || $lockedOrder->isAssignmentLocked()
                || in_array($lockedOrder->status, ['PACKING', 'PACKED', 'READY_FOR_FULFILMENT', 'READY_FOR_PICKUP', 'SHIPPED'], true)
                || ($lockedOrder->packingJob && $lockedOrder->packingJob->status !== 'READY_FOR_PACKING')
            ) {
                throw ValidationException::withMessages([
                    'add_ons' => 'Add-ons can only be added to an active order before packing starts.',
                ]);
            }

            $snapshot = $lockedOrder->pricingSnapshot()->lockForUpdate()->first();

            if ($snapshot === null) {
                throw ValidationException::withMessages([
                    'add_ons' => 'This order has no pricing snapshot and cannot accept add-ons.',
                ]);
            }

            $normalizedAddOns = collect($addOns)
                ->map(function (array $addOn): array {
                    $catalogItemId = (int) ($addOn['catalog_item_id'] ?? 0);
                    $quantity = (int) ($addOn['quantity'] ?? 0);

                    if ($catalogItemId < 1 || $quantity < 1 || $quantity > 100000) {
                        throw ValidationException::withMessages([
                            'add_ons' => 'Each selected add-on needs a valid item and quantity.',
                        ]);
                    }

                    return [
                        'catalog_item_id' => $catalogItemId,
                        'quantity' => $quantity,
                    ];
                })
                ->values();

            $catalogItems = $normalizedAddOns->isEmpty()
                ? collect()
                : PriceCatalogItem::query()
                    ->where('item_type', 'ADDON')
                    ->where('is_active', true)
                    ->whereIn('id', $normalizedAddOns->pluck('catalog_item_id')->all())
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

            if ($catalogItems->count() !== $normalizedAddOns->pluck('catalog_item_id')->unique()->count()) {
                throw ValidationException::withMessages([
                    'add_ons' => 'One or more selected add-ons are no longer available. Refresh the page and try again.',
                ]);
            }

            $addedAmountCents = 0;
            $auditItems = [];
            $orderItemIds = [];

            foreach ($normalizedAddOns as $addOn) {
                $catalogItem = $catalogItems->get($addOn['catalog_item_id']);
                $unitPriceCents = $this->toCents((string) $catalogItem->unit_price);
                $quantity = $addOn['quantity'];
                $minimumQuantity = max(1, (int) data_get($catalogItem->metadata, 'minimum_quantity', 1));

                if ($quantity < $minimumQuantity) {
                    throw ValidationException::withMessages([
                        'catalog_quantity' => "This add-on requires a minimum quantity of {$minimumQuantity}.",
                    ]);
                }

                $lineTotalCents = $unitPriceCents * $quantity;
                $addedAmountCents += $lineTotalCents;

                $orderItem = $lockedOrder->items()->create([
                    'price_catalog_item_id' => $catalogItem->id,
                    'item_type' => 'ADDON',
                    'item_code' => $catalogItem->code,
                    'description' => $catalogItem->name,
                    'quantity' => $quantity,
                    'unit_price' => $this->fromCents($unitPriceCents),
                    'line_total' => $this->fromCents($lineTotalCents),
                    'metadata' => [
                        'source' => 'POST_ORDER_CS',
                        'unit_label' => $catalogItem->unit_label,
                        'customer_request_notes' => $requestNotes,
                    ],
                ]);
                $orderItemIds[] = $orderItem->id;

                $auditItems[] = [
                    'order_item_id' => $orderItem->id,
                    'catalog_item_id' => $catalogItem->id,
                    'code' => $catalogItem->code,
                    'description' => $catalogItem->name,
                    'quantity' => $quantity,
                    'unit_price' => $this->fromCents($unitPriceCents),
                    'line_total' => $this->fromCents($lineTotalCents),
                    'customer_request_notes' => $requestNotes,
                ];
            }

            if ($manualAddOn !== null) {
                $lineTotalCents = $manualAddOn['unit_price_cents'] * $manualAddOn['quantity'];
                $addedAmountCents += $lineTotalCents;
                $itemCode = 'CS-MANUAL-'.Str::uuid();
                $orderItem = $lockedOrder->items()->create([
                    'price_catalog_item_id' => null,
                    'item_type' => 'ADDON',
                    'item_code' => $itemCode,
                    'description' => $manualAddOn['name'],
                    'quantity' => $manualAddOn['quantity'],
                    'unit_price' => $this->fromCents($manualAddOn['unit_price_cents']),
                    'line_total' => $this->fromCents($lineTotalCents),
                    'metadata' => [
                        'source' => 'POST_ORDER_CS_MANUAL',
                        'unit_label' => 'unit',
                        'added_by_user_id' => $actor->id,
                        'customer_request_notes' => $requestNotes,
                    ],
                ]);
                $orderItemIds[] = $orderItem->id;
                $auditItems[] = [
                    'order_item_id' => $orderItem->id,
                    'catalog_item_id' => null,
                    'code' => $itemCode,
                    'description' => $manualAddOn['name'],
                    'quantity' => $manualAddOn['quantity'],
                    'unit_price' => $this->fromCents($manualAddOn['unit_price_cents']),
                    'line_total' => $this->fromCents($lineTotalCents),
                    'customer_request_notes' => $requestNotes,
                ];
            }

            $oldTotalCents = $this->toCents((string) $snapshot->total_amount);
            $oldOutstandingCents = $this->toCents((string) $snapshot->outstanding_amount);
            $newSubtotalCents = $this->toCents((string) $snapshot->subtotal) + $addedAmountCents;
            $newTotalCents = $oldTotalCents + $addedAmountCents;
            $paidAmountCents = $lockedOrder->payments()
                ->where('status', 'PAID')
                ->where('currency', $snapshot->currency)
                ->get(['amount'])
                ->sum(fn ($payment): int => $this->toCents((string) $payment->amount));
            $outstandingAmountCents = max(0, $newTotalCents - $paidAmountCents);

            $calculationSnapshot = $snapshot->calculation_snapshot ?? [];
            $existingPostOrderAddOns = (array) ($calculationSnapshot['post_order_add_ons'] ?? []);
            $allAddOnItems = $lockedOrder->items()
                ->where('item_type', 'ADDON')
                ->get(['description', 'quantity', 'unit_price', 'line_total']);
            $allAddOnAmountCents = $allAddOnItems->sum(
                fn (OrderItem $item): int => $this->toCents((string) $item->line_total)
            );
            $calculationSnapshot['add_on_amount'] = $this->fromCents($allAddOnAmountCents);
            $calculationSnapshot['add_ons'] = $allAddOnItems->toArray();
            $calculationSnapshot['post_order_add_ons'] = array_values(array_merge($existingPostOrderAddOns, $auditItems));
            $calculationSnapshot['post_order_add_ons_total'] = $this->fromCents(
                $this->toCents((string) ($calculationSnapshot['post_order_add_ons_total'] ?? '0.00'))
                    + $addedAmountCents
            );

            $snapshot->update([
                'subtotal' => $this->fromCents($newSubtotalCents),
                'total_amount' => $this->fromCents($newTotalCents),
                'paid_amount' => $this->fromCents($paidAmountCents),
                'outstanding_amount' => $this->fromCents($outstandingAmountCents),
                'calculation_snapshot' => $calculationSnapshot,
            ]);

            $this->financials->synchronize($lockedOrder);

            $auditItemSummary = implode('; ', array_map(
                fn (array $item): string => sprintf(
                    '%s × %d (RM %s)',
                    $item['description'],
                    $item['quantity'],
                    $item['line_total'],
                ),
                $auditItems,
            ));

            $lockedOrder->statusEvents()->create([
                'event_type' => 'ADDON_ADDED',
                'from_status' => $lockedOrder->status,
                'to_status' => $lockedOrder->status,
                'reason' => sprintf(
                    'Customer service added %s. Total add-ons: RM %s; order total: RM %s; outstanding balance: RM %s.',
                    $auditItemSummary,
                    $this->fromCents($addedAmountCents),
                    $this->fromCents($newTotalCents),
                    $this->fromCents($outstandingAmountCents),
                ),
                'actor_user_id' => $actor->id,
                'source' => 'STAFF',
                'occurred_at' => now(),
                'metadata' => [
                    'order_item_id' => count($orderItemIds) === 1 ? $orderItemIds[0] : null,
                    'order_item_ids' => $orderItemIds,
                    'items' => $auditItems,
                    'customer_request_notes' => $requestNotes,
                    'added_amount' => $this->fromCents($addedAmountCents),
                    'total_before' => $this->fromCents($oldTotalCents),
                    'total_after' => $this->fromCents($newTotalCents),
                    'paid_amount' => $this->fromCents($paidAmountCents),
                    'outstanding_before' => $this->fromCents($oldOutstandingCents),
                    'outstanding_after' => $this->fromCents($outstandingAmountCents),
                ],
            ]);

            return [
                'added_amount' => $this->fromCents($addedAmountCents),
                'total_amount' => $this->fromCents($newTotalCents),
                'outstanding_amount' => $this->fromCents($outstandingAmountCents),
            ];
        }, 3);
    }

    private function toCents(string $amount): int
    {
        if (! preg_match('/^(\d+)(?:\.([0-9]{1,2}))?$/', $amount, $matches)) {
            throw ValidationException::withMessages([
                'add_ons' => 'A saved order amount is invalid. Contact an administrator before changing this order.',
            ]);
        }

        return ((int) $matches[1] * 100) + (int) str_pad($matches[2] ?? '', 2, '0');
    }

    /** @param array{name?: mixed, quantity?: mixed, unit_price?: mixed}|null $manualAddOn
     * @return array{name: string, quantity: int, unit_price_cents: int}|null
     */
    private function normalizeManualAddOn(?array $manualAddOn): ?array
    {
        if ($manualAddOn === null) {
            return null;
        }

        $name = trim((string) ($manualAddOn['name'] ?? ''));
        $quantity = (int) ($manualAddOn['quantity'] ?? 0);
        $unitPriceCents = $this->toCents((string) ($manualAddOn['unit_price'] ?? ''));

        if ($name === '' || mb_strlen($name) > 160) {
            throw ValidationException::withMessages([
                'manual_add_on.name' => 'Enter an add-on name or description up to 160 characters.',
            ]);
        }

        if ($quantity < 1 || $quantity > 100000) {
            throw ValidationException::withMessages([
                'manual_add_on.quantity' => 'Enter a quantity between 1 and 100000.',
            ]);
        }

        if ($unitPriceCents < 1 || $unitPriceCents > 9999999) {
            throw ValidationException::withMessages([
                'manual_add_on.unit_price' => 'Enter a unit price between RM 0.01 and RM 99999.99.',
            ]);
        }

        return [
            'name' => $name,
            'quantity' => $quantity,
            'unit_price_cents' => $unitPriceCents,
        ];
    }

    private function fromCents(int $amount): string
    {
        return sprintf('%d.%02d', intdiv($amount, 100), $amount % 100);
    }
}
