@php
    $hasMobileBalanceAction = isset($progress)
        && ($canPayAdditionalBalance ?? false)
        && config('services.billplz.enabled')
        && isset($balanceBillplzAmount)
        && (float) $balanceBillplzAmount > 0
        && ($balance['status'] ?? null) !== 'PAID'
        && !(($balance['status'] ?? null) === 'PENDING' && ($balance['provider'] ?? null) !== 'BILLPLZ');
@endphp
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
    <link rel="stylesheet" href="{{ asset('css/order-progress-mobile.css') }}?v={{ filemtime(public_path('css/order-progress-mobile.css')) }}">
</head>
<body class="utility-page brand-order-progress @if ($hasMobileBalanceAction) has-mobile-payment-bar @endif">
    <header class="site-header compact-header progress-site-header">
        <a class="brand" href="{{ route('home') }}"><img class="brand-logo-image" src="{{ asset('images/landing/kingkadkahwin-logo.png') }}" alt="" width="62" height="62" decoding="async"><span><b>KingKadKahwin</b><small>Beautiful cards, meaningful memories</small></span></a>
        <nav aria-label="Order tracking navigation">
            <a class="header-link nav-progress" href="{{ route('home') }}">← Back</a>
            <a class="header-link nav-progress" href="{{ route('public.orders.test.create') }}">Book Now</a>
        </nav>
        <div class="progress-header-tools">
            @include('public.partials.theme-toggle')
        </div>
    </header>
    <main class="progress-page">
        <section class="progress-search" data-progress-search @if (isset($progress)) data-has-order="true" @else data-has-order="false" @endif>
            <button class="progress-search-toggle" type="button" data-progress-search-toggle aria-controls="progress-search-content" aria-expanded="true" hidden>
                <span><small>TRACKING</small><strong>Tracking: {{ ($customerReference ?? '') ?: ($orderId ?? '') }}</strong></span>
                <span class="progress-search-change">Change <span aria-hidden="true">⌄</span></span>
            </button>
            <div class="progress-search-content" id="progress-search-content">
                <p class="eyebrow">Your order status</p>
                <h1>Track your order</h1>
                <p>Enter the customer reference or order ID you received when placing your order.</p>
                <form method="POST" action="{{ route('public.orders.progress.lookup') }}">
                    @csrf
                    <div class="progress-lookup-fields">
                        <div class="progress-lookup-field">
                            <label for="order_id">Customer Reference or Order ID</label>
                            <div class="progress-lookup-input">
                                <input id="order_id" name="order_id" type="text" value="{{ old('order_id', $customerReference ?? $orderId ?? '') }}" placeholder="Example: KKK260917-001" autocomplete="off" autocapitalize="characters" autocorrect="off" spellcheck="false" required>
                                <button class="progress-lookup-clear" type="button" data-clear-order-id aria-label="Clear order reference" hidden>×</button>
                            </div>
                        </div>
                        <button class="button button-primary" type="submit">Track Order</button>
                    </div>
                    @error('order_id')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                </form>
            </div>
        </section>

        @isset($progress)
            <section class="public-progress-card" data-progress-tone="{{ $progress['tone'] }}">
                @if (session('balance_success'))<div class="payment-success-message">{{ session('balance_success') }}</div>@endif
                <div class="progress-card-heading">
                    <div class="progress-card-reference">
                        <small>{{ $customerReference ? 'CUSTOMER REFERENCE' : 'ORDER ID' }}</small>
                        <h2 class="progress-reference tabular-nums">{{ $customerReference ?: $orderId }}</h2>
                        <button class="progress-copy-reference" type="button" data-copy-order-reference data-copy-value="{{ $orderId }}" data-copy-success="Order ID copied." aria-describedby="order-reference-copy-status">Copy order ID</button>
                        <span id="order-reference-copy-status" class="progress-copy-status" role="status" aria-live="polite" hidden></span>
                    </div>
                    <div class="progress-completion"><strong class="tabular-nums">{{ $progress['percentage'] }}%</strong><small>complete</small></div>
                </div>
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
                    <div class="progress-status-copy">
                        <h3>{{ $progress['label'] }}</h3>
                        <p>{{ $progress['message'] }}</p>
                    </div>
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
                            @if ((float) ($balanceAmount ?? 0) > 0)<strong class="tabular-nums">RM {{ number_format((float) $balanceAmount, 2) }}</strong>@endif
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
                    <div id="balance-payment-actions" class="balance-payment-notice" data-balance-payment-actions>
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
                                <div class="balance-transfer-reference">
                                    <div><small>ONLINE TRANSFER REFERENCE</small><strong class="tabular-nums">{{ $orderId }}</strong></div>
                                    <button class="progress-copy-reference" type="button" data-copy-order-reference data-copy-value="{{ $orderId }}" data-copy-success="Order reference copied." aria-describedby="payment-reference-copy-status">Copy reference</button>
                                </div>
                                <span id="payment-reference-copy-status" class="progress-copy-status" role="status" aria-live="polite" hidden></span>
                                <div class="payment-method-actions">
                                    <form method="POST" action="{{ $balancePaymentUrl }}">
                                        @csrf
                                        <input type="hidden" name="payment_method" value="BILLPLZ">
                                        <button class="button button-primary button-online-transfer" type="submit">
                                            <span class="payment-method-main"><span class="payment-method-icon" aria-hidden="true">↗</span><span><span class="desktop-payment-label">Pay remaining balance · RM {{ number_format((float) $balanceBillplzAmount, 2) }} · Online Transfer</span><span class="mobile-payment-label">Pay RM {{ number_format((float) $balanceBillplzAmount, 2) }} · Online Transfer</span></span></span>
                                            <small>Secure Billplz online banking checkout</small>
                                        </button>
                                    </form>
                                    @if (config('services.billplz.duitnow_qr_enabled'))
                                        <form method="POST" action="{{ $balancePaymentUrl }}">
                                            @csrf
                                            <input type="hidden" name="payment_method" value="DUITNOW_QR">
                                            <button class="button button-primary button-duitnow-qr" type="submit">
                                                <span class="payment-method-main"><span class="payment-method-icon" aria-hidden="true">▦</span><span><span class="desktop-payment-label">Pay remaining balance · RM {{ number_format((float) $balanceBillplzAmount, 2) }} · DuitNow QR</span><span class="mobile-payment-label">Pay RM {{ number_format((float) $balanceBillplzAmount, 2) }} · DuitNow QR</span></span></span>
                                                <small>QR opens in Billplz; save it there to pay on this phone</small>
                                            </button>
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
        @if ($hasMobileBalanceAction)
            <aside class="mobile-payment-bar" data-mobile-payment-bar aria-label="Remaining balance payment" hidden>
                <div><span>Balance due</span><strong class="tabular-nums">RM {{ number_format((float) $balanceBillplzAmount, 2) }}</strong></div>
                <a href="#balance-payment-actions">Pay now <span aria-hidden="true">↓</span></a>
            </aside>
        @endif
    </main>
    @include('public.partials.customer-service')
    @include('partials.malay-validation')
    <script src="{{ asset('js/copy-tracking-number.js') }}?v={{ filemtime(public_path('js/copy-tracking-number.js')) }}" defer></script>
    <script src="{{ asset('js/order-progress-mobile.js') }}?v={{ filemtime(public_path('js/order-progress-mobile.js')) }}" defer></script>
</body>
</html>
