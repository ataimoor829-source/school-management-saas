<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\SalaryAdvance;
use App\Models\Staff;
use App\Rules\TenantExists;
use App\Services\Payroll\PayrollService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

class PayrollController extends Controller
{
    public function __construct(private readonly PayrollService $payroll) {}

    public function index(Request $request): Response
    {
        $month = CarbonImmutable::parse(($request->string('month')->toString() ?: today()->format('Y-m')).'-01')->startOfMonth();
        $run = PayrollRun::query()->whereDate('month', $month)->first();
        $items = $run ? $run->items()->with('staff')->get()->sortBy(fn ($i) => [$i->staff->staff_type, $i->staff->name])->values() : collect();

        return Inertia::render('payroll/index', [
            'month' => $month->format('Y-m'),
            'working_days' => $run?->working_days ?? count($this->payroll->workingDays($month)),
            'run' => $run ? [
                'id' => $run->id,
                'status' => $run->status,
                'total_gross' => $run->total_gross,
                'total_deductions' => $run->total_deductions,
                'total_net' => $run->total_net,
                'finalized_at' => $run->finalized_at?->toIso8601String(),
            ] : null,
            'items' => $items->map(fn (PayrollItem $i) => [
                'id' => $i->id,
                'staff' => $i->staff->name,
                'designation' => $i->staff->designation,
                'base_salary' => $i->base_salary,
                'unpaid_leave_days' => (float) $i->unpaid_leave_days,
                'leave_deduction' => $i->leave_deduction,
                'advance_deduction' => $i->advance_deduction,
                'allowances' => $i->allowances,
                'other_deductions' => $i->other_deductions,
                'net_salary' => $i->net_salary,
                'notes' => $i->notes,
                'paid_on' => $i->paid_on?->toDateString(),
                'payment_method' => $i->payment_method,
            ]),
            'recent_runs' => PayrollRun::query()->latest('month')->limit(6)->get(['id', 'month', 'status', 'total_net'])
                ->map(fn ($r) => ['month' => $r->month->format('Y-m'), 'status' => $r->status, 'total_net' => $r->total_net]),
            'advances' => SalaryAdvance::query()->with('staff')->whereIn('status', ['outstanding', 'partially_recovered'])->orderBy('given_on')->get()
                ->map(fn (SalaryAdvance $a) => [
                    'id' => $a->id, 'staff' => $a->staff->name, 'amount' => $a->amount, 'outstanding' => $a->outstanding(),
                    'monthly_installment' => $a->monthly_installment, 'given_on' => $a->given_on->toDateString(), 'reason' => $a->reason,
                ]),
            'staff' => Staff::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function prepare(Request $request): RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $run = $this->payroll->prepare(CarbonImmutable::parse($data['month'].'-01'), $request->user()->id);

        return back()->with('success', "Salary sheet prepared for {$run->items()->count()} staff from the attendance register.");
    }

    public function updateItem(Request $request, PayrollItem $item): RedirectResponse
    {
        $data = $request->validate([
            'unpaid_leave_days' => ['required', 'numeric', 'min:0', 'max:31', 'multiple_of:0.5'],
            'allowances' => ['required', 'integer', 'min:0', 'max:10000000'],
            'other_deductions' => ['required', 'integer', 'min:0', 'max:10000000'],
            'advance_deduction' => ['required', 'integer', 'min:0', 'max:10000000'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $this->payroll->updateItem($item, $data);

        return back()->with('success', 'Salary updated.');
    }

    public function finalize(Request $request, PayrollRun $run): RedirectResponse
    {
        $this->payroll->finalize($run, $request->user()->id);

        return back()->with('success', 'Salary sheet finalized. Advance instalments have been recovered.');
    }

    public function reopen(PayrollRun $run): RedirectResponse
    {
        $this->payroll->reopen($run);

        return back()->with('success', 'Salary sheet reopened for changes.');
    }

    public function pay(Request $request, PayrollRun $run): RedirectResponse
    {
        $data = $request->validate([
            'item_ids' => ['required', 'array', 'min:1'],
            'item_ids.*' => ['integer'],
            'method' => ['required', Rule::in(['cash', 'bank_transfer'])],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
        ]);

        $items = $run->items()->with('staff')->whereIn('id', $data['item_ids'])->get();
        $count = $this->payroll->pay($run, $items, $data['method'], CarbonImmutable::parse($data['paid_on'])->startOfDay(), $request->user()->id);

        return back()->with('success', "{$count} salaries marked paid".($data['method'] === 'cash' ? ' and added to the cash book.' : '.'));
    }

    public function storeAdvance(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'staff_id' => ['required', 'integer', TenantExists::in('staff')],
            'amount' => ['required', 'integer', 'min:1', 'max:10000000'],
            'given_on' => ['required', 'date', 'before_or_equal:today'],
            'monthly_installment' => ['nullable', 'integer', 'min:1', 'lte:amount'],
            'reason' => ['nullable', 'string', 'max:255'],
            'method' => ['required', Rule::in(['cash', 'bank_transfer'])],
        ]);
        $advance = $this->payroll->giveAdvance($data, $request->user()->id);

        return back()->with('success', 'Advance of PKR '.number_format($advance->amount).' recorded.');
    }

    /** Printable salary slips (A4, two per page). */
    public function slips(Request $request, PayrollRun $run): View
    {
        $items = $run->items()->with('staff', 'advanceRecoveries')
            ->when($request->integer('item_id'), fn ($q, $id) => $q->whereKey($id))->get()
            ->sortBy(fn ($i) => $i->staff->name)->values();

        return view('print.salary-slips', ['school' => tenant()->schoolOrFail(), 'run' => $run, 'items' => $items, 'autoprint' => $request->boolean('autoprint')]);
    }
}
