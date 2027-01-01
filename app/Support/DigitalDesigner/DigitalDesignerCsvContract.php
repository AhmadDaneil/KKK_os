<?php

namespace App\Support\DigitalDesigner;

final class DigitalDesignerCsvContract
{
    public const VERSION = 'digital_designer_alive_card_v1';

    public const ALIVE_CARD = 'alive-card';

    public const MOTION_VIDEO = 'motion-video';

    public const HEADERS = [
        'noinvoice',
        'qtykad',
        'tema',
        'designcode',
        'gambar',
        'majlis',
        'namapengantinlelaki',
        'namapengantinperempuan',
        'singkatanlelaki',
        'singkatanperempuan',
        'namaayah',
        'namaibu',
        'hari',
        'tarikh',
        'tarikhhari',
        'bulan',
        'bulanislam',
        'masabersanding',
        'masajamuanmakan',
        'alamat',
        'qrlink',
        'nama1',
        'notel1',
        'nama2',
        'notel2',
        'nama3',
        'notel3',
        'flaggambar',
        'pagetitle',
        'slug',
        'wa1',
        'wa2',
        'wa3',
        'calllink1',
        'calllink2',
        'calllink3',
    ];

    /**
     * @return array<int, string>
     */
    public static function headers(string $format): array
    {
        $headers = self::HEADERS;

        if ($format === self::MOTION_VIDEO) {
            array_splice($headers, array_search('bulanislam', $headers, true), 0, ['fulltarikh']);
        }

        return $headers;
    }
}
