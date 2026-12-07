<?php

namespace App\Http\Controllers;

use App\Services\Invoices\BuildInvoiceLineItemsService;
use App\Services\Orders\BuildFinalReviewService;
use App\Services\Orders\CustomerOrderSessionAccessService;
use App\Services\Orders\ValidateOrderCompletionService;
use Illuminate\Http\Request;

class CustomerOrderReviewController extends Controller
{
    public function show(Request $request, string $orderId, CustomerOrderSessionAccessService $access, ValidateOrderCompletionService $validator, BuildFinalReviewService $review, BuildInvoiceLineItemsService $lineItems)
    {
        $order = $access->resolve($request, $orderId);

        if ($order->status !== 'DETAILS_INCOMPLETE') {
            return redirect()->route('orders.dashboard', [
                'orderId' => $order->order_id,
            ]);
        }
        $validation = $validator->validate($order);

        if (! $validation['complete']) {
            return redirect()->route('orders.dashboard', ['orderId' => $order->order_id])
                ->withErrors(['completion' => $validation['missing']]);
        }

        $summary = $review->build($order);
        $depositPaid = $order->payments()
            ->where('payment_type', 'BOOKING_DEPOSIT')
            ->where('status', 'PAID')
            ->sum('amount');

        return view('orders.order-summary', [
            'order' => $order,
            'review' => $summary,
            'lineItems' => $lineItems->buildFromQuote($order, $summary['pricing']),
            'depositPaid' => (float) $depositPaid,
            'confirmationAcknowledgements' => $request->session()->get(
                'customer_order_confirmation_acknowledgements:'.$order->order_id,
                [],
            ),
        ]);
    }
}
