<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\ChallanBatch;
use App\Models\FeeChallan;
use App\Models\FeePayment;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Browser-printed documents (no PDF library needed on cheap hosting):
 * 3-copy A4 landscape challans and 58/80 mm thermal receipts.
 * Add ?autoprint=1 to open the print dialog on load.
 */
class PrintController extends Controller
{
    public function challan(Request $request, FeeChallan $challan): View
    {
        return $this->challans($request, new EloquentCollection([$challan]));
    }

    public function batch(Request $request, ChallanBatch $batch): View
    {
        $challans = $batch->challans()->join('families', 'families.id', '=', 'fee_challans.family_id')
            ->orderBy('families.family_code')->select('fee_challans.*')->get();

        return $this->challans($request, $challans);
    }

    public function receipt(Request $request, FeePayment $payment): View
    {
        $payment->load(['family.activeStudents.schoolClass', 'receiver', 'allocations.challan']);

        return view('print.receipt-thermal', [
            'school' => tenant()->schoolOrFail(),
            'payment' => $payment,
            'width' => $request->integer('width') === 58 ? 58 : 80,
            'outstanding' => $payment->family->outstandingBalance(),
            'autoprint' => $request->boolean('autoprint'),
        ]);
    }

    private function challans(Request $request, EloquentCollection $challans): View
    {
        $challans->load(['family', 'items.student.schoolClass', 'items.student.section']);

        FeeChallan::query()->whereIn('id', $challans->pluck('id'))->update([
            'printed_at' => now(),
            'print_count' => DB::raw('print_count + 1'),
        ]);

        return view('print.challan-a4', [
            'school' => tenant()->schoolOrFail(),
            'challans' => $challans,
            'autoprint' => $request->boolean('autoprint'),
        ]);
    }
}
