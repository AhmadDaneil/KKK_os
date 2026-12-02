@php
    $isFoldedCard = $order->package_count === 2 && $order->package_format === 'FOLDED';
@endphp

<section class="live-preview" aria-labelledby="live-preview-title" data-live-preview data-folded-card-preview="{{ $isFoldedCard ? 'true' : 'false' }}" data-preview-watermark="{{ $order->displayCustomerReference() ?: $order->order_id }}">
    <div class="live-preview-body" id="live-preview-panel" data-live-preview-body>
        <div class="live-preview-heading">
            <div>
                <p class="eyebrow">LIVE PREVIEW</p>
                <h2 id="live-preview-title">Live Preview</h2>
                @if ($hasSelectableSinglePackageSide)
                    <p class="preview-note" data-single-package-preview-note>Sample layout — choose the package side in the order form.</p>
                @endif
            </div>
            <span>Updates as you type</span>
        </div>

    <div class="preview-page-tabs" role="tablist" aria-label="Choose folded card page" data-folded-preview-tabs @if (! $isFoldedCard) hidden @endif>
            @php
                $firstPackageSide = $previewPackageSides->first();
            @endphp
            @if ($firstPackageSide)
                <button type="button" class="preview-page-tab is-active" data-preview-folded-side="{{ $firstPackageSide->side }}" data-preview-folded-face="front">
                    Page 1 · Card Front
                </button>
            @endif
            @foreach ($previewPackageSides as $packageSide)
                <button type="button" class="preview-page-tab" data-preview-folded-side="{{ $packageSide->side }}" data-preview-folded-face="back">
                    Page {{ $loop->iteration + 1 }} · Card Back · {{ $packageSide->side === 'LELAKI' ? 'Groom' : 'Bride' }}
                </button>
            @endforeach
    </div>

    @if ($order->packageSides->count() > 1)
        <div class="preview-side-tabs" role="tablist" aria-label="Choose package to preview" data-preview-separate-tabs @if ($isFoldedCard) hidden @endif>
            @foreach ($previewPackageSides as $packageSide)
                <button type="button" class="preview-side-tab @if ($loop->first) is-active @endif" data-preview-side-target="{{ $packageSide->side }}">
                    <span data-preview-tab-label>Event {{ $loop->iteration }} – {{ $packageSide->side === 'LELAKI' ? 'Groom' : 'Bride' }}</span>
                </button>
            @endforeach
        </div>
    @endif

    <div class="preview-face-tabs" role="tablist" aria-label="Choose card side" data-preview-separate-face-tabs @if ($isFoldedCard) hidden @endif>
        <button type="button" class="preview-face-tab is-active" data-preview-face-target="front">Front</button>
        <button type="button" class="preview-face-tab" data-preview-face-target="back">Back</button>
    </div>

    @foreach ($previewPackageSides as $packageSide)
        @php
            $storedCardTitle = $packageSide->design?->card_title;
            $normalizedCardTitle = strtoupper(trim((string) $storedCardTitle));
            $designCardTitle = match ($normalizedCardTitle) {
                'WALIMATULURUS', 'WALIMATUL URUS' => 'MAJLIS PERKAHWINAN',
                'MAJLIS PERKAHWINAN' => 'MAJLIS PERKAHWINAN',
                'KENDURI KESYUKURAN', 'MAJLIS KESYUKURAN' => 'MAJLIS KESYUKURAN',
                default => 'MAJLIS PERKAHWINAN',
            };
            $previewTheme = strtoupper((string) $packageSide->design?->theme);
            $previewTheme = array_key_exists($previewTheme, config('kingkadkahwin.design_codes', []))
                ? strtolower($previewTheme)
                : 'songket';
        @endphp
        <div class="card-preview-wrap @if (! $loop->first) is-hidden @endif" data-card-preview="{{ $packageSide->side }}">
            <article class="wedding-card wedding-card-front" data-card-face="front" data-preview-artwork-slot="card-front" data-theme="{{ $previewTheme }}">
                <img class="desa-card-artwork" data-desa-card-artwork alt="" hidden>
                <img class="catalog-preview-photo" data-live-photo-preview="artwork" alt="Uploaded customer photo preview" hidden>
                <div class="desa-card-name-overlay" data-desa-card-name-overlay hidden>
                    <div class="desa-card-generic-copy" data-desa-generic-copy>
                        <span data-preview-field="groom_display">Groom</span>
                        <b>&amp;</b>
                        <span data-preview-field="bride_display">Bride</span>
                    </div>
                    <div class="desa-card-custom-copy" data-desa-card-custom-copy hidden>

                    <span class="desa-card-custom-title" data-preview-field="card_title_malay">{{ $designCardTitle }}</span>
                    <div class="desa-card-custom-couple">
                        <span data-preview-field="groom_display">Groom</span>
                        <b class="desa-couple-ampersand-spacer" aria-hidden="true">&amp;</b>
                        <span data-preview-field="bride_display">Bride</span>
                    </div>
                    <div class="desa-card-custom-date">
                        <span data-preview-field="day_name_malay">HARI</span>
                        <span data-preview-field="event_date">TARIKH MAJLIS</span>
                    </div>
                    </div>
                </div>
                <div class="card-ornament ornament-top" aria-hidden="true"></div>
                <div class="card-front-copy">
                    <p class="card-title" data-preview-field="card_title">{{ $designCardTitle }}</p>
                    <img class="card-customer-photo-preview" data-live-photo-preview="portrait" alt="Uploaded customer photo preview" hidden>
                    <div class="card-couple-names">
                        @php
                            $hostIsGroom = $packageSide->side === 'LELAKI';
                        @endphp
                        <span data-preview-field="{{ $hostIsGroom ? 'groom_display' : 'bride_display' }}">{{ $hostIsGroom ? ($couple?->groom_abbreviation ?: $couple?->groom_name ?: 'Groom') : ($couple?->bride_abbreviation ?: $couple?->bride_name ?: 'Bride') }}</span>
                        <b>&amp;</b>
                        <span data-preview-field="{{ $hostIsGroom ? 'bride_display' : 'groom_display' }}">{{ $hostIsGroom ? ($couple?->bride_abbreviation ?: $couple?->bride_name ?: 'Bride') : ($couple?->groom_abbreviation ?: $couple?->groom_name ?: 'Groom') }}</span>
                    </div>
                    <div class="card-date-lockup">
                        <span class="calendar-symbol" aria-hidden="true">▣</span>
                        <strong data-preview-field="day_name">{{ ['Ahad' => 'Sunday', 'Isnin' => 'Monday', 'Selasa' => 'Tuesday', 'Rabu' => 'Wednesday', 'Khamis' => 'Thursday', 'Jumaat' => 'Friday', 'Sabtu' => 'Saturday'][$packageSide->event?->day_name ?? ''] ?? 'DAY' }}</strong>
                        <span data-preview-field="event_date">{{ $packageSide->event?->event_date?->format('d F Y') ?: 'EVENT DATE' }}</span>
                    </div>
                </div>
                <div class="card-ornament ornament-bottom" aria-hidden="true"></div>
            </article>

            <article class="wedding-card wedding-card-back is-hidden" data-card-face="back" data-preview-artwork-slot="card-back" data-back-reference-layout>
                <img class="desa-card-back-artwork" data-desa-card-back-artwork alt="" hidden>
                <div class="desa-card-back-live-names" data-desa-card-back-live-names hidden>
                    <div class="desa-card-back-generic-copy" data-desa-generic-copy>
                        <span data-preview-field="groom_display">Groom</span>
                        <b>&amp;</b>
                        <span data-preview-field="bride_display">Bride</span>
                    </div>
                    <div class="desa-card-back-custom-copy" data-desa-card-back-custom-copy hidden>

                    <strong class="desa-back-custom-father" data-preview-field="father_name">NAMA BAPA</strong>
                    <strong class="desa-back-custom-mother" data-preview-field="mother_name">NAMA IBU</strong>
                    <strong class="desa-back-custom-groom" data-preview-field="groom_name">NAMA PENGANTIN</strong>
                    <strong class="desa-back-custom-bride" data-preview-field="bride_name">NAMA PENGANTIN</strong>
                    <div class="desa-back-custom-date">
                        <span data-preview-field="day_name_malay">HARI</span>
                        <strong data-preview-field="event_date_day">DD</strong>
                        <small data-preview-field="event_date_month_year">BULAN TAHUN</small>
                        <em data-preview-field="hijri_date"></em>
                    </div>
                    <div class="desa-back-custom-schedule">
                        <strong data-preview-field="meal_time">-</strong>
                        <strong data-preview-field="bersanding_time">-</strong>
                    </div>
                    <div class="desa-back-custom-contacts">
                        <div><span>AHLI 1</span><strong data-preview-field="contact_1_name">Contact 1</strong><small data-preview-field="contact_1_phone">-</small></div>
                        <div><span>AHLI 2</span><strong data-preview-field="contact_2_name">Contact 2</strong><small data-preview-field="contact_2_phone">-</small></div>
                        <div><span>AHLI 3</span><strong data-preview-field="contact_3_name">Contact 3</strong><small data-preview-field="contact_3_phone">-</small></div>
                    </div>
                    <div class="qr-placeholder desa-back-custom-qr" data-preview-map-qr-container>
                        <img data-preview-map-qr alt="QR code for the wedding venue Google Maps location" hidden>
                        <span aria-hidden="true"></span>
                    </div>
                    <div class="desa-back-custom-venue">
                        <strong data-preview-field="venue_name">LOKASI MAJLIS</strong>
                        <p data-preview-field="full_address">ALAMAT MAJLIS</p>
                    </div>
                    </div>
                </div>
                <svg class="back-reference-template" viewBox="0 0 1200 1800" aria-hidden="true" focusable="false">
                    <path d="M98 140H385Q600 0 815 140H1105V1648H815L780 1640H420L385 1648H98Z" fill="#fff" stroke="#111" stroke-width="2" />
                    <g fill="#111" text-anchor="middle" font-family="Arial, sans-serif">
                        <text x="600" y="145" font-family="serif" font-size="60" lang="ar" direction="rtl">وليمة العروس</text>
                        <text x="600" y="197" font-size="30">Syukur ke hadrat-Nya kerana dengan limpah</text>
                        <text x="600" y="228" font-size="30">keredhaan &amp; keizinanNya, kami</text>
                        <text x="600" y="347" font-family="Georgia, serif" font-weight="700" font-size="38">&amp;</text>
                        <text x="600" y="452" font-size="30">dengan segala hormatnya ingin menjemput</text>
                        <text x="600" y="481" font-size="30">Dato’/Datin/Tuan/Puan/Encik/Cik</text>
                        <rect x="263" y="504" width="674" height="43" rx="9" fill="#fff" stroke="#888" stroke-width="1" />
                        <text x="600" y="592" font-size="30">sekeluarga ke <tspan data-preview-field="card_title_malay">{{ $designCardTitle }}</tspan> anakanda kami</text>
                        <text x="600" y="709" font-size="30">dengan pasangannya</text>
                        <text x="600" y="813" font-size="30">seperti ketetapan berikut :-</text>
                        <text x="585" y="1035" font-size="30" text-decoration="underline">JAMUAN MAKAN</text>
                        <text x="585" y="1108" font-size="30" text-decoration="underline">BERSANDING</text>
                        <text x="770" y="1240" font-size="40" font-weight="700">SILA SCAN</text>
                        <text x="770" y="1279" font-size="40" font-weight="700">QR CODE</text>
                        <text x="770" y="1307" font-size="27" font-weight="700">UNTUK LOKASI</text>
                        <text x="770" y="1326" font-size="18" font-weight="700" data-preview-field="card_title_malay">{{ $designCardTitle }}</text>
                        <text x="770" y="1365" font-size="25" font-weight="700">LOKASI <tspan data-preview-field="card_title_malay">{{ $designCardTitle }}</tspan> :-</text>
                        <text x="600" y="1577" font-size="30">Semoga dengan kehadiran para hadirin akan memeriahkan</text>
                        <text x="600" y="1608" font-size="30">lagi majlis ini dan diberkati oleh-Nya..</text>
                    </g>
                    <path d="M98 845H1105M413 845V1167M756 845V1167M98 1167H1105M98 1530H1105" fill="none" stroke="#111" stroke-width="5" />
                </svg>
            </article>
        </div>
    @endforeach

    @foreach ($previewPackageSides as $packageSide)
        @php
            $storedCardTitle = $packageSide->design?->card_title;
            $normalizedCardTitle = strtoupper(trim((string) $storedCardTitle));
            $designCardTitle = match ($normalizedCardTitle) {
                'WALIMATULURUS', 'WALIMATUL URUS' => 'MAJLIS PERKAHWINAN',
                'KENDURI KESYUKURAN', 'MAJLIS KESYUKURAN' => 'MAJLIS KESYUKURAN',
                default => 'MAJLIS PERKAHWINAN',
            };
            $hangerHostIsGroom = $packageSide->side === 'LELAKI';
            $hasIncludedWoodenHanger = ($order->package_type ?: $order->wabot_package_code) === 'PUTERI_MANIS'
                || strtoupper((string) $packageSide->design?->theme) === 'PORTRAIT';
        @endphp
        <section class="live-product-previews @if (! $loop->first) is-hidden @endif" data-live-product-preview="{{ $packageSide->side }}">
            <div class="live-product-heading">
                <div>
                    <p class="eyebrow">Included in your package</p>
                    <h3>{{ $hasIncludedWoodenHanger ? 'Banner, Bunting, Arrow Posters, Sticker & Wooden Hanger' : 'Banner, Bunting, Arrow Posters & Sticker' }}</h3>
                </div>
                <span>{{ $packageSide->side === 'LELAKI' ? "Groom's Side" : "Bride's Side" }}</span>
            </div>

            <div class="live-product-grid{{ $hasIncludedWoodenHanger ? ' live-product-grid--puteri-manis' : '' }}">
                <article class="live-product live-product--banner" data-live-product-theme data-desa-product="banner" data-preview-artwork-slot="banner">
                    <p class="artwork-unavailable-message" data-artwork-unavailable-message hidden role="status">Banner preview is not available for this design yet.</p>
                    <img class="desa-product-artwork" data-desa-product-artwork alt="" hidden>
                                                            <div class="desa-product-name-overlay" data-desa-product-name-overlay hidden>
                        <div class="desa-product-generic-copy" data-desa-generic-copy>
                            <span data-preview-field="groom_display">Groom</span><b>&amp;</b><span data-preview-field="bride_display">Bride</span>
                        </div>
                        <div class="desa-product-custom-copy" data-desa-product-custom-copy hidden>
                        <span class="desa-product-copy-subtitle">Ke <span data-preview-field="card_title_malay">{{ $designCardTitle }}</span></span>
                        <strong class="desa-product-copy-couple"><span data-preview-field="groom_display">Groom</span><b class="desa-couple-ampersand-spacer" aria-hidden="true">&amp;</b><span data-preview-field="bride_display">Bride</span></strong>
                        <span class="desa-product-copy-date"><span data-preview-field="day_name_malay">HARI</span><span data-preview-field="event_date">TARIKH MAJLIS</span></span>
                    </div>
                    </div>
                    <img class="live-product-customer-photo" data-live-photo-preview="item" alt="Uploaded customer photo preview" hidden>
                    <div data-desa-product-placeholder>
                        <span class="live-product-label">Banner</span>
                        <p data-preview-field="card_title">{{ $designCardTitle }}</p>
                        <strong><span data-preview-field="groom_display">Groom</span> <i>&amp;</i> <span data-preview-field="bride_display">Bride</span></strong>
                        <small data-preview-field="event_date">Event Date</small>
                    </div>
                </article>

                <article class="live-product live-product--banting" data-live-product-theme data-desa-product="bunting" data-preview-artwork-slot="bunting">
                    <img class="desa-product-artwork" data-desa-product-artwork alt="" hidden>
                                                            <div class="desa-product-name-overlay" data-desa-product-name-overlay hidden>
                        <div class="desa-product-generic-copy" data-desa-generic-copy>
                            <span data-preview-field="groom_display">Groom</span><b>&amp;</b><span data-preview-field="bride_display">Bride</span>
                        </div>
                        <div class="desa-product-custom-copy" data-desa-product-custom-copy hidden>
                        <span class="desa-product-copy-kicker" data-preview-field="card_title_malay">{{ $designCardTitle }}</span>
                        <strong class="desa-product-copy-couple"><span data-preview-field="groom_display">Groom</span><b class="desa-couple-ampersand-spacer" aria-hidden="true">&amp;</b><span data-preview-field="bride_display">Bride</span></strong>
                        <span class="desa-product-copy-date"><span data-preview-field="day_name_malay">HARI</span><span data-preview-field="event_date">TARIKH MAJLIS</span></span>
                    </div>
                    </div>
                    <img class="live-product-customer-photo" data-live-photo-preview="item" alt="Uploaded customer photo preview" hidden>
                    <div data-desa-product-placeholder>
                        <span class="live-product-label">Bunting</span>
                        <p data-preview-field="card_title">{{ $designCardTitle }}</p>
                        <strong><span data-preview-field="groom_display">Groom</span><i>&amp;</i><span data-preview-field="bride_display">Bride</span></strong>
                        <small><span data-preview-field="day_name">DAY</span> · <span data-preview-field="event_date">Event Date</span></small>
                    </div>
                </article>

                <article class="live-product live-product--arrow live-product--arrow-left" data-live-product-theme data-desa-product="arrow-left" data-preview-artwork-slot="arrow-left">
                    <img class="desa-product-artwork" data-desa-product-artwork alt="" hidden>
                    <img class="catalog-preview-photo" data-live-photo-preview="artwork" alt="Uploaded customer photo preview" hidden>
                                                            <div class="desa-product-name-overlay" data-desa-product-name-overlay hidden>
                        <div class="desa-product-generic-copy" data-desa-generic-copy>
                            <span data-preview-field="groom_display">Groom</span><b>&amp;</b><span data-preview-field="bride_display">Bride</span>
                        </div>
                        <div class="desa-product-custom-copy" data-desa-product-custom-copy hidden>
                        <span class="desa-product-copy-kicker" data-preview-field="card_title_malay">{{ $designCardTitle }}</span>
                        <strong class="desa-product-copy-couple"><span data-preview-field="groom_display">Groom</span><b class="desa-couple-ampersand-spacer" aria-hidden="true">&amp;</b><span data-preview-field="bride_display">Bride</span></strong>
                        <span class="desa-product-copy-date"><span data-preview-field="day_name_malay">HARI</span><span data-preview-field="event_date">TARIKH MAJLIS</span></span>
                    </div>
                    </div>
                    <div data-desa-product-placeholder>
                        <span class="live-product-label">Left Arrow Poster</span>
                        <img class="live-product-customer-photo" data-live-photo-preview="item" alt="Uploaded customer photo preview" hidden>
                        <p>Wedding Invitation</p>
                        <strong><span data-preview-field="groom_display">Groom</span> <i>&amp;</i> <span data-preview-field="bride_display">Bride</span></strong>
                        <svg class="arrow-shape" viewBox="0 0 600 250" aria-hidden="true" focusable="false">
                            <path d="M22 125 260 20v52h315v106H260v52Z" fill="#363636" stroke="#fff" stroke-width="15" stroke-linejoin="round" />
                        </svg>
                    </div>
                </article>

                <article class="live-product live-product--arrow live-product--arrow-right" data-live-product-theme data-desa-product="arrow-right" data-preview-artwork-slot="arrow-right">
                    <img class="desa-product-artwork" data-desa-product-artwork alt="" hidden>
                    <img class="catalog-preview-photo" data-live-photo-preview="artwork" alt="Uploaded customer photo preview" hidden>
                                                            <div class="desa-product-name-overlay" data-desa-product-name-overlay hidden>
                        <div class="desa-product-generic-copy" data-desa-generic-copy>
                            <span data-preview-field="groom_display">Groom</span><b>&amp;</b><span data-preview-field="bride_display">Bride</span>
                        </div>
                        <div class="desa-product-custom-copy" data-desa-product-custom-copy hidden>
                        <span class="desa-product-copy-kicker" data-preview-field="card_title_malay">{{ $designCardTitle }}</span>
                        <strong class="desa-product-copy-couple"><span data-preview-field="groom_display">Groom</span><b class="desa-couple-ampersand-spacer" aria-hidden="true">&amp;</b><span data-preview-field="bride_display">Bride</span></strong>
                        <span class="desa-product-copy-date"><span data-preview-field="day_name_malay">HARI</span><span data-preview-field="event_date">TARIKH MAJLIS</span></span>
                    </div>
                    </div>
                    <div data-desa-product-placeholder>
                        <span class="live-product-label">Right Arrow Poster</span>
                        <img class="live-product-customer-photo" data-live-photo-preview="item" alt="Uploaded customer photo preview" hidden>
                        <p>Wedding Invitation</p>
                        <strong><span data-preview-field="groom_display">Groom</span> <i>&amp;</i> <span data-preview-field="bride_display">Bride</span></strong>
                        <svg class="arrow-shape" viewBox="0 0 600 250" aria-hidden="true" focusable="false">
                            <path d="M22 125 260 20v52h315v106H260v52Z" fill="#363636" stroke="#fff" stroke-width="15" stroke-linejoin="round" />
                        </svg>
                    </div>
                </article>

                <article class="live-product live-product--sticker" data-live-product-theme data-desa-product="sticker" data-preview-artwork-slot="sticker">
                    <img class="desa-product-artwork" data-desa-product-artwork alt="" hidden>
                    <img class="catalog-preview-photo" data-live-photo-preview="artwork" alt="Uploaded customer photo preview" hidden>
                                                            <div class="desa-product-name-overlay" data-desa-product-name-overlay hidden>
                        <div class="desa-product-generic-copy" data-desa-generic-copy>
                            <span data-preview-field="groom_display">Groom</span><b>&amp;</b><span data-preview-field="bride_display">Bride</span>
                        </div>
                        <div class="desa-product-custom-copy" data-desa-product-custom-copy hidden>
                        <span class="desa-product-copy-kicker portrait-sticker-title" data-preview-field="card_title_malay">{{ $designCardTitle }}</span>
                        <strong class="desa-product-copy-couple"><span data-preview-field="groom_display">Groom</span><b class="desa-couple-ampersand-spacer" aria-hidden="true">&amp;</b><span data-preview-field="bride_display">Bride</span></strong>
                        <span class="desa-product-copy-date"><span class="desa-sticker-day" data-preview-field="day_name_malay">HARI</span><span data-preview-field="event_date">TARIKH MAJLIS</span></span>
                    </div>
                    </div>
                    <div data-desa-product-placeholder>
                        <span class="live-product-label">Sticker</span>
                        <img class="live-product-customer-photo" data-live-photo-preview="item" alt="Uploaded customer photo preview" hidden>
                        <p>Thank You</p>
                        <strong><span data-preview-field="groom_display">Groom</span> <i>&amp;</i> <span data-preview-field="bride_display">Bride</span></strong>
                        <small data-preview-field="event_date">Event Date</small>
                    </div>
                </article>

                <article class="live-product live-product--vip-card" data-live-product-theme data-desa-product="vip-card" data-preview-artwork-slot="vip-card" hidden>
                    <span class="vip-card-frame-bar vip-card-frame-bar--top" aria-hidden="true"></span>
                    <img class="desa-product-artwork" data-desa-product-artwork alt="" hidden>
                    <img class="catalog-preview-photo" data-live-photo-preview="artwork" alt="Uploaded customer photo preview" hidden>
                    <div class="desa-product-name-overlay" data-desa-product-name-overlay hidden>
                        <div class="desa-product-generic-copy" data-desa-generic-copy hidden></div>
                        <div class="desa-product-custom-copy" data-desa-product-custom-copy hidden>
                            <div class="vip-card-parent-names">
                                <span class="vip-card-parent-name vip-card-parent-name--father" data-preview-field="father_name">FATHER'S NAME</span>
                                <span class="vip-card-parent-name vip-card-parent-name--mother" data-preview-field="mother_name">MOTHER'S NAME</span>
                            </div>
                            <div class="vip-card-couple-names">
                                <span class="vip-card-person-name vip-card-person-name--groom" data-preview-field="groom_name">GROOM NAME</span>
                                <span class="vip-card-person-name vip-card-person-name--bride" data-preview-field="bride_name">BRIDE NAME</span>
                            </div>
                            <div class="vip-card-qr-placeholder" aria-hidden="true"><span></span></div>
                            <div class="vip-card-event-date" aria-label="Event date">
                                <span class="vip-card-event-day" data-preview-field="day_name_malay">HARI</span>
                                <span class="vip-card-event-day-number" data-preview-field="event_date_day">DD</span>
                                <span class="vip-card-event-month-year" data-preview-field="event_date_month_year">BULAN TAHUN</span>
                            </div>
                            <span class="vip-card-event-time vip-card-event-time--meal" data-preview-field="meal_time">MASA</span>
                            <span class="vip-card-event-time vip-card-event-time--bersanding" data-preview-field="bersanding_time">MASA</span>
                            <div class="vip-card-event-location" aria-label="Event location">
                                <span class="vip-card-event-venue" data-preview-field="venue_name">LOKASI MAJLIS</span>
                                <span class="vip-card-event-address" data-preview-field="full_address">ALAMAT MAJLIS</span>
                            </div>
                        </div>
                    </div>
                    <span class="vip-card-frame-bar vip-card-frame-bar--bottom" aria-hidden="true"></span>
                    <div data-desa-product-placeholder hidden></div>
                </article>

                @if ($hasIncludedWoodenHanger)
                    <article class="live-product live-product--hanger" data-live-product-theme data-desa-product="wooden-hanger" data-preview-artwork-slot="wooden-hanger">
                        <img class="desa-product-artwork" data-desa-product-artwork alt="" hidden>
                                                                        <div class="desa-product-name-overlay" data-desa-product-name-overlay hidden>
                        <div class="desa-product-generic-copy" data-desa-generic-copy>
                            <span data-preview-field="{{ $hangerHostIsGroom ? 'groom_display' : 'bride_display' }}">{{ $hangerHostIsGroom ? 'Groom' : 'Bride' }}</span><b>&amp;</b><span data-preview-field="{{ $hangerHostIsGroom ? 'bride_display' : 'groom_display' }}">{{ $hangerHostIsGroom ? 'Bride' : 'Groom' }}</span>
                        </div>
                        <div class="desa-product-custom-copy" data-desa-product-custom-copy hidden>
                            <strong class="desa-product-copy-couple"><span data-preview-field="{{ $hangerHostIsGroom ? 'groom_display' : 'bride_display' }}">{{ $hangerHostIsGroom ? 'Groom' : 'Bride' }}</span><b class="desa-couple-ampersand-spacer" aria-hidden="true">&amp;</b><span data-preview-field="{{ $hangerHostIsGroom ? 'bride_display' : 'groom_display' }}">{{ $hangerHostIsGroom ? 'Bride' : 'Groom' }}</span></strong>
                            <span class="desa-product-copy-date" data-preview-field="event_date">TARIKH MAJLIS</span>
                        </div>
                    </div>
                        <div data-desa-product-placeholder>
                            <span class="live-product-label">Wooden Hanger</span>
                            <svg
                                class="hanger-illustration"
                                viewBox="0 0 720 390"
                                role="img"
                                aria-labelledby="hanger-preview-title-{{ strtolower($packageSide->side) }}"
                            >
                                <title id="hanger-preview-title-{{ strtolower($packageSide->side) }}">Wooden wedding hanger preview</title>
                                <defs>
                                <linearGradient id="hanger-wood-{{ strtolower($packageSide->side) }}" x1="0" y1="0" x2="1" y2="1">
                                    <stop offset="0" stop-color="#f1d39a" />
                                    <stop offset=".48" stop-color="#c89652" />
                                    <stop offset="1" stop-color="#a96f35" />
                                </linearGradient>
                                <clipPath id="hanger-body-{{ strtolower($packageSide->side) }}">
                                    <path d="M286 114 Q360 76 434 114 L650 250 Q673 264 662 291 Q649 318 620 304 L360 185 L100 304 Q71 318 58 291 Q47 264 70 250 Z" />
                                </clipPath>
                                </defs>

                            <path class="hanger-hook" d="M360 107 V63 C360 37 382 24 401 31 C425 40 424 67 408 82 C400 90 390 94 380 96" />
                            <path class="hanger-hook-inner" d="M360 104 V64 C360 42 380 32 397 38 C414 45 415 63 405 75" />
                            <path class="hanger-body" d="M286 114 Q360 76 434 114 L650 250 Q673 264 662 291 Q649 318 620 304 L360 185 L100 304 Q71 318 58 291 Q47 264 70 250 Z" fill="url(#hanger-wood-{{ strtolower($packageSide->side) }})" />
                            <g class="hanger-grain" clip-path="url(#hanger-body-{{ strtolower($packageSide->side) }})" aria-hidden="true">
                                <path d="M74 269 Q210 208 345 112" />
                                <path d="M95 296 Q224 237 349 143" />
                                <path d="M646 269 Q510 208 375 112" />
                                <path d="M625 296 Q496 237 371 143" />
                            </g>
                            <path class="hanger-crossbar" d="M91 308 Q360 298 629 308" />

                            <g class="hanger-engraving" aria-hidden="true">
                                <path class="hanger-flourish" d="M299 131 Q319 117 339 128 Q350 134 360 126 Q370 134 381 128 Q401 117 421 131 M309 129 Q313 120 320 123 M334 126 Q331 117 325 118 M386 126 Q389 117 395 118 M411 129 Q407 120 400 123" />
                                <circle cx="360" cy="124" r="2.5" />
                            </g>
                            <text class="hanger-couple-names" x="360" y="157" text-anchor="middle">
                                <tspan data-preview-field="{{ $hangerHostIsGroom ? 'groom_display' : 'bride_display' }}">{{ $hangerHostIsGroom ? 'Groom' : 'Bride' }}</tspan>
                                <tspan class="hanger-name-ampersand"> &amp; </tspan>
                                <tspan data-preview-field="{{ $hangerHostIsGroom ? 'bride_display' : 'groom_display' }}">{{ $hangerHostIsGroom ? 'Bride' : 'Groom' }}</tspan>
                            </text>
                            <text class="hanger-event-date" x="360" y="180" text-anchor="middle" data-preview-field="event_date">Event Date</text>
                            </svg>
                        </div>
                    </article>
                @endif
            </div>
        </section>
    @endforeach

    <p class="preview-note">This live preview is watermarked for customer review. Final printed results may vary slightly depending on the selected design.</p>
    </div>
</section>
