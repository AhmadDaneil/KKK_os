<?php

namespace App\Http\Controllers;

use App\Services\Orders\CustomerOrderSessionAccessService;
use Illuminate\Http\Request;

class CustomerOrderThankYouController extends Controller
{
    public function show(
        Request $request,
        string $orderId,
        CustomerOrderSessionAccessService $access,
    ) {
        $order = $access->resolve($request, $orderId);

        if ($order->details_confirmed_at === null) {
            return redirect()->route('orders.dashboard', [
                'orderId' => $order->order_id,
            ]);
        }

        $order->load('invoice');

        return view('orders.thank-you', [
            'order' => $order,
            'invoiceAvailable' => $order->booking_payment_status === 'PAID'
                && $order->invoice?->issued_at !== null,
        ]);
    }
}
