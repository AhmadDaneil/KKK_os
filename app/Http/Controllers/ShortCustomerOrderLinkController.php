<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderAccessToken;
use App\Services\Orders\CustomerOrderSessionAccessService;
use App\Services\Orders\ResolveOrderAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ShortCustomerOrderLinkController extends Controller
{
    public function form(
        Request $request,
        string $token,
        CustomerOrderSessionAccessService $sessionAccess,
        ResolveOrderAccessService $tokenAccess,
    ): RedirectResponse {
        abort_unless(preg_match('/^[A-Za-z0-9]{40,64}$/D', $token) === 1, 404);

        $accessToken = OrderAccessToken::query()
            ->with('order')
            ->where('token_hash', hash('sha256', $token))
            ->firstOrFail();
        $order = $sessionAccess->establishFromToken(
            $request,
            $accessToken->order->order_id,
            $token,
            $tokenAccess,
        );

        return redirect()->route('orders.dashboard', ['orderId' => $order->order_id])
            ->withHeaders([
                'Cache-Control' => 'no-store',
                'Referrer-Policy' => 'no-referrer',
            ]);
    }

    public function progress(string $reference): RedirectResponse
    {
        $reference = strtoupper(trim($reference));
        abort_unless(preg_match('/^[A-Z]{2,3}\d{6}-\d{3}$/D', $reference) === 1, 404);

        $order = Order::query()
            ->whereIn('customer_reference', Order::customerReferenceLookupCandidates($reference))
            ->firstOrFail();
        abort_if($order->source === 'WABOT' && $order->booking_payment_status !== 'PAID', 404);

        return redirect()->route('public.orders.progress', [
            'order_id' => $order->displayCustomerReference() ?: $reference,
        ])->withHeaders([
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
