<!doctype html>
<html lang="en" class="brand-customer-page">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="referrer" content="same-origin">
    <title>Access Your Order — KingKadKahwin</title>
    <link rel="stylesheet" href="{{ asset('css/landing.css') }}?v={{ filemtime(public_path('css/landing.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-theme.css') }}?v={{ filemtime(public_path('css/customer-theme.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-service.css') }}?v={{ filemtime(public_path('css/customer-service.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-brand.css') }}?v={{ filemtime(public_path('css/customer-brand.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/order-access.css') }}?v={{ filemtime(public_path('css/order-access.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-order-design.css') }}?v={{ filemtime(public_path('css/customer-order-design.css')) }}">
</head>
<body class="utility-page brand-start-order brand-order-access customer-order-design">
    <header class="site-header compact-header">
        <a class="brand" href="{{ route('home') }}">
            <img class="brand-logo-image" src="{{ asset('images/landing/kingkadkahwin-logo.png') }}" alt="" width="62" height="62" decoding="async">
            <span><b>KingKadKahwin</b><small>Beautiful cards, meaningful memories</small></span>
        </a>
        <div class="access-header-actions">
            <nav aria-label="Order access navigation">
                <a class="header-link nav-progress" href="{{ route('public.orders.progress', array_filter(['order_id' => $prefilledOrderId])) }}">← Track Progress</a>
                <a class="header-link nav-progress" href="{{ route('public.orders.brand-booking.create', ['brand' => 'kingkadkahwin']) }}">Book Now</a>
                <a class="header-link nav-progress" href="{{ route('home') }}">Back to Home</a>
            </nav>
            @include('public.partials.theme-toggle')
        </div>
    </header>

    <main class="form-page access-page">
        <section class="form-intro access-intro" aria-labelledby="access-page-title">
            <p class="eyebrow">Secure customer access</p>
            <h1 id="access-page-title">Access Your Order Dashboard</h1>
            <p>Verify your order once to view the latest progress, customer-visible proofs and order details shared by our team.</p>
            <div class="access-assurance" aria-label="Access information">
                <span aria-hidden="true">✓</span>
                <p><strong>Your order stays private.</strong><br>Only the phone number used when booking can open this dashboard.</p>
            </div>
        </section>

        <section class="public-form access-card" aria-labelledby="access-form-title">
            <div class="access-form-heading">
                <p class="eyebrow">Order verification</p>
                <h2 id="access-form-title">Continue to your order</h2>
                <p>Enter the same phone number you used when placing your order.</p>
            </div>

            @if ($errors->any())
                <div class="form-alert" role="alert">
                    <strong>We could not verify these details.</strong>
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            <form method="POST" action="{{ route('orders.access.store') }}">
                @csrf
                <label for="customer_reference">Order ID or customer reference</label>
                <div class="access-reference-control">
                    <input
                        id="customer_reference"
                        name="customer_reference"
                        type="text"
                        value="{{ old('customer_reference', $prefilledOrderId) }}"
                        placeholder="Example: KKK-261019-0002"
                        autocomplete="off"
                        autocapitalize="characters"
                        autocorrect="off"
                        spellcheck="false"
                        aria-describedby="customer-reference-note"
                        @error('customer_reference') aria-invalid="true" @enderror
                        required
                    >
                    <button id="customer-reference-clear" class="access-reference-clear" type="button" aria-label="Clear order ID or customer reference" hidden>×</button>
                </div>
                <p id="customer-reference-note" class="access-field-note">You can edit the selected Order ID or enter an Order ID or customer reference.</p>

                <label for="customer_phone">Phone number</label>
                <input
                    id="customer_phone"
                    name="customer_phone"
                    type="tel"
                    value="{{ old('customer_phone') }}"
                    placeholder="Example: 0123456789"
                    autocomplete="tel"
                    inputmode="tel"
                    aria-describedby="customer-phone-note customer-phone-error"
                    @error('customer_phone') aria-invalid="true" @enderror
                    required
                >
                <p id="customer-phone-note" class="access-field-note">Malaysian formats such as 0123456789 or 60123456789 are accepted.</p>
                @error('customer_phone')
                    <p id="customer-phone-error" class="access-field-error" role="alert">{{ $message }}</p>
                @else
                    <p id="customer-phone-error" class="access-field-error" role="alert" hidden></p>
                @enderror

                <button class="button button-primary submit-button" type="submit">Continue to Dashboard →</button>
                <p class="privacy-note">Your phone number is used only to verify access to this order.</p>
            </form>
        </section>
    </main>

    <script>
        (() => {
            const form = document.querySelector('.access-card form');
            const referenceInput = document.getElementById('customer_reference');
            const clearReferenceButton = document.getElementById('customer-reference-clear');
            const phoneInput = document.getElementById('customer_phone');
            const phoneError = document.getElementById('customer-phone-error');
            const phoneErrorMessage = 'Enter a valid Malaysian mobile number, such as 0123456789 or 60123456789.';
            const phonePattern = /^601\d{8,9}$/;

            if (!form || !referenceInput || !clearReferenceButton || !phoneInput || !phoneError) {
                return;
            }

            const updateReferenceClearButton = () => {
                clearReferenceButton.hidden = referenceInput.value.length === 0;
            };

            referenceInput.addEventListener('input', updateReferenceClearButton);
            clearReferenceButton.addEventListener('click', () => {
                referenceInput.value = '';
                updateReferenceClearButton();
                referenceInput.focus({ preventScroll: true });
            });
            updateReferenceClearButton();

            const clearPhoneError = () => {
                phoneInput.setCustomValidity('');
                phoneInput.removeAttribute('aria-invalid');
                phoneError.textContent = '';
                phoneError.hidden = true;
            };

            const showPhoneError = () => {
                phoneInput.setCustomValidity(phoneErrorMessage);
                phoneInput.setAttribute('aria-invalid', 'true');
                phoneError.textContent = phoneErrorMessage;
                phoneError.hidden = false;
            };

            const normalizePhone = (value) => {
                const digits = value.replace(/\D/g, '');
                return digits.startsWith('01') ? '6' + digits : digits;
            };

            phoneInput.addEventListener('input', () => {
                const cursorPosition = phoneInput.selectionStart;
                const cleanValue = phoneInput.value.replace(/\D/g, '');

                if (phoneInput.value !== cleanValue) {
                    const cleanCursorPosition = cursorPosition === null
                        ? cleanValue.length
                        : phoneInput.value.slice(0, cursorPosition).replace(/\D/g, '').length;

                    phoneInput.value = cleanValue;
                    phoneInput.setSelectionRange(cleanCursorPosition, cleanCursorPosition);
                }

                clearPhoneError();
            });

            phoneInput.addEventListener('blur', () => {
                if (phoneInput.value.trim() === '') {
                    clearPhoneError();
                    return;
                }

                if (phonePattern.test(normalizePhone(phoneInput.value))) {
                    clearPhoneError();
                } else {
                    showPhoneError();
                }
            });

            form.addEventListener('submit', (event) => {
                const normalizedPhone = normalizePhone(phoneInput.value);

                if (!phonePattern.test(normalizedPhone)) {
                    event.preventDefault();
                    showPhoneError();
                    phoneInput.focus({ preventScroll: true });
                    phoneInput.scrollIntoView({
                        behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
                        block: 'center',
                    });
                    return;
                }

                clearPhoneError();
                phoneInput.value = normalizedPhone;
            });

            form.addEventListener('invalid', (event) => {
                const field = event.target;

                if (field instanceof HTMLInputElement) {
                    window.requestAnimationFrame(() => {
                        field.scrollIntoView({
                            behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
                            block: 'center',
                        });
                    });
                }
            }, true);
        })();
    </script>
    @php($orderId = $prefilledOrderId)
    @include('public.partials.customer-service')
    @include('partials.malay-validation')
</body>
</html>
