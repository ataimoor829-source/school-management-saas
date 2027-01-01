<?php

/*
| Authenticated school routes. Loaded inside /s/{school} with `tenant` + `auth`.
| route('families.index') etc. need no {school} argument (URL::defaults).
*/

use App\Http\Controllers\Tenant\AttendanceController;
use App\Http\Controllers\Tenant\CashController;
use App\Http\Controllers\Tenant\ChallanBatchController;
use App\Http\Controllers\Tenant\ChallanController;
use App\Http\Controllers\Tenant\DashboardController;
use App\Http\Controllers\Tenant\DataController;
use App\Http\Controllers\Tenant\ExamController;
use App\Http\Controllers\Tenant\FamilyController;
use App\Http\Controllers\Tenant\PaymentController;
use App\Http\Controllers\Tenant\PayrollController;
use App\Http\Controllers\Tenant\PrintController;
use App\Http\Controllers\Tenant\ProxyController;
use App\Http\Controllers\Tenant\StaffAttendanceController;
use App\Http\Controllers\Tenant\StaffController;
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

Route::middleware('can:take-attendance')->group(function () {
    Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::post('attendance/sync', [AttendanceController::class, 'sync'])->name('attendance.sync');
});

Route::get('attendance/report', [AttendanceController::class, 'report'])
    ->middleware('can:manage-students')->name('attendance.report');

Route::middleware('can:manage-staff')->group(function () {
    Route::resource('staff', StaffController::class)->except(['show', 'destroy'])->parameters(['staff' => 'staff']);
    Route::get('staff-attendance', [StaffAttendanceController::class, 'index'])->name('staff-attendance.index');
    Route::post('staff-attendance', [StaffAttendanceController::class, 'store'])->name('staff-attendance.store');
    Route::get('proxy', [ProxyController::class, 'index'])->name('proxy.index');
    Route::post('proxy', [ProxyController::class, 'store'])->name('proxy.store');
    Route::delete('proxy/{proxy}', [ProxyController::class, 'destroy'])->name('proxy.destroy');
});

Route::middleware('can:enter-marks')->prefix('exams')->group(function () {
    Route::get('/', [ExamController::class, 'index'])->name('exams.index');
    Route::get('{exam}', [ExamController::class, 'show'])->name('exams.show');
    Route::get('{exam}/marks', [ExamController::class, 'marks'])->name('exams.marks');
    Route::post('{exam}/marks', [ExamController::class, 'saveMarks'])->name('exams.marks.save');
    Route::get('{exam}/results', [ExamController::class, 'results'])->name('exams.results');
    Route::patch('{exam}/results/{result}', [ExamController::class, 'remarks'])->name('exams.remarks');
    Route::get('{exam}/report-cards', [ExamController::class, 'reportCards'])->name('exams.report-cards');

    Route::middleware('can:manage-exams')->group(function () {
        Route::post('/', [ExamController::class, 'store'])->name('exams.store');
        Route::patch('{exam}/papers/{paper}', [ExamController::class, 'updatePaper'])->name('exams.papers.update');
        Route::post('{exam}/compute', [ExamController::class, 'compute'])->name('exams.compute');
        Route::post('{exam}/publish', [ExamController::class, 'publish'])->name('exams.publish');
    });
});

Route::middleware('can:manage-cash')->prefix('cash')->group(function () {
    Route::get('/', [CashController::class, 'index'])->name('cash.index');
    Route::post('entries', [CashController::class, 'store'])->name('cash.store');
    Route::post('entries/{entry}/void', [CashController::class, 'void'])->name('cash.void');
    Route::post('close', [CashController::class, 'close'])->name('cash.close');
    Route::post('categories', [CashController::class, 'storeCategory'])->name('cash.categories.store');
    Route::post('reopen', [CashController::class, 'reopen'])->middleware('can:manage-payroll')->name('cash.reopen');
});

Route::middleware('can:manage-payroll')->prefix('payroll')->group(function () {
    Route::get('/', [PayrollController::class, 'index'])->name('payroll.index');
    Route::post('prepare', [PayrollController::class, 'prepare'])->name('payroll.prepare');
    Route::patch('items/{item}', [PayrollController::class, 'updateItem'])->name('payroll.items.update');
    Route::post('{run}/finalize', [PayrollController::class, 'finalize'])->name('payroll.finalize');
    Route::post('{run}/reopen', [PayrollController::class, 'reopen'])->name('payroll.reopen');
    Route::post('{run}/pay', [PayrollController::class, 'pay'])->name('payroll.pay');
    Route::get('{run}/slips', [PayrollController::class, 'slips'])->name('payroll.slips');
    Route::post('advances', [PayrollController::class, 'storeAdvance'])->name('payroll.advances.store');
});

Route::middleware('can:manage-data')->prefix('data')->group(function () {
    Route::get('/', [DataController::class, 'index'])->name('data.index');
    Route::get('templates/{type}', [DataController::class, 'template'])->name('data.template');
    Route::post('imports', [DataController::class, 'upload'])->middleware('throttle:20,1')->name('data.upload');
    Route::post('imports/{import}/run', [DataController::class, 'run'])->name('data.run');
    Route::get('export', [DataController::class, 'export'])->middleware('throttle:5,1')->name('data.export');
});
