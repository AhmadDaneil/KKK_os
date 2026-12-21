<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\Orders\BuildTestOrderQuantityOptionsService;
use App\Services\Orders\CreateOrderService;
use App\Services\Orders\NormalizeCustomerPhoneService;
use App\Services\Payments\CreateBillplzBookingPaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BrandBookingController extends Controller
{
    private const BOOKING_DESIGN_BRANDS = ['royalicious', 'kingkadkahwin', 'destinasi-raja-sehari', 'cetaking'];

    public function create(string $brand): Response
    {
        $channel = $this->channel($brand);
        $assets = $this->brandAssets($brand);
        $this->ensureCheckoutEnabled();

        return response()->view('public.brand-order', [
            'quantityStep' => false,
            'brand' => $brand,
            'brandName' => $channel['name'],
            'brandLogo' => $assets['logo'],
            'brandTagline' => $assets['tagline'],
            'bookingHeroImage' => $assets['hero_image'],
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

        if (in_array($brand, self::BOOKING_DESIGN_BRANDS, true)) {
            $request->merge(['payment_plan' => 'DEPOSIT']);
        }

        $validated = $request->validate([
            'package_count' => ['required', 'integer', 'in:1,2'],
            'side' => ['exclude_unless:package_count,1', 'required', 'string', 'in:LELAKI,PEREMPUAN'],
            'package_type' => ['required', 'string', 'in:PUTERI_MANIS,JELATA'],
            'payment_plan' => ['required', Rule::in(['DEPOSIT', 'FULL'])],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_email' => ['required', 'email', 'max:255'],
            'customer_phone' => ['required', 'string', 'regex:/^01\\d{8,9}$/'],
        ]);
        if (in_array($brand, self::BOOKING_DESIGN_BRANDS, true) && $validated['payment_plan'] === 'DEPOSIT') {
            $validated['customer_name'] = trim($validated['customer_name']);
            $validated['customer_email'] = strtolower(trim($validated['customer_email']));
            $validated['customer_phone'] = $phones->normalize($validated['customer_phone']);
            $fingerprint = hash('sha256', json_encode($validated, JSON_THROW_ON_ERROR));
            $sessionKey = "brand_bookings.{$brand}.{$fingerprint}";
            $orderId = $request->session()->get($sessionKey);
            $order = $orderId === null ? null : Order::query()
                ->whereKey($orderId)
                ->where('source', 'WABOT')
                ->where('wabot_channel', $brand)
                ->where('status', 'DETAILS_INCOMPLETE')
                ->first();

            if ($order === null) {
                $order = $orders->create([
                    ...$validated,
                    'source' => 'WABOT',
                    'wabot_channel' => $brand,
                ]);
                $request->session()->put($sessionKey, $order->id);
            }

            if ($order->booking_payment_status === 'PAID') {
                $paidPayment = $order->payments()
                    ->where('payment_type', 'BOOKING_DEPOSIT')
                    ->where('status', 'PAID')
                    ->latest('id')
                    ->first();

                if ($paidPayment !== null) {
                    return redirect()->route('payments.booking.return', [
                        'reference' => $paidPayment->public_reference,
                    ]);
                }
            }

            $checkout = $payments->create($order);

            return redirect()->away($checkout['payment_url']);
        }

        $request->session()->put("brand_booking_details.{$brand}", [
            'details' => $validated,
            'expires_at' => now()->addHours(2)->timestamp,
        ]);

        return redirect()->route('public.orders.brand-booking.quantities', ['brand' => $brand]);
    }

    public function quantities(Request $request, string $brand, BuildTestOrderQuantityOptionsService $quantityOptions): Response|RedirectResponse
    {
        $channel = $this->channel($brand);
        $assets = $this->brandAssets($brand);
        $this->ensureCheckoutEnabled();
        $draft = $request->session()->get("brand_booking_details.{$brand}");
        if (! is_array($draft) || ($draft['expires_at'] ?? 0) <= now()->timestamp) {
            return redirect()->route('public.orders.brand-booking.create', ['brand' => $brand]);
        }

        return response()->view('public.brand-order', [
            'quantityStep' => true,
            'bookingDetails' => $draft['details'],
            'quantityOptions' => $quantityOptions->build(),
            'brand' => $brand,
            'brandName' => $channel['name'],
            'brandLogo' => $assets['logo'],
            'brandTagline' => $assets['tagline'],
            'bookingHeroImage' => $assets['hero_image'],
            'referencePrefix' => config("kingkadkahwin.booking.reference_prefixes.{$brand}"),
            'isSandbox' => parse_url((string) config('services.billplz.base_url'), PHP_URL_HOST) === 'www.billplz-sandbox.com',
        ])->header('Cache-Control', 'private, no-store');
    }

    public function checkout(
        Request $request,
        string $brand,
        CreateOrderService $orders,
        BuildTestOrderQuantityOptionsService $quantityOptions,
        NormalizeCustomerPhoneService $phones,
        CreateBillplzBookingPaymentService $payments,
    ): RedirectResponse {
        $this->channel($brand);
        $this->ensureCheckoutEnabled();

        $draft = $request->session()->get("brand_booking_details.{$brand}");
        if (! is_array($draft) || ($draft['expires_at'] ?? 0) <= now()->timestamp) {
            return redirect()->route('public.orders.brand-booking.create', ['brand' => $brand]);
        }
        $request->merge($draft['details']);

        if (in_array($brand, self::BOOKING_DESIGN_BRANDS, true)) {
            $request->merge(['payment_plan' => 'DEPOSIT']);
        }

        $options = $quantityOptions->build();
        $selected = $options[(string) $request->input('package_type')] ?? ['single' => [], 'pairs' => []];
        $validated = $request->validate([
            'package_count' => ['required', 'integer', 'in:1,2'],
            'side' => ['exclude_unless:package_count,1', 'required', 'string', 'in:LELAKI,PEREMPUAN'],
            'package_type' => ['required', 'string', 'in:PUTERI_MANIS,JELATA'],
            'payment_plan' => ['required', Rule::in(['DEPOSIT', 'FULL'])],
            'card_quantity' => ['exclude_unless:package_count,1', 'required', 'integer', Rule::in(array_column($selected['single'], 'quantity'))],
            'two_package_quantities' => ['exclude_unless:package_count,2', 'required', 'string', Rule::in(array_column($selected['pairs'], 'value'))],
            'package_format' => ['exclude_unless:package_count,2', 'required', 'string', 'in:SEPARATE,FOLDED'],
            'first_event_side' => ['exclude_unless:package_count,2', 'required', 'string', 'in:LELAKI,PEREMPUAN'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_email' => ['required', 'email', 'max:255'],
            'customer_phone' => ['required', 'string', 'regex:/^01\d{8,9}$/'],
        ]);
        $amount = (int) $validated['package_count'] === 1
            ? collect($selected['single'])->firstWhere('quantity', (int) $validated['card_quantity'])['amount']
            : collect($selected['pairs'])->firstWhere('value', $validated['two_package_quantities'])['amount'];
        $deposit = (int) $validated['package_count'] === 1 ? 50 : 100;
        if ($validated['payment_plan'] === 'DEPOSIT' && (float) $amount < $deposit) {
            throw ValidationException::withMessages(['payment_plan' => 'The package price is lower than its deposit. Choose full payment or a higher card quantity.']);
        }
        if ((int) $validated['package_count'] === 1) {
            $validated['side_quantities'] = [$validated['side'] => (int) $validated['card_quantity']];
        } else {
            [$groom, $bride] = array_map('intval', explode(':', $validated['two_package_quantities']));
            $validated['side_quantities'] = ['LELAKI' => $groom, 'PEREMPUAN' => $bride];
        }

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

    /** @return array{logo: string, hero_image: string, tagline: ?string} */
    private function brandAssets(string $brand): array
    {
        $assets = config("kingkadkahwin.booking.brand_assets.{$brand}");
        abort_unless(is_array($assets), 404);

        return $assets;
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
