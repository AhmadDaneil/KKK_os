<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\Orders\CustomerOrderEmailNotificationService;
use App\Services\Wabot\CustomerOrderWabotNotificationService;

class OrderObserver
{
    public function updated(Order $order): void
    {
        if (! $order->wasChanged('status')) {
            return;
        }

        app(CustomerOrderWabotNotificationService::class)->queueStatusUpdate($order, (string) $order->status);

        app(CustomerOrderEmailNotificationService::class)->queueStatusUpdate(
            $order,
            (string) $order->status,
        );
    }
}
