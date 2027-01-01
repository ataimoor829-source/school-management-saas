<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\CashDirection;
use App\Http\Controllers\Controller;
use App\Models\CashCategory;
use App\Models\CashEntry;
use App\Models\CashRegisterDay;
use App\Rules\TenantExists;
use App\Services\Cash\CashBookService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CashController extends Controller
{
    public function __construct(private readonly CashBookService $book) {}

    public function index(Request $request): Response
    {
        $date = CarbonImmutable::parse($request->date('date') ?? today())->startOfDay();
        $day = $this->book->day($date);
        $register = $day['register']?->loadMissing('closer');

        $from = $date->startOfMonth();
        $monthly = CashEntry::query()->valid()->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $date->endOfMonth())
            ->where('direction', CashDirection::Out)
            ->selectRaw('cash_category_id, SUM(amount) as total')->groupBy('cash_category_id')->pluck('total', 'cash_category_id');
        $categories = CashCategory::query()->orderBy('direction')->orderBy('name')->get();

        return Inertia::render('cash/index', [
            'date' => $date->toDateString(),
            'is_future' => $date->isAfter(today()),
            'can_reopen' => Gate::allows('manage-payroll'),
            'summary' => [
                'opening' => $day['opening'],
                'total_in' => $day['total_in'],
                'total_out' => $day['total_out'],
                'expected' => $day['expected'],
            ],
            'register' => $register?->isClosed() ? [
                'counted_cash' => $register->counted_cash,
                'variance' => $register->variance,
                'handed_to_owner' => $register->handed_to_owner,
                'closing_balance' => $register->closing_balance,
                'notes' => $register->notes,
                'closed_at' => $register->closed_at->toIso8601String(),
                'closed_by' => $register->closer?->name,
            ] : null,
            'entries' => $day['entries']->map(fn (CashEntry $e) => [
                'id' => $e->id,
                'direction' => $e->direction->value,
                'category' => $e->category->name,
                'amount' => $e->amount,
                'description' => $e->description,
                'party_name' => $e->party_name,
                'reference_no' => $e->reference_no,
                'automatic' => $e->fee_payment_id !== null || $e->source_type !== null,
                'recorded_by' => $e->recorder?->name,
                'time' => $e->created_at?->toIso8601String(),
                'voided' => $e->voided_at !== null,
                'void_reason' => $e->void_reason,
            ]),
            'categories' => $categories->where('is_active', true)->whereNull('code')->map(fn (CashCategory $c) => [
                'id' => $c->id, 'name' => $c->name, 'name_ur' => $c->name_ur, 'direction' => $c->direction->value,
            ])->values(),
            'month_expenses' => $categories->filter(fn ($c) => isset($monthly[$c->id]))
                ->map(fn ($c) => ['name' => $c->name, 'total' => (int) $monthly[$c->id]])->sortByDesc('total')->values(),
            'recent_days' => CashRegisterDay::query()->whereNotNull('closed_at')->latest('date')->limit(10)->get()
                ->map(fn ($d) => ['date' => $d->date->toDateString(), 'total_in' => $d->total_in, 'total_out' => $d->total_out, 'closing_balance' => $d->closing_balance, 'variance' => $d->variance, 'handed_to_owner' => $d->handed_to_owner]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'entry_date' => ['required', 'date', 'before_or_equal:today'],
            'cash_category_id' => ['required', 'integer', TenantExists::in('cash_categories'), Rule::notIn(CashCategory::query()->whereNotNull('code')->pluck('id'))],
            'amount' => ['required', 'integer', 'min:1', 'max:10000000'],
            'description' => ['nullable', 'string', 'max:255'],
            'party_name' => ['nullable', 'string', 'max:100'],
            'reference_no' => ['nullable', 'string', 'max:60'],
            'client_uuid' => ['nullable', 'uuid'],
        ], ['cash_category_id.not_in' => 'That category is posted automatically.']);

        $entry = $this->book->record($data, $request->user()->id);

        return back()->with('success', ($entry->direction === CashDirection::In ? 'Cash in' : 'Expense').' of PKR '.number_format($entry->amount).' recorded.');
    }

    public function void(Request $request, CashEntry $entry): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->book->void($entry, $data['reason'], $request->user()->id);

        return back()->with('success', 'Entry voided.');
    }

    public function close(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'counted_cash' => ['required', 'integer', 'min:0', 'max:100000000'],
            'handed_to_owner' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $register = $this->book->close(CarbonImmutable::parse($data['date'])->startOfDay(), $data['counted_cash'], (int) ($data['handed_to_owner'] ?? 0), $data['notes'] ?? null, $request->user()->id);

        $msg = 'Day closed. PKR '.number_format($register->closing_balance).' carried forward.';
        if ($register->variance) {
            $msg .= ' Cash was '.($register->variance < 0 ? 'short' : 'over').' by PKR '.number_format(abs($register->variance)).'.';
        }

        return back()->with('success', $msg);
    }

    public function reopen(Request $request): RedirectResponse
    {
        $data = $request->validate(['date' => ['required', 'date']]);
        $this->book->reopen(CarbonImmutable::parse($data['date'])->startOfDay(), $request->user()->id);

        return back()->with('success', 'Day reopened.');
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'name_ur' => ['nullable', 'string', 'max:60'],
            'direction' => ['required', Rule::enum(CashDirection::class)],
        ]);
        $request->validate(['name' => [Rule::unique('cash_categories')->where('school_id', tenant()->id())->where('direction', $data['direction'])]]);

        CashCategory::create($data);

        return back()->with('success', "Category {$data['name']} added.");
    }
}
