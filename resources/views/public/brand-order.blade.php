@php
    $usesBookingDesign = in_array($brand, ['royalicious', 'kingkadkahwin'], true);
@endphp
<!doctype html>
<html lang="{{ $brand === 'royalicious' ? 'ms' : 'en' }}" class="brand-customer-page">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Place an order — {{ $brandName }}</title>
    <link rel="stylesheet" href="{{ asset('css/landing.css') }}?v={{ filemtime(public_path('css/landing.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-theme.css') }}?v={{ filemtime(public_path('css/customer-theme.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-service.css') }}?v={{ filemtime(public_path('css/customer-service.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-brand.css') }}?v={{ filemtime(public_path('css/customer-brand.css')) }}">
    @if ($usesBookingDesign)
        <link rel="stylesheet" href="{{ asset('css/royalicious-order.css') }}?v={{ filemtime(public_path('css/royalicious-order.css')) }}">
    @endif
</head>
<body class="utility-page brand-start-order{{ $usesBookingDesign ? ' brand-order-'.$brand : '' }}">
    <header class="site-header compact-header{{ $usesBookingDesign ? ' royalicious-order-header' : '' }}">
        <a class="brand" href="{{ route('home', ['brand' => $brand]) }}">
            @if ($brand === 'royalicious')
                <img class="brand-logo-image" src="{{ asset('images/brands/royalicious-logo.png') }}" alt="" width="62" height="62" decoding="async">
            @elseif ($brand === 'kingkadkahwin')
                <img class="brand-logo-image" src="{{ asset('images/landing/kingkadkahwin-logo.png') }}" alt="" width="62" height="62" decoding="async">
            @endif
            <span><b>{{ $brandName }}</b>@unless ($brand === 'royalicious')<small>Beautiful cards, meaningful memories</small>@endunless</span>
        </a>
        <nav aria-label="Order page navigation">
            <a class="header-link nav-progress" href="{{ route('home', ['brand' => $brand]) }}">← {{ $brand === 'royalicious' ? 'Kembali ke laman utama' : 'Back to home' }}</a>
        </nav>
    </header>

    <main class="{{ $usesBookingDesign ? 'royalicious-order-page' : 'form-page' }}">
        @if ($usesBookingDesign)
            @include('public.partials.royalicious-booking-intro', ['bookingDisplayName' => $brandName, 'showPackageFormLink' => true])
        @else
            <section class="form-intro">
                <p class="eyebrow">{{ $brandName }}</p>
                <h1>{{ $quantityStep ? 'Choose card quantity' : 'Place your order' }}</h1>
                <p>Choose your package and enter your details to begin your order.</p>
                @include('public.partials.booking-benefits')
                @if ($isSandbox)
                <div class="landing-resume-order" role="note">
                    <strong>Test payment environment</strong>
                    <p>Payments on this page are processed through Billplz Sandbox.</p>
                </div>
                @endif
            </section>
        @endif

        <form id="package-form" class="public-form{{ $usesBookingDesign ? ' royalicious-form-card' : '' }}" method="POST" action="{{ route($quantityStep ? 'public.orders.brand-booking.checkout' : 'public.orders.brand-booking.store', ['brand' => $brand]) }}">
            @csrf
            <p class="field-help"><span class="required-marker" aria-hidden="true">*</span> {{ $brand === 'royalicious' ? 'Medan bertanda * wajib diisi.' : 'Fields marked * must be completed.' }}</p>
            @if ($errors->any())
                <div class="form-alert" role="alert">Please review the information below.</div>
            @endif

            @unless ($quantityStep)
            <fieldset>
                <legend>{{ $brand === 'royalicious' ? 'Bilangan pakej' : 'Number of packages' }} <span class="required-marker" aria-hidden="true">*</span></legend>
                <div class="choice-grid">
                    <label class="choice-card">
                        <input type="radio" name="package_count" value="1" @checked(old('package_count', '1') == '1')>
                        <span><b>{{ $brand === 'royalicious' ? 'Satu pakej' : 'One package' }}</b><small>{{ $brand === 'royalicious' ? 'Pilih satu pihak' : 'Choose one side' }}</small></span>
                    </label>
                    <label class="choice-card">
                        <input type="radio" name="package_count" value="2" @checked(old('package_count') == '2')>
                        <span><b>{{ $brand === 'royalicious' ? 'Dua pakej' : 'Two packages' }}</b><small>{{ $brand === 'royalicious' ? 'Untuk kedua-dua pihak' : 'For both sides' }}</small></span>
                    </label>
                </div>
                @error('package_count')<p class="field-error">{{ $message }}</p>@enderror
            </fieldset>

            <fieldset>
                <label for="package-type">Card package <span class="required-marker" aria-hidden="true">*</span></label>
                <select id="package-type" name="package_type" required>
                    <option value="">Choose a package</option>
                    <option value="PUTERI_MANIS" @selected(old('package_type') === 'PUTERI_MANIS')>Puteri Manis (Full package)</option>
                    <option value="JELATA" @selected(old('package_type') === 'JELATA')>Jelata (card and envelope only)</option>
                </select>
                @error('package_type')<p class="field-error">{{ $message }}</p>@enderror
            </fieldset>

            <fieldset id="test-side-field">
                <label for="test-side">Package side <span class="required-marker" aria-hidden="true">*</span></label>
                <select id="test-side" name="side">
                    <option value="LELAKI" @selected(old('side', 'LELAKI') === 'LELAKI')>Groom's side</option>
                    <option value="PEREMPUAN" @selected(old('side') === 'PEREMPUAN')>Bride's side</option>
                </select>
                @error('side')<p class="field-error">{{ $message }}</p>@enderror
            </fieldset>

            @unless (in_array($brand, ['royalicious', 'kingkadkahwin'], true))
                <fieldset>
                    <label for="test-payment-plan">Payment</label>
                    <select id="test-payment-plan" name="payment_plan" required>
                        <option value="DEPOSIT" @selected(old('payment_plan', 'DEPOSIT') === 'DEPOSIT')>Deposit payment</option>
                        <option value="FULL" @selected(old('payment_plan') === 'FULL')>Full card package payment</option>
                    </select>
                    <p class="field-help" id="booking-payment-help">Pay RM50 for one package or RM100 for two packages now. Any remaining card balance is due after design approval. Postage and add-ons are excluded from this checkout.</p>
                    @error('payment_plan')<p class="field-error">{{ $message }}</p>@enderror
                </fieldset>
            @endunless

            <label for="test-customer-name">Customer name <span class="required-marker" aria-hidden="true">*</span></label>
            <input id="test-customer-name" name="customer_name" value="{{ old('customer_name') }}" autocomplete="name" required>
            @error('customer_name')<p class="field-error">{{ $message }}</p>@enderror

            <div class="two-columns">
                <div>
                    <label for="test-customer-email">Email <span class="required-marker" aria-hidden="true">*</span></label>
                    <input id="test-customer-email" type="email" name="customer_email" value="{{ old('customer_email') }}" autocomplete="email" required>
                    @error('customer_email')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="test-customer-phone">Phone number <span class="required-marker" aria-hidden="true">*</span></label>
                    <input id="test-customer-phone" type="tel" name="customer_phone" value="{{ old('customer_phone') }}" placeholder="0123456789" pattern="01[0-9]{8,9}" inputmode="numeric" minlength="10" maxlength="11" autocomplete="tel" required>
                    @error('customer_phone')<p class="field-error">{{ $message }}</p>@enderror
                </div>
            </div>

            @else
            <p>{{ $bookingDetails['package_type'] === 'PUTERI_MANIS' ? 'Puteri Manis' : 'Jelata' }} · {{ $bookingDetails['package_count'] }} package(s)</p>
            <a href="{{ route('public.orders.brand-booking.create', ['brand' => $brand]) }}">← Back to booking details</a>
            <fieldset id="test-two-package-options" hidden>
                <div class="dropdown-field">
                    <label for="test-package-format">Package format <span class="required-marker" aria-hidden="true">*</span></label>
                    <select id="test-package-format" name="package_format">
                        <option value="SEPARATE" @selected(old('package_format', 'SEPARATE') === 'SEPARATE')>Separate packages</option>
                        <option value="FOLDED" @selected(old('package_format') === 'FOLDED')>Combined package — folded card</option>
                    </select>
                    @error('package_format')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div class="dropdown-field">
                    <label for="test-first-event-side">Whose event is first? <span class="required-marker" aria-hidden="true">*</span></label>
                    <select id="test-first-event-side" name="first_event_side">
                        <option value="LELAKI" @selected(old('first_event_side', 'LELAKI') === 'LELAKI')>Groom's side</option>
                        <option value="PEREMPUAN" @selected(old('first_event_side') === 'PEREMPUAN')>Bride's side</option>
                    </select>
                    @error('first_event_side')<p class="field-error">{{ $message }}</p>@enderror
                </div>
            </fieldset>

            <fieldset id="test-single-quantity-field" hidden>
                <label for="test-card-quantity">Card quantity <span class="required-marker" aria-hidden="true">*</span></label>
                <select id="test-card-quantity" name="card_quantity">
                    <option value="">Choose card quantity</option>
                    @foreach ($quantityOptions as $packageType => $options)
                        @foreach ($options['single'] as $quantityOption)
                            <option
                                value="{{ $quantityOption['quantity'] }}"
                                data-package-type="{{ $packageType }}"
                                @selected((string) old('card_quantity') === (string) $quantityOption['quantity'] && old('package_type') === $packageType)
                            >
                                {{ $quantityOption['quantity'] }} cards — RM {{ number_format((float) $quantityOption['amount'], 2) }}
                            </option>
                        @endforeach
                    @endforeach
                </select>
                @error('card_quantity')<p class="field-error">{{ $message }}</p>@enderror
            </fieldset>

            <fieldset id="test-two-quantity-field" hidden>
                <label for="test-two-package-quantities">Card quantities for both sides <span class="required-marker" aria-hidden="true">*</span></label>
                <select id="test-two-package-quantities" name="two_package_quantities" disabled>
                    <option value="">Choose quantities</option>
                    @foreach ($quantityOptions as $packageType => $options)
                        @foreach ($options['pairs'] as $quantityOption)
                            <option
                                value="{{ $quantityOption['value'] }}"
                                data-package-type="{{ $packageType }}"
                                @selected(old('two_package_quantities') === $quantityOption['value'] && old('package_type') === $packageType)
                            >
                                Groom {{ $quantityOption['groom'] }} + Bride {{ $quantityOption['bride'] }} cards ({{ $quantityOption['total'] }} total) — RM {{ number_format((float) $quantityOption['amount'], 2) }}
                            </option>
                        @endforeach
                    @endforeach
                </select>
                @error('two_package_quantities')<p class="field-error">{{ $message }}</p>@enderror
            </fieldset>

            @endunless

            @error('payment')<p class="field-error" role="alert">{{ $message }}</p>@enderror
            @if ($brand === 'kingkadkahwin')
                <div class="royalicious-sticky-actions">
            @endif
            @if ($usesBookingDesign && $isSandbox)
                <div class="royalicious-sandbox-note" role="note"><strong>Test payment environment</strong><span>{{ $brand === 'royalicious' ? 'Bayaran pada halaman ini diproses melalui Billplz Sandbox.' : 'Payments on this page are processed through Billplz Sandbox.' }}</span></div>
            @elseif ($brand === 'kingkadkahwin')
                <div class="booking-payment-note" role="note"><strong>Payment via Billplz</strong><span>You will be redirected to Billplz to pay your booking deposit.</span></div>
            @endif
            <button class="button button-primary submit-button" type="submit" data-booking-submit>
                @if ($quantityStep)
                    {{ $brand === 'royalicious' ? 'Pay Deposit & Create Order →' : 'Continue to payment →' }}
                @elseif (in_array($brand, ['royalicious', 'kingkadkahwin'], true))
                    Pay Deposit & Create Order →
                @else
                    Continue →
                @endif
            </button>
            @if ($brand === 'kingkadkahwin')
                </div>
            @endif
            <p class="privacy-note">Your confirmed order reference will begin with {{ $referencePrefix }}. Postage and add-ons are calculated separately.</p>
        </form>
    </main>

    <script>
        const packageInputs = document.querySelectorAll('input[name="package_count"]');
        const sideField = document.getElementById('test-side-field');
        const packageType = document.getElementById('package-type');
        const quantityStep = @json($quantityStep);

        function updatePackageFields() {
            const twoPackagesSelected = document.querySelector('input[name="package_count"]:checked')?.value === '2';
            sideField.hidden = twoPackagesSelected;
            sideField.querySelector('select').disabled = twoPackagesSelected;
        }

        if (!quantityStep) {
            packageInputs.forEach((input) => input.addEventListener('change', updatePackageFields));
            updatePackageFields();
            const paymentPlan = document.getElementById('test-payment-plan');
            if (paymentPlan) {
                function updatePaymentHelp() {
                    document.getElementById('booking-payment-help').textContent = paymentPlan.value === 'FULL'
                        ? 'Choose card quantity on the next page, then pay the full card package price. Postage and add-ons are excluded from this checkout.'
                        : 'Pay RM50 for one package or RM100 for two packages now. Any remaining card balance is due after design approval. Postage and add-ons are excluded from this checkout.';
                }
                paymentPlan.addEventListener('change', updatePaymentHelp);
                updatePaymentHelp();
            }
        } else {
            const details = @json($bookingDetails ?? []);
            const twoPackagesSelected = Number(details.package_count) === 2;
            const twoPackageOptions = document.getElementById('test-two-package-options');
            twoPackageOptions.hidden = !twoPackagesSelected;
            twoPackageOptions.querySelectorAll('select').forEach((select) => { select.disabled = !twoPackagesSelected; });
            [['test-single-quantity-field', twoPackagesSelected], ['test-two-quantity-field', !twoPackagesSelected]].forEach(([id, hidden]) => {
                const field = document.getElementById(id);
                field.hidden = hidden;
                field.querySelector('select').disabled = hidden;
                field.querySelector('select').required = !hidden;
            });
            document.querySelectorAll('option[data-package-type]').forEach((option) => {
                option.hidden = option.dataset.packageType !== details.package_type;
                option.disabled = option.hidden;
            });
        }
    </script>
    @include('public.partials.theme-toggle')
</body>
</html>

