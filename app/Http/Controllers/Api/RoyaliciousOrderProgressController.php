<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Orders\BuildCustomerProgressService;
use App\Services\Orders\CustomerOrderLinkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RoyaliciousOrderProgressController extends Controller
{
    public function __invoke(
        Request $request,
        BuildCustomerProgressService $progress,
        CustomerOrderLinkService $links,
    ): JsonResponse {
        $validated = $request->validate([
            'order_reference' => ['required', 'string', 'max:32', 'regex:/^RY[LC]\\d{6}-\\d{3}$/i'],
        ]);
        $reference = strtoupper($validated['order_reference']);
        $order = Order::query()
            ->where('source', 'WABOT')
            ->where('wabot_channel', 'royalicious')
            ->where('booking_payment_status', 'PAID')
            ->whereIn('customer_reference', Order::customerReferenceLookupCandidates($reference))
            ->with('designJobs')
            ->firstOrFail();
        $summary = $progress->build($order);

        return response()->json([
            'success' => true,
            'order_reference' => $order->displayCustomerReference(),
            'status_code' => $order->status,
            'progress_percentage' => $summary['percentage'],
            'status_label' => $summary['label'],
            'status_message' => $summary['message'],
            'tracking_url' => $links->shortProgressUrl(
                (string) $order->displayCustomerReference(),
                (string) config('services.wabot.progress_notifications.public_url'),
            ),
        ])->header('Cache-Control', 'private, no-store');
    }
}
