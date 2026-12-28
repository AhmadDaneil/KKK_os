@php
    $reference = $review['customer_reference'] ?: $review['order_id'];
    $currency = $review['pricing']['currency'] === 'MYR' ? 'RM' : $review['pricing']['currency'];
    $money = static fn ($amount): string => $currency.' '.number_format((float) $amount, 2);
    $packageName = match ($order->package_type) {
        'PUTERI_MANIS' => 'Puteri Manis',
        'JELATA' => 'Jelata',
        default => $order->package_type ?: '-',
    };
    $maleQuantity = (int) $order->packageSides->where('side', 'LELAKI')->sum('card_quantity');
    $femaleQuantity = (int) $order->packageSides->where('side', 'PEREMPUAN')->sum('card_quantity');
    $quantitySummary = 'Male: '.number_format($maleQuantity).' | Female: '.number_format($femaleQuantity).' | Total: '.number_format((int) $review['card_quantity']);
    $coupleNames = trim(implode(' & ', array_filter([$review['couple']['groom_name'], $review['couple']['bride_name']])));
    $eventTitles = collect($review['package_sides'])->map(function ($side) {
        return match (strtoupper(trim((string) ($side['design']['card_title'] ?? '')))) {
            'MAJLIS PERKAHWINAN', 'WALIMATUL URUS' => 'Wedding Ceremony',
            'MAJLIS KESYUKURAN', 'KENDURI KESYUKURAN' => 'Thanksgiving Celebration',
            default => $side['design']['card_title'] ?: 'Wedding Ceremony',
        };
    })->unique()->implode(' / ');
    $eventDates = collect($review['package_sides'])->map(fn ($side) => ($side['side'] === 'LELAKI' ? 'Male' : 'Female').': '.($side['event']['event_date'] ? \Carbon\CarbonImmutable::parse($side['event']['event_date'])->format('d/m/Y') : '-'))->implode(' | ');
    $designCodes = collect($review['package_sides'])->map(fn ($side) => ($side['side'] === 'LELAKI' ? 'Male' : 'Female').': '.($side['design']['design_code'] ?: '-'))->implode(' | ');
    $deliveryLabel = match ($review['fulfilment']['method']) {
        'COURIER' => 'Postage / Courier'.($review['pricing']['delivery_label'] ? ' · '.$review['pricing']['delivery_label'] : ''),
        'PICKUP' => 'Self pickup',
        default => '-',
    };
    $depositConfirmed = $order->booking_payment_status === 'PAID';
    $depositAmount = $depositConfirmed && $depositPaid > 0 ? $depositPaid : (float) $review['pricing']['deposit_amount'];
    $balanceAfterDeposit = max(0, round((float) $review['pricing']['total_amount'] - $depositAmount, 2));
    $paymentStatus = ! $depositConfirmed ? 'Pending Payment' : ($balanceAfterDeposit > 0 ? 'Partially Paid' : 'Paid');
    $isEastMalaysia = preg_match('/\b(?:sabah|sarawak|labuan)\b/i', (string) ($review['fulfilment']['shipping_address'] ?? '')) === 1;
    $postagePrices = match ($order->package_type) {
        'PUTERI_MANIS' => $isEastMalaysia
            ? ['30, 50' => 50, '100, 200, 300' => 70, '400, 500, 600' => 85, '700' => 100, '800, 900' => 115, '1000' => 130, '1500' => 150]
            : ['30, 50, 100, 200' => 25, '300, 400, 500' => 30, '600, 800' => 35, '1000' => 40, '1500' => 60],
        'JELATA' => $isEastMalaysia
            ? ['30, 50, 100, 200' => 45, '300, 400, 500' => 50, '700, 800' => 55, '1000' => 60]
            : ['30, 50, 100, 200' => 20, '300, 400, 500' => 25, '700, 800' => 30, '1000' => 35],
        default => [],
    };
    $confirmationAcknowledgements = $confirmationAcknowledgements ?? [];
    $hasConfirmedAcknowledgements = ($confirmationAcknowledgements['responsibility_acknowledged'] ?? false)
        && ($confirmationAcknowledgements['post_confirmation_liability_acknowledged'] ?? false);
