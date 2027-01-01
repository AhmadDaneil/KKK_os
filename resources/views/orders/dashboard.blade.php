<!doctype html>
<html lang="en" class="brand-customer-page">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>{{ $previewBrandName ?? config('kingkadkahwin.booking.whatsapp_channels.'.$order->customerBrand().'.name') }} - {{ $order->displayCustomerReference() ?: $order->order_id }}</title>
    <link rel="stylesheet" href="{{ asset('css/customer-dashboard.css') }}?v={{ filemtime(public_path('css/customer-dashboard.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-theme.css') }}?v={{ filemtime(public_path('css/customer-theme.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-preview-layout.css') }}?v={{ filemtime(public_path('css/customer-preview-layout.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-service.css') }}?v={{ filemtime(public_path('css/customer-service.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-brand.css') }}?v={{ filemtime(public_path('css/customer-brand.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-psd-fonts.css') }}?v={{ filemtime(public_path('css/customer-psd-fonts.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-psd-item-fonts.css') }}?v={{ filemtime(public_path('css/customer-psd-item-fonts.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-rusty-layout.css') }}?v={{ filemtime(public_path('css/customer-rusty-layout.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-event-titles.css') }}?v={{ filemtime(public_path('css/customer-event-titles.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/printing-day-progress.css') }}?v={{ filemtime(public_path('css/printing-day-progress.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-preview-font-consistency.css') }}?v={{ filemtime(public_path('css/customer-preview-font-consistency.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-preview-outline.css') }}?v={{ filemtime(public_path('css/customer-preview-outline.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-songket-font-overrides.css') }}?v={{ filemtime(public_path('css/customer-songket-font-overrides.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-uploaded-photo-font.css') }}?v={{ filemtime(public_path('css/customer-uploaded-photo-font.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-desa-quality-overrides.css') }}?v={{ filemtime(public_path('css/customer-desa-quality-overrides.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/order-dashboard-mobile.css') }}?v={{ filemtime(public_path('css/order-dashboard-mobile.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-order-design.css') }}?v={{ filemtime(public_path('css/customer-order-design.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-ckp-002-preview.css') }}?v={{ filemtime(public_path('css/customer-ckp-002-preview.css')) }}">
</head>
<body class="brand-order-dashboard customer-order-design">
@php
    $customerBrand = $order->customerBrand();
    $customerBrandName = $previewBrandName ?? config("kingkadkahwin.booking.whatsapp_channels.{$customerBrand}.name");
    $customerHomeRoute = $customerBrand === 'kingkadkahwin' ? 'home' : "brand-pages.{$customerBrand}.home";
    $customerProgressRoute = $customerBrand === 'kingkadkahwin' ? 'public.orders.progress' : "brand-pages.{$customerBrand}.progress";
    $pendingBookingPayment = $order->payments->where('payment_type', 'BOOKING_DEPOSIT')
        ->where('status', 'PENDING')->where('provider', 'BILLPLZ')->sortByDesc('id')->first();
    $isBookingPending = $order->source === 'WABOT' && $order->booking_payment_status === 'PENDING';
    $dashboardReference = $order->displayCustomerReference() ?: $order->order_id;
    $mobileBalanceDue = $order->invoice?->balance_due ?? $order->pricingSnapshot?->outstanding_amount;
    $mobileBalanceDue = $mobileBalanceDue === null ? 0.0 : max(0, (float) $mobileBalanceDue);
    $mobileProofNeedsReview = preg_match('/proof|revision/i', (string) ($progress['label'] ?? '')) === 1;
    $showMobileDashboardAction = $mobileBalanceDue > 0 || $mobileProofNeedsReview;
@endphp
@include('public.partials.customer-order-header')
<main>
    <section class="mobile-order-status" aria-label="Order status" data-copy-scope>
        <div class="mobile-order-status-primary">
            <span>Current order status</span>
            <strong>{{ $progress['label'] }}</strong>
            <span>{{ $progress['percentage'] }}% complete</span>
        </div>
        <div class="mobile-order-status-reference">
            <span>{{ $order->displayCustomerReference() ? 'Customer Reference' : 'Order ID' }}</span>
            <div>
                <strong>{{ $dashboardReference }}</strong>
                <button type="button" class="mobile-order-status-copy" data-copy-order-id="{{ $dashboardReference }}">Copy ID</button>
            </div>
            <span class="mobile-copy-feedback" data-copy-feedback role="status" aria-live="polite"></span>
        </div>
        <div class="mobile-order-progress-track" role="progressbar" aria-label="{{ __('ui.order_progress') }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progress['percentage'] }}">
            <span style="width: {{ $progress['percentage'] }}%"></span>
        </div>
    </section>
<header class="order-summary">
    <div class="order-summary-heading">
        <div>
            <p class="eyebrow">{{ $customerBrandName }}</p>
            <h1>{{ __('ui.customer_order') }}</h1>
        </div>

        <div class="order-summary-actions">
            @if ($isAdminPreview ?? false)
                <button type="button" class="back-home-button preview-navigation-disabled" disabled>
                    <span aria-hidden="true">&larr;</span>
                    {{ __('ui.back') }}
                </button>
                <button type="button" class="back-home-button preview-navigation-disabled" disabled>
                    <span aria-hidden="true">&larr;</span>
                    {{ __('ui.back_to_home') }}
                </button>
            @else
                <a href="{{ route($customerProgressRoute, ['order_id' => $order->displayCustomerReference() ?: $order->order_id]) }}" class="back-home-button">
                    <span aria-hidden="true">&larr;</span>
                    {{ __('ui.back') }}
                </a>
                <a href="{{ route($customerHomeRoute) }}" class="back-home-button">
                    <span aria-hidden="true">&larr;</span>
                    {{ __('ui.back_to_home') }}
                </a>
            @endif

            <span class="status-badge">
                {{ $progress['label'] }}
            </span>
        </div>
    </div>

    <details class="dashboard-mobile-accordion" data-mobile-collapse open>
        <summary>Customer and order details</summary>
        <div class="order-summary-grid">
        <div>
            <span class="summary-label">{{ $order->displayCustomerReference() ? 'Customer Reference' : 'Order ID' }}</span>
            <strong>{{ $order->displayCustomerReference() ?: $order->order_id }}</strong>
        </div>

        <div>
            <span class="summary-label">{{ __('ui.package') }}</span>
            <strong>
                {{ $order->package_count }}
                {{ $order->package_count === 1 ? 'Package' : 'Packages' }}
            </strong>
        </div>

        @if ($order->customer_name)
            <div>
                <span class="summary-label">{{ __('ui.customer_name') }}</span>
                <strong>{{ $order->customer_name }}</strong>
            </div>
        @endif

        @if ($order->customer_phone)
            <div>
                <span class="summary-label">{{ __('ui.phone') }}</span>
                <strong>{{ $order->customer_phone }}</strong>
            </div>
        @endif

        @if ($order->customer_email)
            <div>
                <span class="summary-label">{{ __('ui.email') }}</span>
                <strong>{{ $order->customer_email }}</strong>
            </div>
        @endif
        </div>
    </details>

    <section class="progress-panel" data-progress-tone="{{ $progress['tone'] }}">
        <div class="progress-heading">
            <div>
                <span class="summary-label">{{ __('ui.order_progress') }}</span>
                <strong>{{ $progress['label'] }}</strong>
            </div>
            <span class="progress-percentage">{{ $progress['percentage'] }}%</span>
        </div>

        <div
            class="progress-track"
            role="progressbar"
            aria-label="{{ __('ui.order_progress') }}"
            aria-valuemin="0"
            aria-valuemax="100"
            aria-valuenow="{{ $progress['percentage'] }}"
        >
            <span class="progress-fill" style="width: {{ $progress['percentage'] }}%"></span>
        </div>

        <div class="progress-stages" aria-label="{{ __('ui.order_stages') }}">
            @foreach ($progress['stages'] as $stage)
                <div @class([
                    'progress-stage',
                    'is-complete' => $stage['state'] === 'complete',
                    'is-current' => $stage['state'] === 'current',
                ])>
                    <span class="stage-dot" aria-hidden="true"></span>
                    <span>{{ $stage['label'] }}</span>
                </div>
            @endforeach
        </div>
        @if (! empty($progress['active_day_counter']))
            @include('orders.partials.printing-day-progress', ['printingProgress' => $progress['active_day_counter']])
        @endif
    </section>

    <div class="order-status-message">
        {{ $progress['message'] }}
    </div>

    @if ($order->relationLoaded('progressUpdates') && $order->progressUpdates->isNotEmpty())
        <section class="customer-progress-updates" aria-labelledby="customer-progress-updates-title">
            <div class="customer-progress-updates-heading">
                <span>Latest updates</span>
                <h2 id="customer-progress-updates-title">Your Order Progress</h2>
            </div>
            <ol>
                @foreach ($order->progressUpdates as $update)
                    <li>
                        <div>
                            <strong>{{ match ($update->uploader_role) { 'DESIGNER' => 'Designer', 'PRODUCTION' => 'Production', 'OPERATION_MANAGEMENT' => 'OM', default => $customerBrandName.' Team' } }}</strong>
                            <time datetime="{{ $update->published_at->toIso8601String() }}">{{ $update->published_at->timezone(config('app.display_timezone'))->format('d/m/Y, H:i') }}</time>
                        </div>
                        <p>{{ $update->message ?: 'A new progress attachment has been uploaded.' }}</p>
                        @if ($update->hasAttachment())
                            <a href="{{ route('orders.progress-updates.attachment', ['orderId' => $order->order_id, 'progressUpdate' => $update]) }}" target="_blank" rel="noopener">View progress attachment</a>
                        @endif
                    </li>
                @endforeach
            </ol>
        @else
            <p class="customer-progress-updates-empty">No progress updates or proofs have been shared for this order yet.</p>
        @endif
    </section>
    @if ($order->fulfilmentJob?->method === 'COURIER' && $order->fulfilmentJob?->tracking_number)
        <div class="customer-tracking-card"><span>{{ __('ui.shipping_information') }}</span><strong>{{ $order->fulfilmentJob->courier_provider ?: 'Courier' }}</strong><code>{{ $order->fulfilmentJob->tracking_number }}</code></div>
    @endif
</header>

@if ($order->customer_reference || $order->invoice || $order->payments->isNotEmpty())
    @php
        $paidPayments = $order->payments->where('status', 'PAID');
        $bookingPaidAmount = $paidPayments
            ->where('payment_type', 'BOOKING_DEPOSIT')
            ->sum(fn ($payment) => (float) $payment->amount);
        $hasFinalOrderTotal = $order->pricingSnapshot !== null;
    @endphp
    <details class="dashboard-mobile-accordion" data-mobile-collapse open>
        <summary>Payments, totals and history</summary>
        <section class="deposit-status-card" aria-label="Financial summary">
        <div><span>{{ $order->displayCustomerReference() ? 'Customer Reference' : 'Order ID' }}</span><strong>{{ $order->displayCustomerReference() ?: $order->order_id }}</strong></div>
        <div><span>Booking Paid</span><strong>RM {{ number_format($bookingPaidAmount, 2) }}</strong></div>
        @if ($hasFinalOrderTotal)
            <div><span>Order Total</span><strong>RM {{ number_format((float) $order->pricingSnapshot->total_amount, 2) }}</strong></div>
            <div><span>Total Payments</span><strong>RM {{ number_format((float) ($order->invoice?->amount_paid ?? $paidPayments->sum(fn ($payment) => (float) $payment->amount)), 2) }}</strong></div>
            <div class="dashboard-balance-row"><span>Balance Due</span><strong class="dashboard-balance-value">RM {{ number_format($mobileBalanceDue, 2) }} <span class="dashboard-balance-badge" data-balance-state="{{ $mobileBalanceDue > 0 ? 'due' : 'paid' }}">{{ $mobileBalanceDue > 0 ? 'Due' : 'Paid' }}</span></strong></div>
        @else
            <div><span>Order Total</span><strong>Pending / To Be Calculated</strong></div>
            <div><span>Balance</span><strong>Pending / To Be Calculated</strong></div>
        @endif
        @if ($paidPayments->isNotEmpty())
            <h2>Payment History</h2>
            <ul>
                @foreach ($paidPayments->sortByDesc('paid_at') as $payment)
                    <li>{{ $payment->payment_type === 'BOOKING_DEPOSIT' ? 'Booking deposit' : 'Remaining balance' }} — RM {{ number_format((float) $payment->amount, 2) }} — {{ $payment->paid_at?->timezone(config('app.display_timezone'))->format('d/m/Y H:i') }}</li>
                @endforeach
            </ul>
        @endif
        </section>
    </details>
@endif

@php
    $confirmedPreview = data_get($order->confirmation?->confirmed_snapshot, 'live_preview');
@endphp
@if (is_array($confirmedPreview))
    <section class="deposit-status-card" aria-label="Live preview history">
        <h2>Confirmed Live Preview</h2>
        <p>A customer reference record from final confirmation. This is not print-ready artwork or a source file.</p>
        <ul>
            @foreach (($confirmedPreview['package_sides'] ?? []) as $previewSide)
                <li>{{ $previewSide['side'] ?? '-' }} — {{ data_get($previewSide, 'design.design_code', '-') }} — {{ data_get($previewSide, 'design.theme', '-') }}</li>
            @endforeach
        </ul>
    </section>
@endif

@php
    $hasCustomerCourierProof = $order->fulfilmentJob?->method === 'COURIER'
        && $order->fulfilmentJob?->status === 'COMPLETED'
        && filled($order->packingJob?->proof_storage_path);
@endphp
@if ($hasCustomerCourierProof)
    <section class="customer-proof-panel" aria-labelledby="customer-proof-title">
        <div>
            <span>Delivery confirmation</span>
            <h2 id="customer-proof-title">View Courier Proof</h2>
        </div>
        <div class="customer-proof-actions">
            <a href="{{ route('orders.courier-proof.show', ['orderId' => $order->order_id]) }}" target="_blank" rel="noopener">
                Open courier proof
            </a>
        </div>
    </section>
@endif

@php
    $depositPayment = $order->payments->firstWhere('payment_type', 'BOOKING_DEPOSIT');
@endphp
@if ($depositPayment)
    <section class="deposit-status-card" data-deposit-status="{{ strtolower($depositPayment->status) }}">
        <div><span>{{ __('ui.deposit_status') }}</span><strong>{{ match ($depositPayment->status) { 'PAID' => __('ui.deposit_confirmed'), 'FAILED' => __('ui.receipt_rejected'), default => __('ui.payment_pending') } }}</strong></div>
        @if (session('deposit_status'))<p class="deposit-success">{{ session('deposit_status') }}</p>@endif
        @if ($depositPayment->status === 'PENDING')<p>Your deposit receipt has been received. The payment status will be updated when it is confirmed.</p>@endif
        @if ($depositPayment->status === 'PAID')<p>Your deposit payment has been confirmed. Your order can proceed to design.</p>@endif
        @if ($depositPayment->status === 'FAILED')
            <p><strong>Rejection reason:</strong> {{ $depositPayment->metadata['rejection_reason'] ?? 'The receipt could not be verified.' }}</p>
            <form method="POST" enctype="multipart/form-data" action="{{ route('orders.deposit-receipt.update', ['orderId' => $order->order_id]) }}" data-deposit-resubmission-form>
                @csrf
                <label for="replacement-deposit-receipt">{{ __('ui.upload_new_receipt') }}</label>
                <input id="replacement-deposit-receipt" type="file" name="deposit_receipt" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf" required>
                <button type="submit" data-deposit-resubmission-button>{{ __('ui.resubmit_receipt') }}</button>
            </form>
        @endif
    </section>
@endif

@if (session('draft_saved'))
        <div class="notice customer-feedback customer-feedback-success" role="status">
            <strong>Your information has been saved.</strong>
            <span>You can leave now and return using the same dashboard link.</span>
        </div>
    @endif

    @if ($errors->any())
        <div class="errors customer-feedback customer-feedback-error" role="alert">
            <strong>We need a few more details.</strong>
            <span>Please review the fields below and try again.</span>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @php
        $couple = $order->couples->firstWhere('couple_number', 1);
        $secondCouple = $order->couples->firstWhere('couple_number', 2);
        $hasSecondCouple = (string) old('has_second_couple', $order->has_second_couple || filled($secondCouple?->groom_name) || filled($secondCouple?->bride_name) ? '1' : '0') === '1';
        $isEditable = $order->status === 'DETAILS_INCOMPLETE';
        $firstEventSide = (int) $order->package_count === 2
            ? old('first_event_side', $order->first_event_side ?: 'PEREMPUAN')
            : old('first_event_side', $order->first_event_side ?: 'LELAKI');
        $orderedPackageSides = $order->packageSides->sortBy(fn ($item) => $item->side === $firstEventSide ? 0 : 1)->values();
        $hasSelectableSinglePackageSide = $isEditable && (int) $order->package_count === 1 && $orderedPackageSides->isEmpty();
        $needsSinglePackageSide = $hasSelectableSinglePackageSide;
        $singlePackageSide = old('single_package_side') === 'PEREMPUAN' ? 'PEREMPUAN' : 'LELAKI';
        $selectedSinglePackageSide = in_array(old('single_package_side'), ['LELAKI', 'PEREMPUAN'], true) ? old('single_package_side') : '';
        $formPackageSides = $hasSelectableSinglePackageSide ? [$singlePackageSide] : $orderedPackageSides->pluck('side')->all();
        $priorityProcessing = old('priority_processing', $order->items->contains(fn ($item) => str_starts_with((string) $item->item_code, \App\Services\Orders\OrderAddOnCatalogService::PRIORITY_PROCESSING_CODE)) ? '1' : '0');
    @endphp
    @php
        $previewPackageSides = $hasSelectableSinglePackageSide
            ? collect([$singlePackageSide, $singlePackageSide === 'LELAKI' ? 'PEREMPUAN' : 'LELAKI'])
                ->map(fn ($side) => (object) ['side' => $side, 'design' => null, 'parents' => null, 'event' => null])
            : $orderedPackageSides;
    @endphp

    @if ($isBookingPending && $isEditable)
        <div class="notice" role="status">
            <strong>Booking payment is pending</strong>
            <div>You can save your order details as a draft. Booking payment must be confirmed before final submission.</div>
            @if ($pendingBookingPayment)
                <a href="{{ route('payments.booking.return', ['reference' => $pendingBookingPayment->public_reference]) }}">Check booking payment</a>
            @endif
        </div>
    @endif

    @if (! $isEditable)
        <div class="notice readonly-notice">
            <strong>Order details have been locked.</strong>
            <div>
                Confirmed information is read-only and cannot be changed.
            </div>
        </div>
    @endif

    <section id="customer-view-switcher" class="customer-view-switcher" aria-label="Choose view" data-customer-mobile-default="{{ $order->status === 'DETAILS_INCOMPLETE' ? 'form' : 'preview' }}">
        <button type="button" class="customer-view-switcher-button is-active" data-customer-view-button="form" aria-pressed="true">
            Order Form
        </button>
        <button type="button" class="customer-view-switcher-button" data-customer-view-button="preview" aria-pressed="false">
            Live Preview
        </button>
    </section>

    <section data-customer-view-panel="form">
        @php
            $designCodeThumbnails = [];
            foreach (config('kingkadkahwin.design_codes', []) as $theme => $codes) {
                foreach ($codes as $code) {
                    $assetPath = 'images/designs/'.strtolower($theme).'/'.$code.'/card-front.webp';
                    if (is_file(public_path($assetPath))) {
                        $designCodeThumbnails[$theme][$code] = asset($assetPath).'?v='.filemtime(public_path($assetPath));
                    }
                }
            }
        @endphp
        <form
            id="customer-order-form"
            method="POST"
            action="{{ route('orders.draft.update', ['orderId' => $order->order_id]) }}"
            enctype="multipart/form-data"
            data-single-package-setup="{{ $needsSinglePackageSide ? 'true' : 'false' }}"
            data-design-code-options="{{ json_encode(config('kingkadkahwin.design_codes', [])) }}"
            data-design-code-thumbnails="{{ json_encode($designCodeThumbnails) }}"
        >
            @csrf
            <p class="field-help required-fields-note"><span class="required-marker" aria-hidden="true">*</span> Fields marked * must be completed before confirming your order.</p>

            <div class="order-form-layout">
                <div class="order-form-fields">

        <fieldset class="customer-data-lock" @disabled(! $isEditable)>

        @if ($hasSelectableSinglePackageSide)
            <fieldset class="single-package-side-selection">
                <legend>Wedding Card Package</legend>
                <label for="single-package-side">Which side is this package for? <span class="required-marker" aria-hidden="true">*</span></label>
                <select id="single-package-side" name="single_package_side" data-single-package-side-selector data-selected-side="{{ $singlePackageSide }}" required>
                    <option value="" @selected($selectedSinglePackageSide === '')>Choose a side</option>
                    <option value="LELAKI" @selected($selectedSinglePackageSide === 'LELAKI')>Groom's Side</option>
                    <option value="PEREMPUAN" @selected($selectedSinglePackageSide === 'PEREMPUAN')>Bride's Side</option>
                </select>
                <p class="field-help">Choose the side so we can show the complete card, event and delivery details form.</p>
            </fieldset>
        @endif

        @if ((int) $order->package_count === 2)
            <fieldset class="two-package-settings">
                <legend>Two-Package Settings</legend>
                <div class="grid">
                    <div>
                        <label for="first-event-side">First Event</label>
                        <select id="first-event-side" name="first_event_side">
                            <option value="LELAKI" @selected($firstEventSide === 'LELAKI')>Groom's Side</option>
                            <option value="PEREMPUAN" @selected($firstEventSide === 'PEREMPUAN')>Bride's Side</option>
                        </select>
                    </div>
                    <div>
                        <label for="jumlah-hantaran">Gift Amount <span class="required-marker" aria-hidden="true">*</span></label>
                        <input id="jumlah-hantaran" name="jumlah_hantaran" type="text" maxlength="255" value="{{ old('jumlah_hantaran', $order->jumlah_hantaran) }}" placeholder="Example: RM 10,000.00 or 10 gold dinars">
                        <p class="field-help">Enter this before confirming your order for a complimentary ceremonial cheque mockup.</p>
                    </div>
                </div>
                <input id="package-format" name="package_format" type="hidden" value="{{ $order->package_format ?? 'SEPARATE' }}">
            </fieldset>
        @endif



        <fieldset>
            <legend>Couple Details</legend>
            <div class="grid">
                <div><label>Groom's Full Name <span class="required-marker" aria-hidden="true">*</span></label><input name="couple[groom_name]" placeholder="Example: Muhammad Syafiq Bin Rahim" value="{{ old('couple.groom_name', $couple?->groom_name) }}"></div>
                <div><label>Groom's Short Name (max 6 characters)</label><input name="couple[groom_abbreviation]" maxlength="6" placeholder="Example: Syafiq" value="{{ old('couple.groom_abbreviation', $couple?->groom_abbreviation) }}"></div>
                <div><label>Bride's Full Name <span class="required-marker" aria-hidden="true">*</span></label><input name="couple[bride_name]" placeholder="Example: Nur Awanis Binti Azman" value="{{ old('couple.bride_name', $couple?->bride_name) }}"></div>
                <div><label>Bride's Short Name (max 6 characters)</label><input name="couple[bride_abbreviation]" maxlength="6" placeholder="Example: Awanis" value="{{ old('couple.bride_abbreviation', $couple?->bride_abbreviation) }}"></div>
            </div>
            <div class="customer-form-subsection">
                <span class="field-label">Is there a second bridal couple?</span>
                <div class="priority-processing-choices">
                    <label><input type="radio" name="has_second_couple" value="1" @checked($hasSecondCouple)> Yes</label>
                    <label><input type="radio" name="has_second_couple" value="0" @checked(! $hasSecondCouple)> No</label>
                </div>
            </div>
            <div data-second-couple-fields @if (! $hasSecondCouple) hidden @endif>
                <h3>Second Bridal Couple</h3>
                <div class="grid">
                    <div><label>Second Groom's Full Name <span class="required-marker" aria-hidden="true">*</span></label><input name="second_couple[groom_name]" value="{{ old('second_couple.groom_name', $secondCouple?->groom_name) }}" @disabled(! $hasSecondCouple)></div>
                    <div><label>Second Groom's Short Name (max 6 characters)</label><input name="second_couple[groom_abbreviation]" maxlength="6" value="{{ old('second_couple.groom_abbreviation', $secondCouple?->groom_abbreviation) }}" @disabled(! $hasSecondCouple)></div>
                    <div><label>Second Bride's Full Name <span class="required-marker" aria-hidden="true">*</span></label><input name="second_couple[bride_name]" value="{{ old('second_couple.bride_name', $secondCouple?->bride_name) }}" @disabled(! $hasSecondCouple)></div>
                    <div><label>Second Bride's Short Name (max 6 characters)</label><input name="second_couple[bride_abbreviation]" maxlength="6" value="{{ old('second_couple.bride_abbreviation', $secondCouple?->bride_abbreviation) }}" @disabled(! $hasSecondCouple)></div>
                </div>
            </div>
            <div class="customer-form-subsection">
                <label for="couple-additional-note">Additional note</label>
                <textarea id="couple-additional-note" name="couple[additional_note]" rows="3" maxlength="2000" placeholder="Any additional details about the bridal couple">{{ old('couple.additional_note', $couple?->additional_note) }}</textarea>
            </div>
        </fieldset>
        @foreach ($formPackageSides as $side)
            @php
                $packageSide = $order->packageSides->firstWhere('side', $side);
                $event = $packageSide?->event;
                $hideFoldedDesign = $order->package_count === 2 && $order->package_format === 'FOLDED' && ! $loop->first;
            @endphp
            <fieldset data-package-side="{{ $side }}">
                <legend data-package-legend>{{ $hasSelectableSinglePackageSide ? 'Wedding Card Details' : ($order->package_count === 2 ? 'Event '.$loop->iteration.' – ' : 'Package – ').($side === 'LELAKI' ? "Groom's Side" : "Bride's Side") }}</legend>
                @php
                    $selectedQuantity = old("sides.$side.card_quantity", $packageSide?->card_quantity);
                @endphp

                <div>
                    <label for="card_quantity_{{ strtolower($side) }}" data-package-quantity-label>
                        {{ $hasSelectableSinglePackageSide ? 'Card Quantity' : 'Card Quantity — '.($side === 'LELAKI' ? "Groom's Side" : "Bride's Side") }} <span class="required-marker" aria-hidden="true">*</span>
                    </label>

                    <select
                        id="card_quantity_{{ strtolower($side) }}"
                        name="sides[{{ $side }}][card_quantity]"
                        data-card-quantity-side="{{ $side }}"
                    >
                        <option value="">-- Select quantity --</option>
                        @foreach ($quantityOptions as $quantity)
                            <option
                                value="{{ $quantity }}"
                                @selected((string) $selectedQuantity === (string) $quantity)
                            >
                                {{ $quantity }} cards
                            </option>
                        @endforeach
                    </select>

                    @error("sides.$side.card_quantity")
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>
                @if ($loop->first)
                    <section class="priority-processing" aria-labelledby="priority-processing-title">
                        <h3 id="priority-processing-title">Prioritize your order?</h3>
                        <p>Choose Yes to have your order prioritized for processing. An additional charge applies to each package.</p>
                        <div class="priority-processing-choices">
                            <label><input type="radio" name="priority_processing" value="1" @checked((string) $priorityProcessing === '1')> Yes</label>
                            <label><input type="radio" name="priority_processing" value="0" @checked((string) $priorityProcessing !== '1')> No</label>
                        </div>
                        <div class="priority-processing-prices">
                            <strong>Priority processing fee per package</strong>
                            <dl>
                                <div><dt>30–400 pcs</dt><dd>RM 80.00</dd></div>
                                <div><dt>500 pcs</dt><dd>RM 100.00</dd></div>
                                <div><dt>600 pcs</dt><dd>RM 120.00</dd></div>
                                <div><dt>800 pcs</dt><dd>RM 160.00</dd></div>
                                <div><dt>1000 pcs</dt><dd>RM 200.00</dd></div>
                            </dl>
                        </div>
                        @error('priority_processing')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </section>
                @endif
                <div data-folded-second-design="{{ ! $loop->first ? 'true' : 'false' }}" @if ($hideFoldedDesign) hidden @endif>
                <h3>Design</h3>

