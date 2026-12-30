<!doctype html>
<html lang="en" class="brand-customer-page">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Payment Status — {{ config('kingkadkahwin.booking.whatsapp_channels.'.$order->customerBrand().'.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/landing.css') }}?v={{ filemtime(public_path('css/landing.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-theme.css') }}?v={{ filemtime(public_path('css/customer-theme.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-service.css') }}?v={{ filemtime(public_path('css/customer-service.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-brand.css') }}?v={{ filemtime(public_path('css/customer-brand.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-order-design.css') }}?v={{ filemtime(public_path('css/customer-order-design.css')) }}">
</head>
<body class="utility-page brand-start-order brand-payment-return customer-order-design">
    <header class="site-header compact-header">
        @php
            $brand = $order->customerBrand();
            $brandName = config("kingkadkahwin.booking.whatsapp_channels.{$brand}.name");
            $brandLogo = config("kingkadkahwin.booking.brand_assets.{$brand}.logo");
            $homeRoute = $brand === 'kingkadkahwin' ? 'home' : "brand-pages.{$brand}.home";
        @endphp
        <a class="brand" href="{{ route($homeRoute) }}">
            <img class="brand-logo-image" src="{{ asset($brandLogo) }}" alt="" width="62" height="62" decoding="async">
            <span><b>{{ $brandName }}</b><small>Kad indah, kenangan bermakna</small></span>
        </a>
    </header>

    <main class="payment-return-page">
        <section class="payment-return-card" aria-live="polite">
            @if ($payment->status === 'PAID')
                @php($isFullPayment = strtoupper((string) data_get($payment->metadata, 'payment_plan', data_get($order, 'payment_plan', 'DEPOSIT'))) === 'FULL')
                <span class="payment-return-icon" aria-hidden="true">✓</span>
                <p class="eyebrow">Payment confirmed</p>
                <h1>Payment Successful</h1>
                <p class="payment-return-lead">{{ $isFullPayment ? 'Your full payment has been verified securely. You can now track your order.' : 'Your booking payment has been verified securely. Continue to complete your order form.' }}</p>
                <dl class="payment-return-summary">
                    <div><dt>{{ $order->displayCustomerReference() ? 'Customer Reference' : 'Order ID' }}</dt><dd>{{ $order->displayCustomerReference() ?: $order->order_id }}</dd></div>
                    <div><dt>Amount paid</dt><dd>MYR {{ number_format((float) $payment->amount, 2) }}</dd></div>
                    <div><dt>Payment status</dt><dd>Paid</dd></div>
                    @if ($payment->paid_at)<div><dt>Payment date</dt><dd>{{ $payment->paid_at->timezone(config('app.display_timezone'))->format('d/m/Y, H:i') }}</dd></div>@endif
                </dl>
                <div class="payment-return-actions">
                    @if ($receiptUrl)
                        <a class="button button-secondary" href="{{ $receiptUrl }}" target="_blank" rel="noopener noreferrer">View Billplz E-Receipt</a>
                    @endif
                    <a class="button button-primary" href="{{ $isFullPayment
                        ? route('public.orders.progress', ['order_id' => $order->displayCustomerReference() ?: $order->order_id])
                        : route('orders.dashboard', ['orderId' => $order->order_id]) }}">{{ $isFullPayment ? 'Track Order' : 'Continue To Form →' }}</a>
                </div>
                <a class="payment-return-merchant" href="{{ route($homeRoute) }}">Return to Merchant</a>
            @else
                <span class="payment-return-icon is-pending" aria-hidden="true">…</span>
                <p class="eyebrow">Payment confirmation</p>
                <h1>Payment is being confirmed</h1>
                <p class="payment-return-lead">Please wait a moment while Billplz confirms your booking payment. Do not make another payment for this order.</p>
                <div class="payment-return-actions">
                    <a class="button button-primary" href="{{ route('payments.booking.return', ['reference' => $payment->public_reference]) }}">Check Payment Again</a>
                    @if ($payment->status === 'PENDING' && $receiptUrl)
                        <a class="button button-secondary" href="{{ $receiptUrl }}">Continue to Billplz</a>
                    @endif
                    <a class="button button-secondary" href="{{ route($homeRoute) }}">Return to Merchant</a>
                </div>
            @endif
        </section>
    </main>

    @php($orderId = $order->order_id)
    @include('public.partials.customer-service')
    @include('public.partials.theme-toggle')
</body>
</html>
