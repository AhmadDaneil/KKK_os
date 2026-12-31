<?php

use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminInvoiceController;
use App\Http\Controllers\Admin\AdminPasswordResetController;
use App\Http\Controllers\Admin\AdminStaffController;
use App\Http\Controllers\Admin\CustomerFormPreviewController;
use App\Http\Controllers\BalancePaymentReturnController;
use App\Http\Controllers\BookingPaymentReturnController;
use App\Http\Controllers\BrandBookingController;
use App\Http\Controllers\CustomerBalanceReceiptController;
use App\Http\Controllers\CustomerBillplzBalancePaymentController;
use App\Http\Controllers\CustomerBookingPaymentController;
use App\Http\Controllers\CustomerCourierProofController;
use App\Http\Controllers\CustomerDashboardAccessController;
use App\Http\Controllers\CustomerDashboardController;
use App\Http\Controllers\CustomerDepositReceiptController;
use App\Http\Controllers\CustomerInvoiceDownloadController;
use App\Http\Controllers\CustomerOrderConfirmController;
use App\Http\Controllers\CustomerOrderDraftController;
use App\Http\Controllers\CustomerOrderReviewController;
use App\Http\Controllers\CustomerOrderThankYouController;
use App\Http\Controllers\CustomerPackingProofController;
use App\Http\Controllers\CustomerPaymentReceiptController;
use App\Http\Controllers\CustomerProgressUpdateController;
use App\Http\Controllers\DevBalancePaymentController;
use App\Http\Controllers\DevDesignJobController;
use App\Http\Controllers\DevFulfilmentJobController;
use App\Http\Controllers\DevMergeJobController;
use App\Http\Controllers\DevOrderController;
use App\Http\Controllers\DevPackingJobController;
use App\Http\Controllers\DevPrintJobController;
use App\Http\Controllers\PublicCalendarController;
use App\Http\Controllers\PublicOrderController;
use App\Http\Controllers\ShortCustomerOrderLinkController;
use App\Http\Controllers\Staff\StaffArtworkProofController;
use App\Http\Controllers\Staff\StaffAuthController;
use App\Http\Controllers\Staff\StaffBalancePaymentController;
use App\Http\Controllers\Staff\StaffBatchArtworkController;
use App\Http\Controllers\Staff\StaffCorrectionPaymentController;
use App\Http\Controllers\Staff\StaffDashboardController;
use App\Http\Controllers\Staff\StaffDepositPaymentController;
use App\Http\Controllers\Staff\StaffDesignerNameController;
use App\Http\Controllers\Staff\StaffDesignWorkflowController;
use App\Http\Controllers\Staff\StaffDigitalDesignerController;
use App\Http\Controllers\Staff\StaffInvoiceController;
use App\Http\Controllers\Staff\StaffJobClaimController;
use App\Http\Controllers\Staff\StaffManualOrderController;
use App\Http\Controllers\Staff\StaffManualPaymentController;
use App\Http\Controllers\Staff\StaffOrderController;
use App\Http\Controllers\Staff\StaffOrderDeletionController;
use App\Http\Controllers\Staff\StaffOrderLifecycleController;
use App\Http\Controllers\Staff\StaffOrderProgressUpdateController;
use App\Http\Controllers\Staff\StaffPackingWorkflowController;
use App\Http\Controllers\Staff\StaffPaymentReminderController;
use App\Http\Controllers\Staff\StaffPhotoshopController;
use App\Http\Controllers\Staff\StaffPostOrderAddOnController;
use App\Http\Controllers\Staff\StaffPrintingWorkflowController;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::get('/', [PublicOrderController::class, 'landing'])->name('home');

foreach (['royalicious', 'destinasi-raja-sehari', 'cetaking'] as $brand) {
    Route::get("/{$brand}", [PublicOrderController::class, 'landing'])
        ->defaults('brand', $brand)->name("brand-pages.{$brand}.home");
    Route::view("/{$brand}/privasi", 'public.privacy')->defaults('brand', $brand)->name("brand-pages.{$brand}.privacy");
    Route::view("/{$brand}/terma", 'public.terms')->defaults('brand', $brand)->name("brand-pages.{$brand}.terms");
    Route::get("/{$brand}/akses-tempahan", [CustomerDashboardAccessController::class, 'create'])
        ->defaults('brand', $brand)->name("brand-pages.{$brand}.access");
    Route::post("/{$brand}/akses-tempahan", [CustomerDashboardAccessController::class, 'store'])
        ->defaults('brand', $brand)->middleware('throttle:20,1')->name("brand-pages.{$brand}.access.store");
    Route::get("/{$brand}/semak-progress", [PublicOrderController::class, 'progress'])
        ->defaults('brand', $brand)->name("brand-pages.{$brand}.progress");
    Route::post("/{$brand}/semak-progress", [PublicOrderController::class, 'lookupProgress'])
        ->defaults('brand', $brand)->middleware('throttle:10,1')->name("brand-pages.{$brand}.progress.lookup");
}
Route::view('/privasi', 'public.privacy')->name('public.privacy');
Route::view('/terma', 'public.terms')->name('public.terms');

