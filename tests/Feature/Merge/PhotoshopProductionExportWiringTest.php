<?php

namespace Tests\Feature\Merge;

use App\Contracts\Photoshop\CardQuantityProviderContract;
use App\Models\MergeJob;
use App\Services\Merge\GenerateMergeJobsForOrderService;
use App\Services\Orders\ConfirmOrderDetailsService;
use App\Services\Orders\CreateOrderService;
use App\Services\Orders\SaveOrderDraftService;
use App\Services\Photoshop\ExportPhotoshopAutoMergeCsvService;
use App\Services\Photoshop\GeneratePhotoshopCsvForOrderService;
use App\Services\Photoshop\UnresolvedCardQuantityProvider;
use Database\Seeders\KkkPackagePriceCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class PhotoshopProductionExportWiringTest extends TestCase
{
    use RefreshDatabase;

    public function test_unresolved_quantity_provider_blocks_production_export(): void
    {
        $order = $this->confirmedOrder(1, 'LELAKI');

        app(GenerateMergeJobsForOrderService::class)->generate($order);

        $service = new GeneratePhotoshopCsvForOrderService(
            app(ExportPhotoshopAutoMergeCsvService::class),
            app(UnresolvedCardQuantityProvider::class),
        );

        $this->expectException(RuntimeException::class);

        $service->generate(
            $order->fresh(),
            storage_path('framework/testing/photoshop-blocked.csv'),
        );
    }

    public function test_one_package_exports_exactly_one_data_row_when_quantity_provider_is_available(): void
    {
        $order = $this->confirmedOrder(1, 'PEREMPUAN');

        app(GenerateMergeJobsForOrderService::class)->generate($order);

        $service = $this->serviceWithQuantity(200);

        $path = storage_path('framework/testing/photoshop-1-package.csv');
        @unlink($path);

        $service->generate($order->fresh(), $path);

        $rows = $this->readCsv($path);

        $this->assertCount(2, $rows); // header + 1 data row
        $this->assertCount(33, $rows[0]);
        $this->assertSame('200', $rows[1][1]);
        $this->assertSame('PEREMPUAN', $rows[1][5]);
        $mealTimeColumn = array_search('masajamuanmakan', $rows[0], true);
        $this->assertNotFalse($mealTimeColumn);
        $this->assertSame('12:00 PM - 4:00 PM', $rows[1][$mealTimeColumn]);
    }

    public function test_two_package_exports_two_independent_rows_without_overwrite(): void
    {
        $order = $this->confirmedOrder(2);

        app(GenerateMergeJobsForOrderService::class)->generate($order);

        $service = $this->serviceWithQuantityResolver(
            fn (MergeJob $job) => $job->side === 'LELAKI' ? 300 : 500
        );

        $path = storage_path('framework/testing/photoshop-2-package.csv');
        @unlink($path);

        $service->generate($order->fresh(), $path);

        $rows = $this->readCsv($path);

        $this->assertCount(3, $rows); // header + L + P with embedded Cek Hantaran
        $this->assertCount(33, $rows[0]);

        $data = collect(array_slice($rows, 1))
            ->mapWithKeys(fn ($row) => [$row[5] => $row]);

        $this->assertSame(['LELAKI', 'PEREMPUAN'], $data->keys()->sort()->values()->all());
        $this->assertSame('300', $data['LELAKI'][1]);
        $this->assertSame('500', $data['PEREMPUAN'][1]);
        $mockup = $data->first(fn ($row): bool => $row[30] === 'CEK_HANTARAN');
        $this->assertSame('10 DINAR EMAS', $mockup[29]);

        $this->assertNotSame(
            $data['LELAKI'][3],
            $data['PEREMPUAN'][3],
            'Two package sides should preserve independent design codes in the CSV.'
        );
    }

    public function test_export_rejects_order_when_merge_job_count_does_not_match_package_count(): void
    {
        $order = $this->confirmedOrder(2);

        // Deliberately do not generate merge jobs.

        $service = $this->serviceWithQuantity(200);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('expected 2 merge job(s), but 0 exist');

        $service->generate(
            $order,
            storage_path('framework/testing/photoshop-invalid-count.csv'),
        );
    }

    public function test_two_package_export_rejects_missing_jumlah_hantaran_instead_of_silently_omitting_mockup(): void
    {
        $order = $this->confirmedOrder(2);
        app(GenerateMergeJobsForOrderService::class)->generate($order);
        $order->update(['jumlah_hantaran' => null]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('requires a gift amount');

        $this->serviceWithQuantity(200)->generate(
            $order->fresh(),
            storage_path('framework/testing/photoshop-missing-hantaran.csv'),
        );
    }

    #[TestWith([1, 'RYL261130-001', 'RYL261130-001'])]
    #[TestWith([2, 'RYL261130-001', 'RYL261130-001'])]
    #[TestWith([2, 'RYC261130-001', 'RYL261130-001'])]
    #[TestWith([2, 'DRS261130-001', 'DRS261130-001'])]
    #[TestWith([1, null, null])]
    #[TestWith([2, null, null])]
    public function test_export_uses_current_invoice_reference_without_changing_existing_merge_jobs(
        int $packageCount,
        ?string $customerReference,
        ?string $expectedReference,
    ): void {
        $order = $this->confirmedOrder($packageCount, $packageCount === 1 ? 'PEREMPUAN' : null);
        app(GenerateMergeJobsForOrderService::class)->generate($order);
        $originalJobs = $order->mergeJobs()->get()->map(fn (MergeJob $job): array => [
            'job_id' => $job->job_id,
            'canonical_payload' => $job->canonical_payload,
        ])->all();
        $order->update(['customer_reference' => $customerReference]);
        $reference = $expectedReference ?? $order->order_id;
        $path = storage_path('framework/testing/photoshop-invoice-reference.csv');

        $this->serviceWithQuantity(200)->generate($order->fresh(), $path);

        $rows = $this->readCsv($path);
        $headers = array_shift($rows);
        foreach ($rows as $row) {
            $data = array_combine($headers, $row);
            $this->assertSame($reference, $data['noinvoice']);
            if ($packageCount === 2) {
                $suffix = match ($data['majlis']) {
                    'LELAKI' => '-L',
                    'PEREMPUAN' => '-P',
                    'CEK_HANTARAN' => '-CH',
                };
                $this->assertSame($reference.$suffix, $data['output_id']);
            }
        }
        $this->assertSame($originalJobs, $order->mergeJobs()->get()->map(fn (MergeJob $job): array => [
            'job_id' => $job->job_id,
            'canonical_payload' => $job->canonical_payload,
        ])->all());
    }

    private function serviceWithQuantity(int $quantity): GeneratePhotoshopCsvForOrderService
    {
        return $this->serviceWithQuantityResolver(
            fn (MergeJob $job) => $quantity
        );
    }

    private function serviceWithQuantityResolver(callable $resolver): GeneratePhotoshopCsvForOrderService
    {
        $provider = new class($resolver) implements CardQuantityProviderContract
        {
            public function __construct(private $resolver) {}

            public function quantityFor(MergeJob $mergeJob): int
            {
                return (int) ($this->resolver)($mergeJob);
            }
        };

        return new GeneratePhotoshopCsvForOrderService(
            app(ExportPhotoshopAutoMergeCsvService::class),
            $provider,
        );
    }

    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'rb');

        $bom = fread($handle, 3);

        if ($bom !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        $rows = [];

        while (($row = fgetcsv($handle)) !== false) {
            $rows[] = $row;
        }

        fclose($handle);

        return $rows;
    }

    private function confirmedOrder(int $packageCount, ?string $singleSide = null)
    {
        $this->seed(KkkPackagePriceCatalogSeeder::class);
        $create = [
            'package_count' => $packageCount,
            'package_type' => 'PUTERI_MANIS',
            'customer_name' => 'Photoshop Stage 3C',
        ];

        if ($packageCount === 1) {
            $create['side'] = $singleSide;
        }

        $order = app(CreateOrderService::class)->create($create);

        $sides = [];

        foreach ($order->packageSides()->get() as $side) {
            $isLelaki = $side->side === 'LELAKI';

            $sides[$side->side] = [
                'card_quantity' => $packageCount === 1 ? 200 : 100,
                'design' => [
                    'theme' => $isLelaki ? 'SONGKET' : 'ISLAMIC',
                    'design_code' => $isLelaki ? 'CKS-209' : 'CKI-820',
                ],
                'parents' => [
                    'father_name' => $isLelaki ? 'Ali Bin Abu' : 'Zamri Bin Sulong',
                    'mother_name' => $isLelaki ? 'Aminah Binti Minah' : 'Neszlipah Binti Mohamed',
                ],
                'event' => [
                    'day_name' => 'Sabtu',
                    'event_date' => '2026-12-26',
                    'hijri_date' => '16 REJAB 1448H',
                    'meal_time' => '12:00',
                    'meal_end_time' => '16:00',
                    'bersanding_time' => '12.00 PM',
                    'venue_name' => 'Dewan Test',
                    'full_address' => $isLelaki ? 'Alamat Lelaki' : 'Alamat Perempuan',
                    'google_maps_url' => 'https://maps.app.goo.gl/example',
                    'contacts' => [
                        1 => ['contact_name' => 'Contact 1', 'contact_phone' => '0111111111'],
                        2 => ['contact_name' => 'Contact 2', 'contact_phone' => '0122222222'],
                        3 => ['contact_name' => 'Contact 3', 'contact_phone' => '0133333333'],
                    ],
                ],
            ];
        }

        app(SaveOrderDraftService::class)->save($order, [
            'card_quantity' => 200,
            ...($packageCount === 2 ? ['jumlah_hantaran' => '10 dinar emas'] : []),
            'couple' => [
                'groom_name' => 'Muhammad Syafiq',
                'groom_abbreviation' => 'Syafiq',
                'bride_name' => 'Nur Awanis',
                'bride_abbreviation' => 'Awanis',
            ],
            'sides' => $sides,
            'fulfilment' => ['method' => 'PICKUP'],
        ]);

        return app(ConfirmOrderDetailsService::class)->confirm($order->fresh());
    }
}
