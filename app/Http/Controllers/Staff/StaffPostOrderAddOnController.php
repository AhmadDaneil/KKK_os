<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\User;
use App\Services\Orders\AddPostOrderAddOnsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class StaffPostOrderAddOnController extends Controller
{
    public function store(
        Request $request,
        Order $order,
        AddPostOrderAddOnsService $addPostOrderAddOns,
    ): RedirectResponse {
        $validated = $request->validate([
            'add_on_mode' => ['nullable', 'in:catalog,manual'],
            'catalog_item_id' => ['nullable', 'required_if:add_on_mode,catalog', 'integer', 'min:1'],
            'catalog_quantity' => ['nullable', 'required_if:add_on_mode,catalog', 'integer', 'min:1', 'max:100000'],
            'manual_add_on' => ['sometimes', 'array'],
            'manual_add_on.name' => ['nullable', 'required_if:add_on_mode,manual', 'string', 'max:160'],
            'manual_add_on.quantity' => ['nullable', 'required_if:add_on_mode,manual', 'integer', 'min:1', 'max:100000'],
            'manual_add_on.unit_price' => ['nullable', 'required_if:add_on_mode,manual', 'decimal:0,2', 'min:0.01', 'max:99999.99'],
            'add_ons' => ['sometimes', 'array', 'max:500'],
            'add_ons.*.selected' => ['sometimes', 'boolean'],
            'add_ons.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'request_notes' => ['nullable', 'string', 'max:500'],
        ], [
            'catalog_item_id.required_if' => 'Choose an add-on from the price catalog.',
            'catalog_quantity.required_if' => 'Enter a quantity for the catalog add-on.',
            'manual_add_on.name.required_if' => 'Enter an add-on name or description.',
            'manual_add_on.quantity.required_if' => 'Enter a quantity for the custom add-on.',
            'manual_add_on.unit_price.required_if' => 'Enter the unit price for the custom add-on.',
            'manual_add_on.unit_price.decimal' => 'Enter a unit price with no more than two decimal places.',
            'add_ons.*.quantity.required' => 'Enter a quantity for each add-on row.',
        ]);

        $selectedAddOns = [];
        $manualAddOn = null;

        if (($validated['add_on_mode'] ?? null) === 'catalog') {
            $selectedAddOns[] = [
                'catalog_item_id' => (int) $validated['catalog_item_id'],
                'quantity' => (int) $validated['catalog_quantity'],
            ];
        } elseif (($validated['add_on_mode'] ?? null) === 'manual') {
            $manualAddOn = [
                'name' => trim($validated['manual_add_on']['name']),
                'quantity' => (int) $validated['manual_add_on']['quantity'],
                'unit_price' => (string) $validated['manual_add_on']['unit_price'],
            ];
        } else {
            $selectedAddOns = collect($validated['add_ons'] ?? [])
                ->filter(fn (array $addOn): bool => filter_var($addOn['selected'] ?? false, FILTER_VALIDATE_BOOLEAN))
                ->map(fn (array $addOn, string|int $catalogItemId): array => [
                    'catalog_item_id' => (int) $catalogItemId,
                    'quantity' => (int) $addOn['quantity'],
                ])
                ->values()
                ->all();
        }

        if ($selectedAddOns === [] && $manualAddOn === null) {
            throw ValidationException::withMessages([
                'add_ons' => 'Choose an add-on from the catalog or enter a custom add-on.',
            ]);
        }

        /** @var User $actor */
        $actor = $request->user();
        $result = $addPostOrderAddOns->add(
            $order,
            $actor,
            $selectedAddOns,
            $validated['request_notes'] ?? null,
            $manualAddOn,
        );

        return back()->with(
            'status',
            "Add-ons saved. RM {$result['added_amount']} added; total is RM {$result['total_amount']} and balance due is RM {$result['outstanding_amount']}."
        );
    }
}
