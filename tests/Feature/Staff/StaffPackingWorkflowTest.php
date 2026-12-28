<?php

namespace Tests\Feature\Staff;

use App\Models\PackingJob;
use App\Models\User;
use App\Services\Design\ApproveArtworkService;
use App\Services\Design\CreateArtworkVersionService;
use App\Services\Design\InitializeDesignJobsForOrderService;
use App\Services\Design\MarkDesignReadyService;
use App\Services\Design\StartDesignJobService;
use App\Services\Merge\GenerateMergeJobsForOrderService;
use App\Services\Orders\ConfirmOrderDetailsService;
use App\Services\Orders\CreateOrderService;
use App\Services\Orders\SaveOrderDraftService;
use App\Services\Packing\AssignPackingJobService;
use App\Services\Packing\BuildPackingChecklistService;
use App\Services\Packing\InitializePackingJobForOrderService;
use App\Services\Payments\CreateBalancePaymentService;
use App\Services\Payments\HandlePaymentCallbackService;
use App\Services\Printing\InitializePrintJobsForOrderService;
use App\Services\Printing\MarkPrintJobPrintedService;
use App\Services\Printing\StartPrintingService;
use App\Services\Printing\SyncOrderPrintStatusService;
use Database\Seeders\KkkPackagePriceCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StaffPackingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_assigned_operation_management_staff_can_start_packing(): void
    {
        $admin = $this->admin();
        $operationManagement = $this->staff(User::ROLE_OM);

        [$order, $job] = $this->packingJob();

        app(AssignPackingJobService::class)
            ->assign($job, $operationManagement, $admin);

        $response = $this->actingAs($operationManagement)->post(
            route('staff.packing-jobs.start', $job), $this->prePackingChecks($job)
        );

        $response->assertRedirect();

        $job->refresh();

        $this->assertSame('PACKING', $job->status);
        $this->assertNotNull($job->started_at);

        $event = $job->events()
            ->where('event_type', 'PACKING_STARTED')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($operationManagement->id, $event->actor_user_id);
        $this->assertSame('READY_FOR_PACKING', $event->from_status);
        $this->assertSame('PACKING', $event->to_status);
    }

    public function test_operation_management_cannot_start_a_packing_job_claimed_by_another_manager(): void
    {
        $admin = $this->admin();
        $operationManagement = $this->staff(User::ROLE_OM);
        $assignedOperationManagementStaff = $this->staff(User::ROLE_OM);

        [, $job] = $this->packingJob();

        app(AssignPackingJobService::class)
            ->assign($job, $assignedOperationManagementStaff, $admin);

        $this->actingAs($operationManagement)
            ->post(route('staff.packing-jobs.start', $job), $this->prePackingChecks($job))
            ->assertNotFound();

        $job->refresh();

        $this->assertSame('READY_FOR_PACKING', $job->status);
        $this->assertDatabaseMissing('packing_job_events', [
            'packing_job_id' => $job->id,
            'event_type' => 'PACKING_STARTED',
            'actor_user_id' => $operationManagement->id,
        ]);
    }

    public function test_assigned_operation_management_staff_can_verify_item(): void
    {
        $admin = $this->admin();
        $operationManagement = $this->staff(User::ROLE_OM);

        [, $job] = $this->packingJob();

        app(AssignPackingJobService::class)
            ->assign($job, $operationManagement, $admin);

        $this->actingAs($operationManagement)->post(
            route('staff.packing-jobs.start', $job), $this->prePackingChecks($job)
        );

        $item = $job->items()->firstOrFail();

        $response = $this->actingAs($operationManagement)->post(
            route('staff.packing-jobs.items.verify', [
                'packingJob' => $job,
                'packingItem' => $item,
            ])
        );

        $response->assertRedirect();

        $item->refresh();

        $this->assertTrue($item->verified_present);
        $this->assertNotNull($item->verified_at);

        $event = $job->events()
            ->where('event_type', 'PACKING_ITEM_VERIFIED')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($operationManagement->id, $event->actor_user_id);
        $this->assertSame(
            $item->id,
            $event->metadata['packing_job_item_id']
        );
        $this->assertSame(
            $item->print_job_id,
            $event->metadata['print_job_id']
        );
    }

    public function test_packing_cannot_complete_before_all_items_are_verified(): void
    {
        $admin = $this->admin();
        $operationManagement = $this->staff(User::ROLE_OM);

        [$order, $job] = $this->packingJob(2);

        app(AssignPackingJobService::class)
            ->assign($job, $operationManagement, $admin);

        $this->actingAs($operationManagement)->post(
            route('staff.packing-jobs.start', $job), $this->prePackingChecks($job)
        );

        $firstItem = $job->items()
            ->orderBy('id')
            ->firstOrFail();

        $this->actingAs($operationManagement)->post(
            route('staff.packing-jobs.items.verify', [
                'packingJob' => $job,
                'packingItem' => $firstItem,
            ])
        );

        $response = $this->actingAs($operationManagement)->post(
            route('staff.packing-jobs.mark-packed', $job),
            [
                'packing_proof' => UploadedFile::fake()->image('packing.jpg'),
            ]
        );

        $response->assertRedirect();
        $response->assertSessionHasErrors('packing_job');

        $this->assertSame('PACKING', $job->fresh()->status);
        $this->assertSame('PRINTED', $order->fresh()->status);
        $this->assertNull($job->fresh()->packed_at);
    }

    public function test_one_package_order_becomes_packed_after_item_verified(): void
    {
        $admin = $this->admin();
        $operationManagement = $this->staff(User::ROLE_OM);

        [$order, $job] = $this->packingJob();

        app(AssignPackingJobService::class)
            ->assign($job, $operationManagement, $admin);

        $this->actingAs($operationManagement)->post(
            route('staff.packing-jobs.start', $job), $this->prePackingChecks($job)
        );

        $item = $job->items()->firstOrFail();

        $this->actingAs($operationManagement)->post(
            route('staff.packing-jobs.items.verify', [
                'packingJob' => $job,
                'packingItem' => $item,
            ])
        );

        $response = $this->actingAs($operationManagement)->post(
            route('staff.packing-jobs.mark-packed', $job),
            [
                'packing_proof' => UploadedFile::fake()->image('packing.jpg'),
            ]
        );

        $response->assertRedirect();

        $job->refresh();
        $order->refresh();

        $this->assertSame('PACKED', $job->status);
        $this->assertNotNull($job->packed_at);
        $this->assertNotNull($job->proof_storage_path);
        $this->assertSame('packing.jpg', $job->proof_original_name);
        $this->assertSame('READY_FOR_PICKUP', $order->status);

        $this->actingAs($operationManagement, 'staff')
            ->get(route('staff.packing-jobs.proof.show', $job))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');

        $this->assertDatabaseHas('fulfilment_jobs', [
            'order_id' => $order->id,
            'method' => 'PICKUP',
            'status' => 'READY',
        ]);

        $event = $job->events()
            ->where('event_type', 'PACKING_COMPLETED')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($operationManagement->id, $event->actor_user_id);
        $this->assertSame('PACKING', $event->from_status);
        $this->assertSame('PACKED', $event->to_status);
        $this->assertSame(
            1,
            $event->metadata['verified_item_count']
        );
    }

    public function test_two_package_order_becomes_packed_only_after_both_items_verified(): void
    {
        $admin = $this->admin();
        $operationManagement = $this->staff(User::ROLE_OM);

        [$order, $job] = $this->packingJob(2);

        app(AssignPackingJobService::class)
            ->assign($job, $operationManagement, $admin);

        $this->actingAs($operationManagement)->post(
            route('staff.packing-jobs.start', $job), $this->prePackingChecks($job)
        );

        $items = $job->items()
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $items);

        $this->assertEqualsCanonicalizing(
            ['LELAKI', 'PEREMPUAN'],
            $items->pluck('side')->all()
        );

        foreach ($items as $item) {
            $this->actingAs($operationManagement)->post(
                route('staff.packing-jobs.items.verify', [
                    'packingJob' => $job,
                    'packingItem' => $item,
                ])
            );
        }

        $this->actingAs($operationManagement)
            ->post(
                route('staff.packing-jobs.mark-packed', $job),
                [
                    'packing_proof' => UploadedFile::fake()->image('packing.jpg'),
                ]
            )
            ->assertRedirect();

        $job->refresh();
        $order->refresh();

        $this->assertSame('PACKED', $job->status);
        $this->assertSame('READY_FOR_PICKUP', $order->status);

        $this->assertTrue(
            $job->items()->get()->every(
                fn ($item) => $item->verified_present
            )
        );

        $event = $job->events()
            ->where('event_type', 'PACKING_COMPLETED')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(
            2,
            $event->metadata['verified_item_count']
        );
    }

    public function test_one_package_courier_order_can_be_completed_by_assigned_operation_management_staff(): void
    {
        Storage::fake('local');

        $admin = $this->admin();
        $operationManagement = $this->staff(User::ROLE_OM);

        [$order, $job] = $this->packingJob(
            1,
            'Courier One Package Test',
            'COURIER'
        );

        app(AssignPackingJobService::class)
            ->assign($job, $operationManagement, $admin);

        $this->actingAs($operationManagement)
            ->post(route('staff.packing-jobs.start', $job), $this->prePackingChecks($job))
            ->assertRedirect();

        $item = $job->items()->firstOrFail();

        $this->actingAs($operationManagement)
            ->post(
                route('staff.packing-jobs.items.verify', [
                    'packingJob' => $job,
                    'packingItem' => $item,
                ])
            )
            ->assertRedirect();

        /*
        * COURIER:
        * Packing completion itself does not require the final
        * courier proof/tracking information.
        */
        $this->actingAs($operationManagement)
            ->post(
                route('staff.packing-jobs.mark-packed', $job)
            )
            ->assertRedirect();

        $job->refresh();
        $order->refresh();

        $this->assertSame('PACKED', $job->status);
        $this->assertSame('PACKED', $order->status);
        $this->assertNull($job->proof_storage_path);

        $fulfilmentJob = $order->fulfilmentJob()
            ->firstOrFail();

        $this->assertSame('COURIER', $fulfilmentJob->method);
        $this->assertSame('READY', $fulfilmentJob->status);
        $this->assertNull($fulfilmentJob->tracking_number);
        $this->assertNull($fulfilmentJob->shipped_at);
        $this->assertNull($fulfilmentJob->delivered_at);

        /*
        * Courier has arrived and parcel is handed over.
        * Staff records final parcel/label proof + tracking,
        * then explicitly marks COMPLETE.
        */
        $response = $this->actingAs($operationManagement)->post(
            route('staff.packing-jobs.complete-courier', $job),
            [
                'packing_proof' => UploadedFile::fake()->image('parcel-with-label.jpg'),
                'courier_provider' => 'Pos Laju',
                'tracking_number' => 'PL123456789MY',
                'complete' => '1',
            ]
        );

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $job->refresh();
        $order->refresh();
        $fulfilmentJob->refresh();

        $this->assertSame('PACKED', $job->status);
        $this->assertSame('COMPLETED', $fulfilmentJob->status);
        $this->assertSame('COMPLETED', $order->status);

        $this->get(route('staff.orders.show', $order->order_id))
            ->assertDontSee('Confirm Courier Handover');
        $this->post(route('public.orders.progress.lookup'), [
            'order_id' => $order->order_id,
            'customer_phone' => $order->customer_phone,
        ])
            ->assertSee('100%')
            ->assertSee('Order Complete');

        $this->assertSame(
            'Pos Laju',
            $fulfilmentJob->courier_provider
        );

        $this->assertSame(
            'PL123456789MY',
            $fulfilmentJob->tracking_number
        );

        $this->assertNotNull($fulfilmentJob->shipped_at);
        $this->assertNull($fulfilmentJob->delivered_at);

        $this->assertNotNull($job->proof_storage_path);

        Storage::disk('local')->assertExists(
            $job->proof_storage_path
        );

        $this->assertSame(
            'parcel-with-label.jpg',
            $job->proof_original_name
        );

        $event = $fulfilmentJob->events()
            ->where('event_type', 'COURIER_COMPLETED')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($operationManagement->id, $event->actor_user_id);
        $this->assertSame('READY', $event->from_status);
        $this->assertSame('COMPLETED', $event->to_status);

        $this->assertSame(
            'Pos Laju',
            $event->metadata['courier_provider']
        );

        $this->assertSame(
            'PL123456789MY',
            $event->metadata['tracking_number']
        );

        $this->assertSame(
            $job->proof_storage_path,
            $event->metadata['packing_proof_storage_path']
        );

        /*
        * One business order must still have exactly
        * one fulfilment job.
        */
        $this->assertSame(
            1,
            $order->fulfilmentJob()->count()
        );
    }

    public function test_operation_management_cannot_start_a_job_claimed_by_another_manager(): void
    {
        $admin = $this->admin();
        $assigned = $this->staff(User::ROLE_OM);
        $other = $this->staff(User::ROLE_OM);

        [, $job] = $this->packingJob();

        app(AssignPackingJobService::class)
            ->assign($job, $assigned, $admin);

        $this->actingAs($other, 'staff')
            ->post(route('staff.packing-jobs.start', $job), $this->prePackingChecks($job))
            ->assertNotFound();

        $this->assertSame('READY_FOR_PACKING', $job->fresh()->status);
    }

    public function test_admin_cannot_operate_job_assigned_to_operation_management_staff(): void
    {
        $admin = $this->admin();
        $operationManagement = $this->staff(User::ROLE_OM);

        [, $job] = $this->packingJob();

        app(AssignPackingJobService::class)
            ->assign($job, $operationManagement, $admin);

        $this->actingAs($admin, 'staff')
            ->post(route('staff.packing-jobs.start', $job), $this->prePackingChecks($job))
            ->assertNotFound();

        $this->assertSame(
            'READY_FOR_PACKING',
            $job->fresh()->status
        );
    }

    public function test_item_from_another_packing_job_cannot_be_verified_through_wrong_job(): void
    {
        $admin = $this->admin();
        $operationManagement = $this->staff(User::ROLE_OM);

        [, $firstJob] = $this->packingJob(
            1,
            'Packing Cross Job A'
        );

        [, $secondJob] = $this->packingJob(
            1,
            'Packing Cross Job B'
        );

        app(AssignPackingJobService::class)
            ->assign($firstJob, $operationManagement, $admin);

        app(AssignPackingJobService::class)
            ->assign($secondJob, $operationManagement, $admin);

        $this->actingAs($operationManagement)->post(
            route('staff.packing-jobs.start', $firstJob), $this->prePackingChecks($firstJob)
        );

        $this->actingAs($operationManagement)->post(
            route('staff.packing-jobs.start', $secondJob), $this->prePackingChecks($secondJob)
        );

        $foreignItem = $secondJob->items()
            ->firstOrFail();

        $this->actingAs($operationManagement)
            ->post(
                route('staff.packing-jobs.items.verify', [
                    'packingJob' => $firstJob,
                    'packingItem' => $foreignItem,
                ])
            )
            ->assertNotFound();

        $this->assertFalse(
            $foreignItem->fresh()->verified_present
        );
    }

    public function test_item_cannot_be_verified_before_packing_has_started(): void
    {
        $admin = $this->admin();
        $operationManagement = $this->staff(User::ROLE_OM);

        [, $job] = $this->packingJob();

        app(AssignPackingJobService::class)
            ->assign($job, $operationManagement, $admin);

        $item = $job->items()->firstOrFail();

        $response = $this->actingAs($operationManagement)->post(
            route('staff.packing-jobs.items.verify', [
                'packingJob' => $job,
                'packingItem' => $item,
            ])
        );

        $response->assertRedirect();
        $response->assertSessionHasErrors('packing_job');

        $this->assertFalse(
            $item->fresh()->verified_present
        );

        $this->assertSame(
            'READY_FOR_PACKING',
            $job->fresh()->status
        );
    }

    private function admin(): User
    {
        return $this->staff(User::ROLE_ADMIN);
    }

    private function staff(string $role): User
    {
        return User::factory()->create([
            'role' => $role,
            'is_active' => true,
        ]);
    }

    /** @return array{packing_checks: array<string, string>} */
    private function prePackingChecks(PackingJob $job): array
    {
        $items = app(BuildPackingChecklistService::class)->build($job->order);

        return ['packing_checks' => array_fill_keys(array_column($items, 'key'), '1')];
    }

    private function packingJob(
        int $packageCount = 1,
        string $customerName = 'Staff Packing Workflow Test',
        string $fulfilmentMethod = 'PICKUP'
    ): array {
        $order = $this->printedOrder(
            $packageCount,
            $customerName,
            $fulfilmentMethod
        );

        $job = app(InitializePackingJobForOrderService::class)
            ->initialize($order);

        return [$order->fresh(), $job];
    }

    private function printedOrder(
        int $packageCount = 1,
        string $customerName = 'Staff Packing Workflow Test',
        string $fulfilmentMethod = 'PICKUP'
    ) {
        $order = $this->paidOrder(
            $packageCount,
            $customerName,
            $fulfilmentMethod
        );

        $printJobs = app(InitializePrintJobsForOrderService::class)
            ->initialize($order);

        foreach ($printJobs as $printJob) {
            $printJob = app(StartPrintingService::class)
                ->start($printJob);

            app(MarkPrintJobPrintedService::class)
                ->markPrinted($printJob);
        }

        app(SyncOrderPrintStatusService::class)
            ->sync($order->fresh());

        return $order->fresh();
    }

    private function paidOrder(
        int $packageCount,
        string $customerName,
        string $fulfilmentMethod = 'PICKUP'
    ) {
        $order = $this->approvedOrder(
            $packageCount,
            $customerName,
            $fulfilmentMethod
        );

        $payment = app(CreateBalancePaymentService::class)
            ->create(
                $order->fresh(),
                $packageCount === 1 ? '250.00' : '500.00'
            );

        $payment->update([
            'provider' => 'TEST',
            'provider_reference' => 'STAFF-PACK-'.$payment->id,
        ]);

        app(HandlePaymentCallbackService::class)->handle([
            'provider' => 'TEST',
            'provider_reference' => $payment->provider_reference,
            'provider_event_id' => 'STAFF-PACK-EVENT-'.$payment->id,
            'status' => 'PAID',
        ]);

        return $order->fresh();
    }

    private function approvedOrder(
        int $packageCount,
        string $customerName,
        string $fulfilmentMethod = 'PICKUP'
    ) {
        $order = $this->confirmedOrder(
            $packageCount,
            $customerName,
            $fulfilmentMethod
        );

        User::factory()->create([
            'role' => User::ROLE_DESIGNER,
            'is_active' => true,
            'is_design_lead' => true,
        ]);

        User::factory()->create([
            'role' => User::ROLE_PRODUCTION,
            'is_active' => true,
            'is_primary_production' => true,
        ]);

        app(GenerateMergeJobsForOrderService::class)
            ->generate($order);

        $designJobs =
            app(InitializeDesignJobsForOrderService::class)
                ->initialize($order->fresh());

        foreach ($designJobs as $designJob) {
            $designJob = app(StartDesignJobService::class)
                ->start($designJob);

            app(CreateArtworkVersionService::class)->create(
                $designJob,
                [
                    'storage_path' => "artworks/{$designJob->side}/v1.pdf",
                    'preview_storage_path' => "artworks/{$designJob->side}/v1-preview.png",
                    'original_filename' => "{$designJob->side}-v1.pdf",
                    'mime_type' => 'application/pdf',
                ]
            );

            $designJob = app(MarkDesignReadyService::class)
                ->markReady($designJob->fresh());

            app(ApproveArtworkService::class)
                ->approve($designJob);
        }

        $order->update([
            'status' => 'DESIGN_APPROVED',
        ]);

        return $order->fresh();
    }

    private function confirmedOrder(
        int $packageCount,
        string $customerName,
        string $fulfilmentMethod = 'PICKUP'
    ) {
        $this->seed(KkkPackagePriceCatalogSeeder::class);

        $order = app(CreateOrderService::class)->create([
            'package_count' => $packageCount,
            'package_type' => 'PUTERI_MANIS',
            'side' => $packageCount === 1 ? 'LELAKI' : null,
            'customer_name' => $customerName,
        ]);

        $sides = [
            'LELAKI' => $this->sidePayload(
                'L101',
                'Bapa Lelaki',
                'Ibu Lelaki',
                'Dewan Lelaki'
            ),
        ];

        if ($packageCount === 2) {
            $sides['PEREMPUAN'] = $this->sidePayload(
                'P101',
                'Bapa Perempuan',
                'Ibu Perempuan',
                'Dewan Perempuan'
            );
        }

        foreach ($sides as $side => $payload) {
            $sides[$side]['card_quantity'] = $packageCount === 1 ? 200 : 100;
        }

        $fulfilment = [
            'method' => $fulfilmentMethod,
        ];

        if ($fulfilmentMethod === 'COURIER') {
            $fulfilment += [
                'recipient_name' => $customerName,
                'recipient_phone' => '0123456789',
                'shipping_address' => 'No. 1, Jalan Test, 70000 Seremban, Negeri Sembilan',
            ];
        }

        app(SaveOrderDraftService::class)->save($order, [
            'card_quantity' => 200,
            ...($packageCount === 2 ? ['jumlah_hantaran' => 'RM 8,000.00'] : []),
            'couple' => [
                'groom_name' => 'Muhammad Syafiq',
                'bride_name' => 'Nur Awanis',
            ],
            'sides' => $sides,
            'fulfilment' => $fulfilment,
        ]);

        return app(ConfirmOrderDetailsService::class)
            ->confirm($order->fresh());
    }

    public function test_two_package_courier_order_uses_one_business_fulfilment_and_can_be_completed(): void
    {
        Storage::fake('local');

        $admin = $this->admin();
        $operationManagement = $this->staff(User::ROLE_OM);

        [$order, $job] = $this->packingJob(
            2,
            'Courier Two Package Test',
            'COURIER'
        );

        app(AssignPackingJobService::class)
            ->assign($job, $operationManagement, $admin);

        $this->actingAs($operationManagement)
            ->post(route('staff.packing-jobs.start', $job), $this->prePackingChecks($job))
            ->assertRedirect();

        $items = $job->items()
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $items);

        $this->assertEqualsCanonicalizing(
            ['LELAKI', 'PEREMPUAN'],
            $items->pluck('side')->all()
        );

        foreach ($items as $item) {
            $this->actingAs($operationManagement)
                ->post(
                    route('staff.packing-jobs.items.verify', [
                        'packingJob' => $job,
                        'packingItem' => $item,
                    ])
                )
                ->assertRedirect();
        }

        $this->actingAs($operationManagement)
            ->post(route('staff.packing-jobs.mark-packed', $job))
            ->assertRedirect();

        $job->refresh();
        $order->refresh();

        $this->assertSame('PACKED', $job->status);
        $this->assertSame('PACKED', $order->status);
        $this->assertNull($job->proof_storage_path);

        $this->assertTrue(
            $job->items()->get()->every(
                fn ($item) => $item->verified_present
            )
        );

        /*
        * 2-package is still one business order,
        * one packing job and one courier fulfilment.
        */
        $this->assertSame(
            1,
            $order->fulfilmentJob()->count()
        );

        $fulfilmentJob = $order->fulfilmentJob()
            ->firstOrFail();

        $this->assertSame('COURIER', $fulfilmentJob->method);
        $this->assertSame('READY', $fulfilmentJob->status);
        $this->assertNull($fulfilmentJob->tracking_number);

        $response = $this->actingAs($operationManagement)->post(
            route('staff.packing-jobs.complete-courier', $job),
            [
                'packing_proof' => UploadedFile::fake()->image(
                    'two-package-parcel-with-label.jpg'
                ),
                'courier_provider' => 'Pos Laju',
                'tracking_number' => 'PL987654321MY',
                'complete' => '1',
            ]
        );

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $job->refresh();
        $order->refresh();
        $fulfilmentJob->refresh();

        $this->assertSame('PACKED', $job->status);
        $this->assertSame('COMPLETED', $fulfilmentJob->status);
        $this->assertSame('COMPLETED', $order->status);

        $this->assertSame(
            'Pos Laju',
            $fulfilmentJob->courier_provider
        );

        $this->assertSame(
            'PL987654321MY',
            $fulfilmentJob->tracking_number
        );

        $this->assertNotNull($fulfilmentJob->shipped_at);
        $this->assertNull($fulfilmentJob->delivered_at);

        $this->assertNotNull($job->proof_storage_path);

        Storage::disk('local')->assertExists(
            $job->proof_storage_path
        );

        $this->assertSame(
            'two-package-parcel-with-label.jpg',
            $job->proof_original_name
        );

        /*
        * Completion must not create another fulfilment job.
        */
        $this->assertSame(
            1,
            $order->fulfilmentJob()->count()
        );

        $event = $fulfilmentJob->events()
            ->where('event_type', 'COURIER_COMPLETED')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($operationManagement->id, $event->actor_user_id);
        $this->assertSame('READY', $event->from_status);
        $this->assertSame('COMPLETED', $event->to_status);

        $this->assertSame(
            'Pos Laju',
            $event->metadata['courier_provider']
        );

        $this->assertSame(
            'PL987654321MY',
            $event->metadata['tracking_number']
        );

        $this->assertSame(
            $job->proof_storage_path,
            $event->metadata['packing_proof_storage_path']
        );

        $this->assertSame(
            1,
            $fulfilmentJob->events()
                ->where('event_type', 'COURIER_COMPLETED')
                ->count()
        );
    }

    public function test_courier_completion_requires_proof_courier_tracking_and_explicit_complete(): void
    {
        Storage::fake('local');

        $admin = $this->admin();
        $operationManagement = $this->staff(User::ROLE_OM);

        [$order, $job] = $this->packingJob(
            1,
            'Courier Validation Test',
            'COURIER'
        );

        app(AssignPackingJobService::class)
            ->assign($job, $operationManagement, $admin);

        $this->actingAs($operationManagement)
            ->post(route('staff.packing-jobs.start', $job), $this->prePackingChecks($job))
            ->assertRedirect();

        $item = $job->items()->firstOrFail();

        $this->actingAs($operationManagement)
            ->post(
                route('staff.packing-jobs.items.verify', [
                    'packingJob' => $job,
                    'packingItem' => $item,
                ])
            )
            ->assertRedirect();

        $this->actingAs($operationManagement)
            ->post(route('staff.packing-jobs.mark-packed', $job))
            ->assertRedirect();

        $job->refresh();
        $order->refresh();

        $this->assertSame('PACKED', $job->status);
        $this->assertSame('PACKED', $order->status);
        $this->assertNull($job->proof_storage_path);

        $fulfilmentJob = $order->fulfilmentJob()
            ->firstOrFail();

        $this->assertSame('COURIER', $fulfilmentJob->method);
        $this->assertSame('READY', $fulfilmentJob->status);

        /*
        * No proof, courier provider, tracking number,
        * or explicit COMPLETE confirmation.
        */
        $response = $this->actingAs($operationManagement)->post(
            route('staff.packing-jobs.complete-courier', $job),
            []
        );

        $response->assertRedirect();

        $response->assertSessionHasErrors([
            'packing_proof',
            'courier_provider',
            'tracking_number',
            'complete',
        ]);

        $job->refresh();
        $order->refresh();
        $fulfilmentJob->refresh();

        /*
        * Failed validation must not change operational state.
        */
        $this->assertSame('PACKED', $job->status);
        $this->assertSame('PACKED', $order->status);
        $this->assertSame('READY', $fulfilmentJob->status);

        $this->assertNull($job->proof_storage_path);
        $this->assertNull($fulfilmentJob->courier_provider);
        $this->assertNull($fulfilmentJob->tracking_number);
        $this->assertNull($fulfilmentJob->shipped_at);
        $this->assertNull($fulfilmentJob->delivered_at);

        $this->assertSame(
            0,
            $fulfilmentJob->events()
                ->where('event_type', 'COURIER_COMPLETED')
                ->count()
        );
    }

    public function test_other_operation_management_staff_cannot_complete_courier_job_assigned_to_another_operation_management_staff(): void
    {
        Storage::fake('local');

        $admin = $this->admin();
        $assignedOperationManagement = $this->staff(User::ROLE_OM);
        $otherOperationManagement = $this->staff(User::ROLE_OM);

        [$order, $job] = $this->packingJob(
            1,
            'Courier Other Packing Authorization Test',
            'COURIER'
        );

        app(AssignPackingJobService::class)
            ->assign($job, $assignedOperationManagement, $admin);

        $this->actingAs($assignedOperationManagement)
            ->post(route('staff.packing-jobs.start', $job), $this->prePackingChecks($job))
            ->assertRedirect();

        $item = $job->items()->firstOrFail();

        $this->actingAs($assignedOperationManagement)
            ->post(
                route('staff.packing-jobs.items.verify', [
                    'packingJob' => $job,
                    'packingItem' => $item,
                ])
            )
            ->assertRedirect();

        $this->actingAs($assignedOperationManagement)
            ->post(route('staff.packing-jobs.mark-packed', $job))
            ->assertRedirect();

        $fulfilmentJob = $order->fulfilmentJob()
            ->firstOrFail();

        $this->assertSame('READY', $fulfilmentJob->status);

        $response = $this->actingAs($otherOperationManagement)->post(
            route('staff.packing-jobs.complete-courier', $job),
            [
                'packing_proof' => UploadedFile::fake()->image('unauthorized-proof.jpg'),
                'courier_provider' => 'Pos Laju',
                'tracking_number' => 'UNAUTHORIZED123',
                'complete' => '1',
            ]
        );

        $response->assertNotFound();

        $job->refresh();
        $order->refresh();
        $fulfilmentJob->refresh();

        $this->assertSame('PACKED', $job->status);
        $this->assertSame('PACKED', $order->status);
        $this->assertSame('READY', $fulfilmentJob->status);

        $this->assertNull($job->proof_storage_path);
        $this->assertNull($fulfilmentJob->courier_provider);
        $this->assertNull($fulfilmentJob->tracking_number);
        $this->assertNull($fulfilmentJob->shipped_at);

        $this->assertSame(
            0,
            $fulfilmentJob->events()
                ->where('event_type', 'COURIER_COMPLETED')
                ->count()
        );
    }

    public function test_operation_management_cannot_complete_courier_job_assigned_to_another_operation_management_staff(): void
    {
        Storage::fake('local');

        $admin = $this->admin();
        $assignedOperationManagement = $this->staff(User::ROLE_OM);
        $otherOperationManagement = $this->staff(User::ROLE_OM);

        [$order, $job] = $this->packingJob(
            1,
            'Courier Operation Management Authorization Test',
            'COURIER'
        );

        app(AssignPackingJobService::class)
            ->assign($job, $assignedOperationManagement, $admin);

        $this->actingAs($assignedOperationManagement)
            ->post(route('staff.packing-jobs.start', $job), $this->prePackingChecks($job))
            ->assertRedirect();

        $item = $job->items()->firstOrFail();

        $this->actingAs($assignedOperationManagement)
            ->post(
                route('staff.packing-jobs.items.verify', [
                    'packingJob' => $job,
                    'packingItem' => $item,
                ])
            )
            ->assertRedirect();

        $this->actingAs($assignedOperationManagement)
            ->post(route('staff.packing-jobs.mark-packed', $job))
            ->assertRedirect();

        $fulfilmentJob = $order->fulfilmentJob()
            ->firstOrFail();

        $this->assertSame('READY', $fulfilmentJob->status);

        /*
        * Clear the previous staff authentication before
        * testing OPERATION_MANAGEMENT as the actual actor.
        */
        $this->app['auth']->forgetGuards();

        $response = $this->actingAs($otherOperationManagement)->post(
            route('staff.packing-jobs.complete-courier', $job),
            [
                'packing_proof' => UploadedFile::fake()->image('om-proof.jpg'),
                'courier_provider' => 'Pos Laju',
                'tracking_number' => 'OM123',
                'complete' => '1',
            ]
        );

        $response->assertNotFound();

        $job->refresh();
        $order->refresh();
        $fulfilmentJob->refresh();

        $this->assertSame('PACKED', $job->status);
        $this->assertSame('PACKED', $order->status);
        $this->assertSame('READY', $fulfilmentJob->status);

        $this->assertNull($job->proof_storage_path);
        $this->assertNull($fulfilmentJob->courier_provider);
        $this->assertNull($fulfilmentJob->tracking_number);
        $this->assertNull($fulfilmentJob->shipped_at);

        $this->assertSame(
            0,
            $fulfilmentJob->events()
                ->where('event_type', 'COURIER_COMPLETED')
                ->count()
        );
    }

    public function test_operation_management_can_complete_courier_job_assigned_to_them(): void
    {
        Storage::fake('local');

        $admin = $this->admin();
        $operationManagement = $this->staff(User::ROLE_OM);

        [$order, $job] = $this->packingJob(
            1,
            'Courier OM Own Assignment Test',
            'COURIER'
        );

        app(AssignPackingJobService::class)
            ->assign($job, $operationManagement, $admin);

        $this->actingAs($operationManagement)
            ->post(route('staff.packing-jobs.start', $job), $this->prePackingChecks($job))
            ->assertRedirect();

        $item = $job->items()->firstOrFail();

        $this->actingAs($operationManagement)
            ->post(
                route('staff.packing-jobs.items.verify', [
                    'packingJob' => $job,
                    'packingItem' => $item,
                ])
            )
            ->assertRedirect();

        $this->actingAs($operationManagement)
            ->post(route('staff.packing-jobs.mark-packed', $job))
            ->assertRedirect();

        $fulfilmentJob = $order->fulfilmentJob()
            ->firstOrFail();

        $this->assertSame('READY', $fulfilmentJob->status);

        $response = $this->actingAs($operationManagement)->post(
            route('staff.packing-jobs.complete-courier', $job),
            [
                'packing_proof' => UploadedFile::fake()->image('om-own-proof.jpg'),
                'courier_provider' => 'Pos Laju',
                'tracking_number' => 'OMOWN123',
                'complete' => '1',
            ]
        );

        $response->assertRedirect();

        $job->refresh();
        $order->refresh();
        $fulfilmentJob->refresh();

        $this->assertSame('PACKED', $job->status);
        $this->assertSame('COMPLETED', $order->status);
        $this->assertSame('COMPLETED', $fulfilmentJob->status);

        $this->assertSame(
            'Pos Laju',
            $fulfilmentJob->courier_provider
        );

        $this->assertSame(
            'OMOWN123',
            $fulfilmentJob->tracking_number
        );

        $this->assertNotNull($fulfilmentJob->shipped_at);
        $this->assertNull($fulfilmentJob->delivered_at);

        $this->assertNotNull($job->proof_storage_path);

        $event = $fulfilmentJob->events()
            ->where('event_type', 'COURIER_COMPLETED')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(
            $operationManagement->id,
            $event->actor_user_id
        );

        $this->assertSame('READY', $event->from_status);
        $this->assertSame('COMPLETED', $event->to_status);

        $this->assertSame(
            'Pos Laju',
            $event->metadata['courier_provider']
        );

        $this->assertSame(
            'OMOWN123',
            $event->metadata['tracking_number']
        );

        $this->assertSame(
            $job->proof_storage_path,
            $event->metadata['packing_proof_storage_path']
        );

        $this->assertSame(
            1,
            $fulfilmentJob->events()
                ->where('event_type', 'COURIER_COMPLETED')
                ->count()
        );

        $this->assertSame(
            1,
            $order->fulfilmentJob()->count()
        );
    }

    public function test_admin_cannot_complete_courier_job_assigned_to_operation_management_staff(): void
    {
        Storage::fake('local');

        $admin = $this->admin();
        $operationManagement = $this->staff(User::ROLE_OM);

        [$order, $job] = $this->packingJob(
            1,
            'Courier Admin Authorization Test',
            'COURIER'
        );

        app(AssignPackingJobService::class)
            ->assign($job, $operationManagement, $admin);

        $this->actingAs($operationManagement)
            ->post(route('staff.packing-jobs.start', $job), $this->prePackingChecks($job))
            ->assertRedirect();

        $item = $job->items()->firstOrFail();

        $this->actingAs($operationManagement)
            ->post(
                route('staff.packing-jobs.items.verify', [
                    'packingJob' => $job,
                    'packingItem' => $item,
                ])
            )
            ->assertRedirect();

        $this->actingAs($operationManagement)
            ->post(route('staff.packing-jobs.mark-packed', $job))
            ->assertRedirect();

        $fulfilmentJob = $order->fulfilmentJob()
            ->firstOrFail();

        $this->assertSame('READY', $fulfilmentJob->status);

        $this->app['auth']->forgetGuards();

        $response = $this->actingAs($admin, 'staff')->post(
            route('staff.packing-jobs.complete-courier', $job),
            [
                'packing_proof' => UploadedFile::fake()->image('admin-proof.jpg'),
                'courier_provider' => 'Pos Laju',
                'tracking_number' => 'ADMIN123',
                'complete' => '1',
            ]
        );

        $response->assertNotFound();

        $job->refresh();
        $order->refresh();
        $fulfilmentJob->refresh();

        $this->assertSame('PACKED', $job->status);
        $this->assertSame('PACKED', $order->status);
        $this->assertSame('READY', $fulfilmentJob->status);

        $this->assertNull($job->proof_storage_path);
        $this->assertNull($fulfilmentJob->courier_provider);
        $this->assertNull($fulfilmentJob->tracking_number);
        $this->assertNull($fulfilmentJob->shipped_at);

        $this->assertSame(
            0,
            $fulfilmentJob->events()
                ->where('event_type', 'COURIER_COMPLETED')
                ->count()
        );
    }

    public function test_operation_management_sees_one_packing_upload_form_without_merge_markers(): void
    {
        $manager = $this->staff(User::ROLE_OM);
        [$order, $job] = $this->packingJob(1, 'Packing Form');
        $this->actingAs($manager, 'staff')->post(route('staff.packing-jobs.claim', $job))->assertRedirect();
        $this->actingAs($manager, 'staff')->post(route('staff.packing-jobs.start', $job), $this->prePackingChecks($job))->assertRedirect();
        $this->post(route('staff.packing-jobs.items.verify', [
            'packingJob' => $job,
            'packingItem' => $job->items()->firstOrFail(),
        ]))->assertRedirect();

        $response = $this->get(route('staff.orders.show', $order->order_id));
        $response->assertOk()
            ->assertDontSee('<<<<<<<', false)
            ->assertDontSee('>>>>>>>', false)
            ->assertSee('aria-controls="packing-proof"', false);
        $this->assertSame(1, substr_count($response->getContent(), 'id="packing-proof"'));
        $this->assertSame(1, substr_count($response->getContent(), 'Upload Proof &amp; Complete Packing') + substr_count($response->getContent(), 'Upload Proof & Complete Packing'));
    }

    public function test_packing_saves_courier_details_without_marking_parcel_shipped(): void
    {
        $admin = $this->admin();
        $operationManagement = $this->staff(User::ROLE_OM);
        [$order, $job] = $this->packingJob(1, 'Tracking During Packing', 'COURIER');
        app(AssignPackingJobService::class)->assign($job, $operationManagement, $admin);
        $this->actingAs($operationManagement)->post(route('staff.packing-jobs.start', $job), $this->prePackingChecks($job))->assertRedirect();
        $this->post(route('staff.packing-jobs.items.verify', [
            'packingJob' => $job,
            'packingItem' => $job->items()->firstOrFail(),
        ]))->assertRedirect();

        $this->post(route('staff.packing-jobs.mark-packed', $job), [
            'courier_provider' => 'Pos Laju',
        ])->assertSessionHasErrors('tracking_number');
        $this->assertSame('PACKING', $job->fresh()->status);

        $this->post(route('staff.packing-jobs.mark-packed', $job), [
            'courier_provider' => 'Pos Laju',
            'tracking_number' => 'PL001234567MY',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $fulfilment = $order->fulfilmentJob()->firstOrFail();
        $this->assertSame('Pos Laju', $fulfilment->courier_provider);
        $this->assertSame('PL001234567MY', $fulfilment->tracking_number);
        $this->assertSame('READY', $fulfilment->status);
        $this->assertNull($fulfilment->shipped_at);
        $this->get(route('staff.orders.show', $order->order_id))
            ->assertSee('Confirm Courier Handover')
            ->assertSee('value="Pos Laju"', false)
            ->assertSee('value="PL001234567MY"', false)
            ->assertSee('aria-controls="courier-packing-proof"', false);
        $this->post(route('public.orders.progress.lookup'), [
            'order_id' => $order->order_id,
            'customer_phone' => $order->customer_phone,
        ])
            ->assertSee('Pos Laju')->assertSee('PL001234567MY');
    }

    public function test_receipt_links_are_visible_to_operation_management_and_admin(): void
    {
        $admin = $this->admin();
        $operationManagement = $this->staff(User::ROLE_OM);
        [$order, $job] = $this->packingJob(1, 'Receipt Link Access', 'COURIER');
        app(AssignPackingJobService::class)->assign($job, $operationManagement, $admin);
        $payment = $order->payments()->create([
            'payment_type' => 'BOOKING_DEPOSIT',
            'provider' => 'MANUAL_QR',
            'amount' => '100.00',
            'currency' => 'MYR',
            'status' => 'PAID',
            'metadata' => ['receipt_path' => 'deposit-receipts/test.jpg'],
        ]);

        $this->actingAs($operationManagement, 'staff')->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee(route('staff.payments.receipt', $payment))
            ->assertSee('View Receipt');

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'staff')->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee(route('staff.payments.receipt', $payment));
    }

    private function sidePayload(
        string $designCode,
        string $father,
        string $mother,
        string $venue
    ): array {
        return [
            'design' => [
                'design_code' => $designCode,
            ],
            'parents' => [
                'father_name' => $father,
                'mother_name' => $mother,
            ],
            'event' => [
                'event_date' => '2026-12-20',
                'meal_time' => '12:00',
                'meal_end_time' => '16:00',
                'venue_name' => $venue,
                'full_address' => 'Alamat Test',
                'google_maps_url' => 'https://maps.app.goo.gl/example',
                'contacts' => [
                    1 => [
                        'contact_name' => 'Contact 1',
                        'contact_phone' => '0111111111',
                    ],
                    2 => [
                        'contact_name' => 'Contact 2',
                        'contact_phone' => '0122222222',
                    ],
                    3 => [
                        'contact_name' => 'Contact 3',
                        'contact_phone' => '0133333333',
                    ],
                ],
            ],
        ];
    }

    public function test_two_package_pickup_order_can_be_collected_by_assigned_operation_management_staff(): void
    {
        $admin = $this->admin();
        $operationManagement = $this->staff(User::ROLE_OM);

        [$order, $job] = $this->packingJob(
            2,
            'Pickup Two Package Test',
            'PICKUP'
        );

        app(AssignPackingJobService::class)
            ->assign($job, $operationManagement, $admin);

        $this->actingAs($operationManagement)
            ->post(route('staff.packing-jobs.start', $job), $this->prePackingChecks($job))
            ->assertRedirect();

        $items = $job->items()
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $items);

        $this->assertEqualsCanonicalizing(
            ['LELAKI', 'PEREMPUAN'],
            $items->pluck('side')->all()
        );

        foreach ($items as $item) {
            $this->actingAs($operationManagement)
                ->post(
                    route('staff.packing-jobs.items.verify', [
                        'packingJob' => $job,
                        'packingItem' => $item,
                    ])
                )
                ->assertRedirect();
        }

        $this->actingAs($operationManagement)
            ->post(
                route('staff.packing-jobs.mark-packed', $job),
                [
                    'packing_proof' => UploadedFile::fake()->image('pickup-packed.jpg'),
                ]
            )
            ->assertRedirect();

        $fulfilmentJob = $order->fulfilmentJob()
            ->firstOrFail();

        $this->assertSame('PICKUP', $fulfilmentJob->method);
        $this->assertSame('READY', $fulfilmentJob->status);

        $response = $this->actingAs($operationManagement)->post(
            route('staff.packing-jobs.collect-pickup', $job),
            [
                'completion_reference' => 'PICKUP-TWO-001',
                'complete' => '1',
            ]
        );

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $job->refresh();
        $order->refresh();
        $fulfilmentJob->refresh();

        $this->assertSame('PACKED', $job->status);
        $this->assertSame('COLLECTED', $fulfilmentJob->status);
        $this->assertSame('COMPLETED', $order->status);
        $this->assertSame(
            'PICKUP-TWO-001',
            $fulfilmentJob->completion_reference
        );
        $this->assertNotNull($fulfilmentJob->collected_at);

        $this->assertSame(
            1,
            $order->fulfilmentJob()->count()
        );

        $event = $fulfilmentJob->events()
            ->where('event_type', 'PICKUP_COLLECTED')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($operationManagement->id, $event->actor_user_id);
        $this->assertSame('READY', $event->from_status);
        $this->assertSame('COLLECTED', $event->to_status);
    }

    public function test_other_operation_management_staff_cannot_collect_pickup_assigned_to_another_operation_management_staff(): void
    {
        $admin = $this->admin();
        $assignedOperationManagement = $this->staff(User::ROLE_OM);
        $otherOperationManagement = $this->staff(User::ROLE_OM);

        [$order, $job] = $this->packingJob(
            1,
            'Pickup Authorization Test',
            'PICKUP'
        );

        app(AssignPackingJobService::class)
            ->assign($job, $assignedOperationManagement, $admin);

        $this->actingAs($assignedOperationManagement)
            ->post(route('staff.packing-jobs.start', $job), $this->prePackingChecks($job))
            ->assertRedirect();

        $item = $job->items()->firstOrFail();

        $this->actingAs($assignedOperationManagement)
            ->post(
                route('staff.packing-jobs.items.verify', [
                    'packingJob' => $job,
                    'packingItem' => $item,
                ])
            )
            ->assertRedirect();

        $this->actingAs($assignedOperationManagement)
            ->post(
                route('staff.packing-jobs.mark-packed', $job),
                [
                    'packing_proof' => UploadedFile::fake()->image('pickup-packed.jpg'),
                ]
            )
            ->assertRedirect();

        $fulfilmentJob = $order->fulfilmentJob()
            ->firstOrFail();

        $this->assertSame('READY', $fulfilmentJob->status);

        $this->app['auth']->forgetGuards();

        $response = $this->actingAs($otherOperationManagement)->post(
            route('staff.packing-jobs.collect-pickup', $job),
            [
                'completion_reference' => 'UNAUTHORIZED-PICKUP',
                'complete' => '1',
            ]
        );

        $response->assertNotFound();

        $order->refresh();
        $fulfilmentJob->refresh();

        $this->assertSame('READY_FOR_PICKUP', $order->status);
        $this->assertSame('READY', $fulfilmentJob->status);
        $this->assertNull($fulfilmentJob->completion_reference);
        $this->assertNull($fulfilmentJob->collected_at);

        $this->assertSame(
            0,
            $fulfilmentJob->events()
                ->where('event_type', 'PICKUP_COLLECTED')
                ->count()
        );
    }

    public function test_operation_management_cannot_collect_pickup_job_assigned_to_another_operation_management_staff(): void
    {
        $admin = $this->admin();
        $assignedOperationManagement = $this->staff(User::ROLE_OM);
        $otherOperationManagement = $this->staff(User::ROLE_OM);

        [$order, $job] = $this->packingJob(
            1,
            'Pickup Operation Management Authorization Test',
            'PICKUP'
        );

        app(AssignPackingJobService::class)
            ->assign($job, $assignedOperationManagement, $admin);

        $this->actingAs($assignedOperationManagement)
            ->post(route('staff.packing-jobs.start', $job), $this->prePackingChecks($job))
            ->assertRedirect();

        $item = $job->items()->firstOrFail();

        $this->actingAs($assignedOperationManagement)
            ->post(
                route('staff.packing-jobs.items.verify', [
                    'packingJob' => $job,
                    'packingItem' => $item,
                ])
            )
            ->assertRedirect();

        $this->actingAs($assignedOperationManagement)
            ->post(
                route('staff.packing-jobs.mark-packed', $job),
                [
                    'packing_proof' => UploadedFile::fake()->image('pickup-om-denied.jpg'),
                ]
            )
            ->assertRedirect();

        $fulfilmentJob = $order->fulfilmentJob()
            ->firstOrFail();

        $this->assertSame('READY', $fulfilmentJob->status);

        $this->app['auth']->forgetGuards();

        $response = $this->actingAs($otherOperationManagement)->post(
            route('staff.packing-jobs.collect-pickup', $job),
            [
                'completion_reference' => 'OM-UNAUTHORIZED-PICKUP',
                'complete' => '1',
            ]
        );

        $response->assertNotFound();

        $job->refresh();
        $order->refresh();
        $fulfilmentJob->refresh();

        $this->assertSame('PACKED', $job->status);
        $this->assertSame('READY_FOR_PICKUP', $order->status);
        $this->assertSame('READY', $fulfilmentJob->status);
        $this->assertNull($fulfilmentJob->completion_reference);
        $this->assertNull($fulfilmentJob->collected_at);

        $this->assertSame(
            0,
            $fulfilmentJob->events()
                ->where('event_type', 'PICKUP_COLLECTED')
                ->count()
        );
    }

    public function test_operation_management_can_collect_pickup_job_assigned_to_them(): void
    {
        $admin = $this->admin();
        $operationManagement = $this->staff(User::ROLE_OM);

        [$order, $job] = $this->packingJob(
            1,
            'Pickup OM Own Assignment Test',
            'PICKUP'
        );

        app(AssignPackingJobService::class)
            ->assign($job, $operationManagement, $admin);

        $this->actingAs($operationManagement)
            ->post(route('staff.packing-jobs.start', $job), $this->prePackingChecks($job))
            ->assertRedirect();

        $item = $job->items()->firstOrFail();

        $this->actingAs($operationManagement)
            ->post(
                route('staff.packing-jobs.items.verify', [
                    'packingJob' => $job,
                    'packingItem' => $item,
                ])
            )
            ->assertRedirect();

        $this->actingAs($operationManagement)
            ->post(
                route('staff.packing-jobs.mark-packed', $job),
                [
                    'packing_proof' => UploadedFile::fake()->image('pickup-om-own.jpg'),
                ]
            )
            ->assertRedirect();

        $fulfilmentJob = $order->fulfilmentJob()
            ->firstOrFail();

        $this->assertSame('READY', $fulfilmentJob->status);

        $response = $this->actingAs($operationManagement)->post(
            route('staff.packing-jobs.collect-pickup', $job),
            [
                'completion_reference' => 'OM-PICKUP-001',
                'complete' => '1',
            ]
        );

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $job->refresh();
        $order->refresh();
        $fulfilmentJob->refresh();

        $this->assertSame('PACKED', $job->status);
        $this->assertSame('COMPLETED', $order->status);
        $this->assertSame('COLLECTED', $fulfilmentJob->status);
        $this->assertSame(
            'OM-PICKUP-001',
            $fulfilmentJob->completion_reference
        );
        $this->assertNotNull($fulfilmentJob->collected_at);

        $event = $fulfilmentJob->events()
            ->where('event_type', 'PICKUP_COLLECTED')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(
            $operationManagement->id,
            $event->actor_user_id
        );
        $this->assertSame('READY', $event->from_status);
        $this->assertSame('COLLECTED', $event->to_status);

        $this->assertSame(
            1,
            $fulfilmentJob->events()
                ->where('event_type', 'PICKUP_COLLECTED')
                ->count()
        );

        $this->assertSame(
            1,
            $order->fulfilmentJob()->count()
        );
    }

    public function test_operation_management_can_autosave_and_restore_packing_completion_fields(): void
    {
        $operationManagement = $this->staff(User::ROLE_OM);
        [$order, $job] = $this->packingJob(1, 'Packing draft test', 'COURIER');

        $this->actingAs($operationManagement)
            ->post(route('staff.packing-jobs.start', $job), $this->prePackingChecks($job))
            ->assertRedirect();

        $draft = [
            'progress_note' => 'Packed items are ready for courier collection.',
            'customer_visible' => false,
            'courier_provider' => 'Pos Laju',
            'tracking_number' => 'PL-DRAFT-001',
        ];

        $this->actingAs($operationManagement)
            ->patchJson(route('staff.packing-jobs.completion-draft.update', $job), $draft)
            ->assertOk()
            ->assertJson(['saved' => true]);

        $this->assertSame('PACKING', $job->fresh()->status);
        $this->assertSame($draft, $job->fresh()->completion_draft);

        $this->actingAs($operationManagement)
            ->get(route('staff.orders.show', $order->order_id))
            ->assertSee($draft['progress_note'])
            ->assertSee('value="'.$draft['courier_provider'].'"', false)
            ->assertSee('value="'.$draft['tracking_number'].'"', false);

        $this->actingAs($operationManagement)
            ->post(route('staff.orders.progress-updates.store', $order), [
                'message' => $draft['progress_note'],
            ])
            ->assertRedirect();

        $this->assertArrayNotHasKey('progress_note', $job->fresh()->completion_draft);
        $this->assertSame($draft['courier_provider'], $job->fresh()->completion_draft['courier_provider']);
        $this->assertSame($draft['tracking_number'], $job->fresh()->completion_draft['tracking_number']);
    }

    public function test_operation_management_can_save_view_and_remove_packing_photo_drafts(): void
    {
        Storage::fake('local');

        $operationManagement = $this->staff(User::ROLE_OM);
        [, $job] = $this->packingJob();

        $response = $this->actingAs($operationManagement)
            ->postJson(route('staff.packing-jobs.completion-draft.proofs.store', $job), [
                'packing_proofs' => [UploadedFile::fake()->image('packed-items.jpg')],
            ])
            ->assertOk()
            ->assertJson(['saved' => true]);

        $proof = $response->json('proofs.0');
        $proofPath = $job->fresh()->completion_draft['proofs'][0]['storage_path'];
        Storage::disk('local')->assertExists($proofPath);

        $this->actingAs($operationManagement)
            ->get($proof['show_url'])
            ->assertOk();

        $this->actingAs($operationManagement)
            ->deleteJson($proof['delete_url'])
            ->assertOk()
            ->assertJson(['deleted' => true]);

        Storage::disk('local')->assertMissing($proofPath);
        $this->assertSame([], $job->fresh()->completion_draft['proofs']);
    }

    public function test_packing_photo_draft_rejects_non_image_uploads(): void
    {
        Storage::fake('local');

        $operationManagement = $this->staff(User::ROLE_OM);
        [, $job] = $this->packingJob();

        $this->actingAs($operationManagement)
            ->postJson(route('staff.packing-jobs.completion-draft.proofs.store', $job), [
                'packing_proofs' => [UploadedFile::fake()->create('packing-proof.pdf', 50, 'application/pdf')],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('packing_proofs.0');

        $this->assertNull($job->fresh()->completion_draft);
    }

    public function test_saved_packing_photo_draft_is_used_when_packing_is_completed(): void
    {
        Storage::fake('local');

        $operationManagement = $this->staff(User::ROLE_OM);
        [, $job] = $this->packingJob();

        $this->actingAs($operationManagement)
            ->post(route('staff.packing-jobs.start', $job), $this->prePackingChecks($job))
            ->assertRedirect();

        foreach ($job->items()->get() as $item) {
            $this->actingAs($operationManagement)
                ->post(route('staff.packing-jobs.items.verify', [
                    'packingJob' => $job,
                    'packingItem' => $item,
                ]))
                ->assertRedirect();
        }

        $this->actingAs($operationManagement)
            ->postJson(route('staff.packing-jobs.completion-draft.proofs.store', $job), [
                'packing_proofs' => [UploadedFile::fake()->image('saved-before-leaving.jpg')],
            ])
            ->assertOk();

        $proofPath = $job->fresh()->completion_draft['proofs'][0]['storage_path'];

        $this->actingAs($operationManagement)
            ->post(route('staff.packing-jobs.mark-packed', $job))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('PACKED', $job->fresh()->status);
        $this->assertSame([], $job->fresh()->completion_draft['proofs']);
        $this->assertSame($proofPath, $job->proofs()->sole()->storage_path);
        Storage::disk('local')->assertExists($proofPath);
    }

    /** @return array<string, array{string}> */
    public static function staffRolesWithoutPackingDraftAccess(): array
    {
        return [
            'customer service' => [User::ROLE_CUSTOMER_SERVICE],
            'designer' => [User::ROLE_DESIGNER],
            'digital designer' => [User::ROLE_DIGITAL_DESIGNER],
            'production' => [User::ROLE_PRODUCTION],
        ];
    }

    public function test_unauthenticated_user_cannot_update_a_packing_draft(): void
    {
        [, $job] = $this->packingJob();

        $this->patchJson(route('staff.packing-jobs.completion-draft.update', $job), [
            'progress_note' => 'Unauthenticated draft',
        ])->assertUnauthorized();

        $this->assertNull($job->fresh()->completion_draft);
    }

    #[DataProvider('staffRolesWithoutPackingDraftAccess')]
    public function test_returns_404_when_non_om_staff_updates_a_packing_draft(string $role): void
    {
        $staff = $this->staff($role);
        [, $job] = $this->packingJob();

        $this->actingAs($staff)
            ->patchJson(route('staff.packing-jobs.completion-draft.update', $job), [
                'progress_note' => 'Unauthorized draft',
            ])
            ->assertNotFound();

        $this->assertNull($job->fresh()->completion_draft);
    }
}