<div class="grid">
    <div>
        <label>Theme <span class="required-marker" aria-hidden="true">*</span></label>
        @php
            $selectedTheme = old("sides.$side.design.theme", $packageSide?->design?->theme);
            $selectedDesignCode = old("sides.$side.design.design_code", $packageSide?->design?->design_code);
            $designCodeOptions = config('kingkadkahwin.design_codes', []);
            if (! array_key_exists(strtoupper((string) $selectedTheme), $designCodeOptions)) {
                $selectedTheme = '';
                $selectedDesignCode = '';
            }
            $selectedDesignCodes = $designCodeOptions[strtoupper((string) $selectedTheme)] ?? [];
            $normalizedSelectedDesignCode = strtoupper((string) $selectedDesignCode);
        @endphp

<select name="sides[{{ $side }}][design][theme]">
    <option value="">-- Select theme --</option>

    @foreach ([
        'PORTRAIT',
        'ARCH',
        'CARTOON',
        'ISLAMIC',
        'MINIMALIST',
        'RUSTY',
        'SONGKET',
        'GARDEN',
        'NOSTALGIA',
        'DESA',
    ] as $theme)
        <option value="{{ $theme }}" @selected($selectedTheme === $theme)>
            {{ $theme }}
        </option>
    @endforeach
</select>
    </div>

    <div>
        <label id="design-code-label-{{ strtolower($side) }}" for="design-code-{{ strtolower($side) }}">Design Code <span class="required-marker" aria-hidden="true">*</span></label>
        <select
            id="design-code-{{ strtolower($side) }}"
            name="sides[{{ $side }}][design][design_code]"
            data-design-code-select
            @disabled($selectedTheme === null || $selectedTheme === '')
        >
            <option value="">-- Select design code --</option>
            @foreach ($selectedDesignCodes as $designCode)
                <option value="{{ $designCode }}" @selected($normalizedSelectedDesignCode === $designCode)>
                    {{ $designCode }}
                </option>
            @endforeach
            @if ($selectedDesignCode && ! in_array($normalizedSelectedDesignCode, $selectedDesignCodes, true))
                <option value="{{ $selectedDesignCode }}" selected>
                    {{ $selectedDesignCode }} (current code)
                </option>
            @endif
        </select>
        <div class="design-code-picker" data-design-code-picker hidden>
            <details data-design-code-details>
                <summary
                    class="design-code-picker-summary"
                    data-design-code-picker-summary
                    aria-labelledby="design-code-label-{{ strtolower($side) }} design-code-value-{{ strtolower($side) }}"
                    aria-haspopup="true"
                    aria-expanded="false"
                >
                    <span data-design-code-selected-content>-- Select design code --</span>
                    <span class="design-code-picker-chevron" aria-hidden="true">▾</span>
                </summary>
                <div class="design-code-picker-options" data-design-code-picker-options role="group" aria-label="Design code options"></div>
            </details>
        </div>
    </div>

@php
    $selectedCardTitle = old("sides.$side.design.card_title", $packageSide?->design?->card_title);
    $normalizedCardTitle = strtoupper(trim((string) $selectedCardTitle));
    $selectedEventTitleChoice = match ($normalizedCardTitle) {
        'WALIMATULURUS', 'WALIMATUL URUS' => 'MAJLIS PERKAHWINAN',
        'MAJLIS PERKAHWINAN' => 'MAJLIS PERKAHWINAN',
        'KENDURI KESYUKURAN', 'MAJLIS KESYUKURAN' => 'MAJLIS KESYUKURAN',
        default => filled($selectedCardTitle) ? 'MAJLIS PERKAHWINAN' : '',
    };
@endphp

<div data-event-title-controls>
    <label for="event-title-choice-{{ strtolower($side) }}">Event Title</label>
    <select
        id="event-title-choice-{{ strtolower($side) }}"
        name="sides[{{ $side }}][design][card_title_choice]"
        data-event-title-choice
    >
        <option value="">-- Select event title --</option>
        <option value="MAJLIS PERKAHWINAN" @selected($selectedEventTitleChoice === 'MAJLIS PERKAHWINAN')>MAJLIS PERKAHWINAN</option>
        <option value="MAJLIS KESYUKURAN" @selected($selectedEventTitleChoice === 'MAJLIS KESYUKURAN')>MAJLIS KESYUKURAN</option>
    </select>

    <input
        type="hidden"
        name="sides[{{ $side }}][design][card_title]"
        value="{{ $selectedEventTitleChoice }}"
        data-event-title-value
    >
</div>
</div>

<div class="image-upload-field" data-card-image-upload data-has-card-image="{{ filled($packageSide?->design?->card_image_path) ? 'true' : 'false' }}" data-saved-photo-url="{{ route('orders.customer-photo-preview', ['orderId' => $order->order_id, 'side' => $side]) }}">
    <label for="card-image-{{ strtolower($side) }}">
        Couple Photo <span class="required-marker" data-card-image-required @if (strtoupper((string) $selectedTheme) !== 'PORTRAIT') hidden @endif aria-hidden="true">*</span>
    </label>

    <p class="field-help" data-card-image-guidance>
        @if (strtoupper((string) $selectedTheme) === 'PORTRAIT')
            A sample couple photo appears in the Portrait preview until you upload your own. A clear customer photo is required to continue with this theme.
        @else
            Photo upload is optional for this theme. If uploaded, it will be used only for Banner and Bunting. Leave it blank to use the supplied templates.
        @endif
        JPG, JPEG, PNG or WEBP format. Maximum 10 MB.
    </p>

    <p class="upload-status" data-card-image-status @if (! filled($packageSide?->design?->card_image_path)) hidden @endif>
            Photo uploaded.
            Choose a new file below only if you want to replace it.
    </p>

    <div class="card-image-picker">
    <input
        type="hidden"
        name="sides[{{ $side }}][design][remove_card_image]"
        value="0"
        data-remove-card-image
    >
    <input
        id="card-image-{{ strtolower($side) }}"
        type="file"
        name="sides[{{ $side }}][design][card_image]"
        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
    >
    <button type="button" class="cancel-card-image" hidden aria-controls="card-image-{{ strtolower($side) }}">Cancel</button>
    <button type="button" class="delete-card-image" data-delete-card-image @if (! filled($packageSide?->design?->card_image_path)) hidden @endif aria-controls="card-image-{{ strtolower($side) }}">Delete</button>
    </div>

    @error("sides.$side.design.card_image")
        <p class="field-error">{{ $message }}</p>
    @enderror
</div>
                </div>
                <section class="additional-products" aria-labelledby="included-design-items-{{ strtolower($side) }}">
                    <h3 id="included-design-items-{{ strtolower($side) }}">Included in the Card Package</h3>
                    <p class="field-help">Portrait previews show a sample couple photo until you upload your own. For other themes, an uploaded photo appears on the banner and bunting.</p>
                </section>
                <h3>{{ $hasSelectableSinglePackageSide ? 'Parents' : ($side === 'LELAKI' ? "Groom's Parents" : "Bride's Parents") }}</h3>
                <p class="field-help">Enter the names of the parents hosting this event.</p>
                <div class="grid">
                    <div><label>Father's Name <span class="required-marker" aria-hidden="true">*</span></label><input name="sides[{{ $side }}][parents][father_name]" placeholder="Example: Mr Rahim Bin Abdullah" value="{{ old("sides.$side.parents.father_name", $packageSide?->parents?->father_name) }}"></div>
                    <div><label>Mother's Name <span class="required-marker" aria-hidden="true">*</span></label><input name="sides[{{ $side }}][parents][mother_name]" placeholder="Example: Mrs Aminah Binti Ismail" value="{{ old("sides.$side.parents.mother_name", $packageSide?->parents?->mother_name) }}"></div>
                </div>
                <div data-second-couple-fields @if (! $hasSecondCouple) hidden @endif>
                    <h3>Second Couple's Parents</h3>
                    <div class="grid">
                        <div><label>Second Father's Name <span class="required-marker" aria-hidden="true">*</span></label><input name="sides[{{ $side }}][parents][second_father_name]" value="{{ old("sides.$side.parents.second_father_name", $packageSide?->parents?->second_father_name) }}" @disabled(! $hasSecondCouple)></div>
                        <div><label>Second Mother's Name <span class="required-marker" aria-hidden="true">*</span></label><input name="sides[{{ $side }}][parents][second_mother_name]" value="{{ old("sides.$side.parents.second_mother_name", $packageSide?->parents?->second_mother_name) }}" @disabled(! $hasSecondCouple)></div>
                    </div>
                </div>
                <div class="customer-form-subsection">
                    <label for="parents-additional-note-{{ strtolower($side) }}">Additional note</label>
                    <textarea id="parents-additional-note-{{ strtolower($side) }}" name="sides[{{ $side }}][parents][additional_note]" rows="3" maxlength="2000" placeholder="Any additional details about the parents">{{ old("sides.$side.parents.additional_note", $packageSide?->parents?->additional_note) }}</textarea>
                </div>
                <h3>Event</h3>
                <div class="grid">
                    @php
                        $selectedDay = old("sides.$side.event.day_name", $event?->day_name);
                    @endphp

<div>
    <label>Day</label>

    <select name="sides[{{ $side }}][event][day_name]" data-event-day>
        <option value="">-- Select day --</option>

        @foreach ([
            'Ahad',
            'Isnin',
            'Selasa',
            'Rabu',
            'Khamis',
            'Jumaat',
            'Sabtu',
        ] as $day)
            <option value="{{ $day }}" @selected($selectedDay === $day)>
                {{ ['Ahad' => 'Sunday', 'Isnin' => 'Monday', 'Selasa' => 'Tuesday', 'Rabu' => 'Wednesday', 'Khamis' => 'Thursday', 'Jumaat' => 'Friday', 'Sabtu' => 'Saturday'][$day] ?? $day }}
            </option>
        @endforeach
    </select>
</div>
                    <div>
                        <label>Date <span class="required-marker" aria-hidden="true">*</span></label>
                        <input type="date" name="sides[{{ $side }}][event][event_date]" value="{{ old("sides.$side.event.event_date", $event?->event_date?->format('Y-m-d')) }}" data-event-date>
                        <p class="date-picker-help" data-event-date-help>Select a day first to show only matching dates.</p>
                    </div>
                    <div>
                        <label>Hijri Date</label>
                        <input name="sides[{{ $side }}][event][hijri_date]" placeholder="Example: 4 Zulhijjah 1446H" value="{{ old("sides.$side.event.hijri_date", $event?->hijri_date) }}" data-hijri-date>
                        <p class="date-picker-help" data-hijri-date-help>Select a day first to filter matching Hijri dates.</p>
                    </div>
                    <div>
                        <span class="field-label">Meal Time <span class="required-marker" aria-hidden="true">*</span></span>
                        <div class="meal-time-range">
                            <div>
                                <label for="meal-start-{{ strtolower($side) }}">Start time</label>
                                <input id="meal-start-{{ strtolower($side) }}" type="time" name="sides[{{ $side }}][event][meal_time]" value="{{ old("sides.$side.event.meal_time", $event?->meal_time ? substr($event->meal_time, 0, 5) : '') }}">
                            </div>
                            <div>
                                <label for="meal-end-{{ strtolower($side) }}">End time</label>
                                <input id="meal-end-{{ strtolower($side) }}" type="time" name="sides[{{ $side }}][event][meal_end_time]" value="{{ old("sides.$side.event.meal_end_time", $event?->meal_end_time ? substr($event->meal_end_time, 0, 5) : '') }}">
                            </div>
                        </div>
                        <p class="field-help">Suggested: 11:00 AM - 4:00 PM</p>
                    </div>
                    <div>
                        <label for="reception-time-{{ strtolower($side) }}">Wedding Reception Time</label>
                        <input id="reception-time-{{ strtolower($side) }}" type="time" name="sides[{{ $side }}][event][bersanding_time]" value="{{ old("sides.$side.event.bersanding_time", $event?->bersanding_time ? substr($event->bersanding_time, 0, 5) : '') }}">
                        <p class="field-help">Suggested: 12:30 PM</p>
                    </div>
                    <div><label>Venue Name <span class="required-marker" aria-hidden="true">*</span></label><input name="sides[{{ $side }}][event][venue_name]" placeholder="Example: Seri Impian Hall" value="{{ old("sides.$side.event.venue_name", $event?->venue_name) }}"></div>
                </div>
                <label>Full Address <span class="required-marker" aria-hidden="true">*</span></label>
                <textarea rows="4" name="sides[{{ $side }}][event][full_address]" placeholder="Example: No. 87, Laluan Taman Meru 8, Taman Meru 2B, 30020 Ipoh, Perak">{{ old("sides.$side.event.full_address", $event?->full_address) }}</textarea>
                <div class="google-maps-link-label">
                    <label for="google-maps-link-{{ strtolower($side) }}">Google Maps Link <span class="required-marker" aria-hidden="true">*</span></label>
                    <span class="google-maps-link-help">
                        <button
                            class="google-maps-link-help__trigger"
                            type="button"
                            aria-label="Show how to copy a Google Maps link"
                            aria-describedby="google-maps-link-guide-{{ strtolower($side) }}"
                        >?</button>
                        <span class="google-maps-link-help__tooltip" id="google-maps-link-guide-{{ strtolower($side) }}" role="tooltip">
                            <img
                                src="{{ asset('images/help/google-maps-share-guide.png') }}?v={{ filemtime(public_path('images/help/google-maps-share-guide.png')) }}"
                                alt="In Google Maps, open Share and choose Copy Link to copy the location link."
                            >
                        </span>
                    </span>
                </div>
                <input id="google-maps-link-{{ strtolower($side) }}" type="url" name="sides[{{ $side }}][event][google_maps_url]" placeholder="Example: https://maps.app.goo.gl/..." value="{{ old("sides.$side.event.google_maps_url", $event?->google_maps_url) }}">
                <p class="field-help">Add a valid Google Maps link to include the location QR code on your card.</p>
                <h3>Contact Persons</h3>

@for ($contactNumber = 1; $contactNumber <= 3; $contactNumber++)
    @php
        $contact = $event?->contacts?->firstWhere('contact_number', $contactNumber);
    @endphp

    <div class="grid">
        <div>
            <label>Contact {{ $contactNumber }} - Name <span class="required-marker" aria-hidden="true">*</span></label>
            <input
                name="sides[{{ $side }}][event][contacts][{{ $contactNumber }}][contact_name]"
                placeholder="Example: Ahmad"
                value="{{ old("sides.$side.event.contacts.$contactNumber.contact_name", $contact?->contact_name) }}"
            >
        </div>

        <div>
            <label>Contact {{ $contactNumber }} - Phone <span class="required-marker" aria-hidden="true">*</span></label>
            <input
                name="sides[{{ $side }}][event][contacts][{{ $contactNumber }}][contact_phone]"
                type="tel"
                pattern="01[0-9]{8,9}"
                inputmode="numeric"
                minlength="10"
                maxlength="11"
                title="Enter a 10- or 11-digit number starting with 01."
                placeholder="Example: 0123456789"
                value="{{ old("sides.$side.event.contacts.$contactNumber.contact_phone", $contact?->contact_phone) }}"
            >
        </div>
    </div>
@endfor
            </fieldset>
        @endforeach

        <fieldset>
    <legend>Delivery / Pickup <span class="required-marker" aria-hidden="true">*</span></legend>

    @php
        $fulfilmentMethod = old('fulfilment.method', $order->fulfilment?->method);
    @endphp

    <p class="field-help">
        Choose how you would like to receive your completed order.
    </p>

    <div class="fulfilment-options">
        <label class="fulfilment-option">
            <input
                type="radio"
                name="fulfilment[method]"
                value="COURIER"
                @checked($fulfilmentMethod === 'COURIER')
            >
            <span>
                <strong>Post / Courier</strong><br>
                Your order will be delivered to the address provided.
            </span>
        </label>

        <label class="fulfilment-option">
            <input
                type="radio"
                name="fulfilment[method]"
                value="PICKUP"
                @checked($fulfilmentMethod === 'PICKUP')
            >
            <span>
                <strong>Self Pickup</strong><br>
                Collect your order at {{ $customerBrandName }}.
            </span>
        </label>
    </div>

    <div
    id="courier-details"
    class="courier-details"
    @if ($fulfilmentMethod !== 'COURIER') hidden @endif
