<?php

namespace App\Services\Orders;

use App\Models\Order;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class SaveOrderDraftService
{
    public function __construct(
        private ResolvePackagePriceService $packagePriceResolver,
        private OrderAddOnCatalogService $addOnCatalog,
    ) {}

    public function save(Order $order, array $data): Order
    {
        if ($order->status !== 'DETAILS_INCOMPLETE') {
            throw ValidationException::withMessages([
                'order' => 'Confirmed order details cannot be changed.',
            ]);
        }

        $newUploadedPaths = [];
        $oldPathsToDelete = [];
        $unusedUploadedPaths = [];

        try {
            $savedOrder = DB::transaction(function () use (
                $order,
                $data,
                &$newUploadedPaths,
                &$oldPathsToDelete,
                &$unusedUploadedPaths
            ): Order {
                $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                if ($order->status !== 'DETAILS_INCOMPLETE') {
                    throw ValidationException::withMessages(['order' => 'Confirmed order details cannot be changed.']);
                }

                $order->load([
                    'couples',
                    'packageSides.design',
                    'packageSides.parents',
                    'packageSides.event.contacts',
                    'fulfilment',
                ]);

                if (array_key_exists('has_second_couple', $data)) {
                    $order->has_second_couple = (string) $data['has_second_couple'] === '1';
                    $order->save();

                    if (! $order->has_second_couple) {
                        $order->couples->firstWhere('couple_number', 2)?->update([
                            'groom_name' => null,
                            'groom_abbreviation' => null,
                            'bride_name' => null,
                            'bride_abbreviation' => null,
                        ]);

                        foreach ($order->packageSides as $packageSide) {
                            $packageSide->parents?->update([
                                'second_father_name' => null,
                                'second_mother_name' => null,
                            ]);
                        }
                    }
                }

                if ((int) $order->package_count === 2) {
                    $order->forceFill([
                        'package_format' => $data['package_format']
                            ?? $order->package_format
                            ?? 'SEPARATE',
                        'first_event_side' => $data['first_event_side']
                            ?? $order->first_event_side
                            ?? 'PEREMPUAN',
                        'jumlah_hantaran' => array_key_exists('jumlah_hantaran', $data)
                            ? $this->cleanString($data['jumlah_hantaran'])
                            : $order->jumlah_hantaran,
                    ])->save();
                }

                if (array_key_exists('couple', $data)) {
                    $couple = $order->couples->firstWhere('couple_number', 1);

                    if (! $couple) {
                        throw ValidationException::withMessages([
                            'couple' => 'Main couple structure is missing for this order.',
                        ]);
                    }

                    $couple->update([
                        'groom_name' => $this->cleanString(
                            Arr::get($data, 'couple.groom_name')
                        ),
                        'groom_abbreviation' => $this->normalizeShortName(Arr::get($data, 'couple.groom_abbreviation')),
                        'bride_name' => $this->cleanString(
                            Arr::get($data, 'couple.bride_name')
                        ),
                        'bride_abbreviation' => $this->normalizeShortName(Arr::get($data, 'couple.bride_abbreviation')),
                        'additional_note' => $this->cleanMultiline(Arr::get($data, 'couple.additional_note')),
                    ]);
                }

                if (array_key_exists('second_couple', $data)) {
                    $secondCouple = $order->couples->firstWhere('couple_number', 2);

                    if (! $secondCouple) {
                        throw ValidationException::withMessages([
                            'second_couple' => 'Second couple structure is missing for this order.',
                        ]);
                    }

                    $secondCouple->update([
                        'groom_name' => $this->cleanString(
                            Arr::get($data, 'second_couple.groom_name')
                        ),
                        'groom_abbreviation' => $this->normalizeShortName(Arr::get($data, 'second_couple.groom_abbreviation')),
                        'bride_name' => $this->cleanString(
                            Arr::get($data, 'second_couple.bride_name')
                        ),
                        'bride_abbreviation' => $this->normalizeShortName(Arr::get($data, 'second_couple.bride_abbreviation')),
                    ]);
                }

                foreach ((array) ($data['sides'] ?? []) as $sideName => $sideData) {
                    if (! in_array($sideName, ['LELAKI', 'PEREMPUAN'], true)) {
                        throw ValidationException::withMessages([
                            "sides.$sideName" => 'Unsupported package side.',
                        ]);
                    }

                    $packageSide = $order->packageSides->firstWhere('side', $sideName);

                    if (! $packageSide) {
                        throw ValidationException::withMessages([
                            "sides.$sideName" => 'This package side does not belong to the order.',
                        ]);
                    }

                    if (array_key_exists('card_quantity', $sideData)) {
                        $packageSide->update([
                            'card_quantity' => $sideData['card_quantity'] === null
                                ? null
                                : (int) $sideData['card_quantity'],
                        ]);
                    }

                    if (array_key_exists('design', $sideData)) {
                        $designData = [
                            'theme' => $this->cleanString(
                                Arr::get($sideData, 'design.theme')
                            ),
                            'design_code' => $this->normalizeDesignCode(
                                Arr::get($sideData, 'design.design_code')
                            ),
                            'card_title' => $this->cleanString(
                                Arr::get($sideData, 'design.card_title')
                            ),
                        ];

                        $cardImage = Arr::get($sideData, 'design.card_image');
                        $removeCardImage = filter_var(
                            Arr::get($sideData, 'design.remove_card_image', false),
                            FILTER_VALIDATE_BOOLEAN
                        );
                        $oldPath = $packageSide->design->card_image_path;

                        if ($cardImage instanceof UploadedFile) {
                            $newPath = $this->storeCardImage(
                                $order->order_id,
                                $sideName,
                                $cardImage
                            );

                            $newUploadedPaths[] = $newPath;
                            $designData['card_image_path'] = $newPath;

                            if (is_string($oldPath) && $oldPath !== '') {
                                $oldPathsToDelete[] = $oldPath;
                            }
                        } elseif ($removeCardImage) {
                            $designData['card_image_path'] = null;

                            if (is_string($oldPath) && $oldPath !== '') {
                                $oldPathsToDelete[] = $oldPath;
                            }
                        }

                        $packageSide->design->update($designData);
                    }

                    if (array_key_exists('additional_products', $sideData)) {
                        $products = collect((array) $sideData['additional_products'])
                            ->only(['banner', 'banting'])
                            ->map(function (array $product): array {
                                return [
                                    'enabled' => (bool) ($product['enabled'] ?? false),
                                    'size' => $this->cleanString($product['size'] ?? null),
                                    'quantity' => isset($product['quantity'])
                                        ? (int) $product['quantity']
                                        : 1,
                                    'material' => $this->cleanString(
                                        $product['material'] ?? null
                                    ),
                                    'orientation' => $this->cleanString(
                                        $product['orientation'] ?? null
                                    ),
                                    'instructions' => $this->cleanString(
                                        $product['instructions'] ?? null
                                    ),
                                ];
                            })
                            ->all();

                        $packageSide->update([
                            'additional_products' => $products ?: null,
                        ]);
                    }

                    if (array_key_exists('parents', $sideData)) {
                        $packageSide->parents->update([
                            'father_name' => $this->cleanString(
                                Arr::get($sideData, 'parents.father_name')
                            ),
                            'mother_name' => $this->cleanString(
                                Arr::get($sideData, 'parents.mother_name')
                            ),
                            'second_father_name' => $order->has_second_couple
                                ? $this->cleanString(Arr::get($sideData, 'parents.second_father_name'))
                                : null,
                            'second_mother_name' => $order->has_second_couple
                                ? $this->cleanString(Arr::get($sideData, 'parents.second_mother_name'))
                                : null,
                            'additional_note' => $this->cleanMultiline(Arr::get($sideData, 'parents.additional_note')),
                        ]);
                    }

                    if (array_key_exists('event', $sideData)) {
                        $event = $packageSide->event;
                        $eventDate = $this->emptyToNull(
                            Arr::get($sideData, 'event.event_date')
                        );

                        $event->update([
                            'day_name' => $eventDate
                                ? $this->malayDayName($eventDate)
                                : $this->cleanString(
                                    Arr::get($sideData, 'event.day_name')
                                ),
                            'event_date' => $eventDate,
                            'hijri_date' => $this->cleanString(
                                Arr::get($sideData, 'event.hijri_date')
                            ),
                            'meal_time' => $this->emptyToNull(
                                Arr::get($sideData, 'event.meal_time')
                            ),
                            'meal_end_time' => $this->emptyToNull(
                                Arr::get($sideData, 'event.meal_end_time')
                            ),
                            'bersanding_time' => $this->emptyToNull(
                                Arr::get($sideData, 'event.bersanding_time')
                            ),
                            'venue_name' => $this->cleanString(
                                Arr::get($sideData, 'event.venue_name')
                            ),
                            'full_address' => $this->cleanMultiline(
                                Arr::get($sideData, 'event.full_address')
                            ),
                            'google_maps_url' => $this->cleanString(
                                Arr::get($sideData, 'event.google_maps_url')
                            ),
                        ]);

                        foreach (
                            (array) Arr::get($sideData, 'event.contacts', []) as $contactNumber => $contactData
                        ) {
                            $contactNumber = (int) $contactNumber;

                            if (! in_array($contactNumber, [1, 2, 3], true)) {
                                throw ValidationException::withMessages([
                                    "sides.$sideName.event.contacts.$contactNumber" => 'Only contact persons 1 to 3 are supported.',
                                ]);
                            }

                            $contact = $event->contacts
                                ->firstWhere('contact_number', $contactNumber);

                            if (! $contact) {
                                throw ValidationException::withMessages([
                                    "sides.$sideName.event.contacts.$contactNumber" => 'Contact slot is missing.',
                                ]);
                            }

                            $contact->update([
                                'contact_name' => $this->cleanString(
                                    $contactData['contact_name'] ?? null
                                ),
                                'contact_phone' => $this->normalizePhone(
                                    $contactData['contact_phone'] ?? null
                                ),
                            ]);
                        }
                    }
                }

                $sideQuantities = $order->packageSides->pluck('card_quantity');
                $expectedSideCount = (int) $order->package_count;

                $hasCompleteSideQuantities =
                    $sideQuantities->count() === $expectedSideCount
                    && $sideQuantities->every(
                        fn ($quantity): bool => $quantity !== null && (int) $quantity > 0
                    );

                if ($hasCompleteSideQuantities) {
                    $order->forceFill([
                        'card_quantity' => $sideQuantities->sum(
                            fn ($quantity): int => (int) $quantity
                        ),
                    ])->save();

                    $this->packagePriceResolver->resolve(
                        $order->fresh(['packageSides'])
                    );
                } else {
                    $order->forceFill([
                        'card_quantity' => null,
                    ])->save();
                }

                if (
                    (int) $order->package_count === 2
                    && $order->package_format === 'FOLDED'
                ) {
                    $firstSide = $order->packageSides
                        ->firstWhere('side', $order->first_event_side);

                    $secondSide = $order->packageSides->firstWhere(
                        'side',
                        $order->first_event_side === 'LELAKI'
                            ? 'PEREMPUAN'
                            : 'LELAKI'
                    );

                    if ($firstSide?->design && $secondSide?->design) {
                        $firstSideName = $firstSide->side;
                        $secondSideName = $secondSide->side;
                        $firstUpload = Arr::get(
                            $data,
                            "sides.$firstSideName.design.card_image"
                        );
                        $secondUpload = Arr::get(
                            $data,
                            "sides.$secondSideName.design.card_image"
                        );
                        $removeCardImage = filter_var(
                            Arr::get($data, "sides.$firstSideName.design.remove_card_image", false)
                                || Arr::get($data, "sides.$secondSideName.design.remove_card_image", false),
                            FILTER_VALIDATE_BOOLEAN
                        );

                        if ($firstUpload instanceof UploadedFile) {
                            $cardImagePath = $firstSide->design->card_image_path;
                        } elseif ($secondUpload instanceof UploadedFile) {
                            $cardImagePath = $secondSide->design->card_image_path;
                        } elseif ($removeCardImage) {
                            $cardImagePath = null;
                        } else {
                            $cardImagePath = $firstSide->design->card_image_path;
                        }

                        foreach ([
                            $firstSide->design->card_image_path,
                            $secondSide->design->card_image_path,
                        ] as $existingPath) {
                            if (! is_string($existingPath) || $existingPath === $cardImagePath) {
                                continue;
                            }

                            if (in_array($existingPath, $newUploadedPaths, true)) {
                                $unusedUploadedPaths[] = $existingPath;
                            } else {
                                $oldPathsToDelete[] = $existingPath;
                            }
                        }

                        $secondSide->design->update([
                            'theme' => $firstSide->design->theme,
                            'design_code' => $firstSide->design->design_code,
                            'card_title' => $firstSide->design->card_title,
                            'card_image_path' => $cardImagePath,
                        ]);

                        if ($firstSide->design->card_image_path !== $cardImagePath) {
                            $firstSide->design->update([
                                'card_image_path' => $cardImagePath,
                            ]);
                        }
                    }
                }

                if (array_key_exists('fulfilment', $data)) {
                    $method = Arr::get($data, 'fulfilment.method');
                    $method = $method === '' ? null : $method;

                    $fulfilment = $order->fulfilment;

                    if (! $fulfilment) {
                        throw ValidationException::withMessages([
                            'fulfilment' => 'Fulfilment structure is missing for this order.',
                        ]);
                    }

                    $fulfilment->update([
                        'method' => $method,
                        'recipient_name' => $method === 'COURIER'
                            ? $this->cleanString(
                                Arr::get($data, 'fulfilment.recipient_name')
                            )
                            : null,
                        'recipient_phone' => $method === 'COURIER'
                            ? $this->normalizePhone(
                                Arr::get($data, 'fulfilment.recipient_phone')
                            )
                            : null,
                        'shipping_address' => $method === 'COURIER'
                            ? $this->cleanMultiline(
                                Arr::get($data, 'fulfilment.shipping_address')
                            )
                            : null,
                    ]);
                }

                if (array_key_exists('add_ons', $data)) {
                    $this->syncAddOns($order, $data['add_ons']);
                }

                $this->syncPriorityProcessing($order, $data);

                // Save Draft never confirms the order.
                $order->forceFill([
                    'status' => 'DETAILS_INCOMPLETE',
                    'details_confirmed_at' => null,
                ])->save();

                return $order->fresh([
                    'couples',
                    'packageSides.design',
                    'packageSides.parents',
                    'packageSides.event.contacts',
                    'fulfilment',
                ]);
            });
        } catch (Throwable $exception) {
            foreach (array_unique($newUploadedPaths) as $path) {
                Storage::disk('local')->delete($path);
            }

            throw $exception;
        }

        foreach (array_unique($oldPathsToDelete) as $path) {
            if (! in_array($path, $newUploadedPaths, true)) {
                Storage::disk('local')->delete($path);
            }
        }

        foreach (array_unique($unusedUploadedPaths) as $path) {
            Storage::disk('local')->delete($path);
        }

        return $savedOrder;
    }

    /** @param array<string, array{quantity: int|string, notes?: string|null}> $selections */
    private function syncAddOns(Order $order, array $selections): void
    {
        $options = $this->addOnCatalog->customerOptions($order);

        foreach ($selections as $code => $selection) {
            $option = $options[$code] ?? null;
            $quantity = is_array($selection) ? filter_var($selection['quantity'] ?? null, FILTER_VALIDATE_INT) : false;
            if ($option === null || $quantity === false || $quantity < 0 || $quantity > 100000
                || ($quantity > 0 && $quantity < $option['min_quantity'])) {
                throw ValidationException::withMessages([
                    "add_ons.{$code}.quantity" => 'Choose a valid Add-On quantity. Minimum for this item: '.($option['min_quantity'] ?? 1).'.',
                ]);
            }
        }

        $existingByCode = $order->items()->where('item_type', 'ADDON')->get()->groupBy('item_code');

        foreach ($options as $code => $option) {
            $quantity = (int) ($selections[$code]['quantity'] ?? 0);
            $notes = $quantity > 0 ? $this->cleanString($selections[$code]['notes'] ?? null) : null;
            $description = Str::limit($option['description'].($notes ? ' - '.$notes : ''), 160);
            $unitPrice = $this->addOnCatalog->formatCents($option['unit_price_cents']);
            $existingItems = $existingByCode->get($code, collect());

            if ($quantity > 0 && $existingItems->count() === 1) {
                $existing = $existingItems->first();
                if ($existing->quantity === $quantity && (string) $existing->unit_price === $unitPrice
                    && $existing->description === $description) {
                    continue;
                }
            }

            foreach ($existingItems as $item) {
                $item->delete();
            }

            if ($quantity === 0) {
                continue;
            }

            $order->items()->create([
                'item_type' => 'ADDON',
                'item_code' => $code,
                'description' => $description,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'line_total' => $this->addOnCatalog->formatCents($option['unit_price_cents'] * $quantity),
                'metadata' => [
                    'source' => 'CUSTOMER',
                    'notes' => $notes,
                    'base_unit_price' => $this->addOnCatalog->formatCents($option['base_unit_price_cents']),
                    'welcome_board_postage_per_unit' => $this->addOnCatalog->formatCents($option['postage_cents']),
                    'minimum_quantity' => $option['min_quantity'],
                ],
            ]);
        }
    }

    /** @param array<string, mixed> $data */
    private function syncPriorityProcessing(Order $order, array $data): void
    {
        $priorityCode = OrderAddOnCatalogService::PRIORITY_PROCESSING_CODE;
        $existingItems = $order->items()->where('item_type', 'ADDON')
            ->where('item_code', 'like', $priorityCode.'%')->get()->keyBy('item_code');

        if (! array_key_exists('priority_processing', $data) && $existingItems->isEmpty()) {
            return;
        }

        if (($data['priority_processing'] ?? ($existingItems->isEmpty() ? '0' : '1')) === '0') {
            foreach ($existingItems as $existingItem) {
                $existingItem->delete();
            }

            return;
        }

        $sides = $order->packageSides->isEmpty() ? collect([null]) : $order->packageSides;
        $activeCodes = [];

        foreach ($sides as $side) {
            $sideName = (int) $order->package_count === 2 ? $side?->side : null;
            $code = $sideName === null ? $priorityCode : $priorityCode.'_'.$sideName;
            $activeCodes[] = $code;
            $cardQuantity = (int) ($side?->card_quantity ?? 0);
            $priceCents = $cardQuantity > 0 ? $this->addOnCatalog->priorityProcessingPriceCents($cardQuantity) : 0;
            if ($priceCents === null) {
                throw ValidationException::withMessages([
                    'priority_processing' => 'Priority processing is available for 30 to 1000 cards per package.',
                ]);
            }

            $price = $this->addOnCatalog->formatCents($priceCents);
            $attributes = [
                'description' => $sideName === null ? 'Priority processing' : 'Priority processing — '.($sideName === 'LELAKI' ? "Groom's side" : "Bride's side"),
                'side' => $sideName,
                'quantity' => 1,
                'unit_price' => $price,
                'line_total' => $price,
                'metadata' => ['source' => 'CUSTOMER', 'card_quantity' => $cardQuantity],
            ];

            if ($existingItems->has($code)) {
                $existingItems->get($code)->update($attributes);
            } else {
                $order->items()->create($attributes + ['item_type' => 'ADDON', 'item_code' => $code]);
            }
        }

        foreach ($existingItems as $code => $existingItem) {
            if (! in_array($code, $activeCodes, true)) {
                $existingItem->delete();
            }
        }
    }

    private function malayDayName(string $date): string
    {
        return [
            'Ahad',
            'Isnin',
            'Selasa',
            'Rabu',
            'Khamis',
            'Jumaat',
            'Sabtu',
        ][Carbon::parse($date)->dayOfWeek];
    }

    private function storeCardImage(
        string $orderId,
        string $sideName,
        UploadedFile $image
    ): string {
        $sourcePath = $image->getRealPath();

        if (! is_string($sourcePath) || $sourcePath === '') {
            throw new RuntimeException('Unable to read card image file.');
        }

        $imageInfo = @getimagesize($sourcePath);

        if (! is_array($imageInfo)) {
            throw new RuntimeException('Unable to read card image dimensions.');
        }

        $source = match ($imageInfo[2] ?? null) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($sourcePath),
            IMAGETYPE_PNG => @imagecreatefrompng($sourcePath),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp')
                ? @imagecreatefromwebp($sourcePath)
                : false,
            default => false,
        };

        if ($source === false) {
            throw new RuntimeException('Unable to process card image.');
        }

        $targetWidth = 900;
        $targetHeight = 1200;
        $sourceWidth = (int) $imageInfo[0];
        $sourceHeight = (int) $imageInfo[1];
        $sourceRatio = $sourceWidth / $sourceHeight;
        $targetRatio = $targetWidth / $targetHeight;

        if ($sourceRatio > $targetRatio) {
            $cropHeight = $sourceHeight;
            $cropWidth = (int) round($sourceHeight * $targetRatio);
            $sourceX = (int) floor(($sourceWidth - $cropWidth) / 2);
            $sourceY = 0;
        } else {
            $cropWidth = $sourceWidth;
            $cropHeight = (int) round($sourceWidth / $targetRatio);
            $sourceX = 0;
            $sourceY = (int) floor(($sourceHeight - $cropHeight) / 2);
        }

        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));

        imagecopyresampled(
            $target,
            $source,
            0,
            0,
            $sourceX,
            $sourceY,
            $targetWidth,
            $targetHeight,
            $cropWidth,
            $cropHeight
        );

        ob_start();
        $encoded = imagejpeg($target, null, 90);
        $contents = ob_get_clean();

        imagedestroy($target);
        imagedestroy($source);

        if (! $encoded || ! is_string($contents)) {
            throw new RuntimeException('Unable to standardize card image.');
        }

        $directory = "orders/{$orderId}/{$sideName}";
        $storedPath = $directory.'/card-image-'.Str::uuid().'.jpg';

        if (! Storage::disk('local')->put($storedPath, $contents)) {
            throw new RuntimeException('Unable to store card image.');
        }

        return $storedPath;
    }

    private function normalizeShortName(mixed $value): ?string
    {
        $value = $this->cleanString($value);

        if ($value === null) {
            return null;
        }

        return mb_strtoupper(mb_substr($value, 0, 1, 'UTF-8'), 'UTF-8')
            .mb_strtolower(mb_substr($value, 1, null, 'UTF-8'), 'UTF-8');
    }

    private function cleanString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = preg_replace('/\s+/u', ' ', trim((string) $value));

        return $value === '' ? null : $value;
    }

    private function cleanMultiline(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = str_replace(["\r\n", "\r"], "\n", trim($value));

        $lines = array_map(
            fn ($line) => preg_replace('/[ \t]+/u', ' ', trim($line)),
            explode("\n", $value)
        );

        $lines = array_values(
            array_filter($lines, fn ($line) => $line !== '')
        );

        return $lines === [] ? null : implode("\n", $lines);
    }

    private function normalizeDesignCode(mixed $value): ?string
    {
        $value = $this->cleanString($value);

        return $value === null ? null : mb_strtoupper($value);
    }

    private function normalizePhone(mixed $value): ?string
    {
        $value = $this->cleanString($value);

        if ($value === null) {
            return null;
        }

        // Safe V1 normalization: remove common visual separators only.
        return preg_replace('/[\s\-()]+/', '', $value);
    }

    private function emptyToNull(mixed $value): mixed
    {
        return $value === '' ? null : $value;
    }
}
