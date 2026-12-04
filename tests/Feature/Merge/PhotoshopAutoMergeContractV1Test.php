<?php

namespace Tests\Feature\Merge;

use App\Models\MergeJob;
use App\Services\Photoshop\BuildPhotoshopAutoMergeRowService;
use App\Support\Photoshop\PhotoshopAutoMergeContractV1;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhotoshopAutoMergeContractV1Test extends TestCase
{
    use RefreshDatabase;

    public function test_verified_v2_header_contract_has_exactly_28_columns(): void
    {
        $this->assertCount(28, PhotoshopAutoMergeContractV1::HEADERS);

        $this->assertSame([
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
        ], PhotoshopAutoMergeContractV1::HEADERS);
    }

    public function test_row_builder_maps_canonical_payload_to_verified_photoshop_fields(): void
    {
        $mergeJob = new MergeJob([
            'job_id' => 'KKK-260910-0001-P',
            'side' => 'PEREMPUAN',
            'canonical_payload' => [
                'source' => [
                    'order_id' => 'KKK-260910-0001',
                    'side' => 'PEREMPUAN',
                ],
                'design' => [
                    'theme' => 'ISLAMIC',
                    'design_code' => 'cki-820',
                    'card_image_path' => 'orders/KKK-260910-0001/LELAKI/card-image-test.jpg',
                ],
                'couple' => [
                    'groom_name' => 'Mohammad Naim Iskadar Bin Zainalabidin',
                    'groom_abbreviation' => 'Naim',
                    'bride_name' => 'Nur A’Qila Insyirah Binti Zamri',
                    'bride_abbreviation' => 'A’Qila',
                ],
                'parents' => [
                    'father_name' => 'Zamri Bin Sulong',
                    'mother_name' => 'Neszlipah Binti Mohamed',
                ],
                'event' => [
                    'day_name' => 'Sabtu',
                    'event_date' => '2026-12-26',
                    'hijri_date' => '16 REJAB 1448H',
                    'bersanding_time' => '12.00 PM',
                    'meal_time' => '12.00 PM - 4.00 PM',
                    'full_address' => 'BAIDURI HALL, RAIA HOTEL',
                    'google_maps_url' => 'https://maps.app.goo.gl/example',
                    'contacts' => [
                        [
                            'contact_number' => 1,
                            'contact_name' => 'Zamri',
                            'contact_phone' => '013-940 8109',
                        ],
                        [
                            'contact_number' => 2,
                            'contact_name' => 'Neszlipah',
                            'contact_phone' => '0139819661',
                        ],
                    ],
                ],
            ],
        ]);

        $row = app(BuildPhotoshopAutoMergeRowService::class)->build(
            $mergeJob,
            '200 PCS'
        );

        $this->assertSame('KKK-260910-0001', $row['noinvoice']);
        $this->assertSame('200', $row['qtykad']);
        $this->assertSame('ISLAMIC', $row['tema']);
        $this->assertSame('CKI-820', $row['designcode']);
        $this->assertSame('PEREMPUAN', $row['majlis']);
        $this->assertSame('ZAMRI BIN SULONG', $row['namaayah']);
        $this->assertSame('26 DISEMBER 2026', $row['tarikh']);
        $this->assertSame('26', $row['tarikhhari']);
        $this->assertSame('DIS 2026', $row['bulan']);
        $this->assertSame('0139408109', $row['notel1']);
        $this->assertSame('12:00 PM - 4:00 PM', $row['masajamuanmakan']);
        $this->assertSame(
            storage_path('app/private').DIRECTORY_SEPARATOR.'orders/KKK-260910-0001/LELAKI/card-image-test.jpg',
            $row['gambar']
        );
        $this->assertSame('ADA GAMBAR', $row['flaggambar']);
    }

    public function test_row_builder_only_exports_customer_photo_for_portrait_theme(): void
    {
        $mergeJob = new MergeJob([
            'job_id' => 'KKK-261006-0001-L',
            'side' => 'LELAKI',
            'canonical_payload' => [
                'source' => ['order_id' => 'KKK-261006-0001', 'side' => 'LELAKI'],
                'design' => [
                    'theme' => 'PORTRAIT',
                    'design_code' => 'CKP-001',
                    'card_image_path' => 'orders/KKK-261006-0001/LELAKI/card-image.jpg',
                ],
                'couple' => [],
                'parents' => [],
                'event' => [],
            ],
        ]);

        $row = app(BuildPhotoshopAutoMergeRowService::class)->build($mergeJob, 100);

        $this->assertSame(
            storage_path('app/private').DIRECTORY_SEPARATOR.'orders/KKK-261006-0001/LELAKI/card-image.jpg',
            $row['gambar']
        );
    }

    public function test_side_aware_contract_requires_majlis_for_photoshop_runtime(): void
    {
        $this->assertContains('majlis', PhotoshopAutoMergeContractV1::HEADERS);
        $this->assertContains('majlis', PhotoshopAutoMergeContractV1::JSX_CONSUMED_HEADERS);
        $this->assertContains('majlis', PhotoshopAutoMergeContractV1::JSX_REQUIRED_HEADERS);
        $this->assertNotContains('majlis', PhotoshopAutoMergeContractV1::COMPATIBILITY_ONLY_HEADERS);
        $this->assertContains('gambar', PhotoshopAutoMergeContractV1::JSX_CONSUMED_HEADERS);
        $this->assertNotContains('gambar', PhotoshopAutoMergeContractV1::COMPATIBILITY_ONLY_HEADERS);
    }

    public function test_row_builder_rejects_invalid_majlis_before_export(): void
    {
        $mergeJob = new MergeJob([
            'job_id' => 'KKK-260911-9999-X',
            'side' => 'UNKNOWN',
            'canonical_payload' => [
                'source' => [
                    'order_id' => 'KKK-260911-9999',
                    'side' => 'UNKNOWN',
                ],
                'design' => [
                    'theme' => 'Songket',
                    'design_code' => 'CKS-218',
                ],
                'couple' => [],
                'parents' => [],
                'event' => [],
            ],
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('invalid majlis/side');

        app(BuildPhotoshopAutoMergeRowService::class)->build($mergeJob, 500);
    }
}
