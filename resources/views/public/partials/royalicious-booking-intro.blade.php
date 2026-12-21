@php
    $bookingDisplayName = $bookingDisplayName ?? 'Royalicious';
    $isRoyaliciousBooking = $bookingDisplayName === 'Royalicious';
@endphp

<section class="royalicious-order-hero">
    <div class="royalicious-order-hero-copy">
        <p class="royalicious-order-eyebrow"><span>{{ $isRoyaliciousBooking ? 'Sistem tempahan '.$bookingDisplayName : $bookingDisplayName.' Order System' }}</span></p>
        <h1>{{ $isRoyaliciousBooking ? 'Tempahan kad kahwin kini lebih mudah, cepat & tersusun' : 'Wedding cards, made easier, faster & more organised' }}</h1>
        <p class="royalicious-order-hero-text">{{ $isRoyaliciousBooking ? 'Pilih pakej anda, isi maklumat tempahan, lihat pratonton kad dan semak kemajuan pesanan — semuanya dalam satu sistem yang mudah digunakan.' : 'Choose your package, enter your order details, preview your design, and track your order — all in one easy-to-use system.' }}</p>
        @if ($showPackageFormLink ?? false)
            <a class="royalicious-package-form-link" href="#package-form">To Package Form <span aria-hidden="true">⬇️</span></a>
        @endif
    </div>
    <div class="royalicious-order-hero-art" aria-hidden="true">
        <div class="royalicious-order-card">
            <img src="{{ asset('images/landing/wedding-card-booking-v2.webp') }}" alt="" width="1122" height="1402" decoding="async" fetchpriority="high">
            <span class="royalicious-order-card-label">Kad<br>Kahwin</span>
            <span class="royalicious-order-card-seal">{{ $isRoyaliciousBooking ? 'R' : 'K' }}</span>
        </div>
    </div>
</section>

<section class="royalicious-order-benefits" aria-labelledby="royalicious-benefits-heading">
    <h2 id="royalicious-benefits-heading">{{ $isRoyaliciousBooking ? 'Kenapa tempah melalui sistem ini?' : 'Why order through this system?' }}</h2>
    <div class="royalicious-benefit-grid">
        <article>
            <span class="royalicious-icon-badge" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m13 2-9 12h7l-1 8 10-13h-7l1-7Z"/></svg></span>
            <p>{{ $isRoyaliciousBooking ? 'Tempahan lebih cepat tanpa perlu tunggu balasan manual.' : 'Place your order faster without waiting for a manual response.' }}</p>
        </article>
        <article>
            <span class="royalicious-icon-badge" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m15 5 4 4M4 20l4.5-1 11-11a2.83 2.83 0 0 0-4-4l-11 11L4 20Z"/><path d="M13 6 18 11"/></svg></span>
            <p>{{ $isRoyaliciousBooking ? 'Maklumat boleh dikemas kini sebelum dihantar untuk elakkan kesilapan.' : 'Update your details before submitting to help avoid mistakes.' }}</p>
        </article>
        <article>
            <span class="royalicious-icon-badge" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="14" rx="2"/><path d="M8 22h8m-4-4v4"/></svg></span>
            <p>{{ $isRoyaliciousBooking ? 'Lihat pratonton kad anda dengan lebih pantas.' : 'Preview your wedding card design sooner.' }}</p>
        </article>
        <article>
            <span class="royalicious-icon-badge" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 16l9 5 9-5"/></svg></span>
            <p>{{ $isRoyaliciousBooking ? 'Invois, bayaran dan kemajuan tempahan semuanya tersusun di satu tempat.' : 'Keep invoices, payments and order progress organised in one place.' }}</p>
        </article>
    </div>
    <div class="royalicious-trust-pill">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"/><path d="m9 12 2 2 4-4"/></svg>
        <p>{{ $isRoyaliciousBooking ? 'Sesuai untuk pelanggan kali pertama — mudah diikuti, jelas dan mesra pengguna.' : 'Great for first-time customers — easy to follow, clear and user-friendly.' }}</p>
    </div>
</section>

<section class="royalicious-order-steps" aria-labelledby="royalicious-steps-heading">
    <h2 id="royalicious-steps-heading">{{ $isRoyaliciousBooking ? 'Cara tempahan berfungsi' : 'How ordering works' }}</h2>
    <ol>
        <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 16l9 5 9-5"/></svg><span>1. {{ $isRoyaliciousBooking ? 'Pilih pakej' : 'Choose a package' }}</span></li>
        <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M8 13h8m-8 4h5"/><path d="m15 17 4 4 3-3-4-4-3 3Z"/></svg><span>2. {{ $isRoyaliciousBooking ? 'Isi maklumat' : 'Enter your details' }}</span></li>
        <li><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m8 12 3 3 5-6"/></svg><span>3. {{ $isRoyaliciousBooking ? 'Semak & sahkan' : 'Review & confirm' }}</span></li>
    </ol>
</section>
