<?php

namespace App\Http\Controllers;

use App\Services\Invoices\BuildInvoiceViewDataService;
use App\Services\Orders\CustomerOrderSessionAccessService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CustomerInvoiceDownloadController extends Controller
{
    public function download(
        Request $request,
        string $orderId,
        CustomerOrderSessionAccessService $access,
        BuildInvoiceViewDataService $invoiceData,
    ): Response {
        $order = $access->resolve($request, $orderId);
        abort_if($order->details_confirmed_at === null, 404);

        $invoice = $order->invoice()->firstOrFail();
        $pdf = Pdf::loadView('staff.invoices.pdf', $invoiceData->build($invoice, 'orders.thank-you.show'))
            ->setPaper('a4', 'portrait')
            ->setOptions([
                'defaultFont' => 'DejaVu Sans',
                'isRemoteEnabled' => false,
                'isPhpEnabled' => false,
                'defaultMediaType' => 'print',
            ]);

        return $pdf->download($invoice->invoice_number.'.pdf');
    }
}
