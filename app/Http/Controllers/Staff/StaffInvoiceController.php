<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Invoices\BuildInvoiceViewDataService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\View\View;

class StaffInvoiceController extends Controller
{
    public function __construct(private BuildInvoiceViewDataService $invoiceData) {}

    public function print(Invoice $invoice): View
    {
        return view('staff.invoices.print', $this->invoiceViewData($invoice));
    }

    public function download(Invoice $invoice): Response
    {
        $pdf = Pdf::loadView('staff.invoices.pdf', $this->invoiceViewData($invoice))
            ->setPaper('a4', 'portrait')
            ->setOptions([
                'defaultFont' => 'DejaVu Sans',
                'isRemoteEnabled' => false,
                'isPhpEnabled' => false,
                'defaultMediaType' => 'print',
            ]);

        return $pdf->download($invoice->invoice_number.'.pdf');
    }

    /** @return array<string, mixed> */
    private function invoiceViewData(Invoice $invoice): array
    {
        $user = request()->user();
        $order = $invoice->order;
        abort_unless($user->isAdmin() || $user->isCustomerService() || $user->isProductionLeader()
            || ($user->hasStaffRole(User::ROLE_DESIGNER) && $order->designJobs()->where('assigned_user_id', $user->id)->exists())
            || ($user->hasStaffRole(User::ROLE_PRODUCTION)
                && ((int) $order->printing_assigned_user_id === (int) $user->id
                    || $order->printJobs()->where('assigned_user_id', $user->id)->exists())), 404);

        $portalPrefix = request()->routeIs('admin.invoices.print') ? 'admin.' : 'staff.';

        return $this->invoiceData->build($invoice, $portalPrefix.'orders.show');
    }
}
