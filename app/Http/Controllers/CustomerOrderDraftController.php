<?php

namespace App\Http\Controllers;

use App\Services\Orders\CustomerOrderSessionAccessService;
use App\Services\Orders\InitializeOrderStructureService;
use App\Services\Orders\OrderAddOnCatalogService;
use App\Services\Orders\SaveOrderDraftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CustomerOrderDraftController extends Controller
{
    public function update(
        Request $request,
        string $orderId,
        CustomerOrderSessionAccessService $access,
        InitializeOrderStructureService $initializeOrderStructure,
        SaveOrderDraftService $saveDraft,
        OrderAddOnCatalogService $addOnCatalog,
    ): RedirectResponse|JsonResponse {
        $order = $access->resolveDraft($request, $orderId);
        $order->loadMissing('packageSides');
        $needsSinglePackageSide = $order->status === 'DETAILS_INCOMPLETE'
            && (int) $order->package_count === 1
            && $order->packageSides->isEmpty();

        foreach (['couple', 'second_couple'] as $coupleKey) {
            $coupleInput = $request->input($coupleKey);

            if (! is_array($coupleInput)) {
                continue;
            }

            foreach (['groom_abbreviation', 'bride_abbreviation'] as $abbreviationKey) {
                if (is_string($coupleInput[$abbreviationKey] ?? null)) {
                    $coupleInput[$abbreviationKey] = preg_replace_callback(
                        '/^(\\s*)(\\S)/u',
                        static fn (array $matches): string => $matches[1].mb_strtoupper($matches[2], 'UTF-8'),
                        $coupleInput[$abbreviationKey],
                    ) ?? $coupleInput[$abbreviationKey];
                }
            }

            $request->merge([$coupleKey => $coupleInput]);
        }

        $validated = $request->validate([
            'card_quantity' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'priority_processing' => ['sometimes', 'in:0,1'],
            'has_second_couple' => ['sometimes', 'in:0,1'],
            'add_ons' => ['sometimes', 'array:'.implode(',', array_keys($addOnCatalog->customerOptions($order)))],
            'add_ons.*' => ['array:quantity,notes'],
            'add_ons.*.quantity' => ['required', 'integer', 'min:0', 'max:100000'],
            'add_ons.*.notes' => ['nullable', 'string', 'max:80'],
            'couple' => ['sometimes', 'array'],
            'couple.groom_name' => ['nullable', 'string', 'max:255'],
            'couple.groom_abbreviation' => ['nullable', 'string', 'max:6'],
            'couple.bride_name' => ['nullable', 'string', 'max:255'],
            'couple.bride_abbreviation' => ['nullable', 'string', 'max:6'],
            'couple.additional_note' => ['nullable', 'string', 'max:2000'],

            'second_couple' => ['sometimes', 'array'],
            'second_couple.groom_name' => ['nullable', 'string', 'max:255'],
            'second_couple.groom_abbreviation' => ['nullable', 'string', 'max:6'],
            'second_couple.bride_name' => ['nullable', 'string', 'max:255'],
            'second_couple.bride_abbreviation' => ['nullable', 'string', 'max:6'],

            'sides' => ['sometimes', 'array'],
            'single_package_side' => [
                $needsSinglePackageSide ? 'required' : ((int) $order->package_count === 1 ? 'sometimes' : 'prohibited'),
                'nullable',
                'in:LELAKI,PEREMPUAN',
            ],
            'package_format' => [
                'sometimes',
                'string',
                $order->package_format === 'FOLDED' ? 'in:SEPARATE,FOLDED' : 'in:SEPARATE',
            ],
            'first_event_side' => ['sometimes', 'string', 'in:LELAKI,PEREMPUAN'],
            'jumlah_hantaran' => [(int) $order->package_count === 2 ? 'sometimes' : 'prohibited', 'nullable', 'string', 'max:255'],

            'sides.LELAKI.design.theme' => ['nullable', 'string', 'max:255', 'not_regex:/^AKIKAH$/i'],
            'sides.LELAKI.design.design_code' => ['nullable', 'string', 'max:100', 'not_regex:/^CKQ-\d{3}$/i'],
            'sides.LELAKI.design.card_title' => ['nullable', 'string', 'max:255'],
            'sides.LELAKI.design.card_title_choice' => ['nullable', 'string', 'in:MAJLIS PERKAHWINAN,MAJLIS KESYUKURAN'],
            'sides.LELAKI.design.card_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'sides.LELAKI.design.remove_card_image' => ['sometimes', 'boolean'],
            'sides.LELAKI.additional_products' => ['sometimes', 'array'],
            'sides.LELAKI.additional_products.*.enabled' => ['nullable', 'boolean'],
            'sides.LELAKI.additional_products.*.size' => ['nullable', 'string', 'max:100'],
            'sides.LELAKI.additional_products.*.quantity' => ['nullable', 'integer', 'min:1', 'max:100'],
            'sides.LELAKI.additional_products.*.material' => ['nullable', 'string', 'max:100'],
            'sides.LELAKI.additional_products.*.orientation' => ['nullable', 'in:LANDSCAPE,PORTRAIT'],
            'sides.LELAKI.additional_products.*.instructions' => ['nullable', 'string', 'max:1000'],
            'sides.LELAKI.parents.father_name' => ['nullable', 'string', 'max:255'],
            'sides.LELAKI.parents.mother_name' => ['nullable', 'string', 'max:255'],
            'sides.LELAKI.parents.second_father_name' => ['nullable', 'string', 'max:255'],
            'sides.LELAKI.parents.second_mother_name' => ['nullable', 'string', 'max:255'],
            'sides.LELAKI.parents.additional_note' => ['nullable', 'string', 'max:2000'],
            'sides.LELAKI.event.day_name' => ['nullable', 'string', 'max:50'],
            'sides.LELAKI.event.event_date' => ['nullable', 'date'],
            'sides.LELAKI.event.hijri_date' => ['nullable', 'string', 'max:100'],
            'sides.LELAKI.event.meal_time' => ['nullable', 'date_format:H:i'],
            'sides.LELAKI.event.meal_end_time' => ['nullable', 'date_format:H:i', 'after:sides.LELAKI.event.meal_time'],
            'sides.LELAKI.event.bersanding_time' => ['nullable', 'date_format:H:i'],
            'sides.LELAKI.event.venue_name' => ['nullable', 'string', 'max:255'],
            'sides.LELAKI.event.full_address' => ['nullable', 'string', 'max:2000'],
            'sides.LELAKI.event.google_maps_url' => ['nullable', 'url:http,https', 'max:2000'],
            'sides.LELAKI.event.contacts' => ['sometimes', 'array'],
            'sides.LELAKI.event.contacts.*.contact_name' => ['nullable', 'string', 'max:255'],
            'sides.LELAKI.event.contacts.*.contact_phone' => ['nullable', 'string', 'regex:/^01\d{8,9}$/'],
            'sides.LELAKI.card_quantity' => ['sometimes', 'nullable', 'integer', 'min:1'],

            'sides.PEREMPUAN.design.theme' => ['nullable', 'string', 'max:255', 'not_regex:/^AKIKAH$/i'],
            'sides.PEREMPUAN.design.design_code' => ['nullable', 'string', 'max:100', 'not_regex:/^CKQ-\d{3}$/i'],
            'sides.PEREMPUAN.design.card_title' => ['nullable', 'string', 'max:255'],
            'sides.PEREMPUAN.design.card_title_choice' => ['nullable', 'string', 'in:MAJLIS PERKAHWINAN,MAJLIS KESYUKURAN'],
            'sides.PEREMPUAN.design.card_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'sides.PEREMPUAN.design.remove_card_image' => ['sometimes', 'boolean'],
            'sides.PEREMPUAN.additional_products' => ['sometimes', 'array'],
            'sides.PEREMPUAN.additional_products.*.enabled' => ['nullable', 'boolean'],
            'sides.PEREMPUAN.additional_products.*.size' => ['nullable', 'string', 'max:100'],
            'sides.PEREMPUAN.additional_products.*.quantity' => ['nullable', 'integer', 'min:1', 'max:100'],
            'sides.PEREMPUAN.additional_products.*.material' => ['nullable', 'string', 'max:100'],
            'sides.PEREMPUAN.additional_products.*.orientation' => ['nullable', 'in:LANDSCAPE,PORTRAIT'],
            'sides.PEREMPUAN.additional_products.*.instructions' => ['nullable', 'string', 'max:1000'],
            'sides.PEREMPUAN.parents.father_name' => ['nullable', 'string', 'max:255'],
            'sides.PEREMPUAN.parents.mother_name' => ['nullable', 'string', 'max:255'],
            'sides.PEREMPUAN.parents.second_father_name' => ['nullable', 'string', 'max:255'],
            'sides.PEREMPUAN.parents.second_mother_name' => ['nullable', 'string', 'max:255'],
            'sides.PEREMPUAN.parents.additional_note' => ['nullable', 'string', 'max:2000'],
            'sides.PEREMPUAN.event.day_name' => ['nullable', 'string', 'max:50'],
            'sides.PEREMPUAN.event.event_date' => ['nullable', 'date'],
            'sides.PEREMPUAN.event.hijri_date' => ['nullable', 'string', 'max:100'],
            'sides.PEREMPUAN.event.meal_time' => ['nullable', 'date_format:H:i'],
            'sides.PEREMPUAN.event.meal_end_time' => ['nullable', 'date_format:H:i', 'after:sides.PEREMPUAN.event.meal_time'],
            'sides.PEREMPUAN.event.bersanding_time' => ['nullable', 'date_format:H:i'],
            'sides.PEREMPUAN.event.venue_name' => ['nullable', 'string', 'max:255'],
            'sides.PEREMPUAN.event.full_address' => ['nullable', 'string', 'max:2000'],
            'sides.PEREMPUAN.event.google_maps_url' => ['nullable', 'url:http,https', 'max:2000'],
            'sides.PEREMPUAN.event.contacts' => ['sometimes', 'array'],
            'sides.PEREMPUAN.event.contacts.*.contact_name' => ['nullable', 'string', 'max:255'],
            'sides.PEREMPUAN.event.contacts.*.contact_phone' => ['nullable', 'string', 'regex:/^01\d{8,9}$/'],
            'sides.PEREMPUAN.card_quantity' => ['sometimes', 'nullable', 'integer', 'min:1'],

            'fulfilment' => ['sometimes', 'array'],
            'fulfilment.method' => ['nullable', 'in:COURIER,PICKUP'],
            'fulfilment.recipient_name' => ['nullable', 'string', 'max:255'],
            'fulfilment.recipient_phone' => ['nullable', 'string', 'regex:/^01\d{8,9}$/'],
            'fulfilment.shipping_address' => ['nullable', 'string', 'max:2000'],
            'responsibility_acknowledged' => ['sometimes', 'accepted'],
            'post_confirmation_liability_acknowledged' => ['sometimes', 'accepted'],
        ], [
            'sides.*.event.contacts.*.contact_phone.regex' => 'The phone number must contain 10 or 11 digits and start with 01.',
            'fulfilment.recipient_phone.regex' => 'The phone number must contain 10 or 11 digits and start with 01.',
            'responsibility_acknowledged.accepted' => 'You must confirm that you have reviewed all details.',
            'post_confirmation_liability_acknowledged.accepted' => 'You must agree to the post-confirmation liability statement.',
        ]);

        if (array_key_exists('has_second_couple', $validated) && (string) $validated['has_second_couple'] === '0') {
            unset($validated['second_couple']);
        }

        if ($needsSinglePackageSide) {
            $selectedSide = $validated['single_package_side'];
            $initializeOrderStructure->initialize($order, $selectedSide);

            if ($selectedSide === 'PEREMPUAN' && isset($validated['sides']['LELAKI'])) {
                $validated['sides']['PEREMPUAN'] = $validated['sides']['LELAKI'];
                unset($validated['sides']['LELAKI']);
            }

            unset($validated['single_package_side']);
        } elseif (isset($validated['single_package_side'])) {
            $selectedSide = $validated['single_package_side'];
            $currentPackageSide = $order->packageSides->first();

            if ($currentPackageSide?->side !== $selectedSide) {
                if ($order->packageSides->count() !== 1 || $order->status !== 'DETAILS_INCOMPLETE') {
                    throw ValidationException::withMessages([
                        'single_package_side' => 'The selected side does not match this order.',
                    ]);
                }

                $currentPackageSide->update(['side' => $selectedSide]);
            }

            unset($validated['single_package_side']);
        }

        foreach ($validated['sides'] ?? [] as $side => $sideData) {
            if (! array_key_exists('card_title_choice', $sideData['design'] ?? [])) {
                continue;
            }

            $validated['sides'][$side]['design']['card_title'] = $sideData['design']['card_title_choice'] ?: null;

            unset($validated['sides'][$side]['design']['card_title_choice']);
        }

        $confirmationAcknowledgements = [
            'responsibility_acknowledged' => (bool) ($validated['responsibility_acknowledged'] ?? false),
            'post_confirmation_liability_acknowledged' => (bool) ($validated['post_confirmation_liability_acknowledged'] ?? false),
        ];
        unset(
            $validated['responsibility_acknowledged'],
            $validated['post_confirmation_liability_acknowledged'],
        );

        $saveDraft->save($order, $validated);
        $request->session()->put(
            'customer_order_confirmation_acknowledgements:'.$order->order_id,
            $confirmationAcknowledgements,
        );

        if ($request->expectsJson()) {
            return response()->json([
                'saved' => true,
                'saved_at' => now()->toIso8601String(),
            ]);
        }

        return redirect()
            ->route('orders.dashboard', ['orderId' => $order->order_id])
            ->with('draft_saved', true);
    }
}