@endphp
<!doctype html>
<html lang="en" class="brand-customer-page">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Order Summary - {{ $reference }}</title>
    <link rel="stylesheet" href="{{ asset('css/customer-theme.css') }}?v={{ filemtime(public_path('css/customer-theme.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-service.css') }}?v={{ filemtime(public_path('css/customer-service.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-brand.css') }}?v={{ filemtime(public_path('css/customer-brand.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/order-summary.css') }}?v={{ filemtime(public_path('css/order-summary.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/order-summary-mobile.css') }}?v={{ filemtime(public_path('css/order-summary-mobile.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-order-design.css') }}?v={{ filemtime(public_path('css/customer-order-design.css')) }}">
</head>
<body class="brand-customer-flow customer-order-design">
    @include('public.partials.customer-order-header')
    <main class="order-summary-page">
        @if ($isAdminPreview ?? false)
            <p class="summary-alert" role="status">Admin preview · Sample data only. Payments and confirmation are disabled.</p>
        @endif
        <p class="summary-eyebrow">Please check your package and payment details</p>
        <section class="summary-document" aria-labelledby="order-summary-title">
            <header class="summary-header">
                <div>
                    <div class="summary-brand">{{ $previewBrandName ?? config('invoice.business_name') }}</div>
                    <div class="summary-company-details">
                        @if (config('invoice.registration_number'))<div>Registration No.: {{ config('invoice.registration_number') }}</div>@endif
                        @if (config('invoice.business_address'))<div>{{ config('invoice.business_address') }}</div>@endif
                        @if (config('invoice.business_phone'))<div>{{ config('invoice.business_phone') }}</div>@endif
                        @if (config('invoice.business_email'))<div>{{ config('invoice.business_email') }}</div>@endif
                    </div>
                </div>
                <div class="summary-heading">
                    <h1 id="order-summary-title">ORDER SUMMARY</h1>
                    <div>Order Reference <strong>{{ $reference }}</strong></div>
                    <div>Booking Date <strong>{{ $order->created_at?->timezone(config('app.display_timezone'))->format('d F Y') ?: '-' }}</strong></div>
                </div>
            </header>

            <div class="summary-status-card" role="group" aria-label="Order status" data-copy-scope>
                <div class="summary-status-primary">
                    <span>Order reference</span>
                    <strong class="summary-order-reference">{{ $reference }}</strong>
                </div>
                <button type="button" class="summary-copy-button" data-copy-order-id="{{ $reference }}">Copy ID</button>
                <div class="summary-status-payment">
                    <span>Payment status</span>
                    <strong class="summary-payment-badge" data-payment-state="{{ strtolower(str_replace(' ', '-', $paymentStatus)) }}">{{ $paymentStatus }}</strong>
                </div>
                <span data-copy-feedback role="status" aria-live="polite"></span>
                @unless ($isAdminPreview ?? false)
                    <a class="summary-dashboard-link" href="{{ route('orders.dashboard', ['orderId' => $order->order_id]) }}">Open order dashboard</a>
                @endunless
            </div>
            <div class="summary-status"><strong>Customer Reference:</strong> {{ $reference }} <span aria-hidden="true">|</span> <strong>Status:</strong> {{ $paymentStatus }}</div>

            @if ($errors->any())
                <section class="summary-alert" role="alert">
                    <strong>Some details need your attention</strong>
                    <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </section>
            @endif

            <details class="summary-accordion" data-mobile-collapse open>
                <summary>Customer and event details</summary>
                <div class="summary-columns">
                <section aria-labelledby="bill-to-title">
                    <h2 id="bill-to-title" class="summary-section-label">Bill To</h2>
                    <dl class="summary-facts">
                        <dt>Name</dt><dd><strong>{{ $review['fulfilment']['recipient_name'] ?: $order->customer_name ?: '-' }}</strong></dd>
                        <dt>Phone</dt><dd>{{ $review['fulfilment']['recipient_phone'] ?: $order->customer_phone ?: '-' }}</dd>
                        <dt>Address</dt><dd>{{ $review['fulfilment']['shipping_address'] ?: '-' }}</dd>
                    </dl>
                </section>
                <section aria-labelledby="event-details-title">
                    <h2 id="event-details-title" class="summary-section-label">Event Details</h2>
                    <dl class="summary-facts">
                        <dt>Event</dt><dd>{{ $eventTitles ?: '-' }}</dd>
                        <dt>Couple</dt><dd>{{ $coupleNames ?: '-' }}</dd>
                        <dt>Booking Date</dt><dd>{{ $order->created_at?->timezone(config('app.display_timezone'))->format('d/m/Y') ?: '-' }}</dd>
                        <dt>Event Date</dt><dd>{{ $eventDates ?: '-' }}</dd>
                        <dt>Package</dt><dd>{{ $packageName }}</dd>
                        <dt>Quantity</dt><dd>{{ $quantitySummary }}</dd>
                        <dt>Design Code</dt><dd>{{ $designCodes ?: '-' }}</dd>
                        <dt>Delivery</dt><dd>{{ $deliveryLabel }}</dd>
                    </dl>
                </section>
                </div>
            </details>

            <div class="summary-table-scroll">
                <table class="summary-lines">
                    <thead><tr><th scope="col">No.</th><th scope="col">Description</th><th scope="col">Unit</th><th scope="col">Price ({{ $currency }})</th><th scope="col">Amount ({{ $currency }})</th></tr></thead>
                    <tbody>
                        @foreach ($lineItems as $item)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td>{{ $item['description'] }}@if ($item['side']) <span class="summary-muted">({{ $item['side'] === 'LELAKI' ? 'Groom' : 'Bride' }})</span>@endif</td>
                                <td data-label="Qty">{{ number_format($item['quantity']) }}</td>
                                <td data-label="Unit price">{{ number_format($item['unit_price'], 2) }}</td>
                                <td data-label="Subtotal">{{ number_format($item['line_total'], 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="summary-bottom">
                <section class="summary-payment-details" aria-labelledby="payment-details-title">
                    <h2 id="payment-details-title" class="summary-section-label">Payment Details</h2>
                    <dl class="summary-facts">
                        <dt>Bank</dt><dd><strong>{{ config('invoice.payment_bank') }}</strong></dd>
                        <dt>Account Name</dt><dd><strong>{{ config('invoice.payment_account_name') }}</strong></dd>
                        <dt>Account No.</dt><dd><strong>{{ config('invoice.payment_account_number') }}</strong></dd>
                    </dl>
                    <p>{{ config('invoice.payment_instruction') }}</p>
                </section>
                <table class="summary-totals">
                    <tbody>
                        <tr><th scope="row">Subtotal</th><td>{{ $money($review['pricing']['subtotal_amount']) }}</td></tr>
                        <tr><th scope="row">Postage / Courier</th><td>{{ $money($review['pricing']['postage_amount']) }}</td></tr>
                        <tr class="summary-total"><th scope="row">Total</th><td>{{ $money($review['pricing']['total_amount']) }}</td></tr>
                        <tr><th scope="row">{{ $depositConfirmed ? 'Deposit Paid' : 'Deposit Due Now' }}</th><td>{{ $money($depositAmount) }}</td></tr>
                        <tr class="summary-balance"><th scope="row">{{ $depositConfirmed ? 'Balance Due' : 'Balance After Deposit' }}</th><td>{{ $money($balanceAfterDeposit) }}</td></tr>
                    </tbody>
                </table>
            </div>

            <details class="summary-extra-details">
                <summary>Full design and event details</summary>
                <section>
                    <h3>Couple and package</h3>
                    <dl class="summary-facts">
                        <dt>Number of Packages</dt><dd>{{ $review['package_count'] }}</dd>
                        <dt>Groom's Full Name</dt><dd>{{ $review['couple']['groom_name'] ?: '-' }}</dd>
                        <dt>Groom's Short Name</dt><dd>{{ $review['couple']['groom_abbreviation'] ?: '-' }}</dd>
                        <dt>Bride's Full Name</dt><dd>{{ $review['couple']['bride_name'] ?: '-' }}</dd>
                        <dt>Bride's Short Name</dt><dd>{{ $review['couple']['bride_abbreviation'] ?: '-' }}</dd>
                        @if ($review['package_count'] === 2)
                            <dt>Package Format</dt><dd>{{ $review['package_format'] === 'FOLDED' ? 'Combined Package – Folded Card' : 'Separate Packages' }}</dd>
                            <dt>First Event</dt><dd>{{ $review['first_event_side'] === 'LELAKI' ? "Groom's Side" : "Bride's Side" }}</dd>
                            <dt>Gift Amount</dt><dd>{{ $review['jumlah_hantaran'] ?: '-' }}</dd>
                        @endif
                    </dl>
                </section>
                @if (collect($review['second_couple'])->filter(fn ($value) => filled($value))->isNotEmpty())
                    <section>
                        <h3>Second couple</h3>
                        <dl class="summary-facts">
                            <dt>Groom's Full Name</dt><dd>{{ $review['second_couple']['groom_name'] ?: '-' }}</dd>
                            <dt>Groom's Short Name</dt><dd>{{ $review['second_couple']['groom_abbreviation'] ?: '-' }}</dd>
                            <dt>Bride's Full Name</dt><dd>{{ $review['second_couple']['bride_name'] ?: '-' }}</dd>
                            <dt>Bride's Short Name</dt><dd>{{ $review['second_couple']['bride_abbreviation'] ?: '-' }}</dd>
                        </dl>
                    </section>
                @endif
                @foreach ($review['package_sides'] as $side)
                    <section>
                        <h3>{{ $side['side'] === 'LELAKI' ? "Groom's Side" : "Bride's Side" }}</h3>
                        <dl class="summary-facts">
                            <dt>Theme</dt><dd>{{ $side['design']['theme'] ?: '-' }}</dd>
                            <dt>Design Code</dt><dd>{{ $side['design']['design_code'] ?: '-' }}</dd>
                            <dt>Event Title</dt><dd>{{ $side['design']['card_title'] ?: '-' }}</dd>
                            <dt>Couple Photo</dt><dd>{{ $side['design']['has_card_image'] ? 'Photo uploaded' : 'No photo uploaded' }}</dd>
                            <dt>Father's Name</dt><dd>{{ $side['parents']['father_name'] ?: '-' }}</dd>
                            <dt>Mother's Name</dt><dd>{{ $side['parents']['mother_name'] ?: '-' }}</dd>
                            <dt>Day</dt><dd>{{ ['Ahad' => 'Sunday', 'Isnin' => 'Monday', 'Selasa' => 'Tuesday', 'Rabu' => 'Wednesday', 'Khamis' => 'Thursday', 'Jumaat' => 'Friday', 'Sabtu' => 'Saturday'][$side['event']['day_name'] ?? ''] ?? '-' }}</dd>
                            <dt>Hijri Date</dt><dd>{{ $side['event']['hijri_date'] ?: '-' }}</dd>
                            <dt>Event Venue</dt><dd>{{ $side['event']['venue_name'] ?: '-' }}</dd>
                            <dt>Event Address</dt><dd>{{ $side['event']['full_address'] ?: '-' }}</dd>
                            <dt>Meal Time</dt><dd>{{ $side['event']['meal_time'] ? \Carbon\CarbonImmutable::parse($side['event']['meal_time'])->format('g:i A').(! empty($side['event']['meal_end_time']) ? ' - '.\Carbon\CarbonImmutable::parse($side['event']['meal_end_time'])->format('g:i A') : '') : '-' }}</dd>
                            <dt>Wedding Reception Time</dt><dd>{{ $side['event']['bersanding_time'] ? \Carbon\CarbonImmutable::parse($side['event']['bersanding_time'])->format('g:i A') : '-' }}</dd>
                            <dt>Google Maps</dt><dd>@if ($side['event']['google_maps_url'])<a href="{{ $side['event']['google_maps_url'] }}" target="_blank" rel="noopener noreferrer">Open location</a>@else - @endif</dd>
                            <dt>Contacts</dt><dd>@forelse ($side['event']['contacts'] as $contact){{ $contact['name'] ?: '-' }} ({{ $contact['phone'] ?: '-' }})@unless ($loop->last)<br>@endunless @empty - @endforelse</dd>
                        </dl>
                    </section>
                @endforeach
            </details>

            @if ($postagePrices !== [])
                <details class="summary-extra-details">
                    <summary>List postage price</summary>
                    <section>
                        <h3>{{ $packageName }} · {{ $isEastMalaysia ? 'Sabah & Sarawak' : 'Semenanjung' }}</h3>
                        <dl class="summary-facts">
                            @foreach ($postagePrices as $quantities => $price)
                                <dt>{{ $quantities }} pcs</dt><dd>RM {{ number_format($price, 2) }}</dd>
                            @endforeach
                        </dl>
                        @if ((int) $review['package_count'] === 2 && ! $isEastMalaysia)
                            <p>Satu alamat tolak RM 10.</p>
                        @endif
                    </section>
                </details>
            @endif

            <footer class="summary-footer">This is an order summary. The official invoice is issued after payment confirmation.</footer>
        </section>

        @unless ($depositConfirmed)
            <section id="deposit-payment-panel" class="summary-action-panel" aria-labelledby="deposit-payment-title">
                <h2 id="deposit-payment-title">Deposit Payment</h2>
                <p>Pay the booking deposit of <strong>{{ $money($review['pricing']['deposit_amount']) }}</strong> to continue. The remaining balance is due later in the order process.</p>
                <div class="summary-payment-actions">
                    <form method="POST" action="{{ route('orders.booking-payment.store', ['orderId' => $order->order_id]) }}">
                        @csrf
                        <input type="hidden" name="payment_method" value="BILLPLZ">
                        <button type="submit" class="summary-primary-button" @disabled($isAdminPreview ?? false)>Continue to Payment {{ $money($review['pricing']['deposit_amount']) }} · Online Banking</button>
                    </form>
                    @if (config('services.billplz.duitnow_qr_enabled'))
                        <form method="POST" action="{{ route('orders.booking-payment.store', ['orderId' => $order->order_id]) }}">
                            @csrf
                            <input type="hidden" name="payment_method" value="DUITNOW_QR">
                            <button type="submit" class="summary-primary-button" @disabled($isAdminPreview ?? false)>Continue to Payment {{ $money($review['pricing']['deposit_amount']) }} · DuitNow QR</button>
                        </form>
                    @endif
                </div>
            </section>
        @else
            <p class="summary-payment-confirmed">Booking payment has been confirmed.</p>
        @endunless

        <section id="order-confirmation" class="summary-action-panel" aria-labelledby="confirm-details-title">
            <h2 id="confirm-details-title">Confirm Order Details</h2>
            <p>These details will be locked from customer edits after confirmation. Check the summary and the full details above before continuing.</p>
            @unless ($hasConfirmedAcknowledgements)
                <p class="summary-alert" role="alert">Return to the order form and confirm both statements before continuing.</p>
            @endunless
            <form id="final-confirmation-form" method="POST" action="{{ route('orders.confirm.store', ['orderId' => $review['order_id']]) }}">
                @csrf
                <input type="hidden" name="responsibility_acknowledged" value="{{ ($confirmationAcknowledgements['responsibility_acknowledged'] ?? false) ? '1' : '0' }}">
                <input type="hidden" name="post_confirmation_liability_acknowledged" value="{{ ($confirmationAcknowledgements['post_confirmation_liability_acknowledged'] ?? false) ? '1' : '0' }}">
                <div class="summary-actions">
                    @unless ($isAdminPreview ?? false)
                        <a href="{{ route('orders.dashboard', ['orderId' => $order->order_id]) }}">Back &amp; Edit Details</a>
                    @endunless
                    <button id="final-confirmation-submit" type="submit" class="summary-primary-button" @disabled(($isAdminPreview ?? false) || ! $hasConfirmedAcknowledgements || ! $depositConfirmed)>Confirm Order Details</button>
                </div>
            </form>
        </section>

    </main>

    <dialog id="final-confirmation-dialog" class="summary-confirmation-dialog" aria-labelledby="final-confirmation-dialog-title">
        <h2 id="final-confirmation-dialog-title">Confirm and lock these details?</h2>
        <p>After confirmation, you cannot edit the order details. Please make sure everything is correct.</p>
        <div class="summary-dialog-actions">
            <button id="cancel-final-confirmation" type="button">No, review again</button>
            <button id="confirm-final-confirmation" type="button" class="summary-primary-button">Yes, confirm order</button>
        </div>
    </dialog>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const form = document.getElementById('final-confirmation-form');
            const submitButton = document.getElementById('final-confirmation-submit');
            const dialog = document.getElementById('final-confirmation-dialog');
            let approved = false;

            form.addEventListener('submit', function (event) {
                if (approved) {
                    submitButton.disabled = true;
                    submitButton.textContent = 'Confirming...';

                    return;
                }

                event.preventDefault();
                dialog.showModal();
            });

            document.getElementById('cancel-final-confirmation').addEventListener('click', function () {
                dialog.close();
            });
            document.getElementById('confirm-final-confirmation').addEventListener('click', function () {
                approved = true;
                dialog.close();
                form.requestSubmit(submitButton);
            });
        });
    </script>
    <script src="{{ asset('js/customer-order-mobile.js') }}?v={{ filemtime(public_path('js/customer-order-mobile.js')) }}" defer></script>
    @include('public.partials.customer-service')
    @include('public.partials.theme-toggle')
    @include('partials.malay-validation')
</body>
</html>
