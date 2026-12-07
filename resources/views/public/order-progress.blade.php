<!doctype html>
<html lang="en" class="brand-customer-page">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Track Your Order — KingKadKahwin</title>
    <link rel="stylesheet" href="{{ asset('css/landing.css') }}?v={{ filemtime(public_path('css/landing.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-theme.css') }}?v={{ filemtime(public_path('css/customer-theme.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-service.css') }}?v={{ filemtime(public_path('css/customer-service.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-brand.css') }}?v={{ filemtime(public_path('css/customer-brand.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/printing-day-progress.css') }}?v={{ filemtime(public_path('css/printing-day-progress.css')) }}">
</head>
<body class="utility-page brand-order-progress">
    <header class="site-header compact-header">
        <a class="brand" href="{{ route('home') }}"><img class="brand-logo-image" src="{{ asset('images/landing/kingkadkahwin-logo.png') }}" alt="" width="62" height="62" decoding="async"><span><b>KingKadKahwin</b><small>Beautiful cards, meaningful memories</small></span></a>
        <nav aria-label="Order tracking navigation">
            <a class="header-link nav-progress" href="{{ route('home') }}">← Back</a>
            <a class="header-link nav-progress" href="{{ route('public.orders.test.create') }}">Book Now</a>
        </nav>
    </header>
    <main class="progress-page">
        <section class="progress-search">
            <p class="eyebrow">Your order status</p>
            <h1>Track your order</h1>
            <p>Enter the customer reference or order ID you received when placing your order.</p>
            <form method="POST" action="{{ route('public.orders.progress.lookup') }}">
                @csrf
                <div class="progress-lookup-fields">
                    <div>
                        <label for="order_id">Customer Reference or Order ID</label>
                        <input id="order_id" name="order_id" value="{{ old('order_id', $customerReference ?? $orderId ?? '') }}" placeholder="Example: KKK260917-001" autocomplete="off" required>
                    </div>
                    <button class="button button-primary" type="submit">Track Order</button>
                </div>
                @error('order_id')<p class="field-error" role="alert">{{ $message }}</p>@enderror
            </form>
        </section>

        @isset($progress)
            <section class="public-progress-card" data-progress-tone="{{ $progress['tone'] }}">
                @if (session('balance_success'))<div class="payment-success-message">{{ session('balance_success') }}</div>@endif
                <div class="progress-card-heading"><div><small>{{ $customerReference ? 'CUSTOMER REFERENCE' : 'ORDER ID' }}</small><h2>{{ $customerReference ?: $orderId }}</h2></div><strong>{{ $progress['percentage'] }}%</strong></div>
                <div class="public-progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progress['percentage'] }}"><span style="width: {{ $progress['percentage'] }}%"></span></div>
                <section class="order-lifecycle" aria-labelledby="order-lifecycle-title">
                    <div class="order-lifecycle-heading">
                        <div>
                            <small>ORDER JOURNEY</small>
                            <h4 id="order-lifecycle-title">Your order progress</h4>
                        </div>
                    </div>
                    <ol class="order-lifecycle-list">
                        @foreach ($progress['stages'] as $stage)
                            <li class="is-{{ $stage['state'] }}" @if ($stage['state'] === 'current') aria-current="step" @endif>
                                <span class="order-lifecycle-marker" aria-hidden="true">{{ $stage['state'] === 'complete' ? '✓' : $stage['number'] }}</span>
                                <strong>{{ $stage['label'] }}</strong>
                                <small>{{ $stage['description'] }}</small>
                            </li>
                        @endforeach
                    </ol>
                    @if (! empty($progress['active_day_counter']))
                        @include('orders.partials.printing-day-progress', ['printingProgress' => $progress['active_day_counter']])
                    @endif
                </section>
                @if (($orderStatus ?? null) !== 'DESIGN_APPROVED')
                    <h3>{{ $progress['label'] }}</h3>
                    <p>{{ $progress['message'] }}</p>
                @endif
                @if ($deposit)
                    <div class="deposit-public-status" data-status="{{ strtolower($deposit['status']) }}">
                        <span>{{ ($paymentPlan ?? null) === 'FULL' ? 'Full card payment' : 'Deposit' }}</span>
                        <strong>{{ match ($deposit['status']) { 'PAID' => 'Confirmed', 'FAILED' => 'Receipt Rejected', default => 'Awaiting Payment' } }}</strong>
                        @if ($deposit['status'] === 'FAILED' && $deposit['reason'])<p>Reason: {{ $deposit['reason'] }}</p>@endif
                    </div>
                @endif
                @if (($orderStatus ?? null) === 'DESIGN_APPROVED' || ! empty($balance) || ($canPayAdditionalBalance ?? false))
                    <section id="balance-payment" class="balance-payment-card" data-status="{{ strtolower($balance['status'] ?? 'new') }}">
                        <div class="balance-payment-heading">
                            <div><small>REMAINING BALANCE</small><h4>{{ ($balance['status'] ?? null) === 'PAID' ? 'Balance paid' : 'Order balance due' }}</h4></div>
                            @if ((float) ($balanceAmount ?? 0) > 0)<strong>RM {{ number_format((float) $balanceAmount, 2) }}</strong>@endif
                        </div>

                        @if (($balance['status'] ?? null) === 'PENDING')
                            @if (($balance['provider'] ?? null) === 'BILLPLZ')
                                <div class="balance-status-message"><strong>Awaiting payment</strong><span>Complete your secure payment to continue your order.</span></div>

                            @else
                                <div class="balance-status-message"><strong>Payment pending</strong><span>Printing will begin after the design is approved and payment is confirmed.</span></div>
                            @endif
                        @elseif (($balance['status'] ?? null) === 'PAID')
                            <div class="balance-status-message is-paid"><strong>Full payment confirmed</strong><span>{{ ($awaitingDesignApproval ?? false) ? 'Your design is being prepared before printing.' : 'Your order will proceed to printing.' }}</span></div>
                        @else
                            @if (($balance['status'] ?? null) === 'FAILED')
                                <div class="balance-status-message is-failed"><strong>Payment failed</strong><span>{{ $balance['reason'] ?: 'Please try your payment again.' }}</span></div>
                            @endif

                        @endif
                    </section>
                @endif
                @if (($canPayAdditionalBalance ?? false) && ($balance['status'] ?? null) !== 'PAID')
                    <div class="balance-payment-notice">
                        @if (($balance['status'] ?? null) === 'PENDING' && ($balance['provider'] ?? null) !== 'BILLPLZ')
                            <div>
                                <strong>Balance payment pending</strong>
                                <span>Printing will begin after the design is approved and payment is confirmed.</span>
                            </div>
                        @else
                            <div>
                                <strong>Action required: pay the remaining balance</strong>
                                <span>Please pay the current remaining balance, including any added items, to continue your order.</span>
                            </div>
                            @if (config('services.billplz.enabled') && $balanceBillplzAmount !== null && (float) $balanceBillplzAmount > 0)
                                <div class="payment-method-actions">
                                    <form method="POST" action="{{ route('orders.balance-payment.billplz.store', ['orderId' => $orderId]) }}">
                                        @csrf
                                        <input type="hidden" name="payment_method" value="BILLPLZ">
                                        <button class="button button-primary button-online-transfer" type="submit">Pay remaining balance · RM {{ number_format((float) $balanceBillplzAmount, 2) }} · Online Transfer</button>
                                    </form>
                                    @if (config('services.billplz.duitnow_qr_enabled'))
                                        <form method="POST" action="{{ route('orders.balance-payment.billplz.store', ['orderId' => $orderId]) }}">
                                            @csrf
                                            <input type="hidden" name="payment_method" value="DUITNOW_QR">
                                            <button class="button button-primary" type="submit">Pay remaining balance · RM {{ number_format((float) $balanceBillplzAmount, 2) }} · DuitNow QR</button>
                                        </form>
                                    @endif
                                </div>
                            @else
                                <a href="#balance-payment">View payment details</a>
                            @endif
                        @endif
                        @error('billplz')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                        @error('payment_method')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                @endif
                @if (! empty($shipment['tracking_number']))
                    <div class="tracking-card">
                        <small>DELIVERY INFORMATION</small>
                        <div><span>Courier</span><strong>{{ $shipment['courier_provider'] ?: '-' }}</strong></div>
                        <div class="tracking-number-row">
                            <span>Tracking Number</span>
                            <div class="tracking-number-actions">
                                <strong class="tracking-number" id="shipment-tracking-number">{{ $shipment['tracking_number'] }}</strong>
                                <button type="button" class="tracking-copy-button" data-copy-tracking aria-label="Copy tracking number" aria-describedby="tracking-copy-status">Copy</button>
                            </div>
                        </div>
                        <p id="tracking-copy-status" role="status" aria-live="polite" hidden></p>
                        @if ($shipment['shipped_at'])<p>Shipped on {{ $shipment['shipped_at']->timezone(config('app.display_timezone'))->format('d/m/Y, h:i A') }}</p>@endif
                    </div>
                @endif
            </section>
        @endisset
    </main>
    @include('public.partials.customer-service')
    @include('public.partials.theme-toggle')
    @include('partials.malay-validation')
    <script src="{{ asset('js/copy-tracking-number.js') }}?v={{ filemtime(public_path('js/copy-tracking-number.js')) }}" defer></script>
</body>
</html>
