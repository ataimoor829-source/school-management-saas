<?php

/*
| Authenticated school routes. Loaded inside /s/{school} with `tenant` + `auth`.
| route('families.index') etc. need no {school} argument (URL::defaults).
*/

use App\Http\Controllers\Tenant\ChallanBatchController;
use App\Http\Controllers\Tenant\ChallanController;
use App\Http\Controllers\Tenant\DashboardController;
use App\Http\Controllers\Tenant\FamilyController;
use App\Http\Controllers\Tenant\PaymentController;
use App\Http\Controllers\Tenant\PrintController;
use App\Http\Controllers\Tenant\StudentController;
use App\Http\Controllers\Tenant\WhatsAppController;
use Illuminate\Support\Facades\Route;

Route::get('/', DashboardController::class)->name('tenant.home');

Route::middleware('can:manage-students')->group(function () {
    Route::resource('families', FamilyController::class)->except(['destroy']);
    Route::resource('students', StudentController::class)->except(['show', 'destroy']);
});

Route::middleware('can:manage-fees')->prefix('fees')->group(function () {
    Route::get('challans', [ChallanController::class, 'index'])->name('challans.index');
    Route::get('challans/{challan}', [ChallanController::class, 'show'])->name('challans.show');
    Route::post('challans/{challan}/cancel', [ChallanController::class, 'cancel'])
        ->middleware('can:cancel-challans')->name('challans.cancel');

    Route::get('generate', [ChallanBatchController::class, 'create'])->name('batches.create');
    Route::post('generate', [ChallanBatchController::class, 'store'])->name('batches.store');
    Route::get('batches/{batch}', [ChallanBatchController::class, 'show'])->name('batches.show');

    Route::get('lookup', [PaymentController::class, 'lookup'])->name('payments.lookup');
    Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
    Route::post('payments', [PaymentController::class, 'store'])->name('payments.store');
    Route::get('payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
    Route::post('payments/{payment}/void', [PaymentController::class, 'void'])
        ->middleware('can:void-payments')->name('payments.void');
    Route::post('payments/{payment}/whatsapp', [PaymentController::class, 'whatsapp'])->name('payments.whatsapp');

    Route::get('print/challans/{challan}', [PrintController::class, 'challan'])->name('print.challan');
    Route::get('print/batches/{batch}', [PrintController::class, 'batch'])->name('print.batch');
    Route::get('print/receipts/{payment}', [PrintController::class, 'receipt'])->name('print.receipt');

    Route::get('whatsapp', [WhatsAppController::class, 'index'])->name('whatsapp.index');
    Route::post('whatsapp/queue', [WhatsAppController::class, 'store'])->name('whatsapp.queue');
    Route::patch('whatsapp/{message}', [WhatsAppController::class, 'update'])->name('whatsapp.update');
});