>
    @php
        $postagePackageName = match ($order->package_type) { 'PUTERI_MANIS' => 'Puteri Manis', 'JELATA' => 'Jelata', default => null };
    @endphp
    @if ($postagePackageName)
        <details class="postage-price-list">
            <summary>List postage price</summary>
            <p>Rates for {{ $postagePackageName }} are based on the total number of cards and delivery region.</p>
            <div class="postage-price-grid">
                @foreach ([1, 2] as $packageCount)
                    @foreach ([false, true] as $eastMalaysia)
                        <section>
                            <h4>{{ $packageCount }} {{ $packageCount === 1 ? 'package' : 'packages' }} · {{ $eastMalaysia ? 'Sabah & Sarawak' : 'Semenanjung' }}</h4>
                            <dl>
                                @php $previousMaximum = 0; @endphp
                                @foreach (\App\Services\Orders\CalculateOrderPostageService::priceTiers($order->package_type, $eastMalaysia) as $maximum => $price)
                                    <div><dt>{{ $previousMaximum + 1 }}–{{ $maximum }} pcs</dt><dd>RM {{ number_format($price, 2) }}</dd></div>
                                    @php $previousMaximum = $maximum; @endphp
                                @endforeach
                            </dl>
                        </section>
                    @endforeach
                @endforeach
            </div>
        </details>
    @endif
    <h3>Courier Delivery Details</h3>

    <div class="grid">
        <div>
            <label>Recipient Name <span class="required-marker" aria-hidden="true">*</span></label>
            <input
                id="courier-recipient-name"
                name="fulfilment[recipient_name]"
                placeholder="Example: Muhammad Syafiq Bin Rahim"
                value="{{ old('fulfilment.recipient_name', $order->fulfilment?->recipient_name) }}"
            >
        </div>

        <div>
            <label>Recipient Phone <span class="required-marker" aria-hidden="true">*</span></label>
            <input
                id="courier-recipient-phone"
                name="fulfilment[recipient_phone]"
                type="tel"
                pattern="01[0-9]{8,9}"
                inputmode="numeric"
                minlength="10"
                maxlength="11"
                title="Enter a 10- or 11-digit number starting with 01."
                placeholder="Example: 0123456789"
                value="{{ old('fulfilment.recipient_phone', $order->fulfilment?->recipient_phone) }}"
            >
        </div>
    </div>

    <label>Delivery Address <span class="required-marker" aria-hidden="true">*</span></label>
    <textarea
        id="courier-shipping-address"
        rows="4"
        name="fulfilment[shipping_address]"
        placeholder="Example: No. 12, Jalan Melur 3, Taman Melur, 43000 Kajang, Selangor"
    >{{ old('fulfilment.shipping_address', $order->fulfilment?->shipping_address) }}</textarea>
</div>
</fieldset>

        <fieldset class="customer-add-ons" data-customer-add-ons>
            <legend>Add-Ons (Optional)</legend>
            <p class="field-help">Choose any extra items you would like to include. Their prices will appear in your Order Summary and invoice.</p>
            <label for="customer-add-on-selector">Choose an Add-On</label>
            <select id="customer-add-on-selector" data-add-on-selector>
                <option value="">Select an item to add</option>
                @foreach ($customerAddOnOptions as $code => $option)
                    <option value="{{ $code }}">{{ $option['option_label'] }}</option>
                @endforeach
            </select>
            <div class="customer-add-on-list">
                @foreach ($customerAddOnOptions as $code => $option)
                    @php
                        $selectedAddOn = $selectedAddOns->get($code, []);
                        $quantity = old("add_ons.$code.quantity", $selectedAddOn['quantity'] ?? 0);
                    @endphp
                    <div class="customer-add-on-item" data-add-on-code="{{ $code }}" data-add-on-unit-cents="{{ $option['unit_price_cents'] }}" data-add-on-min-quantity="{{ $option['min_quantity'] }}" @if ((int) $quantity < 1) hidden @endif>
                        <div class="customer-add-on-description">
                            <strong>{{ $option['label'] }}</strong>
                            <span>RM {{ number_format($option['unit_price_cents'] / 100, 2) }} {{ str_starts_with($code, 'STICKER_PROMO_') ? 'per set' : 'each' }}</span>
                            @if (str_starts_with($code, 'STICKER_PROMO_'))
                                <small>Square stickers matching your card design. Other shapes are available for orders of 500 pcs or more; contact our team before ordering.</small>
                            @endif
                            @if ($option['postage_cents'] > 0)
                                <small>Includes RM {{ number_format($option['postage_cents'] / 100, 2) }} postage per item.</small>
                            @endif
                            @if ($option['min_quantity'] > 1)
                                <small>Minimum {{ $option['min_quantity'] }} when selected.</small>
                            @endif
                            @if ($isEditable)
                                <button type="button" class="customer-add-on-remove" data-add-on-remove>Remove item</button>
                            @endif
                        </div>
                        <div class="customer-add-on-inputs">
                            <label for="add-on-quantity-{{ $code }}">{{ str_starts_with($code, 'STICKER_PROMO_') ? 'Number of sets' : 'Quantity' }}</label>
                            <input id="add-on-quantity-{{ $code }}" type="number" name="add_ons[{{ $code }}][quantity]" min="0" max="100000" step="1" value="{{ $quantity }}" data-add-on-quantity>
                            @error("add_ons.$code.quantity")
                                <p class="field-error" role="alert">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                @endforeach
            </div>
            @if ($customerServiceAddOns->isNotEmpty())
                <section class="customer-service-add-ons" aria-label="Items added by Customer Service">
                    <h3>Additional items added by Customer Service</h3>
                    @foreach ($customerServiceAddOns as $customerServiceAddOn)
                        <div class="customer-service-add-on-item">
                            <div>
                                <strong>{{ $customerServiceAddOn->description }}</strong>
                                <span>{{ $customerServiceAddOn->quantity }} × RM {{ number_format((float) $customerServiceAddOn->unit_price, 2) }}</span>
                            </div>
                            <div>
                                <span>Subtotal</span>
                                <strong>RM {{ number_format((float) $customerServiceAddOn->line_total, 2) }}</strong>
                            </div>
                        </div>
                    @endforeach
                </section>
            @endif
            <p class="customer-add-on-total">Add-Ons total <strong data-add-ons-total>RM 0.00</strong></p>
        </fieldset>

    </fieldset>
            </div>
        </div>

@if ($isEditable && ! $isBookingPending)
    <section class="customer-confirmation-card" aria-labelledby="customer-confirmation-title">
        <h2 id="customer-confirmation-title">Final Confirmation</h2>

        <p class="customer-confirmation-note">
            After confirmation, these order details can no longer be edited by the customer. Make sure all names, dates, times, addresses, design choices and phone numbers are correct.
        </p>

        <label class="confirmation-checkbox">
            <input
                type="checkbox"
                name="responsibility_acknowledged"
                value="1"
                data-final-confirmation-acknowledgement
                @checked(old('responsibility_acknowledged', $confirmationAcknowledgements['responsibility_acknowledged'] ?? false))
            >
            <span>I have reviewed all the details above and confirm that they are correct.</span>
        </label>
        @error('responsibility_acknowledged')
            <p class="field-error confirmation-acknowledgement-error" data-confirmation-server-error role="alert">{{ $message }}</p>
        @enderror

        <label class="confirmation-checkbox">
            <input
                type="checkbox"
                name="post_confirmation_liability_acknowledged"
                value="1"
                data-final-confirmation-acknowledgement
                @checked(old('post_confirmation_liability_acknowledged', $confirmationAcknowledgements['post_confirmation_liability_acknowledged'] ?? false))
            >
            <span>I understand and agree that {{ $customerBrandName }} is not responsible for errors in the information found after this final confirmation.</span>
        </label>
        @error('post_confirmation_liability_acknowledged')
            <p class="field-error confirmation-acknowledgement-error" data-confirmation-server-error role="alert">{{ $message }}</p>
        @enderror
    </section>
@endif

@if ($isEditable)
    <div class="form-actions">
        <button type="submit" @disabled($isAdminPreview ?? false)>{{ $needsSinglePackageSide ? 'Continue to event details' : 'Save Draft' }}</button>

        <span id="autosave-status" class="autosave-status" data-state="saved" role="status" aria-live="polite">
            <span class="autosave-indicator" aria-hidden="true"></span>
            <span id="autosave-message">{{ ($isAdminPreview ?? false) ? 'Preview only — changes are not saved' : 'All changes saved' }}</span>
        </span>

        @unless ($needsSinglePackageSide || $isBookingPending || ($isAdminPreview ?? false))
            <a
                id="review-order-link"
                href="{{ route('orders.review.show', ['orderId' => $order->order_id]) }}"
            >
                View Order Summary & Continue
            </a>
        @endunless
    </div>
@endif

        </form>
    </section>

    <section id="customer-design-proofs" data-customer-view-panel="preview" hidden>
        @include('orders.partials.card-preview')
    </section>

    @if ($showMobileDashboardAction)
        <aside class="dashboard-mobile-action" aria-label="Order action">
            <div class="dashboard-mobile-action-copy">
                @if ($mobileBalanceDue > 0)
                    <span>Outstanding balance</span>
                    <strong>RM {{ number_format($mobileBalanceDue, 2) }}</strong>
                @else
                    <span>Design update</span>
                    <strong>A proof or revision is ready</strong>
                @endif
            </div>
            @if ($mobileBalanceDue > 0)
                <a href="{{ route($customerProgressRoute, ['order_id' => $dashboardReference]) }}#balance-payment">View payment details</a>
            @else
                <button type="button" data-open-customer-preview>Review design</button>
            @endif
        </aside>
    @endif
</main>
<script type="application/json" id="valid-package-quantity-pairs">@json($validQuantityPairs)</script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('customer-order-form');
    if (!form) return;

    function syncSecondCoupleFields() {
        const enabled = form.querySelector('[name="has_second_couple"]:checked')?.value === '1';
        form.querySelectorAll('[data-second-couple-fields]').forEach(function (section) {
            section.hidden = !enabled;
            section.querySelectorAll('input').forEach(function (input) {
                input.disabled = !enabled;
            });
        });
    }

    form.querySelectorAll('[name="has_second_couple"]').forEach(function (radio) {
        radio.addEventListener('change', syncSecondCoupleFields);
    });
    syncSecondCoupleFields();
});
</script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const list = document.querySelector('[data-customer-add-ons]');
    const total = list?.querySelector('[data-add-ons-total]');
    if (!list || !total) return;
    const selector = list.querySelector('[data-add-on-selector]');
    const items = [...list.querySelectorAll('[data-add-on-code]')];

    const syncOptions = () => {
        selector.querySelectorAll('option[value]').forEach((option) => {
            if (!option.value) return;
            const item = items.find((row) => row.dataset.addOnCode === option.value);
            option.disabled = item ? !item.hidden : false;
        });
    };

    const updateTotal = () => {
        let cents = 0;
        list.querySelectorAll('[data-add-on-unit-cents]').forEach((item) => {
            const quantity = Number(item.querySelector('[data-add-on-quantity]')?.value || 0);
            if (Number.isInteger(quantity) && quantity > 0) {
                cents += quantity * Number(item.dataset.addOnUnitCents || 0);
            }
        });
        total.textContent = 'RM ' + (cents / 100).toFixed(2);
    };

    selector.addEventListener('change', () => {
        const item = items.find((row) => row.dataset.addOnCode === selector.value);
        if (!item) return;

        item.hidden = false;
        const quantity = item.querySelector('[data-add-on-quantity]');
        quantity.value = String(Number(item.dataset.addOnMinQuantity || 1));
        selector.value = '';
        syncOptions();
        updateTotal();
        quantity.dispatchEvent(new Event('change', { bubbles: true }));
        quantity.focus();
    });

    list.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-add-on-remove]');
        if (!remove) return;
        const item = remove.closest('[data-add-on-code]');
        const quantity = item.querySelector('[data-add-on-quantity]');
        quantity.value = '0';
        item.hidden = true;
        syncOptions();
        updateTotal();
        quantity.dispatchEvent(new Event('change', { bubbles: true }));
    });

    list.addEventListener('input', updateTotal);
    syncOptions();
    updateTotal();
});

document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('customer-order-form');
    const pairsElement = document.getElementById('valid-package-quantity-pairs');

    if (!form || !pairsElement) {
        return;
    }

    const singlePackageSideSelector = form.querySelector('[data-single-package-side-selector]');

    if (singlePackageSideSelector) {
        singlePackageSideSelector.addEventListener('change', function () {
            const previousSide = singlePackageSideSelector.dataset.selectedSide;
            const selectedSide = singlePackageSideSelector.value;

            if (previousSide === selectedSide) {
                return;
            }

            form.querySelectorAll('[name^="sides[' + previousSide + ']"]').forEach(function (field) {
                field.name = field.name.replace('sides[' + previousSide + ']', 'sides[' + selectedSide + ']');
            });

            form.querySelectorAll('[data-package-side="' + previousSide + '"]').forEach(function (section) {
                section.dataset.packageSide = selectedSide;
                section.querySelectorAll('[data-card-quantity-side]').forEach(function (quantityField) {
                    quantityField.dataset.cardQuantitySide = selectedSide;
                });
            });

            singlePackageSideSelector.dataset.selectedSide = selectedSide;
        });
    }

    let validPairs;

    try {
        validPairs = JSON.parse(pairsElement.textContent);
    } catch (error) {
        console.error('Invalid quantity option list.', error);
        return;
    }

    const selects = Array.from(
        form.querySelectorAll('[data-card-quantity-side]')
    );

    if (selects.length === 0) {
        return;
    }

    function pairIsValid() {
        return validPairs.some(function (pair) {
            return selects.every(function (select) {
                const side = select.dataset.cardQuantitySide;
                return String(pair[side] ?? '') === select.value;
            });
        });
    }

    function updateOptions(changedSide = null) {
        if (
            changedSide !== null
            && selects.length === 2
            && selects.every(select => select.value !== '')
            && !pairIsValid()
        ) {
            const otherSelect = selects.find(
                select => select.dataset.cardQuantitySide !== changedSide
            );

            if (otherSelect) {
                otherSelect.value = '';
            }
        }

        selects.forEach(function (select) {
            const side = select.dataset.cardQuantitySide;
            const otherSelect = selects.find(
                candidate => candidate !== select
            );

            const allowedValues = new Set(
                validPairs
                    .filter(function (pair) {
                        return !otherSelect
                            || otherSelect.value === ''
                            || String(pair[otherSelect.dataset.cardQuantitySide] ?? '')
                                === otherSelect.value;
                    })
                    .map(pair => String(pair[side] ?? ''))
            );

            Array.from(select.options).forEach(function (option) {
                if (option.value !== '') {
                    option.disabled = !allowedValues.has(option.value);
                }
            });
        });
    }

    selects.forEach(function (select) {
        select.addEventListener('change', function () {
            updateOptions(select.dataset.cardQuantitySide);
        });
    });

    updateOptions();
});
</script>
<script src="{{ asset('js/customer-event-date-pickers.js') }}?v={{ filemtime(public_path('js/customer-event-date-pickers.js')) }}" data-calendar-url="{{ route('public.calendar.convert') }}" defer></script>
@include('partials.malay-validation')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const reviewLink = document.getElementById('review-order-link');

    if (!reviewLink) {
        return;
    }

    function clearRequiredErrors() {
        document
            .querySelectorAll('.required-field-error')
            .forEach(function (element) {
                element.remove();
            });

        document
            .querySelectorAll('.input-error')
            .forEach(function (element) {
                element.classList.remove('input-error');
            });

        document
            .querySelectorAll('[data-confirmation-server-error]')
            .forEach(function (element) {
                element.remove();
            });
    }

    function addRequiredError(field, message) {
        if (!field) {
            return;
        }

        field.classList.add('input-error');

        const designCodePicker = field.matches('[data-design-code-select]')
            ? field.parentElement.querySelector('[data-design-code-picker]')
            : null;
        const errorAnchor = designCodePicker || field;
        const visibleDesignCodeControl = designCodePicker?.querySelector('[data-design-code-picker-summary]');
        visibleDesignCodeControl?.classList.add('input-error');

        const error = document.createElement('p');
        error.className = 'field-error required-field-error';
        error.textContent = 'Please enter ' + message + '.';

        errorAnchor.insertAdjacentElement('afterend', error);
    }

    function validateRequiredField(selector, label) {
        const field = document.querySelector(selector);

        if (!field) {
            return true;
        }

        if (String(field.value ?? '').trim() !== '') {
            return true;
        }

        addRequiredError(field, label);

        return false;
    }

    reviewLink.addEventListener('click', function (event) {
        clearRequiredErrors();

        let valid = true;

        const requiredFields = [
            {
                selector: '[name="couple[groom_name]"]',
                label: "the groom's name"
            },
            {
                selector: '[name="couple[bride_name]"]',
                label: "the bride's name"
            },
            {
                selector: '[name="fulfilment[method]"]:checked',
                label: 'delivery method',
                type: 'radio'
            }
        ];

        requiredFields.forEach(function (item) {
            if (item.type === 'radio') {
                const checked = document.querySelector(item.selector);

                if (!checked) {
                    const firstRadio = document.querySelector(
                        '[name="fulfilment[method]"]'
                    );

                    if (firstRadio) {
                        const container = firstRadio.closest('.fulfilment-options');

                        const error = document.createElement('p');
                        error.className = 'field-error required-field-error';
                        error.textContent = 'Please select a delivery method.';

                        container.insertAdjacentElement('afterend', error);
                    }

                    valid = false;
                }

                return;
            }

            if (!validateRequiredField(item.selector, item.label)) {
                valid = false;
            }
        });

        const hasSecondCouple = document.querySelector('[name="has_second_couple"]:checked')?.value === '1';
        if (hasSecondCouple) {
            [
                ['[name="second_couple[groom_name]"]', "the second groom's name"],
                ['[name="second_couple[bride_name]"]', "the second bride's name"],
            ].forEach(function (item) {
                if (!validateRequiredField(item[0], item[1])) valid = false;
            });
        }

        document
            .querySelectorAll('[data-final-confirmation-acknowledgement]')
            .forEach(function (checkbox) {
                if (checkbox.checked) {
                    return;
                }

                checkbox.classList.add('input-error');

                const error = document.createElement('p');
                error.className = 'field-error required-field-error confirmation-acknowledgement-error';
                error.textContent = checkbox.name === 'responsibility_acknowledged'
                    ? 'Please confirm that you have reviewed all details.'
                    : 'Please agree to the post-confirmation liability statement.';

                checkbox.closest('.confirmation-checkbox').insertAdjacentElement('afterend', error);
                valid = false;
            });

        document
            .querySelectorAll('fieldset[data-package-side]')
            .forEach(function (fieldset) {
                const side = fieldset.dataset.packageSide;
                const sideLabel = side === 'LELAKI'
                    ? "Groom's Package"
                    : "Bride's Package";

                const sideRequiredFields = [
                    ['design][design_code]', 'design code'],
                    ['parents][father_name]', "father's name"],
                    ['parents][mother_name]', "mother's name"],
                    ['event][event_date]', 'event date'],
                    ['event][meal_time]', 'event / meal time'],
                    ['event][meal_end_time]', 'meal end time'],
                    ['event][venue_name]', 'venue name'],
                    ['event][full_address]', 'full address'],
                    ['event][google_maps_url]', 'Google Maps link'],

                    ['event][contacts][1][contact_name]', 'contact 1 name'],
                    ['event][contacts][1][contact_phone]', 'contact 1 phone'],

                    ['event][contacts][2][contact_name]', 'contact 2 name'],
                    ['event][contacts][2][contact_phone]', 'contact 2 phone'],

                    ['event][contacts][3][contact_name]', 'contact 3 name'],
                    ['event][contacts][3][contact_phone]', 'contact 3 phone']
                ];

                if (hasSecondCouple) {
                    sideRequiredFields.push(
                        ['parents][second_father_name]', "second father's name"],
                        ['parents][second_mother_name]', "second mother's name"],
                    );
                }

                sideRequiredFields.forEach(function (item) {
                    const field = fieldset.querySelector(
                        '[name="sides[' + side + '][' + item[0] + '"]'
                    );

                    if (!field) {
                        return;
                    }

                    if (String(field.value ?? '').trim() === '') {
                        addRequiredError(
                            field,
                            sideLabel + ': ' + item[1]
                        );

                        valid = false;
                    }
                });
            });

        document
            .querySelectorAll('fieldset[data-package-side]')
            .forEach(function (fieldset) {
                const side = fieldset.dataset.packageSide;
                const themeField = fieldset.querySelector(
                    '[name="sides[' + side + '][design][theme]"]'
                );

                if ((themeField?.value ?? '').toUpperCase() !== 'PORTRAIT') {
                    return;
                }

                const uploadField = fieldset.querySelector('[data-card-image-upload]');
                const photoInput = uploadField?.querySelector('input[type="file"]');
                const hasSavedPhoto = uploadField?.dataset.hasCardImage === 'true';
                const hasSelectedPhoto = Boolean(photoInput && photoInput.files.length > 0);

                if (!hasSavedPhoto && !hasSelectedPhoto) {
                    const sideLabel = side === 'LELAKI'
                        ? "Groom's Package"
                        : "Bride's Package";

                    addRequiredError(
                        photoInput,
                        'a customer photo for the PORTRAIT design on ' + sideLabel
                    );

                    valid = false;
                }
            });

        /*
         * Courier fields are required only when the customer selects courier delivery.
         */
        const fulfilmentMethod = document.querySelector(
            '[name="fulfilment[method]"]:checked'
        );

        if (fulfilmentMethod && fulfilmentMethod.value === 'COURIER') {
            [
                ['[name="fulfilment[recipient_name]"]', 'recipient name'],
                ['[name="fulfilment[recipient_phone]"]', 'recipient phone'],
                ['[name="fulfilment[shipping_address]"]', 'delivery address']
            ].forEach(function (item) {
                if (!validateRequiredField(item[0], item[1])) {
                    valid = false;
                }
            });
        }

        if (!valid) {
            event.preventDefault();

            const firstError = document.querySelector('.input-error');
            const focusTarget = firstError?.matches('[data-design-code-select]')
                ? firstError.parentElement.querySelector('[data-design-code-picker-summary]') || firstError
                : firstError;

            if (focusTarget) {
                focusTarget.scrollIntoView({
                    behavior: 'smooth',
                    block: 'center'
                });

                focusTarget.focus();
            }
        }
    });
});
</script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const form = document.getElementById('customer-order-form');
        const reviewLink = document.getElementById('review-order-link');
        const status = document.getElementById('autosave-status');
        if (!form) {
            return;
        }

        form.querySelectorAll('[name$="[groom_abbreviation]"], [name$="[bride_abbreviation]"]').forEach(function (input) {
            function formatShortName(value) {
                return value.replace(/^(\s*)(\S)([\s\S]*)$/u, function (_, whitespace, initial, remainder) {
                    return whitespace + initial.toUpperCase() + remainder.toLowerCase();
                });
            }

            function normalizeShortName() {
                const originalValue = input.value;
                const formattedValue = formatShortName(originalValue);

                if (originalValue === formattedValue) {
                    return;
                }

                const selectionStart = input.selectionStart;
                const selectionEnd = input.selectionEnd;
                input.value = formattedValue;

                if (selectionStart !== null && selectionEnd !== null) {
                    input.setSelectionRange(
                        formatShortName(originalValue.slice(0, selectionStart)).length,
                        formatShortName(originalValue.slice(0, selectionEnd)).length,
                    );
                }
            }

            normalizeShortName();
            input.addEventListener('input', function (event) {
                if (!event.isComposing) {
                    normalizeShortName();
                }
            });
            input.addEventListener('compositionend', normalizeShortName);
        });

        if (@json($isAdminPreview ?? false) || !status) {
            return;
        }
        let autosaveTimer;
        let saveQueue = Promise.resolve();
        let draftRevision = 0;
        let savedRevision = 0;

        function setStatus(message, state) {
            const messageElement = document.getElementById('autosave-message');

            if (messageElement) {
                messageElement.textContent = message;
            } else {
                status.textContent = message;
            }

            status.dataset.state = state;
            status.setAttribute('aria-busy', state === 'saving' ? 'true' : 'false');
        }

        function buildDraftData(includeFiles) {
            const formData = new FormData(form);

            if (!includeFiles) {
                form.querySelectorAll('input[type="file"]').forEach(function (input) {
                    formData.delete(input.name);
                });
            }

            return formData;
        }

        function saveDraft(includeFiles, revision, attempt) {
            const formData = buildDraftData(includeFiles);
            const csrfToken = formData.get('_token');
            const retryAttempt = attempt || 0;

            setStatus('Menyimpan...', 'saving');

            const controller = new AbortController();
            const timeout = window.setTimeout(function () {
                controller.abort();
            }, 15000);

            return fetch(form.action, {
                method: 'POST',
                body: formData,
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken || ''
                },
                signal: controller.signal
            }).then(function (response) {
                return response.json().catch(function () { return {}; }).then(function (payload) {
                    if (!response.ok || payload.saved !== true) {
                        const errors = payload.errors ? Object.values(payload.errors).flat().join(' ') : '';
                        throw new Error(errors || payload.message || 'We could not save these changes.');
                    }

                    form.querySelectorAll('[data-card-image-upload]').forEach(function (uploadField) {
                        const photoInput = uploadField.querySelector('input[type="file"]');
                        const removePhotoInput = uploadField.querySelector('[data-remove-card-image]');
                        const deleteButton = uploadField.querySelector('[data-delete-card-image]');
                        const uploadStatus = uploadField.querySelector('[data-card-image-status]');
                        const submittedPhoto = photoInput ? formData.get(photoInput.name) : null;
                        const photoWasUploaded = includeFiles
                            && submittedPhoto instanceof File
                            && submittedPhoto.size > 0;
                        const removalWasSaved = removePhotoInput
                            && formData.get(removePhotoInput.name) === '1';

                        if (photoWasUploaded) {
                            uploadField.dataset.hasCardImage = 'true';
                        } else if (removalWasSaved) {
                            uploadField.dataset.hasCardImage = 'false';

                            if (removePhotoInput.value === '1') {
                                removePhotoInput.value = '0';
                            }
                        }

                        if (deleteButton) {
                            deleteButton.hidden = uploadField.dataset.hasCardImage !== 'true'
                                && !(photoInput && photoInput.files.length > 0);
                        }

                        if (uploadStatus) {
                            uploadStatus.hidden = uploadField.dataset.hasCardImage !== 'true';
                        }

                        if (photoWasUploaded || removalWasSaved) {
                            uploadField.dispatchEvent(new CustomEvent('customer-photo-state-changed', {
                                bubbles: true,
                                detail: {
                                    side: uploadField.closest('[data-package-side]')?.dataset.packageSide,
                                },
                            }));
                        }
                    });

                    savedRevision = Math.max(savedRevision, revision);

                    if (savedRevision === draftRevision) {
                        setStatus('All changes have been saved', 'saved');
                    }
                });
            }).catch(function (error) {
                if (retryAttempt === 0) {
                    return new Promise(function (resolve) {
                        window.setTimeout(resolve, 1200);
                    }).then(function () {
                        return saveDraft(includeFiles, revision, 1);
                    });
                }

                if (revision === draftRevision) {
                    setStatus(
                        'Unable to save. ' + (error.message || 'Check your internet connection, then select Save Draft.'),
                        'error'
                    );
                }
                throw error;
            }).finally(function () {
                window.clearTimeout(timeout);
            });
        }

        function queueSave(includeFiles) {
            const revision = draftRevision;

            saveQueue = saveQueue
                .catch(function () {})
                .then(function () {
                    return saveDraft(includeFiles, revision);
                });

            return saveQueue;
        }

        function scheduleAutosave(event) {
            const isConfirmationAcknowledgement = event.target.matches('[data-final-confirmation-acknowledgement]');

            if (isConfirmationAcknowledgement) {
                event.target.classList.remove('input-error');
                form.querySelectorAll('[data-confirmation-server-error]').forEach(function (error) {
                    error.remove();
                });
            } else {
                form.querySelectorAll('[data-final-confirmation-acknowledgement]').forEach(function (checkbox) {
                    checkbox.checked = false;
                    checkbox.classList.remove('input-error');
                });
                form.querySelectorAll('[data-confirmation-server-error]').forEach(function (error) {
                    error.remove();
                });
            }

            const singlePackageSideSelector = form.querySelector('[data-single-package-side-selector]');
            if (singlePackageSideSelector && !singlePackageSideSelector.value) {
                setStatus('Choose the package side before saving your details.', 'pending');
                return;
            }

            const includeFiles = event.target instanceof HTMLInputElement && event.target.type === 'file';

            window.clearTimeout(autosaveTimer);
            draftRevision += 1;
            setStatus('Unsaved changes', 'pending');
            autosaveTimer = window.setTimeout(function () {
                queueSave(includeFiles).catch(function () {});
            }, 800);
        }

        form.querySelectorAll('[data-event-title-choice]').forEach(function (choice) {
            const controls = choice.closest('[data-event-title-controls]');
            const titleValue = controls.querySelector('[data-event-title-value]');

            function syncEventTitle() {
                titleValue.value = choice.value;
                titleValue.dispatchEvent(new Event('input', { bubbles: true }));
            }

            choice.addEventListener('change', syncEventTitle);
            syncEventTitle();
        });

        form.addEventListener('input', scheduleAutosave);
        form.addEventListener('change', scheduleAutosave);

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            window.clearTimeout(autosaveTimer);

            const submitButton = event.submitter instanceof HTMLButtonElement ? event.submitter : null;

            if (submitButton) {
                submitButton.disabled = true;
            }

            setStatus('Saving draft...', 'saving');

            queueSave(true)
                .then(function () {
                    if (savedRevision === draftRevision) {
                        setStatus('Draft saved', 'saved');
                    }
                })
                .catch(function () {})
                .finally(function () {
                    if (submitButton) {
                        submitButton.disabled = false;
                    }
                });
        });

        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState !== 'hidden' || savedRevision === draftRevision) {
                return;
            }

            window.clearTimeout(autosaveTimer);
            queueSave(false).catch(function () {});
        });

        window.addEventListener('pagehide', function () {
            if (savedRevision === draftRevision) {
                return;
            }

            window.clearTimeout(autosaveTimer);

            /*
             * A normal fetch may be cancelled while a page is closing. sendBeacon
             * keeps the small, file-free draft request alive during navigation.
             */
            if (navigator.sendBeacon) {
                navigator.sendBeacon(form.action, buildDraftData(false));
                return;
            }

            queueSave(false).catch(function () {});
        });

        if (reviewLink) {
            reviewLink.addEventListener('click', function (event) {
                if (event.defaultPrevented) {
                    return;
                }

                event.preventDefault();
                window.clearTimeout(autosaveTimer);
                reviewLink.setAttribute('aria-disabled', 'true');
                reviewLink.classList.add('is-loading');
                reviewLink.textContent = 'Saving details...';

                queueSave(true)
                    .then(function () {
                        window.location.assign(reviewLink.href);
                    })
                    .catch(function () {
                        reviewLink.removeAttribute('aria-disabled');
                        reviewLink.classList.remove('is-loading');
                        reviewLink.textContent = 'View Order Summary & Continue';
                    });
            });
        }
    });
