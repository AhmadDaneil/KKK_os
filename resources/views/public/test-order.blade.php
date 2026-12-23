<!doctype html>
<html lang="ms" class="brand-customer-page">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tempahan Percubaan — Royalicious</title>
    <link rel="stylesheet" href="{{ asset('css/landing.css') }}?v={{ filemtime(public_path('css/landing.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-theme.css') }}?v={{ filemtime(public_path('css/customer-theme.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-service.css') }}?v={{ filemtime(public_path('css/customer-service.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/customer-brand.css') }}?v={{ filemtime(public_path('css/customer-brand.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/royalicious-order.css') }}?v={{ filemtime(public_path('css/royalicious-order.css')) }}">
</head>
<body class="utility-page brand-start-order brand-order-booking brand-order-royalicious booking-test-page">
    <header class="site-header compact-header royalicious-order-header">
        <a class="brand" href="{{ route('home', ['brand' => 'royalicious']) }}">
            <img class="brand-logo-image" src="{{ asset('images/brands/royalicious-logo.png') }}" alt="" width="62" height="62" decoding="async">
            <span><b>Royalicious</b></span>
        </a>
        <div class="royalicious-order-header-actions">
            <nav aria-label="Order page navigation">
                <a class="header-link nav-progress" href="{{ route('home', ['brand' => 'royalicious']) }}">← Kembali ke laman utama</a>
            </nav>
            @include('public.partials.theme-toggle')
        </div>
    </header>

    <main class="royalicious-order-page">
        @include('public.partials.royalicious-booking-intro')

        <form class="public-form royalicious-form-card" method="POST" action="{{ route('public.orders.test.store') }}">
            @csrf
            <input type="hidden" name="payment_plan" value="DEPOSIT">
            <p class="field-help"><span class="required-marker" aria-hidden="true">*</span> Medan bertanda * wajib diisi.</p>
            @if ($errors->any())
                <div class="form-alert" role="alert">Please review the information below.</div>
            @endif

            <fieldset>
                <legend>Bilangan pakej <span class="required-marker" aria-hidden="true">*</span></legend>
                <div class="choice-grid">
                    <label class="choice-card">
                        <input type="radio" name="package_count" value="1" @checked(old('package_count', '1') == '1')>
                        <span><b>Satu pakej</b><small>Pilih satu pihak</small></span>
                    </label>
                    <label class="choice-card">
                        <input type="radio" name="package_count" value="2" @checked(old('package_count') == '2')>
                        <span><b>Dua pakej</b><small>Untuk kedua-dua pihak</small></span>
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
                <legend>Package side <span class="required-marker" aria-hidden="true">*</span></legend>
                <div class="royalicious-side-options">
                    <label class="choice-card royalicious-side-card">
                        <input id="test-side" type="radio" name="side" value="LELAKI" @checked(old('side', 'LELAKI') === 'LELAKI')>
                        <span><b>Groom's side</b><small>Majlis pihak pengantin lelaki</small></span>
                    </label>
                    <label class="choice-card royalicious-side-card">
                        <input type="radio" name="side" value="PEREMPUAN" @checked(old('side') === 'PEREMPUAN')>
                        <span><b>Bride's side</b><small>Majlis pihak pengantin perempuan</small></span>
                    </label>
                </div>
                @error('side')<p class="field-error">{{ $message }}</p>@enderror
            </fieldset>

            <label for="test-customer-name">Customer name <span class="required-marker" aria-hidden="true">*</span></label>
            <input id="test-customer-name" type="text" name="customer_name" value="{{ old('customer_name') }}" autocomplete="name" required>
            @error('customer_name')<p class="field-error">{{ $message }}</p>@enderror

            <div class="two-columns">
                <div>
                    <label for="test-customer-email">Email <span class="required-marker" aria-hidden="true">*</span></label>
                    <input id="test-customer-email" type="email" name="customer_email" value="{{ old('customer_email') }}" autocomplete="email" required>
                    @error('customer_email')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="test-customer-phone">Phone number <span class="required-marker" aria-hidden="true">*</span></label>
                    <input id="test-customer-phone" type="tel" name="customer_phone" value="{{ old('customer_phone') }}" placeholder="0123456789" pattern="01[0-9]{8,9}" inputmode="tel" minlength="10" maxlength="11" autocomplete="tel" required>
                    @error('customer_phone')<p class="field-error">{{ $message }}</p>@enderror
                </div>
            </div>

            @error('payment')<p class="field-error" role="alert">{{ $message }}</p>@enderror
            <div class="royalicious-sticky-actions">
                <div class="royalicious-sandbox-note" role="note"><strong>Test payment environment</strong><span>Bayaran pada halaman ini diproses melalui Billplz Sandbox.</span></div>
                <button class="button button-primary submit-button" type="submit">Create Test Order &amp; Open Sandbox →</button>
            </div>
            <p class="privacy-note">Testing route is available only while Billplz Sandbox is enabled.</p>
        </form>
    </main>

    <script>
        const packageInputs = document.querySelectorAll('input[name="package_count"]');
        const sideField = document.getElementById('test-side-field');
        function updatePackageFields() {
            const selected = document.querySelector('input[name="package_count"]:checked');
            const twoPackagesSelected = selected?.value === '2';

            sideField.hidden = twoPackagesSelected;
            sideField.querySelectorAll('input[name="side"]').forEach((input) => {
                input.disabled = twoPackagesSelected;
            });
        }

        packageInputs.forEach((input) => input.addEventListener('change', updatePackageFields));
        updatePackageFields();
    </script>
</body>
</html>
