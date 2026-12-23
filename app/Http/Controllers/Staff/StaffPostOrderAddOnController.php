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
            'add_ons' => ['required', 'array', 'min:1', 'max:500'],
            'add_ons.*.selected' => ['sometimes', 'boolean'],
            'add_ons.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'request_notes' => ['nullable', 'string', 'max:500'],
        ], [
            'add_ons.required' => 'Select at least one add-on.',
            'add_ons.min' => 'Select at least one add-on.',
            'add_ons.*.quantity.required' => 'Enter a quantity for each add-on row.',
        ]);

        $selectedAddOns = collect($validated['add_ons'])
            ->filter(fn (array $addOn): bool => filter_var($addOn['selected'] ?? false, FILTER_VALIDATE_BOOLEAN))
            ->map(fn (array $addOn, string|int $catalogItemId): array => [
                'catalog_item_id' => (int) $catalogItemId,
                'quantity' => (int) $addOn['quantity'],
            ])
            ->values()
            ->all();

        if ($selectedAddOns === []) {
            throw ValidationException::withMessages([
                'add_ons' => 'Select at least one add-on.',
            ]);
        }

        /** @var User $actor */
        $actor = $request->user();
        $result = $addPostOrderAddOns->add($order, $actor, $selectedAddOns, $validated['request_notes'] ?? null);

        return back()->with(
            'status',
            "Add-ons saved. RM {$result['added_amount']} added; total is RM {$result['total_amount']} and balance due is RM {$result['outstanding_amount']}."
        );
    }
}
