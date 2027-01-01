<?php

namespace Tests\Feature\Staff;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StaffDigitalDesignerBatchCsvTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_dropdown_downloads_the_selected_format_and_batch(): void
    {
        $designer = User::factory()->create(['role' => User::ROLE_DIGITAL_DESIGNER, 'is_active' => true]);
        Storage::fake('local');
        [$order] = $this->createPaidOrders(1, $designer);
        $order->packageSides()->createMany([['side' => 'PEREMPUAN'], ['side' => 'LELAKI']]);

        $this->actingAs($designer, 'staff')
            ->get(route('staff.digital-designer.orders.index', ['side' => 'bride']))
            ->assertOk()->assertSee('name="export"', false)
            ->assertSee('30 orders · Bride · Motion Video V4');

        foreach ([
            'alive-card-page' => 'ALIVE_CARD_MOTION_CUSTOMERS_PAGE_1.csv',
            'motion-video-page' => 'MOTION_VIDEO_V4_PAGE_1.csv',
            'alive-card-side' => 'ALIVE_CARD_MOTION_30_BRIDE.csv',
            'motion-video-side' => 'MOTION_VIDEO_V4_30_BRIDE.csv',
        ] as $export => $filename) {
            $response = $this->get(route('staff.digital-designer.orders.page-csv', ['export' => $export, 'side' => 'bride']))
                ->assertDownload($filename);
            $rows = $this->readCsvRows($response);
            $this->assertSame(str_starts_with($export, 'motion-video'), in_array('fulltarikh', $rows[0], true));
            $this->assertCount(str_ends_with($export, '-side') ? 2 : 3, $rows);
        }

        $this->getJson(route('staff.digital-designer.orders.page-csv', ['export' => 'invalid']))->assertUnprocessable();
        $this->getJson(route('staff.digital-designer.orders.page-csv', ['export' => 'alive-card-side']))->assertUnprocessable();
    }

    public function test_digital_csv_matches_each_template_header_and_motion_date(): void
    {
        $designer = User::factory()->create(['role' => User::ROLE_DIGITAL_DESIGNER, 'is_active' => true]);
        Storage::fake('local');
        [$order] = $this->createPaidOrders(1, $designer);
        $side = $order->packageSides()->create(['side' => 'PEREMPUAN']);
        $side->event()->create(['event_date' => '2027-03-13', 'day_name' => 'SABTU']);

        $aliveHeaders = explode(',', 'noinvoice,qtykad,tema,designcode,gambar,majlis,namapengantinlelaki,namapengantinperempuan,singkatanlelaki,singkatanperempuan,namaayah,namaibu,hari,tarikh,tarikhhari,bulan,bulanislam,masabersanding,masajamuanmakan,alamat,qrlink,nama1,notel1,nama2,notel2,nama3,notel3,flaggambar,pagetitle,slug,wa1,wa2,wa3,calllink1,calllink2,calllink3');
        $motionHeaders = explode(',', 'noinvoice,qtykad,tema,designcode,gambar,majlis,namapengantinlelaki,namapengantinperempuan,singkatanlelaki,singkatanperempuan,namaayah,namaibu,hari,tarikh,tarikhhari,bulan,fulltarikh,bulanislam,masabersanding,masajamuanmakan,alamat,qrlink,nama1,notel1,nama2,notel2,nama3,notel3,flaggambar,pagetitle,slug,wa1,wa2,wa3,calllink1,calllink2,calllink3');

        $this->actingAs($designer, 'staff');
        $alive = $this->get(route('staff.digital-designer.orders.csv', $order))->assertDownload();
        $aliveRows = $this->readCsvRows($alive);
        $this->assertSame($aliveHeaders, $aliveRows[0]);

        $motion = $this->get(route('staff.digital-designer.orders.page-csv', ['side' => 'bride', 'batch' => 30, 'format' => 'motion-video']))
            ->assertDownload('MOTION_VIDEO_V4_30_BRIDE.csv');
        $motionRows = $this->readCsvRows($motion);
        $this->assertSame($motionHeaders, $motionRows[0]);
        $this->assertSame('SABTU | 13 MAC 2027', $motionRows[1][16]);
        $this->assertSame('PEREMPUAN', $motionRows[1][5]);

        $singleMotion = $this->get(route('staff.digital-designer.orders.csv', ['order' => $order, 'format' => 'motion-video']))->assertDownload();
        $this->assertSame($motionHeaders, $this->readCsvRows($singleMotion)[0]);
        $this->getJson(route('staff.digital-designer.orders.page-csv', ['format' => 'invalid']))->assertUnprocessable();
    }

    public function test_motion_video_format_is_preserved_when_download_requires_confirmation(): void
    {
        $designer = User::factory()->create(['role' => User::ROLE_DIGITAL_DESIGNER, 'is_active' => true]);
        Storage::fake('local');
        $this->createPaidOrders(1);

        $this->actingAs($designer, 'staff')
            ->get(route('staff.digital-designer.orders.page-csv', ['format' => 'motion-video']))
            ->assertRedirect(route('staff.digital-designer.orders.index', ['page' => 1]))
            ->assertSessionHas('digital_csv_confirmation.format', 'motion-video');

        $this->get(route('staff.digital-designer.orders.index', ['page' => 1]))
            ->assertOk()->assertSee('format=motion-video', false);
        $response = $this->get(route('staff.digital-designer.orders.page-csv', ['format' => 'motion-video', 'confirmed' => 1]))
            ->assertDownload('MOTION_VIDEO_V4_PAGE_1.csv');
        $this->assertContains('fulltarikh', $this->readCsvRows($response)[0]);
    }

    public function test_staff_can_download_thirty_orders_for_the_selected_side(): void
    {
        $designer = User::factory()->create(['role' => User::ROLE_DIGITAL_DESIGNER, 'is_active' => true]);
        Storage::fake('local');
        $orders = $this->createPaidOrders(32, $designer);

        foreach (array_slice($orders, 0, 31) as $order) {
            $order->packageSides()->create(['side' => 'PEREMPUAN']);
        }
        $orders[30]->packageSides()->create(['side' => 'LELAKI']);
        $orders[31]->packageSides()->create(['side' => 'LELAKI']);

        $this->actingAs($designer, 'staff')
            ->get(route('staff.digital-designer.orders.index', ['side' => 'bride']))
            ->assertOk()->assertSee('30 orders · Bride · Alive Card V1')
            ->assertSee('30 orders · Bride · Motion Video V4');

        $response = $this->get(route('staff.digital-designer.orders.page-csv', ['side' => 'bride', 'batch' => 30]));
        $response->assertDownload('ALIVE_CARD_MOTION_30_BRIDE.csv');
        $rows = $this->readCsvRows($response);
        $headers = array_shift($rows);
        $sideIndex = array_search('majlis', $headers, true);
        $orderIndex = array_search('noinvoice', $headers, true);
        $this->assertIsInt($sideIndex);
        $this->assertIsInt($orderIndex);
        $this->assertCount(30, $rows);
        $this->assertSame(['PEREMPUAN'], array_values(array_unique(array_column($rows, $sideIndex))));
        $this->assertNotContains($orders[0]->order_id, array_column($rows, $orderIndex));

        $response = $this->get(route('staff.digital-designer.orders.page-csv', ['side' => 'groom', 'batch' => 30]));
        $response->assertDownload('ALIVE_CARD_MOTION_30_GROOM.csv');
        $rows = $this->readCsvRows($response);
        array_shift($rows);
        $this->assertCount(2, $rows);
        $this->assertSame(['LELAKI'], array_values(array_unique(array_column($rows, $sideIndex))));
    }

    public function test_side_batch_confirmation_preserves_the_selected_side_and_batch_size(): void
    {
        $designer = User::factory()->create(['role' => User::ROLE_DIGITAL_DESIGNER, 'is_active' => true]);
        $orders = $this->createPaidOrders(31);
        foreach ($orders as $order) {
            $order->packageSides()->create(['side' => 'LELAKI']);
        }

        $this->actingAs($designer, 'staff')
            ->get(route('staff.digital-designer.orders.page-csv', ['side' => 'groom', 'batch' => 30]))
            ->assertRedirect(route('staff.digital-designer.orders.index', ['page' => 1, 'side' => 'groom']))
            ->assertSessionHas('digital_csv_confirmation', fn (array $confirmation): bool => $confirmation['side'] === 'groom'
                && $confirmation['batch'] === 30 && $confirmation['count'] === 30);
    }

    public function test_staff_can_filter_digital_orders_by_bride_or_groom_side(): void
    {
        $designer = User::factory()->create(['role' => User::ROLE_DIGITAL_DESIGNER, 'is_active' => true]);
        [$bride, $groom, $both, $legacy] = $this->createPaidOrders(4);
        $bride->packageSides()->create(['side' => 'PEREMPUAN']);
        $groom->packageSides()->create(['side' => 'LELAKI']);
        $both->packageSides()->createMany([['side' => 'PEREMPUAN'], ['side' => 'LELAKI']]);
        $legacy->update(['first_event_side' => 'PEREMPUAN']);

        $this->actingAs($designer, 'staff')
            ->get(route('staff.digital-designer.orders.index', ['side' => 'bride']))
            ->assertOk()
            ->assertSee('value="bride" selected', false)
            ->assertViewHas('orders', fn ($orders): bool => $orders->pluck('id')->sort()->values()->all() === collect([$bride->id, $both->id, $legacy->id])->sort()->values()->all());

        $this->get(route('staff.digital-designer.orders.index', ['side' => 'groom']))
            ->assertOk()
            ->assertSee('value="groom" selected', false)
            ->assertViewHas('orders', fn ($orders): bool => $orders->pluck('id')->sort()->values()->all() === collect([$groom->id, $both->id])->sort()->values()->all());

        $this->get(route('staff.digital-designer.orders.page-csv', ['side' => 'bride']))
            ->assertRedirect(route('staff.digital-designer.orders.index', ['page' => 1, 'side' => 'bride']))
            ->assertSessionHas('digital_csv_confirmation', fn (array $confirmation): bool => $confirmation['side'] === 'bride' && $confirmation['count'] === 3);
    }

    public function test_staff_and_admin_can_sort_digital_orders_by_newest(): void
    {
        [$older, $newer] = $this->createPaidOrders(2);
        $older->items()->create(['item_type' => 'ADDON', 'item_code' => 'PRIORITY_PROCESSING', 'description' => 'Priority', 'quantity' => 1, 'unit_price' => 80, 'line_total' => 80]);

        foreach ([User::ROLE_DIGITAL_DESIGNER, User::ROLE_ADMIN] as $role) {
            $user = User::factory()->create(['role' => $role, 'is_active' => true]);
            $guard = $role === User::ROLE_ADMIN ? 'admin' : 'staff';
            $route = $role === User::ROLE_ADMIN ? 'admin.digital-designer.orders.index' : 'staff.digital-designer.orders.index';
            $this->actingAs($user, $guard)->get(route($route, ['sort' => 'newest']))
                ->assertOk()->assertSee('value="newest" selected', false)
                ->assertSeeInOrder([$newer->order_id, $older->order_id]);
            $this->get(route($route))->assertOk()->assertSeeInOrder([$older->order_id, $newer->order_id]);
            auth()->guard($guard)->logout();
        }
    }

    public function test_bulk_csv_uses_the_selected_newest_sort_for_the_requested_page(): void
    {
        $designer = User::factory()->create(['role' => User::ROLE_DIGITAL_DESIGNER, 'is_active' => true]);
        Storage::fake('local');
        $orders = $this->createPaidOrders(21, $designer);
        $orders[0]->items()->create(['item_type' => 'ADDON', 'item_code' => 'PRIORITY_PROCESSING', 'description' => 'Priority', 'quantity' => 1, 'unit_price' => 80, 'line_total' => 80]);

        $response = $this->actingAs($designer, 'staff')
            ->get(route('staff.digital-designer.orders.page-csv', ['page' => 2, 'sort' => 'newest']));
        $response->assertDownload('ALIVE_CARD_MOTION_CUSTOMERS_PAGE_2.csv');
        $rows = $this->readCsvRows($response);
        $headers = array_shift($rows);
        $invoiceIndex = array_search('noinvoice', $headers, true);
        $this->assertIsInt($invoiceIndex);
        $this->assertCount(1, $rows);
        $this->assertSame('DD-BATCH-001', $rows[0][$invoiceIndex]);
    }

    public function test_digital_status_filters_and_attention_follow_task_progress(): void
    {
        $designer = User::factory()->create(['role' => User::ROLE_DIGITAL_DESIGNER, 'is_active' => true]);
        [$open, $automatic, $claimed, $completed, $cancelled] = $this->createPaidOrders(5);
        $automatic->update(['digital_designer_assigned_user_id' => $designer->id]);
        $automatic->statusEvents()->create(['event_type' => 'DIGITAL_DESIGNER_AUTO_ASSIGNED', 'to_status' => $automatic->status, 'occurred_at' => now()]);
        $claimed->update(['digital_designer_assigned_user_id' => $designer->id]);
        $completed->update(['digital_design_completed_at' => now(), 'status' => 'COMPLETED']);
        $cancelled->update(['status' => 'CANCELLED']);

        $this->actingAs($designer, 'staff')->get(route('staff.dashboard'))
            ->assertOk()->assertSee('Action required')->assertSee('<b>2</b>', false)->assertSee('is-pulsing');
        $this->get(route('staff.digital-designer.orders.index', ['status' => 'not_started']))
            ->assertOk()->assertSee($open->order_id)->assertSee($automatic->order_id)
            ->assertDontSee($claimed->order_id)->assertDontSee($completed->order_id)->assertDontSee($cancelled->order_id)
            ->assertSee('value="not_started" selected', false)->assertSee('Not Start');
        $this->get(route('staff.digital-designer.orders.index', ['status' => 'in_process']))
            ->assertOk()->assertSee($claimed->order_id)->assertDontSee($open->order_id)->assertDontSee($automatic->order_id);
        $this->get(route('staff.digital-designer.orders.index', ['status' => 'not_started', 'search' => $automatic->order_id]))
            ->assertOk()->assertSee($automatic->order_id)->assertDontSee($open->order_id)
            ->assertSee('value="'.$automatic->order_id.'"', false)->assertSee('value="not_started" selected', false);
        $this->get(route('staff.digital-designer.orders.index', ['status' => 'in_process', 'search' => $automatic->order_id]))
            ->assertOk()->assertViewHas('orders', fn ($orders) => $orders->total() === 0);
        $this->get(route('staff.digital-designer.orders.index', ['status' => 'completed']))
            ->assertOk()->assertSee($completed->order_id)->assertDontSee($claimed->order_id)->assertDontSee('Mark as done');

        $open->update(['digital_designer_assigned_user_id' => $designer->id]);
        $automatic->statusEvents()->create(['event_type' => 'DIGITAL_DESIGNER_CLAIMED', 'to_status' => $automatic->status, 'occurred_at' => now()]);
        $this->get(route('staff.dashboard'))->assertSee('No action required')->assertDontSee('is-pulsing');
    }

    public function test_dashboard_and_filtered_queue_show_only_digital_tasks_not_started(): void
    {
        $designer = User::factory()->create(['role' => User::ROLE_DIGITAL_DESIGNER, 'is_active' => true]);
        [$open, $claimed] = $this->createPaidOrders(2);
        $claimed->update(['digital_designer_assigned_user_id' => $designer->id]);

        $this->actingAs($designer, 'staff')->get(route('staff.dashboard'))
            ->assertOk()->assertSee('Alive card yang belum mula dibuat')
            ->assertSee('status=not_started', false)->assertSee('<b>1</b>', false)
            ->assertDontSee('Confirmed details, merging and design review.');

        $this->get(route('staff.digital-designer.orders.index', ['status' => 'not_started']))
            ->assertOk()->assertSee($open->order_id)->assertDontSee($claimed->order_id);
    }

    public function test_bulk_csv_contains_the_twenty_paid_orders_on_the_requested_queue_page(): void
    {
        $designer = User::factory()->create([
            'role' => User::ROLE_DIGITAL_DESIGNER,
            'is_active' => true,
        ]);
        Storage::fake('local');
        $this->createPaidOrders(21, $designer);

        $response = $this->actingAs($designer, 'staff')
            ->get(route('staff.digital-designer.orders.page-csv', ['page' => 1]));

        $response->assertDownload('ALIVE_CARD_MOTION_CUSTOMERS_PAGE_1.csv');

        $rows = $this->readCsvRows($response);
        $headers = array_shift($rows);
        $this->assertIsArray($headers);
        $invoiceIndex = array_search('noinvoice', $headers, true);

        $this->assertIsInt($invoiceIndex);
        $this->assertCount(20, $rows);
        $this->assertSame(array_map(
            static fn (int $number): string => sprintf('DD-BATCH-%03d', $number),
            range(21, 2),
        ), array_map(
            static fn (array $row): string => (string) ($row[$invoiceIndex] ?? ''),
            $rows,
        ));
    }

    public function test_bulk_csv_contains_only_the_remaining_order_on_the_last_queue_page(): void
    {
        $designer = User::factory()->create([
            'role' => User::ROLE_DIGITAL_DESIGNER,
            'is_active' => true,
        ]);
        Storage::fake('local');
        $this->createPaidOrders(21, $designer);

        $response = $this->actingAs($designer, 'staff')
            ->get(route('staff.digital-designer.orders.page-csv', ['page' => 2]));

        $response->assertDownload('ALIVE_CARD_MOTION_CUSTOMERS_PAGE_2.csv');

        $rows = $this->readCsvRows($response);
        $headers = array_shift($rows);
        $this->assertIsArray($headers);
        $invoiceIndex = array_search('noinvoice', $headers, true);

        $this->assertIsInt($invoiceIndex);
        $this->assertCount(1, $rows);
        $this->assertSame('DD-BATCH-001', $rows[0][$invoiceIndex]);
    }

    public function test_automatic_digital_assignment_still_warns_until_the_designer_claims(): void
    {
        $designer = User::factory()->create(['role' => User::ROLE_DIGITAL_DESIGNER, 'is_active' => true]);
        Storage::fake('local');
        [$order] = $this->createPaidOrders(1, $designer);
        $order->statusEvents()->create(['event_type' => 'DIGITAL_DESIGNER_AUTO_ASSIGNED', 'to_status' => $order->status, 'occurred_at' => now()]);

        $this->actingAs($designer, 'staff')
            ->get(route('staff.digital-designer.orders.page-csv'))
            ->assertRedirect(route('staff.digital-designer.orders.index', ['page' => 1]))
            ->assertSessionHas('digital_csv_confirmation.count', 1);
        $this->postJson(route('staff.digital-designer.orders.bulk-claim'), ['order_ids' => [$order->id]])->assertOk();
        $this->assertSame(1, $order->statusEvents()->where('event_type', 'DIGITAL_DESIGNER_CLAIMED')->count());
        $this->get(route('staff.digital-designer.orders.page-csv'))->assertDownload();
        Storage::disk('local')->deleteDirectory('digital-designer-downloads');
    }

    public function test_queue_shows_bulk_csv_link_for_the_current_page(): void
    {
        $designer = User::factory()->create([
            'role' => User::ROLE_DIGITAL_DESIGNER,
            'is_active' => true,
        ]);
        $this->createPaidOrders(21);

        $this->actingAs($designer, 'staff')
            ->get(route('staff.digital-designer.orders.index'))
            ->assertSee('Showing 1–20 of 21 orders')
            ->assertSee('20 customers · Alive Card V1')
            ->assertSee('20 customers · Motion Video V4')
            ->assertSee('Select all orders on this page')
            ->assertSee('data-bulk-select-all', false);

        $this->actingAs($designer, 'staff')
            ->get(route('staff.digital-designer.orders.index', ['page' => 2]))
            ->assertSee('Showing 21–21 of 21 orders')
            ->assertSee('20 customers · Alive Card V1')
            ->assertSee('data-bulk-select-all', false)
            ->assertSee('name="page" value="2"', false)
            ->assertSee('name="export"', false)
            ->assertSee('type="submit">Download</button>', false);
    }

    public function test_bulk_csv_warns_before_downloading_orders_not_claimed_by_the_designer(): void
    {
        $designer = User::factory()->create(['role' => User::ROLE_DIGITAL_DESIGNER, 'is_active' => true]);
        $otherDesigner = User::factory()->create(['role' => User::ROLE_DIGITAL_DESIGNER, 'is_active' => true]);
        Storage::fake('local');
        [$unclaimed, $claimedByOther, $claimedByDesigner] = $this->createPaidOrders(3);
        $claimedByOther->update(['digital_designer_assigned_user_id' => $otherDesigner->id]);
        $claimedByDesigner->update(['digital_designer_assigned_user_id' => $designer->id]);

        $this->actingAs($designer, 'staff')
            ->get(route('staff.digital-designer.orders.page-csv', ['page' => 1]))
            ->assertRedirect(route('staff.digital-designer.orders.index', ['page' => 1]))
            ->assertSessionHas('digital_csv_confirmation.count', 2);

        $this->get(route('staff.digital-designer.orders.index', ['page' => 1]))
            ->assertOk()
            ->assertSee('2 orders contain tasks you have not claimed')
            ->assertSee('Continue CSV Download')
            ->assertSee('Cancel');

        $response = $this->get(route('staff.digital-designer.orders.page-csv', ['page' => 1, 'confirmed' => 1]));
        $response->assertDownload('ALIVE_CARD_MOTION_CUSTOMERS_PAGE_1.csv');
        $this->assertNull($unclaimed->fresh()->digital_designer_assigned_user_id);
        $this->assertEquals($otherDesigner->id, $claimedByOther->fresh()->digital_designer_assigned_user_id);
        $this->assertEquals($designer->id, $claimedByDesigner->fresh()->digital_designer_assigned_user_id);
        Storage::disk('local')->deleteDirectory('digital-designer-downloads');
    }

    public function test_admin_can_open_and_download_from_the_combined_motion_and_alive_card_queue(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
        Storage::fake('local');
        [$order] = $this->createPaidOrders(1);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.digital-designer.orders.index'))
            ->assertOk()
            ->assertSee('Motion Video & Alive Card Premium')
            ->assertSee($order->order_id)
            ->assertSee('name="export"', false)
            ->assertDontSee('value="alive-card-side"', false)
            ->assertSee(route('admin.digital-designer.orders.csv', $order), false)
            ->assertSee(route('admin.orders.show', $order->order_id), false)
            ->assertDontSee('data-bulk-select-all', false);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.digital-designer.orders.page-csv', ['page' => 1]))
            ->assertDownload('ALIVE_CARD_MOTION_CUSTOMERS_PAGE_1.csv');
    }

    public function test_admin_can_search_and_filter_the_digital_designer_queue(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $designer = User::factory()->create(['role' => User::ROLE_DIGITAL_DESIGNER, 'is_active' => true]);
        [$open, $claimed, $completed] = $this->createPaidOrders(3);
        $claimed->update(['digital_designer_assigned_user_id' => $designer->id]);
        $completed->update(['digital_design_completed_at' => now(), 'status' => 'COMPLETED']);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.digital-designer.orders.index', ['status' => 'not_started', 'search' => $open->order_id]))
            ->assertOk()
            ->assertSee(route('admin.digital-designer.orders.index'), false)
            ->assertSee('value="not_started" selected', false)
            ->assertSee('value="'.$open->order_id.'"', false)
            ->assertSee($open->order_id)
            ->assertViewHas('orders', fn ($orders) => $orders->pluck('id')->all() === [$open->id]);

        $this->get(route('admin.digital-designer.orders.index', ['status' => 'in_process']))
            ->assertOk()->assertViewHas('orders', fn ($orders) => $orders->pluck('id')->all() === [$claimed->id]);
        $this->get(route('admin.digital-designer.orders.index', ['status' => 'completed']))
            ->assertOk()->assertViewHas('orders', fn ($orders) => $orders->pluck('id')->all() === [$completed->id]);
        $this->get(route('admin.digital-designer.orders.index', ['status' => 'in_process', 'search' => $open->order_id]))
            ->assertOk()->assertViewHas('orders', fn ($orders) => $orders->isEmpty());
    }

    public function test_staff_cannot_open_the_admin_motion_and_alive_card_queue(): void
    {
        $digitalDesigner = User::factory()->create([
            'role' => User::ROLE_DIGITAL_DESIGNER,
            'is_active' => true,
        ]);

        $this->actingAs($digitalDesigner, 'staff')
            ->get(route('admin.digital-designer.orders.index'))
            ->assertRedirect(route('staff.dashboard'));
    }

    public function test_other_staff_roles_cannot_download_digital_designer_page_csv(): void
    {
        $designer = User::factory()->create([
            'role' => User::ROLE_DESIGNER,
            'is_active' => true,
        ]);

        $this->actingAs($designer, 'staff')
            ->get(route('staff.digital-designer.orders.page-csv'))
            ->assertForbidden();
    }

    /**
     * @return array<int, Order>
     */
    private function createPaidOrders(int $count, ?User $designer = null): array
    {
        $orders = [];

        for ($number = 1; $number <= $count; $number++) {
            $orders[] = Order::create([
                'order_id' => sprintf('DD-BATCH-%03d', $number),
                'package_count' => 1,
                'customer_name' => 'Digital Designer Customer '.$number,
                'booking_payment_status' => 'PAID',
                'digital_designer_assigned_user_id' => $designer?->id,
                'status' => 'DETAILS_INCOMPLETE',
            ]);
        }

        return $orders;
    }

    /**
     * @return array<int, array<int, string|null>>
     */
    private function readCsvRows(TestResponse $response): array
    {
        $contents = file_get_contents($response->baseResponse->getFile()->getPathname());
        $this->assertIsString($contents);
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;
        $lines = preg_split('/\r\n|\n|\r/', trim($contents)) ?: [];

        $rows = array_map(
            static fn (string $line): array => str_getcsv($line),
            $lines,
        );
        Storage::disk('local')->deleteDirectory('digital-designer-downloads');

        return $rows;
    }
}
