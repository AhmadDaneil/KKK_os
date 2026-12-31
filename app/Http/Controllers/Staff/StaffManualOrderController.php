<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Services\Orders\CreateOrderService;
use App\Services\Orders\NormalizeCustomerPhoneService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class StaffManualOrderController extends Controller
{
    public function create(): View
    {
        return view('staff.orders.create');
    }

    public function store(
        Request $request,
        CreateOrderService $createOrder,
        NormalizeCustomerPhoneService $phones,
    ): RedirectResponse {
        $validated = $request->validate([
            'package_count' => ['required', 'integer', 'in:1,2'],
            'package_type' => ['required', 'string', 'in:PUTERI_MANIS,JELATA'],
            'side' => ['required_if:package_count,1', 'prohibited_if:package_count,2', 'in:LELAKI,PEREMPUAN'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_email' => ['required', 'email', 'max:255'],
            'customer_phone' => ['required', 'string', 'regex:/^01\d{8,9}$/'],
        ]);

        $validated['customer_phone'] = $phones->normalize($validated['customer_phone']);
        $validated['source'] = 'STAFF';

        $order = DB::transaction(function () use ($request, $validated, $createOrder) {
            $order = $createOrder->create($validated);
            $order->statusEvents()->create([
                'event_type' => 'CUSTOMER_SERVICE_ORDER_CREATED',
                'to_status' => $order->status,
                'actor_user_id' => $request->user()->id,
                'source' => 'STAFF',
                'occurred_at' => now(),
                'metadata' => ['package_count' => $order->package_count],
            ]);

            return $order;
        });

        return redirect()->route('staff.orders.show', $order->order_id)
            ->with('status', 'Order '.$order->order_id.' created. Payment is pending.');
    }
}