</script>
<script src="{{ asset('js/qrcode-generator-core.js') }}?v={{ filemtime(public_path('js/qrcode-generator-core.js')) }}"></script>
<script src="{{ asset('js/qrcode-generator-utf8.js') }}?v={{ filemtime(public_path('js/qrcode-generator-utf8.js')) }}"></script>
<script src="{{ asset('js/customer-event-title-locations.js') }}?v={{ filemtime(public_path('js/customer-event-title-locations.js')) }}"></script>
<script src="{{ asset('js/customer-preview-couple-order.js') }}?v={{ filemtime(public_path('js/customer-preview-couple-order.js')) }}"></script>
<script src="{{ asset('js/customer-ckp-002-preview.js') }}?v={{ filemtime(public_path('js/customer-ckp-002-preview.js')) }}"></script>
<script src="{{ asset('js/customer-event-title-artwork.js') }}?v={{ filemtime(public_path('js/customer-event-title-artwork.js')) }}"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const form = document.getElementById('customer-order-form');
        const preview = document.querySelector('.live-preview');

        if (!form || !preview) {
            return;
        }

        const viewButtons = document.querySelectorAll('[data-customer-view-button]');
        const viewPanels = document.querySelectorAll('[data-customer-view-panel]');

        function showCustomerView(view) {
            viewPanels.forEach(function (panel) {
                panel.hidden = panel.dataset.customerViewPanel !== view;
            });

            viewButtons.forEach(function (button) {
                const active = button.dataset.customerViewButton === view;
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
        }

        viewButtons.forEach(function (button) {
            button.addEventListener('click', function (event) {
                showCustomerView(button.dataset.customerViewButton);

                if (button.dataset.customerViewButton === 'preview' && event.isTrusted) {
                    preview.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        });

        let activeSide = preview.querySelector('[data-card-preview]:not(.is-hidden)')?.dataset.cardPreview;
        let activeFace = 'front';
        let isFoldedCardPreview = preview.dataset.foldedCardPreview === 'true';
        const masterPreviewMetadata = new Map();
        const locationQrDataUrls = new Map();

        function makeLocationQrDataUrl(rawUrl) {
            const mapUrl = String(rawUrl || '').trim();

            if (!mapUrl || !window.qrcode) {
                return '';
            }

            if (locationQrDataUrls.has(mapUrl)) {
                return locationQrDataUrls.get(mapUrl);
            }

            try {
                const parsedUrl = new URL(mapUrl);
                if (!['http:', 'https:'].includes(parsedUrl.protocol) || !parsedUrl.hostname) {
                    return '';
                }

                const qr = window.qrcode(0, 'M');
                qr.addData(parsedUrl.href, 'Byte');
                qr.make();

                const dataUrl = qr.createDataURL(4, 16);
                locationQrDataUrls.set(mapUrl, dataUrl);

                if (locationQrDataUrls.size > 4) {
                    locationQrDataUrls.delete(locationQrDataUrls.keys().next().value);
                }

                return dataUrl;
            } catch (error) {
                return '';
            }
        }

        function syncLocationQr(scope, mapUrl) {
            const qrImages = scope.querySelectorAll('[data-preview-map-qr], [data-master-preview-map-qr]');
            if (!qrImages.length) {
                return;
            }

            const dataUrl = makeLocationQrDataUrl(mapUrl);
            qrImages.forEach(function (image) {
                const hasQrCode = Boolean(dataUrl);
                image.hidden = !hasQrCode;

                if (hasQrCode) {
                    if (image.getAttribute('src') !== dataUrl) {
                        image.src = dataUrl;
                    }
                } else {
                    image.removeAttribute('src');
                }

                const container = image.closest('[data-preview-map-qr-container]');
                if (container) {
                    container.classList.toggle('has-live-location-qr', hasQrCode);
                }
            });
        }

        function field(name) {
            return form.elements.namedItem(name);
        }

        function value(name, fallback) {
            const control = field(name);
            return control && control.value.trim() ? control.value.trim() : fallback;
        }

        function setText(card, key, text) {
            card.querySelectorAll('[data-preview-field="' + key + '"]').forEach(function (node) {
                node.textContent = text;
            });
        }

        function setMasterText(card, key, text) {
            card.querySelectorAll('[data-master-preview-field="' + key + '"]').forEach(function (node) {
                if (node.matches('text[data-ckp002-field]')) node.dataset.layoutText = text;
                node.textContent = text;
            });
        }

        function setMasterCoupleOrder(card, fields, firstName, secondName) {
            const names = fields.map(function (field) {
                return card.querySelector('[data-master-preview-field="' + field + '"]');
            }).filter(Boolean);

            if (names.length !== 2) return;

            names.sort(function (first, second) {
                const topDifference = Number(first.dataset.masterSourceTop) - Number(second.dataset.masterSourceTop);
                const sameRow = Math.abs(topDifference) < Math.max(
                    Number(first.dataset.masterSourceHeight), Number(second.dataset.masterSourceHeight)
                ) * 0.5;
                return sameRow
                    ? Number(first.dataset.masterSourceLeft) - Number(second.dataset.masterSourceLeft)
                    : topDifference;
            });
            [firstName, secondName].forEach(function (name, index) {
                if (names[index].matches && names[index].matches('text[data-ckp002-field]')) {
                    names[index].dataset.layoutText = name;
                }
                names[index].textContent = name;
            });
        }

        function masterFontFamily(fontName) {
            const font = String(fontName || '').toLowerCase().replace(/[^a-z0-9]/g, '');

            if (font.includes('greatvibes')) return '"PSD GreatVibes-Regular", cursive';
            if (font.includes('montserrat')) return '"PSD Montserrat-Regular", Arial, sans-serif';
            if (font.includes('weddingnight')) return '"PSD WeddingNightRegular", cursive';
            if (font.includes('centurygothic')) return '"PSD CenturyGothic", "Century Gothic", Arial, sans-serif';
            if (font.includes('constantia')) return 'Constantia, "PSD Baskervville", Georgia, serif';
            if (font.includes('baskervville')) return '"PSD Baskervville", Baskerville, Georgia, serif';
            if (font.includes('baskoldface')) return '"PSD BaskOldFace", "Baskerville Old Face", Baskerville, Georgia, serif';
            if (font.includes('baskerville') && font.includes('semibold')) return '"PSD Baskerville-SemiBold", Baskerville, Georgia, serif';
            if (font.includes('baskerville')) return '"PSD Baskerville-Regular", Baskerville, Georgia, serif';
            if (font.includes('mongolianbaiti')) return '"Mongolian Baiti", "PSD Perpetua", serif';
            if (font.includes('amalficoast')) return '"PSD AmalfiCoast", cursive';
            if (font.includes('berastagi')) return '"PSD BerastagiDEMO-Regular", cursive';
            if (font.includes('breathing')) return '"Breathing Personal Use Only", "PSD WeddingNightRegular", cursive';
            if (font.includes('belladonia')) return '"PSD Belladonia", cursive';
            if (font.includes('chopinscript')) return '"PSD ChopinScript", cursive';
            if (font.includes('heartway')) return 'Heartway, "PSD Belladonia", cursive';
            if (font.includes('momshand')) return '"PSD MomsHand", cursive';
            if (font.includes('handboys')) return '"PSD HandBoys", cursive';
            if (font.includes('santillanadaughter')) return '"PSD SantillanaDaughter-Regular", cursive';
            if (font.includes('specialnight')) return '"PSD SpecialNightDemoRegular", cursive';
            if (font.includes('myriadprobold')) return '"PSD MyriadPro-Bold", Arial, sans-serif';
            if (font.includes('myriadpro')) return '"PSD MyriadPro-Regular", Arial, sans-serif';

            return 'Georgia, serif';
        }

        function masterTitleFontFamily(fontName) {
            const font = String(fontName || '').toLowerCase().replace(/[^a-z0-9]/g, '');

            if (font.includes('agencyfb')) return '"PSD AgencyFB-Reg", Arial, sans-serif';
            if (font.includes('allustdemo')) return '"PSD AllustDEMO-Regular", cursive';
            if (font.includes('palatinolinotype')) return '"PSD PalatinoLinotype-Roman", serif';

            return masterFontFamily(fontName);
        }

        function masterFontWeight(fontName) {
            const font = String(fontName || '').toLowerCase();

            if (font.includes('black')) return '900';
            if (font.includes('semibold') || font.includes('demibold')) return '600';
            if (font.includes('bold')) return '700';
            if (font.includes('medium')) return '500';
            if (font.includes('light')) return '300';

            return '400';
        }

        function masterAlignment(alignment) {
            const value = String(alignment || '').toLowerCase();

            if (value.includes('left')) return 'left';
            if (value.includes('right')) return 'right';

            return 'center';
        }

        let ckm002ProductLayoutRequest = null;
        const ckm002ProductLayoutOriginals = new WeakMap();

        function loadCkm002ProductLayout(base) {
            if (!ckm002ProductLayoutRequest) {
                const layoutBase = String(base || '/images/card-previews').replace(/\/+$/, '');
                ckm002ProductLayoutRequest = fetch(layoutBase + '/CKM-002-products.json?v=20261216-ckm002-layout-1', { cache: 'no-cache' })
                    .then(function (response) {
                        if (!response.ok) throw new Error('CKM-002 product layout metadata not found');
                        return response.json();
                    })
                    .catch(function () {
                        ckm002ProductLayoutRequest = null;
                        return null;
                    });
            }

            return ckm002ProductLayoutRequest;
        }

        function rememberCkm002ProductStyle(element) {
            let state = ckm002ProductLayoutOriginals.get(element);
            if (state) return state;

            state = { styles: new Map(), hidden: null };
            ckm002ProductLayoutOriginals.set(element, state);
            return state;
        }

        function setCkm002ProductStyle(element, property, value) {
            const state = rememberCkm002ProductStyle(element);
            if (!state.styles.has(property)) {
                state.styles.set(property, {
                    value: element.style.getPropertyValue(property),
                    priority: element.style.getPropertyPriority(property),
                });
            }
            element.style.setProperty(property, value, 'important');
            element.dataset.ckm002PsdLayout = 'true';
        }

        function setCkm002ProductHidden(element, hidden) {
            const state = rememberCkm002ProductStyle(element);
            if (state.hidden === null) state.hidden = element.hidden;
            element.hidden = hidden;
            element.dataset.ckm002PsdLayout = 'true';
        }

        function restoreCkm002ProductLayout(scope) {
            scope.querySelectorAll('[data-ckm002-psd-layout]').forEach(function (element) {
                const state = ckm002ProductLayoutOriginals.get(element);
                if (!state) return;

                state.styles.forEach(function (original, property) {
                    if (original.value) {
                        element.style.setProperty(property, original.value, original.priority);
                    } else {
                        element.style.removeProperty(property);
                    }
                });
                if (state.hidden !== null) element.hidden = state.hidden;
                delete element.dataset.ckm002PsdLayout;
                ckm002ProductLayoutOriginals.delete(element);
            });
        }

        function fitCkm002ProductText(element, field) {
            const baseFontCqw = Number(field.fontSizeCqw || 0);
            if (!baseFontCqw) return;

            const measureAndFit = function () {
                if (!element.isConnected || element.clientWidth <= 0 || element.clientHeight <= 0) return;

                setCkm002ProductStyle(element, 'font-size', baseFontCqw + 'cqw');
                const widthScale = element.scrollWidth > element.clientWidth
                    ? element.clientWidth / element.scrollWidth
                    : 1;
                const heightScale = element.scrollHeight > element.clientHeight
                    ? element.clientHeight / element.scrollHeight
                    : 1;
                const fitScale = Math.min(1, widthScale, heightScale);
                if (fitScale >= 0.999 || fitScale <= 0) return;

                const currentFontSize = parseFloat(window.getComputedStyle(element).fontSize);
                setCkm002ProductStyle(element, 'font-size', Math.max(1, currentFontSize * fitScale) + 'px');
            };

            window.requestAnimationFrame(measureAndFit);
            if (document.fonts && document.fonts.ready) {
                document.fonts.ready.then(function () {
                    window.requestAnimationFrame(measureAndFit);
                });
            }
        }

        function applyCkm002ProductLayout(scope, designCode, base, side, groomName, brideName) {
            const normalizedDesignCode = String(designCode || '').trim().toUpperCase();
            scope.dataset.previewDesignCode = normalizedDesignCode;
            if (normalizedDesignCode !== 'CKM-002') {
                restoreCkm002ProductLayout(scope);
                return;
            }

            loadCkm002ProductLayout(base).then(function (configuration) {
                if (!configuration || scope.dataset.previewDesignCode !== 'CKM-002') return;

                scope.querySelectorAll('.live-product[data-preview-artwork-slot]').forEach(function (product) {
                    const item = configuration.items[product.dataset.previewArtworkSlot];
                    const customCopy = product.querySelector('[data-desa-product-custom-copy]');
                    if (!item || !customCopy) return;

                    setCkm002ProductStyle(product, 'container-type', 'inline-size');
                    [customCopy, customCopy.querySelector('.desa-product-copy-couple'), customCopy.querySelector('.desa-product-copy-date')]
                        .filter(Boolean)
                        .forEach(function (container) {
                            setCkm002ProductStyle(container, 'position', 'absolute');
                            setCkm002ProductStyle(container, 'inset', '0');
                            setCkm002ProductStyle(container, 'left', '0');
                            setCkm002ProductStyle(container, 'right', 'auto');
                            setCkm002ProductStyle(container, 'top', '0');
                            setCkm002ProductStyle(container, 'bottom', 'auto');
                            setCkm002ProductStyle(container, 'width', '100%');
                            setCkm002ProductStyle(container, 'height', '100%');
                            setCkm002ProductStyle(container, 'display', 'block');
                            setCkm002ProductStyle(container, 'margin', '0');
                            setCkm002ProductStyle(container, 'padding', '0');
                            setCkm002ProductStyle(container, 'transform', 'none');
                            setCkm002ProductStyle(container, 'translate', 'none');
                        });

                    customCopy.querySelectorAll('[data-preview-field]').forEach(function (element) {
                        const field = item.fields[element.dataset.previewField];
                        if (!field) {
                            setCkm002ProductHidden(element, true);
                            return;
                        }

                        setCkm002ProductHidden(element, false);
                        const bounds = field.boundsPercent;
                        [
                            ['position', 'absolute'],
                            ['left', bounds.left + '%'],
                            ['right', 'auto'],
                            ['top', bounds.top + '%'],
                            ['bottom', 'auto'],
                            ['width', bounds.width + '%'],
                            ['height', bounds.height + '%'],
                            ['display', 'flex'],
                            ['align-items', 'center'],
                            ['justify-content', field.paragraphAlignment === 'left' ? 'flex-start' : field.paragraphAlignment === 'right' ? 'flex-end' : 'center'],
                            ['box-sizing', 'border-box'],
                            ['min-width', '0'],
                            ['max-width', bounds.width + '%'],
                            ['margin', '0'],
                            ['padding', '0'],
                            ['transform', 'none'],
                            ['translate', 'none'],
                            ['overflow', 'hidden'],
                            ['white-space', 'nowrap'],
                            ['text-overflow', 'clip'],
                            ['line-height', '1'],
                            ['text-align', field.paragraphAlignment || 'center'],
                            ['font-size', Number(field.fontSizeCqw || 0) + 'cqw'],
                            ['font-family', field.field === 'card_title_malay' ? masterTitleFontFamily(field.font) : masterFontFamily(field.font)],
                            ['font-weight', masterFontWeight(field.font)],
                            ['font-style', String(field.font || '').toLowerCase().includes('italic') ? 'italic' : 'normal'],
                            ['letter-spacing', (Number(field.trackingThousandthsEm || 0) / 1000) + 'em'],
                            ['color', field.colorHex || '#3A1F0F'],
                        ].forEach(function (style) {
                            setCkm002ProductStyle(element, style[0], style[1]);
                        });
                        fitCkm002ProductText(element, field);
                    });

                    const names = customCopy.querySelectorAll('[data-preview-field="groom_display"], [data-preview-field="bride_display"]');
                    window.CustomerPreviewCoupleOrder.apply(names, side, groomName, brideName, function (element) {
                        return item.fields[element.dataset.previewField].boundsPercent;
                    });

                    customCopy.querySelectorAll('.desa-couple-ampersand-spacer').forEach(function (element) {
                        setCkm002ProductHidden(element, true);
                    });
                    if (product.dataset.previewArtworkSlot === 'banner') {
                        customCopy.querySelectorAll('.desa-product-copy-subtitle').forEach(function (element) {
                            setCkm002ProductHidden(element, true);
                        });
                    }
                });
            });
        }

        function masterFieldWidth(field, metadata) {
            const sourceWidth = Math.max(1, field.right - field.left);
            if (['CKM-001', 'CKM-002'].includes(metadata.designCode) && (metadata.face === 'front' || metadata.assetKind === 'front')) return sourceWidth;
            const longNameFields = ['groom_name', 'bride_name', 'groom_display', 'bride_display', 'father_name', 'mother_name'];
            const contactFields = ['contact_1_name', 'contact_1_phone', 'contact_2_name', 'contact_2_phone', 'contact_3_name', 'contact_3_phone'];

            if (field.textType && field.textType.includes('PARAGRAPH')) {
                const paragraphWidth = Number(field.boxWidth) * Number(metadata.resolution || 300) / 72;
                return Math.min(metadata.width * 0.55, Math.max(sourceWidth, paragraphWidth || sourceWidth));
            }

            if (longNameFields.includes(field.field)) return metadata.width * 0.8;
            if (field.field === 'event_date') return metadata.width * 0.72;
            if (contactFields.includes(field.field)) return Math.min(metadata.width * 0.22, Math.max(sourceWidth * 1.5, metadata.width * 0.15));
            if (field.field === 'meal_time' || field.field === 'bersanding_time') return Math.min(metadata.width * 0.42, Math.max(sourceWidth * 1.5, metadata.width * 0.24));

            return Math.min(metadata.width * 0.7, Math.max(sourceWidth * 1.45, metadata.width * 0.18));
        }

        let masterCoupleNameFontSizes = null;

        function getMasterCoupleNameFontSizes() {
            if (masterCoupleNameFontSizes) return masterCoupleNameFontSizes;

            masterCoupleNameFontSizes = new Map();
            const visitRules = function (rules) {
                Array.from(rules || []).forEach(function (rule) {
                    if (rule.cssRules) {
                        visitRules(rule.cssRules);
                        return;
                    }

                    if (!rule.selectorText || !rule.style) return;
                    const sizeMatch = rule.style.getPropertyValue('font-size').match(/([0-9.]+)cqw/);
                    if (!sizeMatch) return;

                    rule.selectorText.split(',').forEach(function (selector) {
                        const fieldMatch = selector.trim().match(/^(.+?)\s+\[data-preview-field=["']?([a-z_]+)["']?\]$/);
                        if (!fieldMatch) return;

                        const cardSelector = fieldMatch[1].trim();
                        const faceMatch = cardSelector.match(/\.wedding-card-(front|back)/);
                        const codeMatch = cardSelector.match(/\[data-(?:font-)?design-code=["']([A-Z0-9-]+)["']\]/);
                        if (!faceMatch || !codeMatch) return;

                        const key = faceMatch[1] + ':' + codeMatch[1] + ':' + fieldMatch[2];
                        masterCoupleNameFontSizes.set(key, Number(sizeMatch[1]));
                    });
                });
            };

            Array.from(document.styleSheets).forEach(function (styleSheet) {
                try {
                    visitRules(styleSheet.cssRules);
                } catch (error) {
                    // Cross-origin stylesheets do not expose their rules.
                }
            });

            return masterCoupleNameFontSizes;
        }

        function masterCoupleNameFontSizeCqw(card, fieldName) {
            const face = card.classList.contains('wedding-card-front') ? 'front' : 'back';
            const code = String(card.dataset.previewDesignCode || card.dataset.designCode || '').trim().toUpperCase();
            return getMasterCoupleNameFontSizes().get(face + ':' + code + ':' + fieldName) || null;
        }

        function renderMasterTextLayers(card, metadata) {
            const overlay = card.querySelector('[data-preview-master-overlays]');
            if (!overlay) return;

            overlay.replaceChildren();
            const designWidth = Number(metadata.width || 1);
            const designHeight = Number(metadata.height || 1);
            const resolution = Number(metadata.resolution || 300);
            const designCode = String(metadata.designCode || card.dataset.previewDesignCode || '').trim().toUpperCase();
            const isCkm001Front = designCode === 'CKM-001' && (metadata.face === 'front' || metadata.assetKind === 'front');
            const isCkm002Front = designCode === 'CKM-002' && (metadata.face === 'front' || metadata.assetKind === 'front');
            card.dataset.previewDesignCode = designCode;
            card.dataset.fontDesignCode = designCode;
            card.dataset.designCode = designCode;
            const coupleNameFieldKeys = ['groom_display', 'bride_display', 'groom_name', 'bride_name'];
            const coupleNameFields = (metadata.fields || []).filter(function (field) {
                return coupleNameFieldKeys.includes(field.field);
            });
            const coupleNameSizeScale = designCode === 'CKC-004' && metadata.face === 'front' ? 0.72 : 1;
            const portraitNameSizeOverrideCqw = designCode === 'CKP-003' && metadata.face === 'front' ? 5.25 : null;
            const ckm001FrontNameHeight = coupleNameFields.length
                ? Math.min.apply(null, coupleNameFields.map(function (field) {
                    return Math.max(0, Number(field.bottom || 0) - Number(field.top || 0));
                }))
                : 0;
            const sharedCoupleNameSizeCqw = isCkm001Front && ckm001FrontNameHeight > 0
                ? ckm001FrontNameHeight * 0.62 / designWidth * 100
                : portraitNameSizeOverrideCqw ?? coupleNameFields.reduce(function (size, field) {
                    const mappedSize = masterCoupleNameFontSizeCqw(card, field.field);
                    if (mappedSize) return Math.max(size, mappedSize);

                    const sourceHeight = Math.max(0, Number(field.bottom || 0) - Number(field.top || 0));
                    const fallbackScale = field.field.endsWith('_display') ? 0.9 : 1.326;
                    const sourceSize = sourceHeight > 0 ? sourceHeight * fallbackScale / designWidth * 100 : 0;
                    const fontSize = Number(field.fontSizePt || 0) * resolution / 72 / designWidth * 100;
                    return Math.max(size, sourceSize, fontSize);
                }, 0) * coupleNameSizeScale;
            const qrBounds = metadata.face === 'back' ? metadata.qr : null;
            if (qrBounds) {
                const qrWidth = Number(qrBounds.right) - Number(qrBounds.left);
                const qrHeight = Number(qrBounds.bottom) - Number(qrBounds.top);
                if (qrWidth > 0 && qrHeight > 0) {
                    const qrImage = document.createElement('img');
                    qrImage.className = 'master-preview-qr';
                    qrImage.dataset.masterPreviewMapQr = '';
                    qrImage.alt = 'QR code for the wedding venue Google Maps location';
                    qrImage.hidden = true;
                    qrImage.style.left = (Number(qrBounds.left) / designWidth * 100) + '%';
                    qrImage.style.top = (Number(qrBounds.top) / designHeight * 100) + '%';
                    qrImage.style.width = (qrWidth / designWidth * 100) + '%';
                    qrImage.style.height = (qrHeight / designHeight * 100) + '%';
                    overlay.appendChild(qrImage);
                }
            }

            (metadata.fields || []).forEach(function (field) {
                const isParagraph = String(field.textType || '').includes('PARAGRAPH');
                const element = document.createElement('div');
                const alignment = masterAlignment(field.alignment);
                const fontSizePt = Number(field.fontSizePt || 0);
                const fontSizePx = Number(field.fontSizePxEffective)
                    || Number(field.fontSizePxAtCanvasResolution) * Number(field.fontTransformScale || 1)
                    || fontSizePt * resolution / 72;
                const sourceHeight = Math.max(0, Number(field.bottom || 0) - Number(field.top || 0));
                const isCoupleName = coupleNameFieldKeys.includes(field.field);
                const baseFontCqw = fontSizePx / designWidth * 100;
                const pointFontSizeCqw = isCkm002Front ? baseFontCqw : isCoupleName ? sharedCoupleNameSizeCqw : (sourceHeight > 0
                    ? sourceHeight * 1.1 / designWidth * 100
                    : baseFontCqw);
                const fitBaseFontCqw = isCkm002Front && field.field === 'card_title_malay'
                    ? pointFontSizeCqw * 0.66
                    : pointFontSizeCqw;
                const leadingPt = Number(field.leadingPt || 0);
                const leadingRatio = fontSizePt > 0 ? leadingPt / fontSizePt : 0;
                const width = masterFieldWidth(field, metadata);
                const color = field.colorHex || (field.color
                    ? 'rgb(' + [field.color.red, field.color.green, field.color.blue].map(function (channel) {
                        return Math.max(0, Math.min(255, Math.round(Number(channel) || 0)));
                    }).join(', ') + ')'
                    : '#111111');

                if (isParagraph) {
                    element.className = 'master-preview-text';
                    element.dataset.masterPreviewField = field.field;
                    element.dataset.masterTextType = 'paragraph';
                    element.dataset.masterAlign = alignment;
                    element.dataset.masterBaseFontCqw = String(baseFontCqw);
                    element.style.left = (Number(field.x) / designWidth * 100) + '%';
                    element.style.top = (Number(field.y) / designHeight * 100) + '%';
                    element.style.width = (width / designWidth * 100) + '%';
                    element.style.fontSize = baseFontCqw + 'cqw';
                    element.style.fontFamily = field.field === 'card_title_malay'
                        ? masterTitleFontFamily(field.font)
                        : masterFontFamily(field.font);
                    element.style.fontWeight = masterFontWeight(field.font);
                    element.style.fontStyle = String(field.font || '').toLowerCase().includes('italic') ? 'italic' : 'normal';
                    element.style.lineHeight = leadingRatio >= 0.8 && leadingRatio <= 2.5 ? String(leadingRatio) : '1.15';
                    element.style.letterSpacing = (Number(field.tracking || 0) / 1000) + 'em';
                    element.style.color = color;
                    const remainingHeight = Math.max(48, designHeight - Number(field.y) - 24);
                    element.style.maxHeight = (remainingHeight / Number(metadata.height || 1) * 100) + '%';
                    overlay.appendChild(element);
                    return;
                }

                element.className = 'master-preview-text master-preview-point-text';
                element.dataset.masterPreviewField = field.field;
                if (isCoupleName || field.field === 'card_title_malay') element.dataset.previewField = field.field;
                element.dataset.masterBaseFontCqw = String(fitBaseFontCqw);
                element.dataset.masterAlign = alignment;
                element.dataset.masterSourceTop = String(Number(field.top || 0));
                element.dataset.masterSourceLeft = String(Number(field.left || 0));
                element.dataset.masterSourceHeight = String(sourceHeight);
                const sourceLeft = Number(field.left || 0);
                const sourceRight = Number(field.right || 0);
                const sourceWidth = Math.max(0, sourceRight - sourceLeft);
                const exportedAnchorX = Number(field.x);
                const alignedBoundsAnchorX = alignment === 'center'
                    ? (sourceLeft + sourceRight) / 2
                    : alignment === 'right' ? sourceRight : sourceLeft;
                const anchorMismatch = Math.abs(exportedAnchorX - alignedBoundsAnchorX);
                const positionX = isCkm002Front ? sourceLeft : designCode.startsWith('CKP-')
                    && sourceWidth > 0
                    && anchorMismatch > sourceWidth * 0.25
                    ? alignedBoundsAnchorX
                    : exportedAnchorX;
                const setPointStyle = function (property, value) {
                    element.style.setProperty(property, value, isCkm002Front ? 'important' : '');
                };
                setPointStyle('position', 'absolute');
                setPointStyle('left', (positionX / designWidth * 100) + '%');
                setPointStyle('top', (Number(field.top) / designHeight * 100) + '%');
                setPointStyle('width', (width / designWidth * 100) + '%');
                if ((isCkm001Front || isCkm002Front) && sourceHeight > 0) setPointStyle('height', (sourceHeight / designHeight * 100) + '%');
                setPointStyle('font-size', fitBaseFontCqw + 'cqw');
                setPointStyle('font-family', field.field === 'card_title_malay'
                    ? masterTitleFontFamily(field.font)
                    : masterFontFamily(field.font));
                setPointStyle('font-weight', masterFontWeight(field.font));
                setPointStyle('font-style', String(field.font || '').toLowerCase().includes('italic') ? 'italic' : 'normal');
                setPointStyle('letter-spacing', (Number(field.tracking || 0) / 1000) + 'em');
                setPointStyle('color', color);
                if (isCkm002Front) {
                    setPointStyle('box-sizing', 'border-box');
                    setPointStyle('display', 'flex');
                    setPointStyle('align-items', 'center');
                    setPointStyle('justify-content', alignment === 'left' ? 'flex-start' : alignment === 'right' ? 'flex-end' : 'center');
                    setPointStyle('overflow', 'hidden');
                    setPointStyle('white-space', 'nowrap');
                    setPointStyle('line-height', '1');
                    setPointStyle('text-align', alignment);
                    setPointStyle('transform', 'none');
                    setPointStyle('translate', 'none');
                    setPointStyle('margin', '0');
                    setPointStyle('padding', '0');
                }
                overlay.appendChild(element);
            });
        }

        function fitMasterText(card) {
            if (card && card.querySelector('.ckp002-layout') && window.Ckp002PreviewLayout) {
                window.Ckp002PreviewLayout.fit(card);
                return;
            }
            if (!card || !card.clientWidth) return;
            const isCkm001Front = card.matches('.wedding-card-front[data-preview-design-code="CKM-001"]');
            const isCkm002Front = card.matches('.wedding-card-front[data-preview-design-code="CKM-002"]');
            const hasPsdBoundedNames = isCkm001Front || isCkm002Front;
            const setTextFontSize = function (element, value) {
                element.style.setProperty('font-size', value, isCkm002Front ? 'important' : '');
            };

            card.querySelectorAll('.master-preview-text').forEach(function (element) {
                const baseFontCqw = Number(element.dataset.masterBaseFontCqw || 0);
                setTextFontSize(element, baseFontCqw + 'cqw');

                if (!hasPsdBoundedNames && ['groom_display', 'bride_display', 'groom_name', 'bride_name'].includes(element.dataset.masterPreviewField)) return;

                if (element.classList.contains('master-preview-point-text') && element.scrollWidth > element.clientWidth && element.clientWidth > 0) {
                    const currentFontSize = parseFloat(window.getComputedStyle(element).fontSize);
                    setTextFontSize(element, Math.max(5, currentFontSize * element.clientWidth / element.scrollWidth) + 'px');
                }

                if (element.scrollHeight > element.clientHeight && element.clientHeight > 0) {
                    const currentFontSize = parseFloat(window.getComputedStyle(element).fontSize);
                    setTextFontSize(element, Math.max(5, currentFontSize * element.clientHeight / element.scrollHeight) + 'px');
                }
            });

            if (card.matches('.wedding-card-back')) {
                const parentNames = Array.from(card.querySelectorAll(
                    '.master-preview-point-text[data-master-preview-field="father_name"], ' +
                    '.master-preview-point-text[data-master-preview-field="mother_name"]'
                ));
                if (parentNames.length === 2) {
                    const sharedSize = Math.min(...parentNames.map(function (name) {
                        return parseFloat(window.getComputedStyle(name).fontSize);
                    }));
                    parentNames.forEach(function (name) {
                        setTextFontSize(name, sharedSize + 'px');
                    });
                }
            }

            [
                ['groom_display', 'bride_display'],
                ['groom_name', 'bride_name'],
            ].forEach(function (fields) {
                const names = Array.from(card.querySelectorAll(fields.map(function (field) {
                    return '.master-preview-point-text[data-master-preview-field="' + field + '"]';
                }).join(', ')));
                if (names.length !== 2) return;

                const sharedSizeCqw = Math.max.apply(null, names.map(function (name) {
                    return Number(name.dataset.masterBaseFontCqw || 0);
                }));
                names.forEach(function (name) {
                    setTextFontSize(name, sharedSizeCqw + 'cqw');
                    if (!hasPsdBoundedNames) return;

                    for (let attempt = 0; attempt < 5; attempt += 1) {
                        const widthScale = name.clientWidth > 0 && name.scrollWidth > name.clientWidth
                            ? name.clientWidth / name.scrollWidth
                            : 1;
                        const heightScale = name.clientHeight > 0 && name.scrollHeight > name.clientHeight
                            ? name.clientHeight / name.scrollHeight
                            : 1;
                        const fitScale = Math.min(widthScale, heightScale);
                        if (fitScale >= 0.999 || fitScale <= 0) break;

                        const currentFontSize = parseFloat(window.getComputedStyle(name).fontSize);
                        setTextFontSize(name, Math.max(5, currentFontSize * fitScale) + 'px');
                    }
                });
            });

            if (isCkm002Front) {
                const measurementCanvas = document.createElement('canvas');
                const measurementContext = measurementCanvas.getContext('2d');
                if (!measurementContext) return;

                card.querySelectorAll('.master-preview-point-text').forEach(function (element) {
                    const text = element.textContent.trim();
                    if (!text || element.clientWidth <= 0 || element.clientHeight <= 0) return;

                    const style = window.getComputedStyle(element);
                    const fontSize = parseFloat(style.fontSize);
                    if (!Number.isFinite(fontSize) || fontSize <= 0) return;

                    measurementContext.font = [style.fontStyle, style.fontWeight, fontSize + 'px', style.fontFamily].join(' ');
                    const metrics = measurementContext.measureText(text);
                    const inkWidth = Math.max(
                        metrics.width,
                        Math.abs(metrics.actualBoundingBoxLeft || 0) + Math.abs(metrics.actualBoundingBoxRight || 0)
                    );
                    const letterSpacing = style.letterSpacing === 'normal' ? 0 : parseFloat(style.letterSpacing) || 0;
                    const textWidth = inkWidth + Math.max(0, text.length - 1) * letterSpacing;
                    const textHeight = Math.max(
                        fontSize,
                        (metrics.actualBoundingBoxAscent || fontSize) + (metrics.actualBoundingBoxDescent || 0)
                    );
                    const widthScale = textWidth > 0 ? Math.max(1, element.clientWidth - 2) / textWidth : 1;
                    const heightScale = textHeight > 0 ? Math.max(1, element.clientHeight - 2) / textHeight : 1;
                    const fitScale = Math.min(1, widthScale, heightScale);

                    if (fitScale < 0.999) {
                        setTextFontSize(element, Math.max(1, fontSize * fitScale) + 'px');
                    }
                });
            }
        }

        function loadMasterPreview(card, code, face) {
            const base = preview.dataset.previewMasterBase;
            const key = code + '-' + face;
            const requestKey = key;
            const imageUrl = base + '/' + key + '.webp';
            const metadataVersion = code === 'CKM-001' && face === 'front'
                ? '?v=20261216-ckm001-front-2'
                : code === 'CKM-002' && face === 'front' ? '?v=20261216-ckm002-front-1' : '';
            const metadataUrl = base + '/' + key + '.json' + metadataVersion;
            const image = card.querySelector('[data-preview-master-image]');
            const overlay = card.querySelector('[data-preview-master-overlays]');

            card.dataset.previewRequestKey = requestKey;
            if (!masterPreviewMetadata.has(key)) {
                const request = fetch(metadataUrl, { cache: 'no-cache' }).then(function (response) {
                    if (!response.ok) throw new Error('MASTER preview metadata not found');
                    return response.json();
                });
                masterPreviewMetadata.set(key, request);
                request.catch(function () { masterPreviewMetadata.delete(key); });
            }

            const imageReady = new Promise(function (resolve, reject) {
                const probe = new Image();
                probe.onload = function () { resolve(imageUrl); };
                probe.onerror = reject;
                probe.src = imageUrl;
            });

            const layoutReady = code === 'CKP-002' && window.Ckp002PreviewLayout
                ? window.Ckp002PreviewLayout.loadLayout(base) : Promise.resolve(null);
            Promise.all([masterPreviewMetadata.get(key), imageReady, layoutReady]).then(function (results) {
                if (card.dataset.previewRequestKey !== requestKey || card.dataset.previewDesignCode !== code) return;

                image.src = results[1];
                image.alt = 'Wedding card design ' + code + ', ' + face;
                image.hidden = false;
                if (!(results[2] && window.Ckp002PreviewLayout.renderCard(card, face, results[2], results[0]))) {
                    renderMasterTextLayers(card, results[0]);
                }
                card.classList.add('wedding-card--master');
                card.dataset.previewLoadedCode = requestKey;
                syncPreviewScope(card.closest('[data-card-preview]'), card.closest('[data-card-preview]').dataset.cardPreview, true);
                fitMasterText(card);
                if (document.fonts && document.fonts.ready) {
                    document.fonts.ready.then(function () {
                        if (card.dataset.previewRequestKey === requestKey) {
                            fitMasterText(card);
                        }
                    });
                }
            }).catch(function () {
                if (card.dataset.previewRequestKey !== requestKey) return;

                card.classList.remove('wedding-card--master');
                image.hidden = true;
                overlay.replaceChildren();
                card.dataset.previewLoadedCode = '';
            });
        }

        function syncMasterArtwork(scope, side) {
            scope.querySelectorAll('[data-preview-design-face]').forEach(function (card) {
                const control = field('sides[' + side + '][design][design_code]');
                const code = String(control && control.value ? control.value : card.dataset.previewDesignCode || '').trim().toUpperCase();
                const face = card.dataset.previewDesignFace;
                const requestKey = code + '-' + face;
                const image = card.querySelector('[data-preview-master-image]');

                card.dataset.previewDesignCode = code;
                if (!/^CK[A-Z]-\d{3}$/.test(code)) {
                    card.dataset.previewRequestKey = '';
                    card.dataset.previewLoadedCode = '';
                    card.classList.remove('wedding-card--master');
                    image.hidden = true;
                    card.querySelector('[data-preview-master-overlays]').replaceChildren();
                    return;
                }

                if (card.dataset.previewLoadedCode === requestKey || card.dataset.previewRequestKey === requestKey) return;
                loadMasterPreview(card, code, face);
            });
        }

        function formatTime12Hour(raw) {
            const value = String(raw || '').trim();
            const match = value.match(/^(\d{1,2}):(\d{2})(?::\d{2})?$/);

            if (!match) {
                return value || '-';
            }

            const hour = Number(match[1]);
            const minute = Number(match[2]);

            if (hour > 23 || minute > 59) {
                return value;
            }

            return (hour % 12 || 12) + ':' + match[2] + ' ' + (hour >= 12 ? 'PM' : 'AM');
        }

        function formatDate(raw) {
            if (!raw) {
                return 'EVENT DATE';
            }

            const date = new Date(raw + 'T00:00:00');
            return new Intl.DateTimeFormat('en-MY', {
                day: 'numeric',
                month: 'long',
                year: 'numeric'
            }).format(date);
        }

        function masterDateParts(raw) {
            const monthNames = ['JANUARI', 'FEBRUARI', 'MAC', 'APRIL', 'MEI', 'JUN', 'JULAI', 'OGOS', 'SEPTEMBER', 'OKTOBER', 'NOVEMBER', 'DISEMBER'];
            const date = raw ? new Date(raw + 'T00:00:00') : null;

            if (!date || Number.isNaN(date.getTime())) {
                return { full: 'TARIKH', day: 'TARIKH', monthYear: 'BULAN TAHUN' };
            }

            const day = String(date.getDate());
            const month = monthNames[date.getMonth()];
            const year = String(date.getFullYear());

            return { full: day + ' ' + month + ' ' + year, day: day, monthYear: month + ' ' + year };
        }

        function formatMasterTime(raw) {
            const time = String(raw || '').trim();
            const match = time.match(/^(\d{1,2}):(\d{2})/);

            if (!match || /\b(?:AM|PM)\b/i.test(time)) return time || '-';

            const hour = Number(match[1]);
            const minute = match[2];
            const suffix = hour >= 12 ? 'PM' : 'AM';
            const displayHour = hour % 12 || 12;

            return displayHour + ':' + minute + ' ' + suffix;
        }

        function formatBackCardMonthYear(date) {
            const monthAbbreviations = [
                'JAN.', 'FEB.', 'MAR.', 'APR.', 'MAY', 'JUN.',
                'JUL.', 'AUG.', 'SEP.', 'OCT.', 'NOV.', 'DEC.'
            ];

            return monthAbbreviations[date.getMonth()] + ' ' + date.getFullYear();
        }

        function designCardTitle(title) {
            const normalizedTitle = String(title || '').trim().toUpperCase().replace(/\s+/g, ' ');
            const malayTitles = {
                'WALIMATULURUS': 'MAJLIS PERKAHWINAN',
                'WALIMATUL URUS': 'MAJLIS PERKAHWINAN',
                'MAJLIS PERKAHWINAN': 'MAJLIS PERKAHWINAN',
                'KENDURI KESYUKURAN': 'MAJLIS KESYUKURAN',
                'MAJLIS KESYUKURAN': 'MAJLIS KESYUKURAN'
            };

            return malayTitles[normalizedTitle] || 'MAJLIS PERKAHWINAN';
        }

        const artworkThemes = new Set(['arch', 'cartoon', 'desa', 'garden', 'islamic', 'minimalist', 'nostalgia', 'portrait', 'rusty', 'songket']);
        const artworkBase = @json(asset('images/designs'));
        @php
            $artworkAssetVersion = (string) max(
                filemtime(public_path('css/customer-preview-layout.css')),
                filemtime(public_path('css/customer-rusty-layout.css')),
                filemtime(public_path('images/designs/rusty/CKR-003/arrow-right.webp')),
                filemtime(public_path('images/designs/arch/CKA-004/sticker.webp')),
                filemtime(public_path('images/designs/desa/CKD-002/arrow-right.webp'))
            );
        @endphp
        const artworkAssetVersion = @json($artworkAssetVersion);
        const artworkDesignCodes = JSON.parse(form.dataset.designCodeOptions || '{}');
        const unavailableArtwork = {};

        function syncArtworkImage(image, source, label) {
            const product = image.matches('[data-desa-product-artwork]') ? image.parentElement : null;
            if (product && (product.classList.contains('live-product--banner') || product.classList.contains('live-product--banting'))) {
                product.querySelector('.live-product-signature-overlay')?.remove();
            }

            if (product) {
                if (source) {
                    const escapedSource = source.replaceAll('\\', '\\\\').replaceAll('"', '\\"');
                    product.style.setProperty('--desa-product-artwork-image', 'url("' + escapedSource + '")');
                } else {
                    product.style.removeProperty('--desa-product-artwork-image');
                }
            }

            image.hidden = !source;
            image.alt = source ? label : '';

            if (source && image.getAttribute('src') !== source) {
                image.setAttribute('src', source);
            } else if (!source) {
                image.removeAttribute('src');
            }
        }

        function syncArtworkPhotoMask(item, source) {
            if (source) {
                item.style.setProperty('--preview-photo-mask', 'url("' + source + '")');
            } else {
                item.style.removeProperty('--preview-photo-mask');
            }
        }

        function syncDesignArtwork(scope, theme, designCode) {
            const normalizedCode = designCode.trim().toUpperCase();
            const themeName = theme.toUpperCase();
            const hasArtwork = artworkThemes.has(theme) && (artworkDesignCodes[themeName] || []).includes(normalizedCode);
            const isCatalogArtwork = hasArtwork && theme !== 'desa';
            const assetBase = hasArtwork
                ? artworkBase + '/' + theme + '/' + normalizedCode + '/'
                : '';
            const front = scope.matches('[data-card-preview]')
                ? scope.querySelector('[data-card-face="front"]')
                : null;
            const back = scope.matches('[data-card-preview]')
                ? scope.querySelector('[data-card-face="back"]')
                : null;

            if (front) {
                const artwork = front.querySelector('[data-desa-card-artwork]');
                front.dataset.designCode = hasArtwork ? normalizedCode : '';
                front.dataset.fontDesignCode = normalizedCode;
                const nameOverlay = front.querySelector('[data-desa-card-name-overlay]');
                const genericNameCopy = nameOverlay.querySelector('[data-desa-generic-copy]');
                const customNameCopy = nameOverlay.querySelector('[data-desa-card-custom-copy]');
                const genericCopy = front.querySelector('.card-front-copy');
                const ornaments = front.querySelectorAll('.card-ornament');

                nameOverlay.hidden = !hasArtwork;
                genericNameCopy.hidden = hasArtwork;
                customNameCopy.hidden = !hasArtwork;
                genericCopy.hidden = hasArtwork;
                front.toggleAttribute('data-design-artwork', hasArtwork);
                front.toggleAttribute('data-catalog-artwork', isCatalogArtwork);
                ornaments.forEach(function (ornament) {
                    ornament.hidden = hasArtwork;
                });
                const artworkVersion = ['arch', 'minimalist', 'portrait', 'rusty'].includes(theme) ? '?v=' + artworkAssetVersion : '';
                syncArtworkImage(artwork, hasArtwork ? assetBase + 'card-front.webp' + artworkVersion : '', normalizedCode + ' ' + themeName + ' card front');
                syncArtworkPhotoMask(front, hasArtwork && theme === 'portrait' ? assetBase + 'card-front-photo-mask.webp' : '');
            }

            if (back) {
                const artwork = back.querySelector('[data-desa-card-back-artwork]');
                const hasBackArtwork = hasArtwork && !(unavailableArtwork[normalizedCode] || []).includes('card-back');
                back.dataset.designCode = hasBackArtwork ? normalizedCode : '';
                const liveNames = back.querySelector('[data-desa-card-back-live-names]');
                const genericNameCopy = liveNames.querySelector('[data-desa-generic-copy]');
                const customNameCopy = liveNames.querySelector('[data-desa-card-back-custom-copy]');

                liveNames.hidden = false;
                genericNameCopy.hidden = true;
                customNameCopy.hidden = false;
                back.toggleAttribute('data-design-artwork', hasBackArtwork);
                back.toggleAttribute('data-catalog-artwork', hasBackArtwork && isCatalogArtwork);
                const artworkVersion = ['arch', 'minimalist', 'portrait', 'rusty'].includes(theme) ? '?v=' + artworkAssetVersion : '';
                syncArtworkImage(artwork, hasBackArtwork ? assetBase + 'card-back.webp' + artworkVersion : '', normalizedCode + ' ' + themeName + ' card back');
            }

            scope.querySelectorAll('[data-desa-product]').forEach(function (product) {
                const type = product.dataset.desaProduct;
                const artwork = product.querySelector('[data-desa-product-artwork]');
                const nameOverlay = product.querySelector('[data-desa-product-name-overlay]');
                const genericNameCopy = nameOverlay.querySelector('[data-desa-generic-copy]');
                const productCustomNameCopy = nameOverlay.querySelector('[data-desa-product-custom-copy]');
                const placeholder = product.querySelector('[data-desa-product-placeholder]');
                const unavailableMessage = product.querySelector('[data-artwork-unavailable-message]');
                const isUnavailable = hasArtwork && (unavailableArtwork[normalizedCode] || []).includes(type);
                const shouldShowArtwork = hasArtwork && !isUnavailable;
                product.dataset.designCode = shouldShowArtwork ? normalizedCode : '';
                product.dataset.fontDesignCode = normalizedCode;
                product.toggleAttribute('data-design-artwork', shouldShowArtwork);
                product.toggleAttribute('data-catalog-artwork', shouldShowArtwork && isCatalogArtwork);
                product.toggleAttribute('data-artwork-unavailable', isUnavailable);
                if (unavailableMessage) {
                    unavailableMessage.hidden = !isUnavailable;
                }

                product.hidden = type === 'card-back' && !shouldShowArtwork;
                nameOverlay.hidden = !shouldShowArtwork;
                genericNameCopy.hidden = shouldShowArtwork;
                productCustomNameCopy.hidden = !shouldShowArtwork;
                placeholder.hidden = shouldShowArtwork || isUnavailable;
                const artworkVersion = ['arch', 'minimalist', 'portrait', 'rusty'].includes(theme)
                    ? '?v=' + artworkAssetVersion
                    : (theme === 'desa' && normalizedCode === 'CKD-002' && type === 'arrow-right'
                        ? '?v=' + artworkAssetVersion
                        : (normalizedCode === 'CKS-209' && type === 'sticker'
                            ? '?v=7ea10273d5954369'
                            : (normalizedCode === 'CKI-814' && type === 'banner' ? '?v=4ec40cdb53e9a385' : '')));
                const artworkSource = shouldShowArtwork ? assetBase + type + '.webp' + artworkVersion : '';
                product.dataset.themeArtworkSrc = artworkSource;
                syncArtworkImage(artwork, artworkSource, normalizedCode + ' ' + themeName + ' ' + type.replaceAll('-', ' ') + ' design');
                const hasPhotoMask = shouldShowArtwork && theme === 'portrait' && type !== 'wooden-hanger' && type !== 'card-back';
                syncArtworkPhotoMask(product, hasPhotoMask ? assetBase + type + '-photo-mask.webp' : '');
            });
            const artworkSide = scope.dataset.liveProductPreview || scope.dataset.cardPreview;
            if (artworkSide) {
                scope.dispatchEvent(new CustomEvent('customer-preview-artwork-updated', {
                    bubbles: true,
                    detail: {side: artworkSide},
                }));
            }
        }

        function syncPreviewScope(scope, side, skipMasterArtwork) {
            if (!scope) {
                return;
            }

            const prefix = 'sides[' + side + ']';
            const groomName = value('couple[groom_name]', 'GROOM NAME');
            const brideName = value('couple[bride_name]', 'BRIDE NAME');
            const groomDisplay = value('couple[groom_abbreviation]', groomName);
            const brideDisplay = value('couple[bride_abbreviation]', brideName);
            const hostIsGroom = side === 'LELAKI';
            const theme = value(prefix + '[design][theme]', 'songket').toLowerCase();
            const designCode = value(prefix + '[design][design_code]', '');

            setText(scope, 'groom_name', groomName);
            setText(scope, 'bride_name', brideName);
            setText(scope, 'groom_display', groomDisplay);
            setText(scope, 'bride_display', brideDisplay);
            const cardTitle = value(prefix + '[design][card_title]', 'MAJLIS PERKAHWINAN');
            setText(scope, 'card_title', designCardTitle(cardTitle));
            setText(scope, 'card_title_jawi', designCardTitle(cardTitle));
            setText(scope, 'card_title_malay', designCardTitle(cardTitle));
            setText(scope, 'card_title_malay_sentence', designCardTitle(cardTitle).toLowerCase());
            setText(scope, 'father_name', value(prefix + '[parents][father_name]', "FATHER'S NAME"));
            setText(scope, 'mother_name', value(prefix + '[parents][mother_name]', "MOTHER'S NAME"));
            const eventDay = value(prefix + '[event][day_name]', '');
            setText(scope, 'day_name', ({ Ahad: 'Sunday', Isnin: 'Monday', Selasa: 'Tuesday', Rabu: 'Wednesday', Khamis: 'Thursday', Jumaat: 'Friday', Sabtu: 'Saturday' })[eventDay] || 'DAY');
            setText(scope, 'day_name_malay', ({ Ahad: 'AHAD', Isnin: 'ISNIN', Selasa: 'SELASA', Rabu: 'RABU', Khamis: 'KHAMIS', Jumaat: 'JUMAAT', Sabtu: 'SABTU' })[eventDay] || 'HARI');
            const rawEventDate = value(prefix + '[event][event_date]', '');
            const parsedEventDate = rawEventDate ? new Date(rawEventDate + 'T00:00:00') : null;
            setText(scope, 'event_date', formatDate(rawEventDate));
            setText(scope, 'event_date_day', parsedEventDate
                ? new Intl.DateTimeFormat('en-MY', { day: 'numeric' }).format(parsedEventDate)
                : 'DD');
            setText(scope, 'event_date_month_year', parsedEventDate
                ? formatBackCardMonthYear(parsedEventDate)
                : 'BULAN TAHUN');
            setText(scope, 'hijri_date', value(prefix + '[event][hijri_date]', ''));
            const rawMealStart = value(prefix + '[event][meal_time]', '');
            const rawMealEnd = value(prefix + '[event][meal_end_time]', '');
            const mealStart = rawMealStart ? formatTime12Hour(rawMealStart) : '';
            const mealEnd = rawMealEnd ? formatTime12Hour(rawMealEnd) : '';
            setText(scope, 'meal_time', mealStart && mealEnd ? mealStart + ' - ' + mealEnd : (mealStart || '-'));
            setText(scope, 'bersanding_time', formatTime12Hour(value(prefix + '[event][bersanding_time]', '')));
            setText(scope, 'venue_name', value(prefix + '[event][venue_name]', 'VENUE NAME'));
            setText(scope, 'full_address', value(prefix + '[event][full_address]', 'Full event address'));
            syncLocationQr(scope, value(prefix + '[event][google_maps_url]', ''));

            for (let number = 1; number <= 3; number += 1) {
                const contactPrefix = prefix + '[event][contacts][' + number + ']';
                setText(scope, 'contact_' + number + '_name', value(contactPrefix + '[contact_name]', 'Contact ' + number));
                setText(scope, 'contact_' + number + '_phone', value(contactPrefix + '[contact_phone]', '-'));
            }

            const masterDate = masterDateParts(rawEventDate);
            const masterEventDate = ['CKP-001', 'CKP-002'].includes(designCode.trim().toUpperCase())
                ? formatDate(rawEventDate)
                : masterDate.full;
            setMasterText(scope, 'card_title_malay', designCardTitle(cardTitle));
            setMasterText(scope, 'groom_name', groomName);
            setMasterText(scope, 'bride_name', brideName);
            setMasterText(scope, 'groom_display', groomDisplay);
            setMasterText(scope, 'bride_display', brideDisplay);
            scope.querySelectorAll('[data-preview-design-face="front"]').forEach(function (card) {
                setMasterCoupleOrder(card, ['groom_display', 'bride_display'],
                    hostIsGroom ? groomDisplay : brideDisplay, hostIsGroom ? brideDisplay : groomDisplay);
            });
            scope.querySelectorAll('[data-preview-design-face="back"]').forEach(function (card) {
                setMasterCoupleOrder(card, ['groom_name', 'bride_name'],
                    hostIsGroom ? groomName : brideName, hostIsGroom ? brideName : groomName);
            });
            setMasterText(scope, 'father_name', value(prefix + '[parents][father_name]', 'NAMA BAPA'));
            setMasterText(scope, 'mother_name', value(prefix + '[parents][mother_name]', 'NAMA IBU'));
            setMasterText(scope, 'day_name', eventDay ? eventDay.toUpperCase() : 'HARI');
            setMasterText(scope, 'event_date', masterEventDate);
            setMasterText(scope, 'event_day', masterDate.day);
            setMasterText(scope, 'month_year', masterDate.monthYear);
            setMasterText(scope, 'hijri_date', value(prefix + '[event][hijri_date]', '').toUpperCase());
            const masterMealStart = rawMealStart ? formatMasterTime(rawMealStart) : '';
            const masterMealEnd = rawMealEnd ? formatMasterTime(rawMealEnd) : '';
            setMasterText(scope, 'meal_time', masterMealStart && masterMealEnd ? masterMealStart + ' - ' + masterMealEnd : (masterMealStart || '-'));
            const rawBersandingTime = value(prefix + '[event][bersanding_time]', '');
            setMasterText(scope, 'bersanding_time', rawBersandingTime ? formatMasterTime(rawBersandingTime) : '-');
            setMasterText(scope, 'full_address', value(prefix + '[event][full_address]', 'ALAMAT MAJLIS'));

            for (let number = 1; number <= 3; number += 1) {
                const contactPrefix = prefix + '[event][contacts][' + number + ']';
                setMasterText(scope, 'contact_' + number + '_name', value(contactPrefix + '[contact_name]', 'NAMA ' + number));
                setMasterText(scope, 'contact_' + number + '_phone', value(contactPrefix + '[contact_phone]', '-'));
            }

            scope.querySelectorAll('[data-live-product-theme], .wedding-card-front').forEach(function (item) {
                item.setAttribute('data-theme', theme);
            });
            window.CustomerPreviewCoupleOrder.applyProducts(scope, side, groomDisplay, brideDisplay);
            syncDesignArtwork(scope, theme, designCode);
            applyCkm002ProductLayout(scope, designCode, preview.dataset.previewMasterBase, side, groomDisplay, brideDisplay);
            if (window.Ckp002PreviewLayout) {
                window.Ckp002PreviewLayout.syncProducts(scope, preview.dataset.previewMasterBase, side, groomDisplay, brideDisplay);
            }
            syncCustomerEventTitleArtwork(scope, designCardTitle(cardTitle));

            // CKS-209 has a two-letter monogram inside its wreath in the master.
            // Keep those letters tied to the customer's abbreviations.
            scope.querySelectorAll('[data-preview-artwork-slot="card-front"], [data-preview-artwork-slot="bunting"], [data-preview-artwork-slot="sticker"]').forEach(function (product) {
                const overlay = product.querySelector('[data-desa-card-name-overlay], [data-desa-product-name-overlay]');
                if (!overlay) {
                    return;
                }
                if (theme !== 'songket' || designCode.toUpperCase() !== 'CKS-209') {
                    overlay.querySelectorAll('.songket-monogram-initial').forEach(function (initial) {
                        initial.remove();
                    });
                    return;
                }
                [groomDisplay, brideDisplay].forEach(function (name, index) {
                    const role = index === 0 ? 'groom' : 'bride';
                    let initial = overlay.querySelector('.songket-monogram-initial--' + role);
                    if (!initial) {
                        initial = document.createElement('span');
                        initial.className = 'songket-monogram-initial songket-monogram-initial--' + role;
                        initial.setAttribute('aria-hidden', 'true');
                        overlay.appendChild(initial);
                    }
                    initial.textContent = Array.from(name.trim()).find(function (letter) {
                        return /\p{L}/u.test(letter);
                    }) || '';
                });
            });

            if (!skipMasterArtwork) {
                syncMasterArtwork(scope, side);
            }
            scope.querySelectorAll('[data-preview-design-face]').forEach(fitMasterText);
        }

        function syncCard(side) {
            preview.querySelectorAll('[data-card-preview="' + side + '"], [data-live-product-preview="' + side + '"]').forEach(function (scope) {
                syncPreviewScope(scope, side);
            });
        }

        function showSelection() {
            preview.querySelectorAll('[data-card-preview]').forEach(function (card) {
                card.classList.toggle('is-hidden', card.dataset.cardPreview !== activeSide);
                card.querySelectorAll('[data-card-face]').forEach(function (face) {
                    face.classList.toggle('is-hidden', face.dataset.cardFace !== activeFace);
                });
            });

            preview.querySelectorAll('[data-live-product-preview]').forEach(function (products) {
                products.classList.toggle('is-hidden', products.dataset.liveProductPreview !== activeSide);
            });

            preview.querySelectorAll('[data-preview-folded-side]').forEach(function (tab) {
                tab.classList.toggle(
                    'is-active',
                    tab.dataset.previewFoldedSide === activeSide
                        && tab.dataset.previewFoldedFace === activeFace
                );
            });
            window.requestAnimationFrame(function () {
                preview.querySelectorAll('.wedding-card--master').forEach(fitMasterText);
            });
        }

        const singlePackageSideSelector = form.querySelector('[data-single-package-side-selector]');
        if (singlePackageSideSelector) {
            const sidePreviewNote = preview.querySelector('[data-single-package-preview-note]');
            const updateSidePreviewNote = function () {
                if (!sidePreviewNote) {
                    return;
                }

                const sideLabel = singlePackageSideSelector.value === 'PEREMPUAN' ? "Bride's side" : "Groom's side";
                sidePreviewNote.textContent = singlePackageSideSelector.value
                    ? 'Previewing ' + sideLabel + '.'
                    : 'Sample layout — choose the package side in the order form.';
            };

            singlePackageSideSelector.addEventListener('change', function () {
                activeSide = singlePackageSideSelector.value || singlePackageSideSelector.dataset.selectedSide;
                updateSidePreviewNote();
                syncCard(activeSide);
                showSelection();
            });

            updateSidePreviewNote();
        }

        function updateTwoPackageOrder() {
            const firstSideControl = field('first_event_side');

            if (!firstSideControl) {
                return;
            }

            const order = [firstSideControl.value, firstSideControl.value === 'LELAKI' ? 'PEREMPUAN' : 'LELAKI'];
            const sections = Array.from(form.querySelectorAll('[data-package-side]'));
            const reference = sections[sections.length - 1]?.nextElementSibling;
            const parent = sections[0]?.parentNode;

            order.forEach(function (side, index) {
                const section = form.querySelector('[data-package-side="' + side + '"]');
                if (section && parent) {
                    parent.insertBefore(section, reference);
                    const legend = section.querySelector('[data-package-legend]');
                    if (legend) legend.textContent = 'Event ' + (index + 1) + ' – ' + (side === 'LELAKI' ? "Groom's Side" : "Bride's Side");
                }
            });

            if (isFoldedCardPreview) {
                const tabs = preview.querySelector('[data-folded-preview-tabs]');
                const pages = [
                    { side: order[0], face: 'front', label: 'Page 1 · Card Front' },
                    { side: order[0], face: 'back', label: 'Page 2 · Card Back · ' + (order[0] === 'LELAKI' ? 'Groom' : 'Bride') },
                    { side: order[1], face: 'back', label: 'Page 3 · Card Back · ' + (order[1] === 'LELAKI' ? 'Groom' : 'Bride') },
                ];

                pages.forEach(function (page) {
                    const tab = preview.querySelector('[data-preview-folded-side="' + page.side + '"][data-preview-folded-face="' + page.face + '"]');
                    if (tab && tabs) {
                        tabs.appendChild(tab);
                        tab.textContent = page.label;
                    }
                });
            } else {
                const tabs = preview.querySelector('.preview-side-tabs');
                order.forEach(function (side, index) {
                    const tab = preview.querySelector('[data-preview-side-target="' + side + '"]');
                    if (tab && tabs) {
                        tabs.appendChild(tab);
                        const label = tab.querySelector('[data-preview-tab-label]');
                        if (label) label.textContent = 'Event ' + (index + 1) + ' – ' + (side === 'LELAKI' ? 'Groom' : 'Bride');
                    }
                });
            }

            activeSide = order[0];
            activeFace = 'front';
            preview.querySelectorAll('[data-preview-side-target]').forEach(function (tab) {
                tab.classList.toggle('is-active', tab.dataset.previewSideTarget === activeSide);
            });
            showSelection();
        }

        function updatePackageFormatPreview() {
            const packageFormat = field('package_format');

            if (!packageFormat) {
                return;
            }

            isFoldedCardPreview = packageFormat.value === 'FOLDED';
            preview.dataset.foldedCardPreview = isFoldedCardPreview ? 'true' : 'false';

            const foldedTabs = preview.querySelector('[data-folded-preview-tabs]');
            const separateTabs = preview.querySelector('[data-preview-separate-tabs]');
            const separateFaceTabs = preview.querySelector('[data-preview-separate-face-tabs]');

            if (foldedTabs) foldedTabs.hidden = !isFoldedCardPreview;
            if (separateTabs) separateTabs.hidden = isFoldedCardPreview;
            if (separateFaceTabs) separateFaceTabs.hidden = isFoldedCardPreview;

            form.querySelectorAll('[data-folded-second-design="true"]').forEach(function (section) {
                section.hidden = isFoldedCardPreview;
                section.querySelectorAll('input, select, textarea').forEach(function (control) {
                    control.disabled = isFoldedCardPreview;
                });
            });

            updateTwoPackageOrder();
        }

        function updatePortraitImageFields() {
            form.querySelectorAll('[data-card-image-upload]').forEach(function (uploadField) {
                const packageSide = uploadField.closest('[data-package-side]')?.dataset.packageSide;

                if (!packageSide) {
                    return;
                }

                const theme = value('sides[' + packageSide + '][design][theme]', '').toUpperCase();
                const photoInput = uploadField.querySelector('input[type="file"]');
                const hasPhoto = uploadField.dataset.hasCardImage === 'true'
                    || Boolean(photoInput && photoInput.files.length > 0);
                const guidance = uploadField.querySelector('[data-card-image-guidance]');
                const requiredMarker = uploadField.querySelector('[data-card-image-required]');

                uploadField.hidden = false;

                if (requiredMarker) {
                    requiredMarker.hidden = theme !== 'PORTRAIT';
                }

                if (!guidance) {
                    return;
                }

                if (theme === 'PORTRAIT') {
                    guidance.textContent = hasPhoto
                        ? 'A customer photo is attached for the PORTRAIT design. ' +
                            'JPG, JPEG, PNG or WEBP format. Maximum 10 MB.'
                        : 'A sample couple photo appears in the Portrait preview. Upload your own photo to continue with this theme. ' +
                            'JPG, JPEG, PNG or WEBP format. Maximum 10 MB.';
                } else {
                    guidance.textContent = hasPhoto
                        ? 'The uploaded photo will be used only for Banner and Bunting. ' +
                            'JPG, JPEG, PNG or WEBP format. Maximum 10 MB.'
                        : 'Photo upload is optional. If uploaded, it will be used only for Banner and Bunting. ' +
                            'Leave it blank to use the supplied templates. JPG, JPEG, PNG or WEBP format. Maximum 10 MB.';
                }
            });
        }

        preview.querySelectorAll('[data-preview-side-target]').forEach(function (button) {
            button.addEventListener('click', function () {
                activeSide = button.dataset.previewSideTarget;
                preview.querySelectorAll('[data-preview-side-target]').forEach(function (tab) {
                    tab.classList.toggle('is-active', tab === button);
                });
                showSelection();
            });
        });

        preview.querySelectorAll('[data-preview-face-target]').forEach(function (button) {
            button.addEventListener('click', function () {
                activeFace = button.dataset.previewFaceTarget;
                preview.querySelectorAll('[data-preview-face-target]').forEach(function (tab) {
                    tab.classList.toggle('is-active', tab === button);
                });
                showSelection();
            });
        });

        preview.querySelectorAll('[data-preview-folded-side]').forEach(function (button) {
            button.addEventListener('click', function () {
                activeSide = button.dataset.previewFoldedSide;
                activeFace = button.dataset.previewFoldedFace;
                showSelection();
            });
        });

        form.addEventListener('input', function () {
            preview.querySelectorAll('[data-card-preview]').forEach(function (card) {
                syncCard(card.dataset.cardPreview);
            });
        });

        form.addEventListener('change', function (event) {
            preview.querySelectorAll('[data-card-preview]').forEach(function (card) {
                syncCard(card.dataset.cardPreview);
            });
            if (event.target.name === 'first_event_side') {
                updateTwoPackageOrder();
            }
            if (event.target.name === 'package_format') {
                updatePackageFormatPreview();
            }
            if (
                event.target.name?.endsWith('[design][theme]')
                || event.target.matches?.('[data-card-image-upload] input[type="file"]')
                || event.target.matches?.('[data-remove-card-image]')
            ) {
                updatePortraitImageFields();
            }
        });

        preview.querySelectorAll('[data-card-preview]').forEach(function (card) {
            syncCard(card.dataset.cardPreview);
        });
        window.addEventListener('resize', function () {
            preview.querySelectorAll('.wedding-card--master').forEach(fitMasterText);
        });
        updatePackageFormatPreview();
        updatePortraitImageFields();
        showSelection();
    });
</script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const courierDetails = document.getElementById('courier-details');
        const methodInputs = document.querySelectorAll('input[name="fulfilment[method]"]');

        if (!courierDetails) {
            return;
        }

        function updateFulfilmentFields() {
            const selected = document.querySelector(
                'input[name="fulfilment[method]"]:checked'
            );

            const isCourier = selected && selected.value === 'COURIER';

            courierDetails.hidden = !isCourier;
        }

        methodInputs.forEach(function (input) {
            input.addEventListener('change', updateFulfilmentFields);
        });

        updateFulfilmentFields();
    });
</script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.card-image-picker').forEach(function (picker) {
            const input = picker.querySelector('input[type="file"]');
            const cancelButton = picker.querySelector('.cancel-card-image');
            const deleteButton = picker.querySelector('[data-delete-card-image]');
            const removePhotoInput = picker.querySelector('[data-remove-card-image]');
            const uploadField = picker.closest('[data-card-image-upload]');
            const uploadStatus = uploadField?.querySelector('[data-card-image-status]');

            function updateImageButtons() {
                cancelButton.hidden = input.files.length === 0;
                const hasSavedPhoto = uploadField?.dataset.hasCardImage === 'true';
                const removalPending = removePhotoInput?.value === '1';
                deleteButton.hidden = !(hasSavedPhoto || input.files.length > 0) || (removalPending && input.files.length === 0);

                if (uploadStatus) {
                    uploadStatus.hidden = !hasSavedPhoto || removalPending;
                }
            }

            input.addEventListener('change', function () {
                if (input.files.length > 0 && removePhotoInput) {
                    removePhotoInput.value = '0';
                }

                updateImageButtons();
            });

            cancelButton.addEventListener('click', function () {
                input.value = '';
                updateImageButtons();
                input.dispatchEvent(new Event('change', { bubbles: true }));
                input.focus();
            });

            deleteButton.addEventListener('click', function () {
                const hadSavedPhoto = uploadField?.dataset.hasCardImage === 'true';
                const hadSelectedPhoto = input.files.length > 0;

                input.value = '';
                if (removePhotoInput) {
                    removePhotoInput.value = hadSavedPhoto || hadSelectedPhoto ? '1' : '0';
                }

                if (uploadField) {
                    uploadField.dataset.hasCardImage = 'false';
                }

                updateImageButtons();

                if (removePhotoInput) {
                    removePhotoInput.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });

            updateImageButtons();
        });
    });
</script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const form = document.querySelector('[data-deposit-resubmission-form]');
        const button = form?.querySelector('[data-deposit-resubmission-button]');

        if (!form || !button) {
            return;
        }

        form.addEventListener('submit', function () {
            button.disabled = true;
            button.textContent = 'Menghantar...';
        });
    });
</script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const form = document.getElementById('customer-order-form');

        if (!form) {
            return;
        }

        let designCodeOptions = {};
        let designCodeThumbnails = {};
        const portraitSamplePhoto = @json(asset('images/designs/portrait/sample-couple.png').'?v='.filemtime(public_path('images/designs/portrait/sample-couple.png')));

        try {
            designCodeOptions = JSON.parse(form.dataset.designCodeOptions || '{}');
            designCodeThumbnails = JSON.parse(form.dataset.designCodeThumbnails || '{}');
        } catch (error) {
            return;
        }

        function makeDesignCodeThumbnail(theme, source) {
            const artwork = document.createElement('img');
            artwork.src = source;
            artwork.alt = '';
            artwork.loading = 'lazy';
            artwork.decoding = 'async';
            artwork.setAttribute('aria-hidden', 'true');

            if (theme !== 'PORTRAIT') {
                return artwork;
            }

            const thumbnail = document.createElement('div');
            thumbnail.className = 'design-code-picker-thumbnail';
            const samplePhoto = document.createElement('img');
            samplePhoto.className = 'design-code-picker-thumbnail-photo';
            samplePhoto.src = portraitSamplePhoto;
            samplePhoto.alt = '';
            samplePhoto.loading = 'lazy';
            samplePhoto.decoding = 'async';
            samplePhoto.setAttribute('aria-hidden', 'true');
            samplePhoto.style.maskImage = 'url("' + source.split('?')[0].replace(/card-front\.webp$/, 'card-front-photo-mask.webp') + '")';
            thumbnail.append(artwork, samplePhoto);

            return thumbnail;
        }

        form.querySelectorAll('select[name$="[design][theme]"]').forEach(function (themeSelect) {
            const packageSide = themeSelect.closest('fieldset[data-package-side]');
            const designCodeSelect = packageSide?.querySelector('[data-design-code-select]');
            const picker = designCodeSelect?.parentElement.querySelector('[data-design-code-picker]');
            const details = picker?.querySelector('[data-design-code-details]');
            const summary = picker?.querySelector('[data-design-code-picker-summary]');
            const selectedContent = picker?.querySelector('[data-design-code-selected-content]');
            const optionsContainer = picker?.querySelector('[data-design-code-picker-options]');

            if (!designCodeSelect || !picker || !details || !summary || !selectedContent || !optionsContainer) {
                return;
            }

            let pickerIsActive = false;
            let optionsHaveRendered = false;

            function updateSelectedState() {
                const theme = themeSelect.value.trim().toUpperCase();
                const selectedCode = designCodeSelect.value;
                const thumbnails = designCodeThumbnails[theme] || {};

                selectedContent.replaceChildren();
                if (selectedCode && thumbnails[selectedCode]) {
                    selectedContent.append(makeDesignCodeThumbnail(theme, thumbnails[selectedCode]));
                }

                const codeLabel = document.createElement('span');
                codeLabel.id = selectedContent.id;
                codeLabel.textContent = selectedCode || '-- Select design code --';
                selectedContent.append(codeLabel);

                optionsContainer.querySelectorAll('[data-design-code-option]').forEach(function (option) {
                    option.setAttribute('aria-pressed', option.dataset.designCodeOption === selectedCode ? 'true' : 'false');
                });
            }

            function renderOptions() {
                if (optionsHaveRendered) {
                    return;
                }

                const theme = themeSelect.value.trim().toUpperCase();
                const codes = designCodeOptions[theme] || [];
                const thumbnails = designCodeThumbnails[theme] || {};
                optionsContainer.replaceChildren();

                codes.forEach(function (code) {
                    const option = document.createElement('button');
                    option.type = 'button';
                    option.className = 'design-code-picker-option';
                    option.dataset.designCodeOption = code;
                    option.setAttribute('aria-pressed', designCodeSelect.value === code ? 'true' : 'false');

                    const codeLabel = document.createElement('span');
                    codeLabel.textContent = code;
                    option.append(makeDesignCodeThumbnail(theme, thumbnails[code]), codeLabel);
                    option.addEventListener('click', function () {
                        designCodeSelect.value = code;
                        designCodeSelect.dispatchEvent(new Event('change', { bubbles: true }));
                        updateSelectedState();
                        details.open = false;
                        summary.focus();
                    });

                    optionsContainer.append(option);
                });

                optionsHaveRendered = true;
                updateSelectedState();
            }

            function setPickerAvailability(rebuildOptions) {
                const selectedCode = designCodeSelect.value;
                const theme = themeSelect.value.trim().toUpperCase();
                const codes = designCodeOptions[theme] || [];
                const thumbnails = designCodeThumbnails[theme] || {};

                if (rebuildOptions) {
                    designCodeSelect.replaceChildren(new Option('-- Select design code --', ''));
                    codes.forEach(function (code) {
                        designCodeSelect.add(new Option(code, code));
                    });

                    designCodeSelect.disabled = theme === '';

                    if (codes.includes(selectedCode)) {
                        designCodeSelect.value = selectedCode;
                    }
                }

                const hasExactThumbnailForEveryCode = codes.length > 0
                    && codes.every(function (code) {
                        return typeof thumbnails[code] === 'string' && thumbnails[code] !== '';
                    });
                const isEditable = !designCodeSelect.matches(':disabled');

                pickerIsActive = hasExactThumbnailForEveryCode && isEditable;
                picker.hidden = !pickerIsActive;
                designCodeSelect.classList.toggle('design-code-native-select-hidden', pickerIsActive);
                designCodeSelect.tabIndex = pickerIsActive ? -1 : 0;
                if (pickerIsActive) {
                    designCodeSelect.setAttribute('aria-hidden', 'true');
                    details.open = false;
                    optionsContainer.replaceChildren();
                    optionsHaveRendered = false;
                    summary.setAttribute('aria-expanded', 'false');
                } else {
                    designCodeSelect.removeAttribute('aria-hidden');
                    details.open = false;
                    optionsContainer.replaceChildren();
                    optionsHaveRendered = false;
                }

                updateSelectedState();
            }

            details.addEventListener('toggle', function () {
                summary.setAttribute('aria-expanded', details.open ? 'true' : 'false');
                if (details.open && pickerIsActive) {
                    renderOptions();
                }
            });

            summary.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && details.open) {
                    details.open = false;
                    summary.focus();
                }
            });

            const designCodeLabel = packageSide.querySelector('label[for="' + designCodeSelect.id + '"]');
            designCodeLabel?.addEventListener('click', function (event) {
                if (pickerIsActive) {
                    event.preventDefault();
                    summary.focus();
                    details.open = true;
                    renderOptions();
                }
            });

            designCodeSelect.addEventListener('change', updateSelectedState);
            setPickerAvailability(false);

            themeSelect.addEventListener('change', function () {
                setPickerAvailability(true);
            });
        });
    });