Route::get('/kalendar/jakim', [PublicCalendarController::class, 'convert'])
    ->middleware('throttle:60,1')
    ->name('public.calendar.convert');

Route::get('/tempah', [PublicOrderController::class, 'create'])
    ->name('public.orders.create');
Route::get('/tempahan/{brand}', [BrandBookingController::class, 'create'])
    ->whereIn('brand', ['kingkadkahwin', 'destinasi-raja-sehari', 'cetaking', 'royalicious'])
    ->name('public.orders.brand-booking.create');
Route::post('/tempahan/{brand}', [BrandBookingController::class, 'store'])
    ->whereIn('brand', ['kingkadkahwin', 'destinasi-raja-sehari', 'cetaking', 'royalicious'])
    ->middleware('throttle:6,1')->block(90, 10)
    ->name('public.orders.brand-booking.store');

Route::get('/tempahan/{brand}/kuantiti', [BrandBookingController::class, 'quantities'])
    ->whereIn('brand', ['kingkadkahwin', 'destinasi-raja-sehari', 'cetaking', 'royalicious'])
    ->name('public.orders.brand-booking.quantities');
Route::post('/tempahan/{brand}/bayar', [BrandBookingController::class, 'checkout'])
    ->whereIn('brand', ['kingkadkahwin', 'destinasi-raja-sehari', 'cetaking', 'royalicious'])
    ->middleware('throttle:6,1')->block(90, 10)
    ->name('public.orders.brand-booking.checkout');

Route::get('/tempah/{brand}', [PublicOrderController::class, 'create'])
    ->whereIn('brand', ['kingkadkahwin', 'destinasi-raja-sehari', 'cetaking', 'royalicious'])
    ->name('public.orders.create.brand');
Route::get('/tempah-ujian', [PublicOrderController::class, 'testOrder'])
    ->name('public.orders.test.create');
Route::post('/tempah-ujian', [PublicOrderController::class, 'storeTestOrder'])
    ->middleware('throttle:5,1')
    ->name('public.orders.test.store');

