<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\Orders\CreateOrderService;
use App\Services\Orders\NormalizeCustomerPhoneService;
use App\Services\Payments\CreateBillplzBookingPaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class BrandBookingController extends Controller
{
    public function create(string $brand): Response
    {
        $channel = $this->channel($brand);
        $this->ensureCheckoutEnabled();

        return response()->view('public.brand-order', [
            'brand' => $brand,
            'brandName' => $channel['name'],
            'referencePrefix' => config("kingkadkahwin.booking.reference_prefixes.{$brand}"),
            'isSandbox' => parse_url((string) config('services.billplz.base_url'), PHP_URL_HOST) === 'www.billplz-sandbox.com',
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(
        Request $request,
        string $brand,
        CreateOrderService $orders,
        NormalizeCustomerPhoneService $phones,
        CreateBillplzBookingPaymentService $payments,
    ): RedirectResponse {
        $this->channel($brand);
        $this->ensureCheckoutEnabled();

        $validated = $request->validate([
            'package_count' => ['required', 'integer', 'in:1,2'],
            'side' => ['exclude_unless:package_count,1', 'required', 'string', 'in:LELAKI,PEREMPUAN'],
            'package_type' => ['required', 'string', 'in:PUTERI_MANIS,JELATA'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_email' => ['required', 'email', 'max:255'],
            'customer_phone' => ['required', 'string', 'regex:/^01\d{8,9}$/'],
        ]);
        $validated['customer_name'] = trim($validated['customer_name']);
        $validated['customer_email'] = strtolower(trim($validated['customer_email']));
        $validated['customer_phone'] = $phones->normalize($validated['customer_phone']);
        $validated['package_count'] = (int) $validated['package_count'];
        $fingerprint = hash('sha256', json_encode($validated, JSON_THROW_ON_ERROR));
        $sessionKey = "brand_bookings.{$brand}.{$fingerprint}";
        $orderId = $request->session()->get($sessionKey);
        $order = $orderId === null ? null : Order::query()
            ->whereKey($orderId)->where('source', 'WABOT')->where('wabot_channel', $brand)
            ->where('booking_payment_status', 'PENDING')->where('status', 'DETAILS_INCOMPLETE')->first();

        if ($order === null) {
            $order = $orders->create([
                ...$validated,
                'source' => 'WABOT',
                'wabot_channel' => $brand,
                'payment_plan' => 'DEPOSIT',
                'package_format' => $validated['package_count'] === 2 ? 'SEPARATE' : null,
                'first_event_side' => $validated['package_count'] === 2 ? 'PEREMPUAN' : null,
            ]);
            $request->session()->put($sessionKey, $order->id);
        }

        $checkout = $payments->create($order);

        return redirect()->away($checkout['payment_url']);
    }

    /** @return array{name: string, number: string} */
    private function channel(string $brand): array
    {
        $channel = config("kingkadkahwin.booking.whatsapp_channels.{$brand}");
        abort_unless(is_array($channel), 404);

        return $channel;
    }

    private function ensureCheckoutEnabled(): void
    {
        abort_unless(config('services.billplz.enabled')
            && filled(config('services.billplz.secret_key'))
            && filled(config('services.billplz.collection_id'))
            && parse_url((string) config('services.billplz.base_url'), PHP_URL_SCHEME) === 'https'
            && in_array(parse_url((string) config('services.billplz.base_url'), PHP_URL_HOST), ['www.billplz.com', 'www.billplz-sandbox.com'], true), 503);
    }
}
