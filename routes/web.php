<?php

use App\Http\Controllers\PilotController;
use App\Http\Controllers\AccountingController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\HrController;
use App\Http\Controllers\CommercialController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [PilotController::class, 'login'])->name('login');
Route::post('/login', [PilotController::class, 'authenticate'])->middleware('throttle:6,1');
Route::post('/logout', [PilotController::class, 'logout'])->middleware('auth');
Route::redirect('/', '/dashboard');
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [PilotController::class, 'dashboard']);
    Route::get('/projects/{project}', [PilotController::class, 'project']);
    Route::post('/machines/{machine}/requests', [PilotController::class, 'requestRepair'])->middleware('throttle:10,1');
    Route::post('/quotations/{quotation}/approve', [PilotController::class, 'approveQuotation']);
    Route::post('/jobs/{job}/sign-off', [PilotController::class, 'signOff']);
    Route::post('/jobs/{job}/complete', [PilotController::class, 'complete']);
    Route::get('/sales', [CommercialController::class, 'sales']);
    Route::middleware('staff')->group(function () {
        Route::post('/sales/customers', [CommercialController::class, 'storeCustomer']);
        Route::post('/sales/invoices', [CommercialController::class, 'storeSale']);
        Route::post('/sales/invoices/{invoice}/payments', [CommercialController::class, 'receivePayment']);
        Route::get('/purchasing', [CommercialController::class, 'suppliers']);
        Route::post('/purchasing/suppliers', [CommercialController::class, 'storeSupplier']);
        Route::post('/purchasing/bills', [CommercialController::class, 'storeBill']);
        Route::post('/purchasing/bills/{bill}/payments', [CommercialController::class, 'paySupplier']);
        Route::get('/accounting', [AccountingController::class, 'index']);
        Route::post('/accounting/accounts', [AccountingController::class, 'storeAccount']);
        Route::post('/accounting/journals', [AccountingController::class, 'storeJournal']);
        Route::get('/inventory', [InventoryController::class, 'index']);
        Route::post('/inventory/items', [InventoryController::class, 'storeItem']);
        Route::post('/inventory/items/{item}/movements', [InventoryController::class, 'storeMovement']);
        Route::get('/hr', [HrController::class, 'index']);
        Route::post('/hr/employees', [HrController::class, 'storeEmployee']);
        Route::post('/hr/attendance', [HrController::class, 'attendance']);
        Route::post('/hr/leave', [HrController::class, 'storeLeave']);
        Route::post('/hr/leave/{leave}/decision', [HrController::class, 'decideLeave']);
        Route::post('/hr/payroll', [HrController::class, 'createPayroll']);
        Route::get('/hr/payroll/{period}', [HrController::class, 'payroll']);
        Route::post('/hr/payroll/lines/{line}', [HrController::class, 'updatePayrollLine']);
        Route::post('/hr/payroll/{period}/post', [HrController::class, 'postPayroll']);
    });
});
