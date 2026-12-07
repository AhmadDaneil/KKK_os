<?php

namespace Tests\Unit\Orders;

use App\Models\Order;
use App\Services\Orders\BuildCustomerProgressService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BuildCustomerProgressServiceTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('progressStatuses')]
    public function test_status_maps_to_expected_percentage_and_colour(
        string $status,
        int $percentage,
        string $tone,
    ): void {
        $order = new Order(['status' => $status]);

        $progress = (new BuildCustomerProgressService)->build($order);

        $this->assertSame($percentage, $progress['percentage']);
        $this->assertSame($tone, $progress['tone']);
    }

    public static function progressStatuses(): array
    {
        return [
            'red at 35 percent' => ['DETAILS_CONFIRMED', 35, 'red'],
            'yellow starts at 40 percent' => ['READY_FOR_DESIGN', 40, 'yellow'],
            'yellow below 80 percent' => ['BALANCE_PENDING', 75, 'yellow'],
            'green starts at 80 percent' => ['PAID', 80, 'green'],
            'green at completion' => ['COMPLETED', 100, 'green'],
        ];
    }

    public function test_it_returns_the_customer_lifecycle_without_a_payment_review_stage(): void
    {
        $progress = (new BuildCustomerProgressService)->build(
            new Order(['status' => 'BALANCE_PENDING'])
        );

        $this->assertSame([
            'Booking',
            'Details',
            'Balance Payment',
            'Printing',
            'Packaging',
            'Shipped / Pickup',
            'Completed',
        ], array_column($progress['stages'], 'label'));
        $this->assertSame('complete', $progress['stages'][1]['state']);
        $this->assertSame('current', $progress['stages'][2]['state']);
        $this->assertSame('pending', $progress['stages'][3]['state']);
    }

    public function test_details_confirmed_remains_in_details_until_payment_is_confirmed(): void
    {
        $progress = (new BuildCustomerProgressService)->build(
            new Order(['status' => 'DETAILS_CONFIRMED'])
        );

        $this->assertSame('Details Received', $progress['label']);
        $this->assertSame('current', $progress['stages'][1]['state']);
        $this->assertSame('pending', $progress['stages'][2]['state']);
    }

    public function test_design_work_remains_in_details_without_a_design_stage(): void
    {
        $progress = (new BuildCustomerProgressService)->build(
            new Order(['status' => 'READY_FOR_DESIGN'])
        );

        $this->assertSame('current', $progress['stages'][1]['state']);
        $this->assertSame('pending', $progress['stages'][2]['state']);
        $this->assertNull($progress['active_day_counter']);
    }

    public function test_full_payment_moves_confirmed_design_orders_to_printing_stage(): void
    {
        $order = Order::create([
            'order_id' => 'KKK-261207-0001',
            'package_count' => 1,
            'status' => 'READY_FOR_DESIGN',
            'booking_payment_status' => 'PAID',
            'details_confirmed_at' => now(),
        ]);
        $order->pricingSnapshot()->create([
            'currency' => 'MYR',
            'subtotal' => '300.00',
            'postage_amount' => '0.00',
            'discount_amount' => '0.00',
            'total_amount' => '300.00',
            'booking_amount' => '50.00',
            'paid_amount' => '300.00',
            'outstanding_amount' => '0.00',
            'calculation_snapshot' => [],
        ]);

        foreach (['READY_FOR_DESIGN', 'DESIGN_IN_PROGRESS', 'DESIGN_READY', 'CORRECTION_REQUESTED'] as $status) {
            $order->update(['status' => $status]);
            $progress = (new BuildCustomerProgressService)->build($order);

            $this->assertSame(80, $progress['percentage']);
            $this->assertSame('complete', $progress['stages'][2]['state']);
            $this->assertSame('current', $progress['stages'][3]['state']);
            $this->assertNull($progress['active_day_counter']);
        }
    }

    #[DataProvider('printingWorkingDays')]
    public function test_printing_bar_counts_weekdays_and_uses_the_requested_colour_ranges(
        string $today,
        string $startedAt,
        int $day,
        string $tone,
        int $percentage,
    ): void {
        $this->travelTo(Carbon::parse($today));
        $order = Order::create([
            'order_id' => 'KKK-261102-0001',
            'package_count' => 1,
            'status' => 'PRINTING',
            'booking_payment_status' => 'PAID',
        ]);
        $order->payments()->create([
            'payment_type' => 'BALANCE',
            'provider' => 'TEST',
            'amount' => '100.00',
            'currency' => 'MYR',
            'status' => 'PAID',
            'paid_at' => $startedAt,
        ]);

        $progress = (new BuildCustomerProgressService)->build($order);

        $this->assertSame('current', $progress['stages'][3]['state']);
        $this->assertSame([
            'day' => $day,
            'min' => 7,
            'max' => 14,
            'percentage' => $percentage,
            'tone' => $tone,
        ], $progress['active_day_counter']);
    }

    public static function printingWorkingDays(): array
    {
        return [
            'before first working day' => ['2026-11-08 12:00:00', '2026-11-07 09:00:00', 0, 'red', 0],
            'first working day' => ['2026-11-02 12:00:00', '2026-11-02 09:00:00', 1, 'red', 7],
            'last red day' => ['2026-11-05 12:00:00', '2026-11-02 09:00:00', 4, 'red', 29],
            'first yellow day' => ['2026-11-06 12:00:00', '2026-11-02 09:00:00', 5, 'yellow', 36],
            'weekend does not advance' => ['2026-11-07 12:00:00', '2026-11-02 09:00:00', 5, 'yellow', 36],
            'local weekend start from UTC Friday' => ['2026-11-09 12:00:00', '2026-11-06 17:00:00', 1, 'red', 7],
            'last yellow day' => ['2026-11-13 12:00:00', '2026-11-02 09:00:00', 10, 'yellow', 71],
            'first green day' => ['2026-11-16 12:00:00', '2026-11-02 09:00:00', 11, 'green', 79],
            'last estimated day' => ['2026-11-19 12:00:00', '2026-11-02 09:00:00', 14, 'green', 100],
            'after estimated day' => ['2026-11-20 12:00:00', '2026-11-02 09:00:00', 15, 'green', 100],
        ];
    }
}
