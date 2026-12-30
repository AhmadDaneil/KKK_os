<!doctype html>
<html lang="en" class="brand-customer-page">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Thank You - {{ $order->displayCustomerReference() ?: $order->order_id }}</title>
    <link rel="stylesheet" href="{{ asset('css/thank-you.css') }}?v={{ filemtime(public_path('css/thank-you.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-theme.css') }}?v={{ filemtime(public_path('css/customer-theme.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-service.css') }}?v={{ filemtime(public_path('css/customer-service.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-brand.css') }}?v={{ filemtime(public_path('css/customer-brand.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-order-design.css') }}?v={{ filemtime(public_path('css/customer-order-design.css')) }}">
</head>
<body class="brand-customer-flow customer-order-design">
    @include('public.partials.customer-order-header')
    <main class="thank-you-page">
        <section class="success-card">
            <div class="success-icon" aria-hidden="true">✓</div>
            <p class="eyebrow">Confirmation Successful</p>
            <h1>Thank You</h1>
            <p class="success-message">Your order details have been confirmed and received by {{ config('kingkadkahwin.booking.whatsapp_channels.'.$order->customerBrand().'.name') }}.</p>

            <div class="thank-you-actions">
                @if ($invoiceAvailable)
                    <a class="invoice-button" href="{{ route('orders.invoice.download', ['orderId' => $order->order_id]) }}">
                        Download Invoice
                    </a>
                @endif
                <a class="progress-button" href="{{ route($order->customerBrand() === 'kingkadkahwin' ? 'public.orders.progress' : 'brand-pages.'.$order->customerBrand().'.progress', ['order_id' => $order->displayCustomerReference() ?: $order->order_id]) }}#balance-payment">
                    Track Order
                </a>
            </div>
        </section>
    </main>
    @include('public.partials.customer-service')
    @include('public.partials.theme-toggle')
</body>
</html>
