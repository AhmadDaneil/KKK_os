<?php

$designCodeRange = static fn (string $prefix, int $first, int $last): array => array_map(
    static fn (int $number): string => sprintf('%s-%03d', $prefix, $number),
    range($first, $last)
);

return [
    'design_codes' => [
        'ARCH' => $designCodeRange('CKA', 1, 24),
        'CARTOON' => $designCodeRange('CKC', 1, 24),
        'DESA' => $designCodeRange('CKD', 1, 8),
        'GARDEN' => $designCodeRange('CKG', 1, 8),
        'ISLAMIC' => $designCodeRange('CKI', 801, 824),
        'MINIMALIST' => $designCodeRange('CKM', 1, 24),
        'NOSTALGIA' => $designCodeRange('CKN', 1, 8),
        'PORTRAIT' => $designCodeRange('CKP', 1, 8),
        'RUSTY' => $designCodeRange('CKR', 1, 24),
        'SONGKET' => $designCodeRange('CKS', 201, 224),
    ],

    'deposit' => [
        'amount' => env('KKK_DEPOSIT_AMOUNT', '0.00'),
        'qr_image' => env('KKK_DEPOSIT_QR_IMAGE', 'images/payment/maybank-qr.jpg'),
    ],

    'balance' => [
        'amount' => env('KKK_BALANCE_AMOUNT', '0.00'),
        'qr_image' => env('KKK_BALANCE_QR_IMAGE', env('KKK_DEPOSIT_QR_IMAGE', 'images/payment/maybank-qr.jpg')),
    ],

    'social' => [
        'instagram' => env('KKK_SOCIAL_INSTAGRAM', 'https://www.instagram.com/kingkadkahwin/'),
        'facebook' => env('KKK_SOCIAL_FACEBOOK', 'https://www.facebook.com/stickingbyking/'),
        'tiktok' => env('KKK_SOCIAL_TIKTOK', 'https://www.tiktok.com/@kingkadkahwinhq?_r=1&_t=ZS-9A7t5VH9y9x'),
        'whatsapp' => env('KKK_SOCIAL_WHATSAPP', 'https://wa.me/601165656968'),
    ],

    'brand_social' => [
        'royalicious' => [
            'instagram' => env('ROYALICIOUS_SOCIAL_INSTAGRAM'),
            'facebook' => env('ROYALICIOUS_SOCIAL_FACEBOOK'),
            'tiktok' => env('ROYALICIOUS_SOCIAL_TIKTOK'),
        ],
        'destinasi-raja-sehari' => [
            'instagram' => env('DESTINASI_RAJA_SEHARI_SOCIAL_INSTAGRAM'),
            'facebook' => env('DESTINASI_RAJA_SEHARI_SOCIAL_FACEBOOK'),
            'tiktok' => env('DESTINASI_RAJA_SEHARI_SOCIAL_TIKTOK'),
        ],
        'cetaking' => [
            'instagram' => env('CETAKING_SOCIAL_INSTAGRAM'),
            'facebook' => env('CETAKING_SOCIAL_FACEBOOK'),
            'tiktok' => env('CETAKING_SOCIAL_TIKTOK'),
        ],
    ],

    'booking' => [
        'whatsapp_channels' => [
            'kingkadkahwin' => ['name' => 'KingKadKahwin', 'number' => '601165656968'],
            'destinasi-raja-sehari' => ['name' => 'Destinasi Raja Sehari', 'number' => '60177197596'],
            'cetaking' => ['name' => 'Cetaking', 'number' => '60175863239'],
            'royalicious' => ['name' => 'Royalicious', 'number' => '601135623239'],
        ],
        'brand_assets' => [
            'kingkadkahwin' => [
                'logo' => 'images/landing/kingkadkahwin-logo.png',
                'hero_image' => 'images/landing/kingkadkahwin-booking-hero.webp',
                'tagline' => 'Kad indah, kenangan bermakna',
            ],
            'destinasi-raja-sehari' => [
                'logo' => 'images/landing/destinasirajasehari-logo.png',
                'hero_image' => 'images/landing/kingkadkahwin-booking-hero.webp',
                'tagline' => 'Kad indah, kenangan bermakna',
            ],
            'cetaking' => [
                'logo' => 'images/landing/cetaking-logo.png',
                'hero_image' => 'images/landing/kingkadkahwin-booking-hero.webp',
                'tagline' => 'Kad indah, kenangan bermakna',
            ],
            'royalicious' => [
                'logo' => 'images/brands/royalicious-logo.png',
                'hero_image' => 'images/landing/royalicious-booking-hero.webp',
                'tagline' => 'Kad indah, kenangan bermakna',
            ],
        ],
        'reference_prefixes' => [
            'kingkadkahwin' => 'KKK',
            'destinasi-raja-sehari' => 'DRS',
            'cetaking' => 'CTK',
            'royalicious' => 'RYL',
        ],
        'reference_prefix_aliases' => [
            'cetaking' => ['CK'],
            'royalicious' => ['RYC'],
        ],
        'order_id_prefixes' => [
            'kingkadkahwin' => 'KKK',
            'destinasi-raja-sehari' => 'DRS',
            'cetaking' => 'CTK',
            'royalicious' => 'RYL',
        ],
    ],

    'photoshop' => [
        'executable' => env(
            'KKK_PHOTOSHOP_EXECUTABLE',
            'C:\\Program Files\\Adobe\\Adobe Photoshop 2026\\Photoshop.exe'
        ),
        'script' => env(
            'KKK_PHOTOSHOP_SCRIPT',
            base_path('photoshop/auto_kad_full_qr_patched_v35.jsx')
        ),
        'script_sha256' => 'd93be606871c99ee862b6ec6b6df68d79a4a7c2922fcadf72d27d7456bf570f1',
    ],
];