</script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const form = document.getElementById('customer-order-form');
        const preview = document.querySelector('[data-live-preview]');

        if (!form || !preview) {
            return;
        }

        const watermarkLabel = (preview.dataset.previewWatermark || 'CUSTOMER PREVIEW').trim();
        const portraitSamplePhoto = @json(asset('images/designs/portrait/sample-couple.png').'?v='.filemtime(public_path('images/designs/portrait/sample-couple.png')));

        function protectPreviewSurfaces() {
            preview.querySelectorAll('.wedding-card, .live-product[data-preview-artwork-slot]').forEach(function (surface) {
                if (surface.querySelector('[data-preview-watermark-overlay]')) {
                    return;
                }

                const overlay = document.createElement('div');
                overlay.className = 'live-preview-watermark';
                overlay.setAttribute('data-preview-watermark-overlay', '');
                overlay.setAttribute('aria-hidden', 'true');

                for (let row = 0; row < 2; row += 1) {
                    const line = document.createElement('span');
                    line.className = 'live-preview-watermark-line';
                    line.textContent = 'KINGKADKAHWIN · CUSTOMER PREVIEW · ' + watermarkLabel;
                    overlay.append(line);
                }

                surface.append(overlay);
            });

            preview.querySelectorAll('img').forEach(function (image) {
                image.draggable = false;
            });
        }

        protectPreviewSurfaces();

        const previewItemLabels = {
            'card-front': 'Front card',
            'card-back': 'Back card',
            banner: 'Banner',
            bunting: 'Bunting',
            'arrow-left': 'Left arrow poster',
            'arrow-right': 'Right arrow poster',
            sticker: 'Sticker',
            'wooden-hanger': 'Wooden hanger',
        };
        const previewLightbox = document.createElement('dialog');
        previewLightbox.className = 'live-preview-lightbox';
        previewLightbox.setAttribute('aria-labelledby', 'live-preview-lightbox-title');

        const previewLightboxToolbar = document.createElement('div');
        previewLightboxToolbar.className = 'live-preview-lightbox-toolbar';
        const previewLightboxTitle = document.createElement('h2');
        previewLightboxTitle.className = 'live-preview-lightbox-title';
        previewLightboxTitle.id = 'live-preview-lightbox-title';
        const previewLightboxClose = document.createElement('button');
        previewLightboxClose.className = 'live-preview-lightbox-close';
        previewLightboxClose.type = 'button';
        previewLightboxClose.textContent = 'Close';
        previewLightboxToolbar.append(previewLightboxTitle, previewLightboxClose);

        const previewLightboxStage = document.createElement('div');
        previewLightboxStage.className = 'live-preview-lightbox-stage';
        previewLightbox.append(previewLightboxToolbar, previewLightboxStage);
        document.body.append(previewLightbox);

        let activePreviewZoomTrigger = null;

        function openPreviewLightbox(surface, trigger) {
            if (typeof previewLightbox.showModal !== 'function') {
                return;
            }

            const bounds = surface.getBoundingClientRect();

            if (bounds.width <= 0 || bounds.height <= 0) {
                return;
            }

            const itemLabel = previewItemLabels[surface.dataset.previewArtworkSlot] || 'Preview item';
            const enlargedItem = surface.cloneNode(true);
            enlargedItem.classList.add('live-preview-lightbox-item');
            if (['CKP-001', 'CKP-002'].includes(surface.dataset.designCode)) {
                const sourceElements = [surface, ...surface.querySelectorAll('*')];
                const clonedElements = [enlargedItem, ...enlargedItem.querySelectorAll('*')];
                sourceElements.forEach(function (element, index) {
                    const style = window.getComputedStyle(element);
                    clonedElements[index].style.setProperty('font-size', style.fontSize, 'important');
                    clonedElements[index].style.setProperty('line-height', style.lineHeight, 'important');
                    clonedElements[index].style.setProperty('letter-spacing', style.letterSpacing, 'important');
                });
            }
            enlargedItem.querySelectorAll('img').forEach(function (image) {
                image.draggable = false;
            });
            enlargedItem.querySelectorAll('[data-preview-zoom-trigger]').forEach(function (button) {
                button.remove();
            });

            const computedStyle = window.getComputedStyle(surface);

            for (let index = 0; index < computedStyle.length; index += 1) {
                const property = computedStyle[index];

                if (property.startsWith('--preview-')) {
                    enlargedItem.style.setProperty(property, computedStyle.getPropertyValue(property));
                }
            }

            const scale = Math.min(
                Math.min(window.innerWidth * 0.88, 1040) / bounds.width,
                (window.innerHeight * 0.78) / bounds.height,
            );
            const frame = document.createElement('div');
            frame.className = 'live-preview-lightbox-frame';
            frame.style.width = (bounds.width * scale) + 'px';
            frame.style.height = (bounds.height * scale) + 'px';

            enlargedItem.style.setProperty('box-sizing', 'border-box', 'important');
            enlargedItem.style.setProperty('width', bounds.width + 'px', 'important');
            enlargedItem.style.setProperty('height', bounds.height + 'px', 'important');
            enlargedItem.style.setProperty('max-width', 'none', 'important');
            enlargedItem.style.setProperty('max-height', 'none', 'important');
            enlargedItem.style.setProperty('min-width', '0', 'important');
            enlargedItem.style.setProperty('min-height', '0', 'important');
            enlargedItem.style.setProperty('flex', '0 0 auto', 'important');
            enlargedItem.style.setProperty('margin', '0', 'important');
            enlargedItem.style.setProperty('aspect-ratio', (bounds.width / bounds.height).toString(), 'important');
            enlargedItem.style.setProperty('transform', 'scale(' + scale + ')', 'important');
            enlargedItem.style.setProperty('transform-origin', 'center center', 'important');

            previewLightboxTitle.textContent = itemLabel;
            frame.append(enlargedItem);
            previewLightboxStage.replaceChildren(frame);
            activePreviewZoomTrigger = trigger;
            previewLightbox.showModal();
            previewLightboxClose.focus();
        }

        preview.querySelectorAll('.wedding-card, .live-product[data-preview-artwork-slot]').forEach(function (surface) {
            if (surface.querySelector('[data-preview-zoom-trigger]')) {
                return;
            }

            const itemLabel = previewItemLabels[surface.dataset.previewArtworkSlot] || 'Preview item';
            const trigger = document.createElement('button');
            trigger.className = 'live-preview-zoom-trigger';
            trigger.type = 'button';
            trigger.setAttribute('data-preview-zoom-trigger', '');
            trigger.setAttribute('data-zoom-label', 'Tap to view');
            trigger.setAttribute('aria-label', 'Tap to view ' + itemLabel + ' close-up');
            trigger.addEventListener('click', function () {
                openPreviewLightbox(surface, trigger);
            });
            surface.append(trigger);
        });

        previewLightboxClose.addEventListener('click', function () {
            previewLightbox.close();
        });

        previewLightbox.addEventListener('contextmenu', function (event) {
            event.preventDefault();
        });

        previewLightbox.addEventListener('dragstart', function (event) {
            if (event.target instanceof HTMLImageElement) {
                event.preventDefault();
            }
        });

        previewLightbox.addEventListener('copy', function (event) {
            event.preventDefault();
        });

        previewLightbox.addEventListener('click', function (event) {
            if (event.target === previewLightbox) {
                previewLightbox.close();
            }
        });

        previewLightbox.addEventListener('close', function () {
            previewLightboxStage.replaceChildren();

            if (activePreviewZoomTrigger?.isConnected) {
                activePreviewZoomTrigger.focus({ preventScroll: true });
            }

            activePreviewZoomTrigger = null;
        });

        preview.addEventListener('contextmenu', function (event) {
            event.preventDefault();
        });

        preview.addEventListener('dragstart', function (event) {
            if (event.target instanceof HTMLImageElement) {
                event.preventDefault();
            }
        });

        preview.addEventListener('selectstart', function (event) {
            event.preventDefault();
        });

        preview.addEventListener('copy', function (event) {
            event.preventDefault();
        });

        document.addEventListener('keydown', function (event) {
            const isPreviewShortcut = (event.ctrlKey || event.metaKey)
                && ['s', 'p'].includes(event.key.toLowerCase());
            const previewHasFocus = preview.contains(document.activeElement)
                || previewLightbox.contains(document.activeElement);
            const pointerIsOverPreview = preview.matches(':hover') || previewLightbox.matches(':hover');

            if (isPreviewShortcut && (previewHasFocus || pointerIsOverPreview)) {
                event.preventDefault();
                event.stopPropagation();
            }
        });

        const customerPhotoPreviewUrls = new Map();

        function setImageSource(image, source, shouldShow) {
            if (!shouldShow || !source) {
                image.hidden = true;
                return;
            }

            if (image.getAttribute('src') !== source) {
                image.setAttribute('src', source);
            }

            image.hidden = false;
        }

        function updateSidePhotoPreview(side) {
            const packageSide = form.querySelector('fieldset[data-package-side="' + side + '"]');
            const uploadField = packageSide?.querySelector('[data-card-image-upload]');
            const photoInput = uploadField?.querySelector('input[type="file"]');
            const selectedFile = photoInput?.files?.[0];
            const theme = (packageSide?.querySelector('[name="sides[' + side + '][design][theme]"]')?.value || '').toUpperCase();

            if (!uploadField) {
                return;
            }

            let photoUrl = '';

            if (selectedFile) {
                let current = customerPhotoPreviewUrls.get(side);

                if (!current || current.file !== selectedFile) {
                    if (current) {
                        URL.revokeObjectURL(current.url);
                    }

                    current = {
                        file: selectedFile,
                        url: URL.createObjectURL(selectedFile),
                    };
                    customerPhotoPreviewUrls.set(side, current);
                }

                photoUrl = current.url;
            } else if (uploadField.dataset.hasCardImage === 'true') {
                const current = customerPhotoPreviewUrls.get(side);

                if (current) {
                    URL.revokeObjectURL(current.url);
                    customerPhotoPreviewUrls.delete(side);
                }

                photoUrl = uploadField.dataset.savedPhotoUrl || '';
            } else {
                const current = customerPhotoPreviewUrls.get(side);

                if (current) {
                    URL.revokeObjectURL(current.url);
                    customerPhotoPreviewUrls.delete(side);
                }
            }

            const cardPreview = preview.querySelector('[data-card-preview="' + side + '"]');
            const portraitImage = cardPreview?.querySelector('[data-live-photo-preview="portrait"]');
            const frontCard = portraitImage?.closest('.wedding-card-front');
            const portraitPhotoUrl = theme === 'PORTRAIT' ? (photoUrl || portraitSamplePhoto) : '';
            const showPortraitPhoto = Boolean(portraitPhotoUrl);

            if (portraitImage) {
                setImageSource(portraitImage, portraitPhotoUrl, showPortraitPhoto);
            }

            cardPreview?.querySelectorAll('[data-live-photo-preview="artwork"]').forEach(function (image) {
                setImageSource(image, portraitPhotoUrl, showPortraitPhoto);
            });

            frontCard?.classList.toggle('has-customer-photo', showPortraitPhoto);

            const productPreview = preview.querySelector('[data-live-product-preview="' + side + '"]');

            productPreview?.querySelectorAll('[data-live-photo-preview="item"]').forEach(function (image) {
                const product = image.closest('.live-product');
                const isBannerOrBunting = product?.classList.contains('live-product--banner')
                    || product?.classList.contains('live-product--banting');
                const productPhotoUrl = theme === 'PORTRAIT' ? portraitPhotoUrl : photoUrl;
                const showProductPhoto = Boolean(productPhotoUrl) && (theme === 'PORTRAIT' || isBannerOrBunting)
                    && (isBannerOrBunting || !product?.hasAttribute('data-artwork-unavailable'));

                setImageSource(image, productPhotoUrl, showProductPhoto);

                if (product) {
                    product.classList.toggle('has-live-customer-photo', showProductPhoto);
                    product.classList.toggle('has-customer-uploaded-photo', isBannerOrBunting && Boolean(photoUrl));
                    if (isBannerOrBunting && theme !== 'PORTRAIT' && theme !== 'POTRAIT') {
                        const item = product.classList.contains('live-product--banner') ? 'banner' : 'bunting';
                        const artwork = product.querySelector('[data-desa-product-artwork]');
                        const photoBase = @json(asset('images/designs/portrait/CKP-001')) + '/';
                        product.toggleAttribute('data-catalog-artwork', showProductPhoto || theme !== 'DESA');
                        if (showProductPhoto) {
                            product.hidden = false;
                            product.setAttribute('data-design-artwork', '');
                            product.removeAttribute('data-artwork-unavailable');
                            const overlay = product.querySelector('[data-desa-product-name-overlay]');
                            if (overlay) {
                                overlay.hidden = false;
                                overlay.querySelector('[data-desa-generic-copy]').hidden = true;
                                overlay.querySelector('[data-desa-product-custom-copy]').hidden = false;
                            }
                            const placeholder = product.querySelector('[data-desa-product-placeholder]');
                            const unavailable = product.querySelector('[data-artwork-unavailable-message]');
                            if (placeholder) {
                                placeholder.hidden = true;
                            }
                            if (unavailable) {
                                unavailable.hidden = true;
                            }
                        }
                        if (showProductPhoto) {
                            product.dataset.photoDesignCode = 'CKP-001';
                        } else {
                            delete product.dataset.photoDesignCode;
                        }
                        const artworkSource = showProductPhoto ? photoBase + item + '.webp' : (product.dataset.themeArtworkSrc || '');
                        artwork.hidden = !artworkSource;
                        artwork.alt = item + ' preview';
                        if (artworkSource) {
                            artwork.src = artworkSource;
                        } else {
                            artwork.removeAttribute('src');
                        }
                        let signature = product.querySelector('.live-product-signature-overlay');
                        if (showProductPhoto && artworkSource) {
                            if (!signature) {
                                signature = document.createElement('img');
                                signature.className = 'live-product-signature-overlay';
                                signature.alt = '';
                                signature.setAttribute('aria-hidden', 'true');
                                signature.draggable = false;
                                product.appendChild(signature);
                            }
                            signature.src = artworkSource;
                            signature.hidden = false;
                        } else {
                            signature?.remove();
                        }
                        if (showProductPhoto) {
                            product.style.setProperty('--preview-photo-mask', 'url("' + photoBase + item + '-photo-mask.webp")');
                        } else {
                            product.style.removeProperty('--preview-photo-mask');
                        }
                    } else if (isBannerOrBunting) {
                        delete product.dataset.photoDesignCode;
                    }
                }
            });

            productPreview?.querySelectorAll('[data-live-photo-preview="artwork"]').forEach(function (image) {
                setImageSource(image, portraitPhotoUrl, showPortraitPhoto);
            });
        }

        function updateAllPhotoPreviews() {
            form.querySelectorAll('[data-card-image-upload]').forEach(function (uploadField) {
                const side = uploadField.closest('[data-package-side]')?.dataset.packageSide;

                if (side) {
                    updateSidePhotoPreview(side);
                }
            });
        }

        document.addEventListener('customer-preview-artwork-updated', function (event) {
            if (event.detail?.side) {
                updateSidePhotoPreview(event.detail.side);
            }
        });

        form.addEventListener('customer-photo-state-changed', function (event) {
            const side = event.detail?.side;

            if (side) {
                updateSidePhotoPreview(side);
                updatePortraitImageFields();
            }
        });

        form.addEventListener('change', function (event) {
            if (
                event.target.matches?.('[data-card-image-upload] input[type="file"]')
                || event.target.matches?.('[data-remove-card-image]')
                || event.target.name?.endsWith('[design][theme]')
                || event.target.name?.endsWith('[design][design_code]')
            ) {
                const side = event.target.closest('[data-package-side]')?.dataset.packageSide;

                if (side) {
                    updateSidePhotoPreview(side);
                }
            }
        });

        window.addEventListener('pagehide', function () {
            customerPhotoPreviewUrls.forEach(function (photo) {
                URL.revokeObjectURL(photo.url);
            });
            customerPhotoPreviewUrls.clear();
        });


        function fitPreviewNames() {
            const canvas = document.createElement('canvas');
            const context = canvas.getContext('2d');
            if (!context) {
                return;
            }
            document.querySelectorAll('.live-product--banner, .wedding-card-front, .wedding-card-back, .live-product--sticker, .live-product--arrow, .live-product--hanger, .live-product--banting').forEach(function (banner) {
                if (['CKP-001', 'CKP-002'].includes(banner.dataset.designCode) && banner.classList.contains('live-preview-lightbox-item')) {
                    return;
                }
                if (banner.getBoundingClientRect().width === 0) {
                    return;
                }
                const isCardFace = banner.classList.contains('wedding-card-front')
                    || banner.classList.contains('wedding-card-back');
                const cardNameScale = banner.classList.contains('wedding-card-front') ? 1.65
                    : banner.classList.contains('wedding-card-back') ? 1.6 : 1;
                const names = [...banner.querySelectorAll('.desa-product-copy-couple > span, .desa-card-custom-couple > span, .desa-back-custom-groom, .desa-back-custom-bride')];
                names.forEach(function (name) {
                    name.style.removeProperty('font-size');
                    name.style.removeProperty('scale');
                    name.style.removeProperty('translate');
                    const style = getComputedStyle(name);
                    const isPortraitMaster = banner.dataset.fontDesignCode?.startsWith('CKP-');
                    const isDesaMaster = banner.dataset.designCode?.startsWith('CKD-');
                    const hasFixedPortraitLayout = ['CKP-001', 'CKP-002'].includes(banner.dataset.designCode);
                    const availableWidth = (name.clientWidth
                        - parseFloat(style.paddingLeft || 0)
                        - parseFloat(style.paddingRight || 0)) * (isPortraitMaster && !hasFixedPortraitLayout ? 1.3 : 1);
                    if (availableWidth <= 0 || !name.textContent.trim()) {
                        return;
                    }
                    const stackedHeight = parseFloat(style.getPropertyValue('--cartoon-name-height')) || 0;
                    const sourceSize = parseFloat(style.getPropertyValue('--psd-font-size')) * banner.getBoundingClientRect().width / 100;
                    const maximumSize = sourceSize > 0 ? sourceSize : stackedHeight > 0 ? banner.getBoundingClientRect().height * stackedHeight / 100 * 4 : parseFloat(style.fontSize);
                    const isPhotoBunting = banner.classList.contains('live-product--banting')
                        && banner.classList.contains('has-live-customer-photo');
                    const fittedMaximumSize = isPhotoBunting
                        ? Math.min(maximumSize * 0.9, banner.getBoundingClientRect().width * 0.12)
                        : maximumSize * (isCardFace ? cardNameScale : isDesaMaster ? 1.06 : 1);
                    const heightRatio = banner.classList.contains('wedding-card-front') ? 0.10
                        : banner.classList.contains('live-product--arrow') ? 0.12
                        : banner.classList.contains('live-product--hanger') ? 0.24
                        : banner.classList.contains('live-product--sticker') ? 0.20 : 0.16;
                    const sourceHeight = parseFloat(style.getPropertyValue('--psd-name-height'));
                    const maximumHeight = banner.getBoundingClientRect().height * (sourceHeight > 0 ? sourceHeight / 100 * (isPortraitMaster ? 1.35 : isDesaMaster ? 1.10 : 1) : stackedHeight > 0 ? stackedHeight / 100 : heightRatio);
                    const fittedMaximumHeight = isPhotoBunting
                        ? Math.min(maximumHeight, banner.getBoundingClientRect().height * 0.08)
                        : isCardFace && sourceHeight > 0
                            ? maximumHeight * cardNameScale
                            : isCardFace ? Math.min(maximumHeight, name.clientHeight * cardNameScale) : maximumHeight;
                    // Portrait's exported artwork uses larger names than some
                    // of its PSD placeholder text boxes, especially CKP-001.
                    const widthFitRatio = isCardFace
                        ? (banner.classList.contains('wedding-card-front') && name.textContent.trim().length <= 3 ? 1.15 : 1)
                        : isPortraitMaster ? 0.98 : isDesaMaster ? 1.01 : 0.88;
                    let low = 0.1;
                    let high = fittedMaximumSize;
                    for (let step = 0; step < 16; step++) {
                        const size = (low + high) / 2;
                        context.font = style.fontStyle + ' ' + style.fontWeight + ' ' + size + 'px ' + style.fontFamily;
                        const metrics = context.measureText(name.textContent.trim());
                        const inkWidth = Math.max(metrics.width,
                            Math.abs(metrics.actualBoundingBoxLeft || 0) + Math.abs(metrics.actualBoundingBoxRight || 0));
                        const inkHeight = (metrics.actualBoundingBoxAscent || size)
                            + (metrics.actualBoundingBoxDescent || 0);
                        const spacing = (parseFloat(style.letterSpacing) || 0) * size / parseFloat(style.fontSize);
                        const totalWidth = inkWidth + Math.max(0, name.textContent.trim().length - 1) * spacing;
                        const outlineWidth = isDesaMaster ? size * 0.22 : 0;
                        if (totalWidth + outlineWidth <= availableWidth * widthFitRatio && inkHeight <= fittedMaximumHeight) {
                            low = size;
                        } else {
                            high = size;
                        }
                    }
                    name.style.setProperty('font-size', Math.max(0.1, Math.floor(low * 10) / 10) + 'px', isCardFace || isDesaMaster ? 'important' : '');
                    const fittedStyle = getComputedStyle(name);
                    context.font = fittedStyle.fontStyle + ' ' + fittedStyle.fontWeight + ' ' + fittedStyle.fontSize + ' ' + fittedStyle.fontFamily;
                    const fittedMetrics = context.measureText(name.textContent.trim());
                    const fittedWidth = Math.max(fittedMetrics.width,
                        Math.abs(fittedMetrics.actualBoundingBoxLeft || 0) + Math.abs(fittedMetrics.actualBoundingBoxRight || 0))
                        + Math.max(0, name.textContent.trim().length - 1) * (parseFloat(fittedStyle.letterSpacing) || 0);
                    const outlinedFittedWidth = fittedWidth + (isDesaMaster ? parseFloat(fittedStyle.fontSize) * 0.22 : 0);
                    if (stackedHeight > 0 && fittedMetrics.fontBoundingBoxAscent !== undefined) {
                        const inkOffset = (fittedMetrics.fontBoundingBoxAscent - fittedMetrics.fontBoundingBoxDescent
                            - fittedMetrics.actualBoundingBoxAscent + fittedMetrics.actualBoundingBoxDescent) / 2;
                        name.style.translate = '0 ' + (-inkOffset) + 'px';
                    }
                    if (outlinedFittedWidth > availableWidth * widthFitRatio) {
                        name.style.scale = String(availableWidth * widthFitRatio / outlinedFittedWidth);
                    }
                });
                const fittedNames = names.filter(name => name.textContent.trim() && parseFloat(name.style.fontSize) > 0);
                if (!fittedNames.length) {
                    return;
                }
                const sharedSize = Math.min(...fittedNames.map(name => parseFloat(name.style.fontSize)));
                fittedNames.forEach(function (name) {
                    name.style.setProperty('font-size', sharedSize + 'px', isCardFace || banner.dataset.designCode?.startsWith('CKD-') ? 'important' : '');
                    name.style.removeProperty('scale');
                    const style = getComputedStyle(name);
                    context.font = style.fontStyle + ' ' + style.fontWeight + ' ' + style.fontSize + ' ' + style.fontFamily;
                    const metrics = context.measureText(name.textContent.trim());
                    const alignment = style.getPropertyValue('--psd-name-align').trim();
                    const verticalAlignment = style.getPropertyValue('--psd-name-vertical-align').trim();
                    const horizontalOffset = ['CKP-001', 'CKP-002'].includes(banner.dataset.designCode)
                        ? (metrics.width + metrics.actualBoundingBoxLeft - metrics.actualBoundingBoxRight) / 2
                        : alignment === 'right'
                        ? metrics.width - metrics.actualBoundingBoxRight
                        : alignment === 'left' ? metrics.actualBoundingBoxLeft
                        : verticalAlignment ? (metrics.width + metrics.actualBoundingBoxLeft - metrics.actualBoundingBoxRight) / 2 : 0;
                    if (metrics.fontBoundingBoxAscent !== undefined && parseFloat(style.getPropertyValue('--psd-name-height')) > 0) {
                        const offset = (metrics.fontBoundingBoxAscent - metrics.fontBoundingBoxDescent
                            - metrics.actualBoundingBoxAscent + metrics.actualBoundingBoxDescent) / 2;
                        const size = parseFloat(style.fontSize);
                        const baseline = (size + metrics.fontBoundingBoxAscent - metrics.fontBoundingBoxDescent) / 2;
                        const verticalOffset = verticalAlignment === 'bottom'
                            ? size - baseline - metrics.actualBoundingBoxDescent
                            : verticalAlignment === 'top' ? metrics.actualBoundingBoxAscent - baseline : -offset;
                        name.style.translate = horizontalOffset + 'px ' + verticalOffset + 'px';
                    }
                });
            });
        }

        function fitPreviewTitles() {
            const context = document.createElement('canvas').getContext('2d');
            if (!context) {
                return;
            }
            document.querySelectorAll('[data-design-code]').forEach(function (preview) {
                if (['CKP-001', 'CKP-002'].includes(preview.dataset.designCode) && preview.classList.contains('live-preview-lightbox-item')) {
                    return;
                }
                const title = preview.querySelector('.desa-card-custom-title, .desa-product-copy-subtitle, .desa-product-copy-kicker');
                if (!title) {
                    return;
                }
                title.style.removeProperty('font-size');
                const style = getComputedStyle(title);
                const availableWidth = title.clientWidth - parseFloat(style.paddingLeft || 0) - parseFloat(style.paddingRight || 0);
                const text = title.textContent.trim();
                if (style.display === 'none' || availableWidth <= 0 || !text) {
                    return;
                }
                const masterSize = parseFloat(style.getPropertyValue('--psd-font-size')) * preview.getBoundingClientRect().width / 100;
                const maximumSize = masterSize > 0 ? Math.min(masterSize, parseFloat(style.fontSize)) : parseFloat(style.fontSize);
                const sourceSpacing = parseFloat(style.letterSpacing) || 0;
                let low = 0;
                let high = maximumSize;
                for (let step = 0; step < 16; step++) {
                    const size = (low + high) / 2;
                    context.font = style.fontStyle + ' ' + style.fontWeight + ' ' + size + 'px ' + style.fontFamily;
                    const metrics = context.measureText(text);
                    const inkWidth = Math.max(metrics.width,
                        Math.abs(metrics.actualBoundingBoxLeft || 0) + Math.abs(metrics.actualBoundingBoxRight || 0));
                    const width = inkWidth + Math.max(0, text.length - 1) * sourceSpacing * size / maximumSize;
                    if (width <= availableWidth * 0.9) {
                        low = size;
                    } else {
                        high = size;
                    }
                }
                title.style.setProperty('font-size', Math.max(0.1, Math.floor(low * 10) / 10) + 'px', 'important');
                title.style.setProperty('overflow', 'visible');
                title.style.setProperty('text-overflow', 'clip');
                title.style.setProperty('white-space', 'nowrap');
            });
        }

        let previewFitFrame = 0;
        function schedulePreviewNameFit() {
            if (!previewFitFrame) {
                previewFitFrame = requestAnimationFrame(function () {
                    previewFitFrame = 0;
                    fitPreviewNames();
                    fitPreviewTitles();
                });
            }
        }
        const previewFitObserver = new MutationObserver(schedulePreviewNameFit);
        previewFitObserver.observe(document.body, {
            subtree: true,
            childList: true,
            characterData: true,
            attributes: true,
            attributeFilter: ['class', 'data-font-design-code', 'data-design-code', 'data-photo-design-code'],
        });
        const previewResizeObserver = new ResizeObserver(schedulePreviewNameFit);
        document.querySelectorAll('.live-product--banner, .wedding-card-front, .wedding-card-back, .live-product--sticker, .live-product--arrow, .live-product--hanger, .live-product--banting').forEach(function (banner) {
            previewResizeObserver.observe(banner);
        });
        window.addEventListener('resize', schedulePreviewNameFit);
        if (document.fonts) {
            document.fonts.ready.then(schedulePreviewNameFit);
            document.fonts.addEventListener('loadingdone', schedulePreviewNameFit);
        }
        schedulePreviewNameFit();
        updateAllPhotoPreviews();
    });
</script>
<script src="{{ asset('js/customer-order-mobile.js') }}?v={{ filemtime(public_path('js/customer-order-mobile.js')) }}" defer></script>
@include('public.partials.customer-service')
@include('public.partials.theme-toggle')
</body>
</html>
