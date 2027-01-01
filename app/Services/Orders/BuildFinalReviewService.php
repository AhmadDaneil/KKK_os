<?php

namespace App\Services\Orders;

use App\Models\Order;

class BuildFinalReviewService
{
    public function __construct(
        private BuildOrderPricingService $pricing,
    ) {}

    public function build(Order $order): array
    {
        $order->load([
            'couples',
            'packageSides.design',
            'packageSides.parents',
            'packageSides.event.contacts',
            'fulfilment',
        ]);

        return $this->buildFromQuote($order, $this->pricing->quote($order));
    }

    /** @param array<string, mixed> $pricing */
    public function buildFromQuote(Order $order, array $pricing): array
    {
        $couple = $order->couples->firstWhere('couple_number', 1);
        $secondCouple = $order->couples->firstWhere('couple_number', 2);

        return [
            'order_id' => $order->order_id,
            'customer_reference' => $order->displayCustomerReference(),
            'customer_name' => $order->customer_name,
            'package_count' => $order->package_count,
            'payment_plan' => $order->payment_plan ?? 'DEPOSIT',
            'card_quantity' => $order->card_quantity,
            'package_format' => $order->package_format,
            'first_event_side' => $order->first_event_side,
            'jumlah_hantaran' => (int) $order->package_count === 2 ? $order->jumlah_hantaran : null,
            'status' => $order->status,
            'has_second_couple' => (bool) $order->has_second_couple,
            'pricing' => [
                'currency' => $pricing['currency'],
                'package_amount' => $pricing['package_amount'],
                'add_on_amount' => $pricing['add_on_amount'],
                'subtotal_amount' => $pricing['subtotal_amount'],
                'postage_amount' => $pricing['postage_amount'],
                'delivery_label' => $pricing['delivery']['region_label'],
                'total_amount' => $pricing['total_amount'],
                'deposit_amount' => $pricing['deposit_amount'],
                'catalog_item_code' => $pricing['package']['catalog_item']->code,
            ],

            'couple' => [
                'groom_name' => $couple?->groom_name,
                'groom_abbreviation' => $couple?->groom_abbreviation,
                'bride_name' => $couple?->bride_name,
                'bride_abbreviation' => $couple?->bride_abbreviation,
                'additional_note' => $couple?->additional_note,
            ],

            'second_couple' => [
                'groom_name' => $secondCouple?->groom_name,
                'groom_abbreviation' => $secondCouple?->groom_abbreviation,
                'bride_name' => $secondCouple?->bride_name,
                'bride_abbreviation' => $secondCouple?->bride_abbreviation,
            ],

            'package_sides' => $order->packageSides
                ->sortBy(fn ($side) => $side->side === ($order->first_event_side ?: 'PEREMPUAN') ? 0 : 1)
                ->map(function ($side) {
                    return [
                        'side' => $side->side,

                        'design' => [
                            'theme' => $side->design?->theme,
                            'design_code' => $side->design?->design_code,
                            'card_title' => $side->design?->card_title,
                            'has_card_image' => filled($side->design?->card_image_path),
                        ],

                        'additional_products' => $side->additional_products ?? [],

                        'parents' => [
                            'father_name' => $side->parents?->father_name,
                            'mother_name' => $side->parents?->mother_name,
                            'second_father_name' => $side->parents?->second_father_name,
                            'second_mother_name' => $side->parents?->second_mother_name,
                            'additional_note' => $side->parents?->additional_note,
                        ],

                        'event' => [
                            'day_name' => $side->event?->day_name,
                            'event_date' => $side->event?->event_date?->format('Y-m-d'),
                            'hijri_date' => $side->event?->hijri_date,
                            'meal_time' => $side->event?->meal_time,
                            'meal_end_time' => $side->event?->meal_end_time,
                            'bersanding_time' => $side->event?->bersanding_time,
                            'venue_name' => $side->event?->venue_name,
                            'full_address' => $side->event?->full_address,
                            'google_maps_url' => $side->event?->google_maps_url,

                            'contacts' => $side->event?->contacts
                                ?->sortBy('contact_number')
                                ->values()
                                ->map(fn ($contact) => [
                                    'contact_number' => $contact->contact_number,
                                    'name' => $contact->contact_name,
                                    'phone' => $contact->contact_phone,
                                ])->all() ?? [],
                        ],
                    ];
                })
                ->values()
                ->all(),

            'fulfilment' => [
                'method' => $order->fulfilment?->method,
                'recipient_name' => $order->fulfilment?->recipient_name,
                'recipient_phone' => $order->fulfilment?->recipient_phone,
                'shipping_address' => $order->fulfilment?->shipping_address,
            ],
        ];
    }
}