Route::get('/pembayaran/booking/{reference}', [BookingPaymentReturnController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('payments.booking.return');
Route::get('/pembayaran/baki/{reference}', [BalancePaymentReturnController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('payments.balance.return');

Route::get('/akses-tempahan', [CustomerDashboardAccessController::class, 'create'])
    ->name('orders.access.create');
Route::post('/akses-tempahan', [CustomerDashboardAccessController::class, 'store'])
    ->middleware('throttle:20,1')
    ->name('orders.access.store');
Route::post('/order/{orderId}/logout', [CustomerDashboardAccessController::class, 'destroy'])
    ->name('orders.access.destroy');

Route::get('/order/{orderId}/payments/{payment}/receipt', [CustomerPaymentReceiptController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('payments.receipt.show');

Route::get('/semak-progress', [PublicOrderController::class, 'progress'])
    ->name('public.orders.progress');

Route::post('/semak-progress', [PublicOrderController::class, 'lookupProgress'])
    ->middleware('throttle:10,1')
    ->name('public.orders.progress.lookup');

Route::get('/p/{reference}', [ShortCustomerOrderLinkController::class, 'progress'])
    ->where('reference', '[A-Za-z]{2,3}[0-9]{6}-[0-9]{3}')
    ->middleware('throttle:60,1')
    ->name('orders.short-progress');

Route::get('/f/{token}', [ShortCustomerOrderLinkController::class, 'form'])
    ->where('token', '[A-Za-z0-9]{40,64}')
    ->middleware('throttle:30,1')
    ->name('orders.short-form');

Route::post('/order/{orderId}/balance-receipt', [CustomerBalanceReceiptController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('orders.balance-receipt.store');

Route::post('/order/{orderId}/balance-payment/billplz', [CustomerBillplzBalancePaymentController::class, 'store'])
    ->middleware('throttle:balance-payment')
    ->name('orders.balance-payment.billplz.store');

/*
|--------------------------------------------------------------------------
| Admin Routes
|--------------------------------------------------------------------------
*/

Route::get('/admin/login', [AdminAuthController::class, 'create'])
    ->name('admin.login');

Route::post('/admin/login', [AdminAuthController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('admin.login.store');

Route::middleware('guest:admin')->prefix('admin')->name('admin.password.')->group(function () {
    Route::get('/forgot-password', [AdminPasswordResetController::class, 'createRequest'])->name('request');
    Route::post('/forgot-password', [AdminPasswordResetController::class, 'storeRequest'])
        ->middleware('throttle:5,1')
        ->name('email');
    Route::get('/reset-password/{token}', [AdminPasswordResetController::class, 'createReset'])->name('reset');
    Route::post('/reset-password', [AdminPasswordResetController::class, 'storeReset'])
        ->middleware('throttle:5,1')
        ->name('update');
});

Route::middleware(['portal.session:admin', 'auth:admin', 'active.staff', 'staff.role:ADMIN'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::get('/customer-form-preview', [CustomerFormPreviewController::class, 'show'])->name('customer-form-preview');
        Route::get('/customer-form-preview/document', [CustomerFormPreviewController::class, 'document'])->name('customer-form-preview.document');
        Route::get('/customer-form-preview/summary', [CustomerFormPreviewController::class, 'summary'])->name('customer-form-preview.summary');
        Route::get('/invoices', [AdminInvoiceController::class, 'index'])->name('invoices.index');
        Route::post('/logout', [AdminAuthController::class, 'destroy'])->name('logout');

        Route::get('/staff', [AdminStaffController::class, 'index'])->name('staff.index');
        Route::post('/staff', [AdminStaffController::class, 'store'])->name('staff.store');
        Route::put('/staff/{user}', [AdminStaffController::class, 'update'])->name('staff.update');
        Route::put('/staff/{user}/password', [AdminStaffController::class, 'updatePassword'])->name('staff.password.update');
        Route::delete('/staff/{user}', [AdminStaffController::class, 'destroy'])->name('staff.destroy');

        Route::get('/orders', [StaffOrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/find', [AdminDashboardController::class, 'findOrder'])->name('orders.find');
        Route::get('/motion-video-alive-card', [StaffDigitalDesignerController::class, 'index'])
            ->name('digital-designer.orders.index');
        Route::get('/motion-video-alive-card/page-csv', [StaffDigitalDesignerController::class, 'downloadPageCsv'])
            ->name('digital-designer.orders.page-csv');
        Route::get('/motion-video-alive-card/{order}/csv', [StaffDigitalDesignerController::class, 'downloadCsv'])
            ->name('digital-designer.orders.csv');
        Route::get('/orders/{orderId}', [StaffOrderController::class, 'show'])->name('orders.show');
        Route::get('/invoices/{invoice}/print', [StaffInvoiceController::class, 'print'])
            ->middleware(['auth:admin', 'active.staff', 'staff.role:ADMIN'])
            ->name('invoices.print');
        Route::get('/invoices/{invoice}/download', [StaffInvoiceController::class, 'download'])
            ->middleware(['auth:admin', 'active.staff', 'staff.role:ADMIN'])
            ->name('invoices.download');
        Route::get('/orders/{orderId}/gambar-pengantin/{side}', [StaffOrderController::class, 'downloadCustomerPhoto'])
            ->name('orders.customer-photo');
        Route::get('/progress-updates/{progressUpdate}/attachment', [StaffOrderProgressUpdateController::class, 'attachment'])
            ->name('progress-updates.attachment');
        Route::get('/design-jobs/{designJob}/proof', [StaffArtworkProofController::class, 'show'])
            ->name('design-jobs.proof.show');
        Route::delete('/orders/{orderId}', [StaffOrderDeletionController::class, 'destroy'])
            ->name('orders.destroy');
        Route::post('/orders/{order}/cancel', [StaffOrderLifecycleController::class, 'cancel'])
            ->name('orders.cancel');

        Route::get('/payments/{payment}/receipt', [StaffDepositPaymentController::class, 'receipt'])
            ->name('payments.receipt');
        Route::middleware('staff.role:'.User::ROLE_CUSTOMER_SERVICE)->group(function () {
            Route::post('/orders/{order}/manual-payment', [StaffManualPaymentController::class, 'store'])->name('payments.manual.store');
            Route::get('/payments/{payment}/manual-receipt', [StaffManualPaymentController::class, 'receipt'])->name('payments.manual.receipt');
        });
        Route::post('/payments/{payment}/approve-deposit', [StaffDepositPaymentController::class, 'approve'])
            ->name('payments.deposit.approve');
        Route::post('/payments/{payment}/reject-deposit', [StaffDepositPaymentController::class, 'reject'])
            ->name('payments.deposit.reject');
        Route::post('/payments/{payment}/approve-correction', [StaffCorrectionPaymentController::class, 'approve'])->name('payments.correction.approve');
        Route::post('/payments/{payment}/reject-correction', [StaffCorrectionPaymentController::class, 'reject'])->name('payments.correction.reject');
        Route::post('/payments/{payment}/approve-balance', [StaffBalancePaymentController::class, 'approve'])
            ->name('payments.balance.approve');
        Route::post('/payments/{payment}/reject-balance', [StaffBalancePaymentController::class, 'reject'])
            ->name('payments.balance.reject');

        Route::post('/design-jobs/{designJob}/start', [StaffDesignWorkflowController::class, 'start'])
            ->name('design-jobs.start');
        Route::post('/design-jobs/{designJob}/resume-correction', [StaffDesignWorkflowController::class, 'resumeCorrection'])
            ->name('design-jobs.resume-correction');
        Route::post('/design-jobs/{designJob}/artwork', [StaffDesignWorkflowController::class, 'uploadArtwork'])
            ->name('design-jobs.artwork.store');
        Route::post('/design-jobs/{designJob}/mark-ready', [StaffDesignWorkflowController::class, 'markReady'])
            ->name('design-jobs.mark-ready');

        Route::post('/print-jobs/{printJob}/start', [StaffPrintingWorkflowController::class, 'start'])
            ->name('print-jobs.start');
        Route::post('/print-jobs/{printJob}/mark-printed', [StaffPrintingWorkflowController::class, 'markPrinted'])
            ->name('print-jobs.mark-printed');
        Route::get('/print-jobs/{printJob}/progress-files/{file}', [StaffPrintingWorkflowController::class, 'showProgressFile'])
            ->name('print-jobs.progress-files.show');

        Route::post('/packing-jobs/{packingJob}/start', [StaffPackingWorkflowController::class, 'start'])
            ->name('packing-jobs.start');
        Route::post('/packing-jobs/{packingJob}/checklist-draft', [StaffPackingWorkflowController::class, 'saveChecklistDraft'])
            ->name('packing-jobs.checklist-draft.store');
        Route::patch('/packing-jobs/{packingJob}/completion-draft', [StaffPackingWorkflowController::class, 'updateCompletionDraft'])
            ->name('packing-jobs.completion-draft.update');
        Route::post('/packing-jobs/{packingJob}/completion-draft/proofs', [StaffPackingWorkflowController::class, 'storeCompletionDraftProofs'])
            ->middleware('throttle:10,1')
            ->name('packing-jobs.completion-draft.proofs.store');
        Route::get('/packing-jobs/{packingJob}/completion-draft/proofs/{proofKey}', [StaffPackingWorkflowController::class, 'showCompletionDraftProof'])
            ->name('packing-jobs.completion-draft.proofs.show');
        Route::delete('/packing-jobs/{packingJob}/completion-draft/proofs/{proofKey}', [StaffPackingWorkflowController::class, 'destroyCompletionDraftProof'])
            ->name('packing-jobs.completion-draft.proofs.destroy');
        Route::post('/packing-jobs/{packingJob}/items/{packingItem}/verify', [StaffPackingWorkflowController::class, 'verifyItem'])
            ->name('packing-jobs.items.verify');
        Route::post('/packing-jobs/{packingJob}/mark-packed', [StaffPackingWorkflowController::class, 'markPacked'])
            ->name('packing-jobs.mark-packed');
        Route::post('/packing-jobs/{packingJob}/complete-courier', [StaffPackingWorkflowController::class, 'completeCourier'])
            ->name('packing-jobs.complete-courier');
        Route::post('/packing-jobs/{packingJob}/collect-pickup', [StaffPackingWorkflowController::class, 'collectPickup'])
            ->name('packing-jobs.collect-pickup');
        Route::get('/packing-jobs/{packingJob}/proof', [StaffPackingWorkflowController::class, 'showProof'])
            ->name('packing-jobs.proof.show');
        Route::get('/packing-jobs/{packingJob}/proof-files/{packingJobProof}', [StaffPackingWorkflowController::class, 'showProofFile'])
            ->name('packing-jobs.proof-files.show');
    });

/*
|--------------------------------------------------------------------------
| Customer Routes
|--------------------------------------------------------------------------
*/

Route::get('/order/{orderId}', [CustomerDashboardController::class, 'show'])
    ->name('orders.dashboard');

Route::get('/order/{orderId}/sides/{side}/customer-photo-preview', [CustomerDashboardController::class, 'photoPreview'])
    ->whereIn('side', ['LELAKI', 'PEREMPUAN'])
    ->middleware('throttle:30,1')
    ->name('orders.customer-photo-preview');

Route::get('/order/{orderId}/progress-updates/{progressUpdate}/attachment', [CustomerProgressUpdateController::class, 'attachment'])
    ->name('orders.progress-updates.attachment');
Route::get('/order/{orderId}/courier-proof', [CustomerCourierProofController::class, 'show'])
    ->name('orders.courier-proof.show');
Route::get('/order/{orderId}/packing-proof', [CustomerPackingProofController::class, 'show'])
    ->middleware('throttle:60,1')
    ->name('orders.packing-proof.show');
Route::get('/order/{orderId}/packing-proofs/{packingJobProof}', [CustomerPackingProofController::class, 'showFile'])
    ->middleware('throttle:60,1')
    ->whereNumber('packingJobProof')
    ->name('orders.packing-proofs.show');

Route::post(
    '/order/{orderId}/draft',
    [CustomerOrderDraftController::class, 'update']
)->name('orders.draft.update');

Route::post('/order/{orderId}/deposit-receipt', [CustomerDepositReceiptController::class, 'update'])
    ->name('orders.deposit-receipt.update');

// Support dashboards that were open before the Order ID step was removed.
Route::get('/order/{orderId}/order-id', function (string $orderId) {
    return redirect()->route('orders.review.show', ['orderId' => $orderId]);
})->name('orders.order-id.legacy');

Route::get(
    '/order/{orderId}/review',
    fn (string $orderId) => redirect()->route('orders.review.show', ['orderId' => $orderId])
)->name('orders.review.legacy');

Route::get(
    '/order/{orderId}/summary',
    [CustomerOrderReviewController::class, 'show']
)->name('orders.review.show');

Route::post(
    '/order/{orderId}/booking-payment',
    [CustomerBookingPaymentController::class, 'store']
)->middleware('throttle:10,1')->name('orders.booking-payment.store');

Route::post(
    '/order/{orderId}/confirm',
    [CustomerOrderConfirmController::class, 'store']
)->name('orders.confirm.store');

Route::get(
    '/order/{orderId}/thank-you',
    [CustomerOrderThankYouController::class, 'show']
)->name('orders.thank-you.show');

Route::get('/order/{orderId}/invoice/download', [CustomerInvoiceDownloadController::class, 'download'])
    ->name('orders.invoice.download');

/*
|--------------------------------------------------------------------------
| Staff Production Routes
|--------------------------------------------------------------------------
|
| Staff routes require an authenticated, active staff identity so every
| operational action remains attributable to the staff member who performed it.
|
| Role-specific actions receive an additional staff.role middleware.
|
*/

Route::get('/staff/login', [StaffAuthController::class, 'create'])
    ->name('staff.login');

Route::post('/staff/login', [StaffAuthController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('staff.login.store');

Route::middleware(['portal.session:staff', 'auth:staff', 'active.staff'])
    ->prefix('staff')
    ->name('staff.')
    ->group(function () {
        Route::post('/orders/{order}/payment-reminder', StaffPaymentReminderController::class)
            ->middleware('throttle:6,1')->name('orders.payment-reminder');
        Route::get('/', [StaffDashboardController::class, 'index'])
            ->name('dashboard');

        Route::post('/logout', [StaffAuthController::class, 'destroy'])
            ->name('logout');

        Route::get('/digital-designer/orders', [StaffDigitalDesignerController::class, 'index'])
            ->middleware('staff.role:'.User::ROLE_DIGITAL_DESIGNER)
            ->name('digital-designer.orders.index');
        Route::post('/digital-designer/orders/bulk-complete', [StaffDigitalDesignerController::class, 'bulkComplete'])
            ->middleware('staff.role:'.User::ROLE_DIGITAL_DESIGNER)
            ->name('digital-designer.orders.bulk-complete');
        Route::post('/digital-designer/orders/bulk-claim', [StaffDigitalDesignerController::class, 'bulkClaim'])->name('digital-designer.orders.bulk-claim');
        Route::post('/digital-designer/orders/{order}/claim', [StaffDigitalDesignerController::class, 'claim'])
            ->middleware('staff.role:'.User::ROLE_DIGITAL_DESIGNER)
            ->name('digital-designer.orders.claim');
        Route::get('/digital-designer/orders/page-csv', [StaffDigitalDesignerController::class, 'downloadPageCsv'])
            ->middleware('staff.role:'.User::ROLE_DIGITAL_DESIGNER)
            ->name('digital-designer.orders.page-csv');
        Route::get('/digital-designer/orders/{order}/csv', [StaffDigitalDesignerController::class, 'downloadCsv'])
            ->middleware('staff.role:'.User::ROLE_DIGITAL_DESIGNER)
            ->name('digital-designer.orders.csv');

        Route::get('/orders', [StaffOrderController::class, 'index'])
            ->name('orders.index');
        Route::middleware('staff.role:'.User::ROLE_DESIGNER)->group(function () {
            Route::get('/designers', [StaffDesignerNameController::class, 'index'])->name('designers.index');
            Route::post('/designers', [StaffDesignerNameController::class, 'store'])->name('designers.store');
            Route::delete('/designers/{designerName}', [StaffDesignerNameController::class, 'destroy'])->name('designers.destroy');
            Route::post('/orders/{order}/assign-designer', [StaffDesignerNameController::class, 'assign'])->name('orders.assign-designer');
        });
        Route::middleware('staff.role:'.User::ROLE_CUSTOMER_SERVICE)->group(function () {
            Route::get('/orders/create', [StaffManualOrderController::class, 'create'])->name('orders.create');
            Route::post('/orders', [StaffManualOrderController::class, 'store'])->name('orders.store');
        });
        Route::post('/orders/bulk-complete', [StaffOrderController::class, 'bulkComplete'])
            ->middleware('staff.role:'.User::ROLE_DESIGNER.','.User::ROLE_PRODUCTION)
            ->name('orders.bulk-complete');
        Route::post('/orders/bulk-claim', [StaffJobClaimController::class, 'bulkClaim'])
            ->middleware('staff.role:'.User::ROLE_DESIGNER.','.User::ROLE_PRODUCTION.','.User::ROLE_OM)
            ->name('orders.bulk-claim');
        Route::post('/orders/bulk-start', [StaffOrderController::class, 'bulkStart'])
            ->middleware('staff.role:'.User::ROLE_DESIGNER.','.User::ROLE_PRODUCTION)
            ->name('orders.bulk-start');
        Route::post('/orders/{order}/claim-design', [StaffOrderController::class, 'claimDesignOrder'])
            ->middleware('staff.role:'.User::ROLE_DESIGNER)
            ->name('orders.claim-design');

        Route::get('/orders/{orderId}', [StaffOrderController::class, 'show'])
            ->name('orders.show');
        Route::post('/orders/{order}/post-order-add-ons', [StaffPostOrderAddOnController::class, 'store'])
            ->middleware('staff.role:'.User::ROLE_CUSTOMER_SERVICE)
            ->name('orders.post-order-add-ons.store');
        Route::get('/orders/{orderId}/gambar-pengantin/{side}', [StaffOrderController::class, 'downloadCustomerPhoto'])
            ->name('orders.customer-photo');
        Route::get('/progress-updates/{progressUpdate}/attachment', [StaffOrderProgressUpdateController::class, 'attachment'])
            ->name('progress-updates.attachment');
        Route::get('/design-jobs/{designJob}/proof', [StaffArtworkProofController::class, 'show'])
            ->name('design-jobs.proof.show');

        Route::get('/invoices/{invoice}/print', [StaffInvoiceController::class, 'print'])
            ->middleware('staff.role:ADMIN,'.User::ROLE_CUSTOMER_SERVICE.','.User::ROLE_PRODUCTION.','.User::ROLE_DESIGNER)
            ->name('invoices.print');
        Route::get('/invoices/{invoice}/download', [StaffInvoiceController::class, 'download'])
            ->middleware('staff.role:ADMIN,'.User::ROLE_CUSTOMER_SERVICE.','.User::ROLE_PRODUCTION.','.User::ROLE_DESIGNER)
            ->name('invoices.download');

        Route::post('/orders/{order}/progress-updates', [StaffOrderProgressUpdateController::class, 'store'])
            ->middleware('staff.role:DESIGNER,PRODUCTION,'.User::ROLE_OM)
            ->name('orders.progress-updates.store');

        /*
        |--------------------------------------------------------------------------
        | Admin Actions
        |--------------------------------------------------------------------------
        |
        | ADMIN may monitor orders and manage lifecycle or payment actions.
        |
        */

        Route::post('/orders/{order}/manual-payment', [StaffManualPaymentController::class, 'store'])->name('payments.manual.store');
        Route::get('/payments/{payment}/manual-receipt', [StaffManualPaymentController::class, 'receipt'])->name('payments.manual.receipt');

        Route::middleware('staff.role:ADMIN,'.User::ROLE_OM)->group(function () {
            Route::delete('/orders/{orderId}', [StaffOrderDeletionController::class, 'destroy'])
                ->name('orders.destroy');
            Route::post('/orders/{order}/cancel', [StaffOrderLifecycleController::class, 'cancel'])
                ->name('orders.cancel');
            Route::get('/payments/{payment}/receipt', [StaffDepositPaymentController::class, 'receipt'])
                ->name('payments.receipt');
            Route::post('/payments/{payment}/approve-deposit', [StaffDepositPaymentController::class, 'approve'])
                ->name('payments.deposit.approve');
            Route::post('/payments/{payment}/reject-deposit', [StaffDepositPaymentController::class, 'reject'])
                ->name('payments.deposit.reject');
            Route::post('/payments/{payment}/approve-correction', [StaffCorrectionPaymentController::class, 'approve'])->name('payments.correction.approve');
            Route::post('/payments/{payment}/reject-correction', [StaffCorrectionPaymentController::class, 'reject'])->name('payments.correction.reject');
            Route::post('/payments/{payment}/approve-balance', [StaffBalancePaymentController::class, 'approve'])
                ->name('payments.balance.approve');
            Route::post('/payments/{payment}/reject-balance', [StaffBalancePaymentController::class, 'reject'])
                ->name('payments.balance.reject');
        });

        /*
        |--------------------------------------------------------------------------
        | Designer Actions
        |--------------------------------------------------------------------------
        |
        | DESIGNER may claim open jobs and operate jobs they own.
        | Job ownership is additionally enforced by the production controller.
        |
        */

        Route::middleware('staff.role:DESIGNER')->group(function () {
            Route::post(
                '/design-jobs/{designJob}/claim',
                [StaffJobClaimController::class, 'claimDesign']
            )->name('design-jobs.claim');

            Route::post(
                '/orders/photoshop/batch-csv',
                [StaffOrderController::class, 'downloadDesignQueueCsv']
            )->name('orders.photoshop.batch-csv');

            Route::get(
                '/orders/{order}/photoshop/csv',
                [StaffPhotoshopController::class, 'downloadCsv']
            )->name('orders.photoshop.csv');

            Route::post(
                '/orders/{order}/photoshop/launch',
                [StaffPhotoshopController::class, 'launch']
            )->name('orders.photoshop.launch');

            Route::post(
                '/design-jobs/{designJob}/start',
                [StaffDesignWorkflowController::class, 'start']
            )->name('design-jobs.start');

            Route::post(
                '/design-jobs/{designJob}/resume-correction',
                [StaffDesignWorkflowController::class, 'resumeCorrection']
            )->name('design-jobs.resume-correction');

            Route::post('/design-jobs/{designJob}/product-files', [StaffDesignWorkflowController::class, 'uploadProductFiles'])->name('design-jobs.product-files.store');
            Route::get('/design-jobs/{designJob}/product-files/{event}', [StaffDesignWorkflowController::class, 'downloadProductFile'])->name('design-jobs.product-files.download');

            Route::post(
                '/design-jobs/{designJob}/artwork',
                [StaffDesignWorkflowController::class, 'uploadArtwork']
            )->name('design-jobs.artwork.store');

            Route::post(
                '/orders/{order}/design-artworks',
                [StaffBatchArtworkController::class, 'store']
            )->name('orders.design-artworks.store');

            Route::post(
                '/orders/{order}/design-jobs/mark-ready',
                [StaffBatchArtworkController::class, 'markReady']
            )->name('orders.design-jobs.mark-ready');

            Route::post(
                '/design-jobs/{designJob}/mark-ready',
                [StaffDesignWorkflowController::class, 'markReady']
            )->name('design-jobs.mark-ready');
        });
        /*
        |--------------------------------------------------------------------------
        | Printing Actions
        |--------------------------------------------------------------------------
        |
        | PRODUCTION staff may claim paid jobs and operate jobs they own.
        | Job ownership is additionally enforced by the production controller.
        |
        */

        Route::get(
            '/print-jobs/{printJob}/progress-files/{file}',
            [StaffPrintingWorkflowController::class, 'showProgressFile']
        )
            ->middleware('staff.role:PRODUCTION,'.User::ROLE_OM)
            ->name('print-jobs.progress-files.show');

        Route::middleware('staff.role:PRODUCTION')->group(function () {
            Route::post(
                '/print-jobs/{printJob}/claim',
                [StaffJobClaimController::class, 'claimPrint']
            )->name('print-jobs.claim');

            Route::post(
                '/print-jobs/{printJob}/start',
                [StaffPrintingWorkflowController::class, 'start']
            )->name('print-jobs.start');

            Route::post(
                '/print-jobs/{printJob}/mark-printed',
                [StaffPrintingWorkflowController::class, 'markPrinted']
            )->name('print-jobs.mark-printed');

            Route::post('/orders/{order}/print-jobs/mark-both-printed', [StaffPrintingWorkflowController::class, 'markBothPrinted'])
                ->name('orders.print-jobs.mark-both-printed');
        });

        /*
            |--------------------------------------------------------------------------
            | Packing Actions
            |--------------------------------------------------------------------------
            |
            | OM staff may claim open packing work and operate claimed jobs.
            |
            */

        Route::middleware('staff.role:OPERATION_MANAGEMENT')->group(function () {
            Route::post(
                '/packing-jobs/{packingJob}/claim',
                [StaffJobClaimController::class, 'claimPacking']
            )->name('packing-jobs.claim');
            Route::get(
                '/packing-jobs/{packingJob}/proof',
                [StaffPackingWorkflowController::class, 'showProof']
            )->name('packing-jobs.proof.show');

            Route::get(
                '/packing-jobs/{packingJob}/proof-files/{packingJobProof}',
                [StaffPackingWorkflowController::class, 'showProofFile']
            )->name('packing-jobs.proof-files.show');

            Route::post(
                '/packing-jobs/{packingJob}/start',
                [StaffPackingWorkflowController::class, 'start']
            )->name('packing-jobs.start');
            Route::post(
                '/packing-jobs/{packingJob}/checklist-draft',
                [StaffPackingWorkflowController::class, 'saveChecklistDraft']
            )->name('packing-jobs.checklist-draft.store');
            Route::patch(
                '/packing-jobs/{packingJob}/completion-draft',
                [StaffPackingWorkflowController::class, 'updateCompletionDraft']
            )->name('packing-jobs.completion-draft.update');
            Route::post(
                '/packing-jobs/{packingJob}/completion-draft/proofs',
                [StaffPackingWorkflowController::class, 'storeCompletionDraftProofs']
            )->middleware('throttle:10,1')->name('packing-jobs.completion-draft.proofs.store');
            Route::get(
                '/packing-jobs/{packingJob}/completion-draft/proofs/{proofKey}',
                [StaffPackingWorkflowController::class, 'showCompletionDraftProof']
            )->name('packing-jobs.completion-draft.proofs.show');
            Route::delete(
                '/packing-jobs/{packingJob}/completion-draft/proofs/{proofKey}',
                [StaffPackingWorkflowController::class, 'destroyCompletionDraftProof']
            )->name('packing-jobs.completion-draft.proofs.destroy');

            Route::post(
                '/packing-jobs/{packingJob}/items/{packingItem}/verify',
                [StaffPackingWorkflowController::class, 'verifyItem']
            )->name('packing-jobs.items.verify');

            Route::post(
                '/packing-jobs/{packingJob}/mark-packed',
                [StaffPackingWorkflowController::class, 'markPacked']
            )->name('packing-jobs.mark-packed');

            Route::post(
                '/packing-jobs/{packingJob}/complete-courier',
                [StaffPackingWorkflowController::class, 'completeCourier']
            )->name('packing-jobs.complete-courier');

            Route::post(
                '/packing-jobs/{packingJob}/collect-pickup',
                [StaffPackingWorkflowController::class, 'collectPickup']
            )->name('packing-jobs.collect-pickup');

        });

    });

/*
|--------------------------------------------------------------------------
| Local Development Routes
|--------------------------------------------------------------------------
|
| These endpoints exist only for local development/testing workflows.
| They MUST NOT be registered in testing, staging, or production.
|
*/

if (app()->environment('local')) {
    Route::post('/dev/orders', [DevOrderController::class, 'store'])
        ->name('dev.orders.store');

    Route::post(
        '/dev/orders/{orderId}/merge-jobs',
        [DevMergeJobController::class, 'store']
    )->name('dev.orders.merge-jobs.store');

    Route::post(
        '/dev/orders/{orderId}/design-jobs',
        [DevDesignJobController::class, 'store']
    )->name('dev.orders.design-jobs.store');

    Route::post(
        '/dev/orders/{orderId}/balance-payment',
        [DevBalancePaymentController::class, 'create']
    )->name('dev.orders.balance-payment.create');

    Route::post(
        '/dev/payments/{paymentId}/pay',
        [DevBalancePaymentController::class, 'pay']
    )->name('dev.payments.pay');

    Route::post(
        '/dev/orders/{orderId}/print-jobs',
        [DevPrintJobController::class, 'store']
    )->name('dev.orders.print-jobs.store');

    Route::post(
        '/dev/orders/{orderId}/packing-job',
        [DevPackingJobController::class, 'store']
    )->name('dev.orders.packing-job.store');

    Route::post(
        '/dev/orders/{orderId}/fulfilment-job',
        [DevFulfilmentJobController::class, 'store']
    )->name('dev.orders.fulfilment-job.store');

    Route::post(
        '/dev/fulfilment-jobs/{fulfilmentJobId}/collect',
        [DevFulfilmentJobController::class, 'collect']
    )->name('dev.fulfilment-jobs.collect');
}
