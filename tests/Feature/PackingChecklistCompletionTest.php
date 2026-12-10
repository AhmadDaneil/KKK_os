<?php

namespace Tests\Feature;

use App\Models\ArtworkVersion;
use App\Models\DesignJob;
use App\Models\MergeJob;
use App\Models\Order;
use App\Models\PackingJob;
use App\Models\PrintJob;
use App\Models\User;
use App\Services\Orders\CreateOrderService;
use App\Services\Packing\BuildPackingChecklistService;
use App\Services\Packing\InitializePackingJobForOrderService;
use App\Services\Packing\StartPackingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PackingChecklistCompletionTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('packageCounts')]
    public function test_confirmed_checklist_replaces_verify_item_for_packing_completion(int $count): void
    {
        Storage::fake('local');
        [$order, $job, $om] = $this->packingOrder($count);
        config([
            'queue.default' => 'sync',
            'services.wabot.progress_notifications.enabled' => true,
            'services.wabot.progress_notifications.public_url' => 'https://order.kingkadkahwin.com',
            'services.wabot.progress_notifications.templates.royalicious' => 'order_progress_update',
            'services.wabot.channels.royalicious.instance_id' => 'test-bot',
            'services.wabot.channels.royalicious.access_token' => 'test-token',
            'services.wabot.base_url' => 'https://wabot.example.test',
        ]);
        Http::preventStrayRequests();
        Http::fake(['wabot.example.test/api/send' => Http::response(['status' => 'success'])]);
        $order->updateQuietly(['customer_phone' => '0123456789', 'wabot_channel' => 'royalicious', 'booking_payment_status' => 'PAID']);
        $order->payments()->create([
            'payment_type' => 'BOOKING_DEPOSIT', 'provider' => 'TEST', 'amount' => '50.00',
            'currency' => 'MYR', 'status' => 'PAID',
        ]);
        $checks = $this->checks($order);
        $this->actingAs($om, 'staff')->post(route('staff.packing-jobs.start', $job), ['packing_checks' => $checks])
            ->assertSessionHasNoErrors();
        $this->assertFalse($job->items()->get()->contains(fn ($item): bool => $item->verified_present));

        $this->get(route('staff.orders.show', $order->order_id))
            ->assertDontSee('Verify Item')
            ->assertDontSee('Packing Item List')
            ->assertSee('Package checklist confirmed before packing')
            ->assertSee('Upload Proof & Complete Packing', false);
        $this->post(route('staff.packing-jobs.mark-packed', $job), [
            'packing_proof' => UploadedFile::fake()->image('complete.jpg'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('PACKED', $job->fresh()->status);
        $this->assertDatabaseHas('wabot_message_logs', [
            'order_id' => $order->id, 'message_type' => 'ORDER_PROGRESS_PACK_COMPLETE', 'status' => 'ACCEPTED',
        ]);
        $this->assertSame('READY_FOR_PICKUP', $order->fresh()->status);
        $this->assertNotNull($job->fresh()->packed_at);
        Storage::disk('local')->assertExists($job->fresh()->proof_storage_path);
        $event = $job->events()->where('event_type', 'PACKING_COMPLETED')->sole();
        $this->assertSame($om->id, $event->actor_user_id);
        $this->assertCount(count($checks), $event->metadata['package_checklist']);
        $this->assertSame(0, $event->metadata['verified_item_count']);
        $this->assertSame('READY', $order->fulfilmentJob()->value('status'));
    }

    public static function packageCounts(): array
    {
        return [[1], [2]];
    }

    public function test_legacy_packing_without_checklist_must_confirm_it_before_completion(): void
    {
        Storage::fake('local');
        [$order, $job, $om] = $this->packingOrder();
        app(StartPackingService::class)->start($job, $om);
        $startedAt = $job->fresh()->started_at->toIso8601String();
        $this->actingAs($om, 'staff')->get(route('staff.orders.show', $order->order_id))
            ->assertSee('Confirm Checklist')->assertDontSee('Verify Item');
        $this->post(route('staff.packing-jobs.mark-packed', $job), [
            'packing_proof' => UploadedFile::fake()->image('too-early.jpg'),
        ])->assertSessionHasErrors('packing_job');
        $this->assertSame('PACKING', $job->fresh()->status);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->post(route('staff.packing-jobs.start', $job))->assertSessionHasErrors('packing_checks');

        $this->post(route('staff.packing-jobs.start', $job), ['packing_checks' => $this->checks($order)])
            ->assertSessionHasNoErrors();
        $this->assertSame($startedAt, $job->fresh()->started_at->toIso8601String());
        $this->assertSame(1, $job->events()->where('event_type', 'PACKING_CHECKLIST_CONFIRMED')->count());
        $this->post(route('staff.packing-jobs.start', $job))->assertSessionHasNoErrors();
        $this->assertSame(1, $job->events()->where('event_type', 'PACKING_CHECKLIST_CONFIRMED')->count());
        $this->get(route('staff.orders.show', $order->order_id))->assertSee('Upload Proof & Complete Packing', false);
        $this->post(route('staff.packing-jobs.mark-packed', $job), [
            'packing_proof' => UploadedFile::fake()->image('complete.jpg'),
        ])->assertSessionHasNoErrors();
        $this->assertSame('PACKED', $job->fresh()->status);
    }

    public function test_photo_proof_is_still_required_after_checklist_confirmation(): void
    {
        [$order, $job, $om] = $this->packingOrder();
        $this->actingAs($om, 'staff')->post(route('staff.packing-jobs.start', $job), ['packing_checks' => $this->checks($order)])
            ->assertSessionHasNoErrors();

        $this->post(route('staff.packing-jobs.mark-packed', $job))->assertSessionHasErrors('packing_proofs');

        $this->assertSame('PACKING', $job->fresh()->status);
        $this->assertDatabaseMissing('packing_job_events', ['packing_job_id' => $job->id, 'event_type' => 'PACKING_COMPLETED']);
    }

    public function test_already_verified_legacy_packages_can_still_complete(): void
    {
        Storage::fake('local');
        [$order, $job, $om] = $this->packingOrder();
        app(StartPackingService::class)->start($job, $om);
        $job->items()->update(['verified_present' => true, 'verified_at' => now()]);

        $this->actingAs($om, 'staff')->post(route('staff.packing-jobs.mark-packed', $job), [
            'packing_proof' => UploadedFile::fake()->image('legacy.jpg'),
        ])->assertSessionHasNoErrors();

        $this->assertSame('PACKED', $job->fresh()->status);
        $this->assertSame(1, $job->events()->where('event_type', 'PACKING_COMPLETED')->sole()->metadata['verified_item_count']);
    }

    /** @return array<string, string> */
    private function checks(Order $order): array
    {
        return array_fill_keys(array_column(app(BuildPackingChecklistService::class)->build($order), 'key'), '1');
    }

    /** @return array{Order, PackingJob, User} */
    private function packingOrder(int $count = 1): array
    {
        $om = User::factory()->create(['role' => User::ROLE_OM, 'is_active' => true]);
        $order = app(CreateOrderService::class)->create([
            'package_count' => $count, 'side' => 'LELAKI', 'package_type' => 'PUTERI_MANIS', 'customer_name' => 'Packing Customer',
        ]);
        $order->forceFill(['status' => 'PRINTED', 'booking_payment_status' => 'PAID', 'card_quantity' => 50 * $count])->save();
        $order->fulfilment()->update(['method' => 'PICKUP']);
        foreach ($order->packageSides as $side) {
            $side->update(['card_quantity' => 50]);
            $merge = MergeJob::create(['job_id' => 'PACK-CHECK-'.$side->id, 'order_id' => $order->id, 'order_package_side_id' => $side->id, 'side' => $side->side, 'canonical_payload' => [], 'generated_at' => now()]);
            $design = DesignJob::create(['merge_job_id' => $merge->id, 'order_id' => $order->id, 'order_package_side_id' => $side->id, 'side' => $side->side, 'status' => 'DESIGN_APPROVED']);
            $artwork = ArtworkVersion::create(['design_job_id' => $design->id, 'version_number' => 1, 'storage_disk' => 'local', 'storage_path' => 'artwork.pdf', 'original_filename' => 'artwork.pdf', 'mime_type' => 'application/pdf']);
            PrintJob::create(['order_id' => $order->id, 'order_package_side_id' => $side->id, 'design_job_id' => $design->id, 'artwork_version_id' => $artwork->id, 'side' => $side->side, 'status' => 'PRINTED', 'quantity' => 50]);
        }
        $job = app(InitializePackingJobForOrderService::class)->initialize($order);
        $job->update(['assigned_user_id' => $om->id]);
        $order->update(['status' => 'READY_FOR_PACKING']);

        return [$order->fresh(), $job->fresh(), $om];
    }
}
