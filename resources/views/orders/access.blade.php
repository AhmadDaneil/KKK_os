<!doctype html>
<html lang="ms" class="brand-customer-page">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="referrer" content="same-origin">
    <title>Akses Tempahan Anda — KingKadKahwin</title>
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
            <span><b>KingKadKahwin</b><small>Kad indah, kenangan bermakna</small></span>
        </a>
        <div class="access-header-actions">
            <nav aria-label="Navigasi akses tempahan">
                <a class="header-link nav-progress" href="{{ route('public.orders.progress', array_filter(['order_id' => $prefilledOrderId])) }}">← Jejak Perkembangan</a>
                <a class="header-link nav-progress" href="{{ route('public.orders.brand-booking.create', ['brand' => 'kingkadkahwin']) }}">Tempah Sekarang</a>
                <a class="header-link nav-progress" href="{{ route('home') }}">Kembali ke Laman Utama</a>
            </nav>
            @include('public.partials.theme-toggle')
        </div>
    </header>

    <main class="form-page access-page">
        <section class="form-intro access-intro" aria-labelledby="access-page-title">
            <p class="eyebrow">Akses pelanggan yang selamat</p>
            <h1 id="access-page-title">Akses Tempahan Anda</h1>
            <p>Sahkan tempahan anda untuk melihat perkembangan terkini, bukti reka bentuk dan maklumat tempahan daripada pasukan kami.</p>
            <div class="access-assurance" aria-label="Maklumat keselamatan akses">
                <span aria-hidden="true">✓</span>
                <p><strong>Tempahan anda kekal peribadi.</strong><br>Hanya nombor telefon yang digunakan semasa membuat tempahan boleh mengakses halaman ini.</p>
            </div>
        </section>

        <section class="public-form access-card" aria-labelledby="access-form-title">
            <div class="access-form-heading">
                <p class="eyebrow">Pengesahan tempahan</p>
                <h2 id="access-form-title">Teruskan ke tempahan anda</h2>
                <p>Masukkan nombor telefon yang digunakan semasa membuat tempahan.</p>
            </div>

            @if ($errors->any())
                <div class="form-alert" role="alert">
                    <strong>Maklumat ini tidak dapat disahkan.</strong>
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            <form method="POST" action="{{ route('orders.access.store') }}">
                @csrf
                <label for="customer_reference">ID tempahan atau rujukan pelanggan</label>
                <div class="access-reference-control">
                    <input
                        id="customer_reference"
                        name="customer_reference"
                        type="text"
                        value="{{ old('customer_reference', $prefilledOrderId) }}"
                        placeholder="Contoh: KKK-261019-0002"
                        autocomplete="off"
                        autocapitalize="characters"
                        autocorrect="off"
                        spellcheck="false"
                        aria-describedby="customer-reference-note"
                        @error('customer_reference') aria-invalid="true" @enderror
                        required
                    >
                    <button id="customer-reference-clear" class="access-reference-clear" type="button" aria-label="Kosongkan ID tempahan atau rujukan pelanggan" hidden>×</button>
                </div>
                <p id="customer-reference-note" class="access-field-note">Anda boleh mengubah ID yang dipilih atau memasukkan ID tempahan atau rujukan pelanggan yang lain.</p>

                <label for="customer_phone">Nombor telefon</label>
                <input
                    id="customer_phone"
                    name="customer_phone"
                    type="tel"
                    value="{{ old('customer_phone') }}"
                    placeholder="Contoh: 0123456789"
                    autocomplete="tel"
                    inputmode="tel"
                    aria-describedby="customer-phone-note customer-phone-error"
                    @error('customer_phone') aria-invalid="true" @enderror
                    required
                >
                <p id="customer-phone-note" class="access-field-note">Format nombor Malaysia seperti 0123456789 atau 60123456789 diterima.</p>
                @error('customer_phone')
                    <p id="customer-phone-error" class="access-field-error" role="alert">{{ $message }}</p>
                @else
                    <p id="customer-phone-error" class="access-field-error" role="alert" hidden></p>
                @enderror

                <button class="button button-primary submit-button" type="submit">Buka Halaman Tempahan →</button>
                <p class="privacy-note">Nombor telefon anda hanya digunakan untuk mengesahkan akses kepada tempahan ini.</p>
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
            const phoneErrorMessage = 'Masukkan nombor telefon bimbit Malaysia yang sah, seperti 0123456789 atau 60123456789.';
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
