<?php

namespace Tests\Feature\CustomerData;

use App\Services\Orders\CreateOrderService;
use App\Services\Orders\GenerateOrderAccessLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShortNameCapitalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_short_names_are_saved_with_a_capital_initial(): void
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'side' => 'LELAKI',
        ]);

        $url = app(GenerateOrderAccessLinkService::class)->generate($order);
        $path = (string) parse_url($url, PHP_URL_PATH);
        $query = (string) parse_url($url, PHP_URL_QUERY);
        $this->get($query === '' ? $path : $path.'?'.$query);

        $response = $this->post(route('orders.draft.update', ['orderId' => $order->order_id]), [
            'couple' => [
                'groom_name' => 'Fendy Bin Ramli',
                'groom_abbreviation' => 'FENDY',
                'bride_name' => 'Farah Binti Rahman',
                'bride_abbreviation' => 'farah',
            ],
        ]);

        $response->assertRedirectToRoute('orders.dashboard', ['orderId' => $order->order_id]);
        $couple = $order->fresh('couples')->couples->firstWhere('couple_number', 1);
        $this->assertSame('Fendy', $couple->groom_abbreviation);
        $this->assertSame('Farah', $couple->bride_abbreviation);
    }
}
