@php
    $bookingDisplayName = $bookingDisplayName ?? 'Royalicious';
    $isRoyaliciousBooking = $bookingDisplayName === 'Royalicious';
@endphp

<section class="royalicious-order-hero">
    <div class="royalicious-order-hero-copy">
        <p class="royalicious-order-eyebrow"><span>{{ $isRoyaliciousBooking ? 'Sistem Tempahan Royalicious' : 'Sistem Tempahan KingKadKahwin' }}</span></p>
        <h1>Kad kahwin kini lebih mudah, cepat dan tersusun</h1>
        <p class="royalicious-order-hero-text">Pilih pakej, isi maklumat tempahan, lihat pratonton reka bentuk dan semak kemajuan pesanan — semuanya dalam satu sistem yang mudah digunakan.</p>
        @if ($showPackageFormLink ?? false)
            <a class="royalicious-package-form-link" href="#package-form">Ke Borang Pakej <span aria-hidden="true">⬇️</span></a>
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
    <h2 id="royalicious-benefits-heading">Kenapa tempah melalui sistem ini?</h2>
    <div class="royalicious-benefit-grid">
        <article>
            <span class="royalicious-icon-badge" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m13 2-9 12h7l-1 8 10-13h-7l1-7Z"/></svg></span>
            <p>Tempah dengan lebih pantas tanpa perlu menunggu balasan manual.</p>
        </article>
        <article>
            <span class="royalicious-icon-badge" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m15 5 4 4M4 20l4.5-1 11-11a2.83 2.83 0 0 0-4-4l-11 11L4 20Z"/><path d="M13 6 18 11"/></svg></span>
            <p>Kemas kini maklumat sebelum menghantar untuk mengelakkan kesilapan.</p>
        </article>
        <article>
            <span class="royalicious-icon-badge" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="14" rx="2"/><path d="M8 22h8m-4-4v4"/></svg></span>
            <p>Lihat pratonton reka bentuk kad kahwin dengan lebih awal.</p>
        </article>
        <article>
            <span class="royalicious-icon-badge" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 16l9 5 9-5"/></svg></span>
            <p>Urus invois, bayaran dan kemajuan tempahan di satu tempat.</p>
        </article>
    </div>
    <div class="royalicious-trust-pill">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"/><path d="m9 12 2 2 4-4"/></svg>
        <p>Sesuai untuk pelanggan kali pertama — mudah diikuti, jelas dan mesra pengguna.</p>
    </div>
</section>

<section class="royalicious-order-steps" aria-labelledby="royalicious-steps-heading">
    <h2 id="royalicious-steps-heading">Cara tempahan berfungsi</h2>
    <ol>
        <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 16l9 5 9-5"/></svg><span>1. Pilih pakej</span></li>
        <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M8 13h8m-8 4h5"/><path d="m15 17 4 4 3-3-4-4-3 3Z"/></svg><span>2. Isi maklumat</span></li>
        <li><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m8 12 3 3 5-6"/></svg><span>3. Semak &amp; sahkan</span></li>
    </ol>
</section>
