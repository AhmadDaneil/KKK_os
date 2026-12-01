<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Wabot\SendCustomerPaymentReminderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StaffPaymentReminderController extends Controller
{
    public function __invoke(Request $request, Order $order, SendCustomerPaymentReminderService $reminders): RedirectResponse
    {
        abort_unless($request->user()->isCustomerService(), 403);
        $data = $request->validate(['request_id' => ['required', 'uuid']]);
        $log = $reminders->send($order, $request->user(), $data['request_id']);
        if (! in_array($log->status, ['ACCEPTED', 'SENT'], true)) {
            return back()->withErrors(['payment_reminder' => $log->status === 'FAILED'
                ? 'Wabot menolak penghantaran reminder. Sila semak sambungan dan cuba semula selepas refresh.'
                : 'Status penghantaran belum dapat disahkan. Semak Wabot sebelum menghantar semula.']);
        }

        return back()->with('status', 'Payment Reminder diterima oleh Wabot untuk penghantaran. Penerimaan oleh customer belum disahkan; semak Queue Message di Wabot.');
    }

    public function submitAddOn(Request $request, Order $order, SendCustomerPaymentReminderService $reminders): RedirectResponse
    {
        abort_unless($request->user()->isCustomerService(), 403);
        $data = $request->validate(['request_id' => ['required', 'uuid']]);
        $log = $reminders->sendAddOnReminder($order, $request->user(), $data['request_id']);
        if (! in_array($log->status, ['ACCEPTED', 'SENT'], true)) {
            return back()->withErrors(['add_on_reminder' => $log->status === 'FAILED'
                ? 'Wabot menolak penghantaran Add-On. Sila semak sambungan dan cuba semula selepas refresh.'
                : 'Status penghantaran Add-On belum dapat disahkan. Semak Wabot sebelum menghantar semula.']);
        }

        return back()->with('status', 'Maklumat Add-On dan baki bayaran diterima oleh Wabot untuk dihantar kepada customer. Semak Queue Message di Wabot.');
    }
}

