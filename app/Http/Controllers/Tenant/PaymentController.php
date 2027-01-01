<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\CollectPaymentRequest;
use App\Http\Requests\ReasonRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Family;
use App\Models\FeeChallan;
use App\Models\FeePayment;
use App\Models\User;
use App\Services\Fees\PaymentService;
use App\Services\WhatsApp\WhatsAppMessenger;
use App\Support\Phone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class PaymentController extends Controller
{
    /** Daily collection report for cash reconciliation. */
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'date' => ['nullable', 'date'],
            'method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'received_by' => ['nullable', 'integer'],
        ]);
        $date = CarbonImmutable::parse($filters['date'] ?? now()->toDateString());
        $filters['date'] = $date->toDateString();

        $query = FeePayment::query()
            ->whereDate('paid_on', $date)
            ->when($filters['method'] ?? null, fn (Builder $q, $m) => $q->where('method', $m))
            ->when($filters['received_by'] ?? null, fn (Builder $q, $u) => $q->where('received_by', $u));

        $totals = (clone $query)->valid()->selectRaw('method, COUNT(*) as n, SUM(amount) as total')->groupBy('method')->get();

        return Inertia::render('fees/payments/index', [
            'payments' => PaymentResource::collection($query->with(['family', 'receiver'])->latest('received_at')->get()),
            'totals' => [
                'count' => (int) $totals->sum('n'),
                'amount' => (int) $totals->sum('total'),
                'by_method' => $totals->map(fn ($t) => ['method' => $t->method->value, 'count' => (int) $t->n, 'total' => (int) $t->total])->values(),
            ],
            'filters' => $filters,
            'clerks' => User::query()->forSchool(tenant()->schoolOrFail())->whereIn('role', ['owner', 'clerk'])->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** JSON search used by the "Collect fee" modal (family code, name, child, phone, CNIC). */
    public function lookup(Request $request): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100'], 'family_id' => ['nullable', 'integer']]);

        $families = Family::query()
            ->when($request->integer('family_id'), fn (Builder $q, $id) => $q->whereKey($id), fn (Builder $q) => $q->search($request->query('q')))
            ->with(['activeStudents.schoolClass', 'activeStudents.section'])
            ->withSum(['payments as advance' => fn (Builder $q) => $q->valid()], 'unallocated_amount')
            ->orderBy('family_code')
            ->limit(8)
            ->get();

        $challans = FeeChallan::query()->whereIn('family_id', $families->pluck('id'))->open()->where('balance', '>', 0)
            ->orderBy('due_date')->get()->groupBy('family_id');

        return response()->json([
            'data' => $families->map(fn (Family $f) => [
                'id' => $f->id,
                'family_code' => $f->family_code,
                'father_name' => $f->father_name,
                'phone_display' => Phone::display($f->primary_whatsapp_number),
                'children' => $f->activeStudents->map(fn ($s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'class' => trim(($s->schoolClass?->name ?? '').' '.($s->section?->name ?? '')),
                ])->values(),
                'advance' => (int) $f->advance,
                'outstanding' => (int) $challans->get($f->id, collect())->sum('balance'),
                'open_challans' => $challans->get($f->id, collect())->map(fn (FeeChallan $c) => [
                    'id' => $c->id,
                    'challan_no' => $c->challan_no,
                    'billing_month' => $c->billing_month?->toDateString(),
                    'type' => $c->type->value,
                    'due_date' => $c->due_date->toDateString(),
                    'status' => $c->status->value,
                    'total_amount' => $c->total_amount,
                    'balance' => $c->balance,
                ])->values(),
            ]),
        ]);
    }

    public function store(CollectPaymentRequest $request, PaymentService $payments): RedirectResponse
    {
        $data = $request->validated();
        $family = Family::query()->findOrFail($data['family_id']);

        $payment = $payments->collect($family, (int) $data['amount'], PaymentMethod::from($data['method']), [
            'paid_on' => $data['paid_on'],
            'challan_id' => $data['challan_id'] ?? null,
            'reference_no' => $data['reference_no'] ?? null,
            'payer_name' => $data['payer_name'] ?? null,
            'notes' => $data['notes'] ?? null,
            'client_uuid' => $data['client_uuid'] ?? null,
            'received_by' => $request->user()->id,
        ]);

        return redirect()->route('payments.show', $payment)
            ->with('success', "Receipt {$payment->receipt_no} saved.");
    }

    public function show(FeePayment $payment, WhatsAppMessenger $whatsapp): Response
    {
        $payment->load(['family', 'receiver', 'allocations.challan']);
        $family = $payment->family;

        return Inertia::render('fees/payments/show', [
            'payment' => PaymentResource::make($payment),
            'balance' => [
                'outstanding' => $family->outstandingBalance(),
                'advance' => $family->advanceBalance(),
            ],
            'whatsapp' => $payment->isVoided() ? null : [
                'en' => WhatsAppMessenger::link($family->primary_whatsapp_number, $whatsapp->receiptText($payment, 'en')),
                'ur' => WhatsAppMessenger::link($family->primary_whatsapp_number, $whatsapp->receiptText($payment, 'ur')),
                'preferred' => $family->preferred_language,
            ],
        ]);
    }

    public function void(ReasonRequest $request, FeePayment $payment, PaymentService $payments): RedirectResponse
    {
        try {
            $payments->void($payment, $request->validated('reason'), $request->user()->id);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Receipt {$payment->receipt_no} voided.");
    }

    /** Record that the clerk opened the WhatsApp receipt link. */
    public function whatsapp(Request $request, FeePayment $payment, WhatsAppMessenger $whatsapp): RedirectResponse
    {
        $locale = $request->validate(['locale' => ['required', Rule::in(['en', 'ur'])]])['locale'];
        $whatsapp->logReceipt($payment, $locale, $request->user()->id);
        $payment->forceFill(['receipt_sent_at' => now()])->save();

        return back();
    }
}
