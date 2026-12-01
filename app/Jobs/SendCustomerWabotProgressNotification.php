<?php

namespace App\Jobs;

use App\Models\WabotMessageLog;
use App\Services\Wabot\CustomerOrderWabotNotificationService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendCustomerWabotProgressNotification implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public int $uniqueFor = 3600;

    public function __construct(public int $messageLogId) {}

    public function uniqueId(): string
    {
        return (string) $this->messageLogId;
    }

    public function handle(CustomerOrderWabotNotificationService $notifications): void
    {
        $notifications->send($this->messageLogId);
    }

    public function failed(?Throwable $exception): void
    {
        WabotMessageLog::query()->whereKey($this->messageLogId)
            ->whereIn('status', ['PENDING', 'SENDING'])->update([
                'status' => 'UNKNOWN',
                'error_code' => 'PROGRESS_DELIVERY_INTERRUPTED',
            ]);
    }
}
