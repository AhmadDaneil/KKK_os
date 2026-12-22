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
</head>
<body class="utility-page brand-start-order brand-order-access">
    <header class="site-header compact-header">
        <a class="brand" href="{{ route('home') }}">
            <img class="brand-logo-image" src="{{ asset('images/landing/kingkadkahwin-logo.png') }}" alt="" width="62" height="62" decoding="async">
            <span><b>KingKadKahwin</b><small>Kad indah, kenangan bermakna</small></span>
        </a>
        <nav aria-label="Navigasi akses tempahan">
            <a class="header-link nav-progress" href="{{ route('public.orders.progress', array_filter(['order_id' => $prefilledOrderId])) }}">← Jejak Perkembangan</a>
            <a class="header-link nav-progress" href="{{ route('public.orders.test.create') }}">Tempah Sekarang</a>
            <a class="header-link nav-progress" href="{{ route('home') }}">Kembali ke Laman Utama</a>
        </nav>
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
                <input
                    id="customer_reference"
                    name="customer_reference"
                    value="{{ old('customer_reference', $prefilledOrderId) }}"
                    placeholder="Contoh: KKK-261019-0002"
                    autocomplete="off"
                    spellcheck="false"
                    @error('customer_reference') aria-invalid="true" @enderror
                    required
                >
                <p class="access-field-note">Anda boleh mengubah ID yang dipilih atau memasukkan ID tempahan atau rujukan pelanggan yang lain.</p>

                <label for="customer_phone">Nombor telefon</label>
                <input
                    id="customer_phone"
                    name="customer_phone"
                    type="tel"
                    value="{{ old('customer_phone') }}"
                    placeholder="Contoh: 0123456789"
                    autocomplete="tel"
                    inputmode="tel"
                    @error('customer_phone') aria-invalid="true" @enderror
                    required
                >
                <p class="access-field-note">Format nombor Malaysia seperti 0123456789 atau 60123456789 diterima.</p>

                <button class="button button-primary submit-button" type="submit">Buka Halaman Tempahan →</button>
                <p class="privacy-note">Nombor telefon anda hanya digunakan untuk mengesahkan akses kepada tempahan ini.</p>
            </form>
        </section>
    </main>

    @php($orderId = $prefilledOrderId)
    @include('public.partials.customer-service')
    @include('public.partials.theme-toggle')
    @include('partials.malay-validation')
</body>
</html>
