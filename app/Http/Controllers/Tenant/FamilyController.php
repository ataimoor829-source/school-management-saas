<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\ChallanStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\FamilyRequest;
use App\Http\Resources\ChallanResource;
use App\Http\Resources\FamilyResource;
use App\Http\Resources\PaymentResource;
use App\Models\Family;
use App\Models\FeeChallan;
use App\Services\NumberSequence;
use App\Services\WhatsApp\WhatsAppMessenger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class FamilyController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'balance' => ['nullable', 'in:due,overdue,clear'],
            'area' => ['nullable', 'string', 'max:60'],
        ]);

        $families = Family::query()
            ->search($filters['search'] ?? null)
            ->when($filters['area'] ?? null, fn (Builder $q, $area) => $q->where('area', $area))
            ->withCount('activeStudents')
            ->withSum(['challans as outstanding' => fn (Builder $q) => $q->open()], 'balance')
            ->withSum(['payments as advance' => fn (Builder $q) => $q->valid()], 'unallocated_amount')
            ->when(($filters['balance'] ?? null) === 'due', fn (Builder $q) => $q->whereHas('challans', fn ($c) => $c->open()->where('balance', '>', 0)))
            ->when(($filters['balance'] ?? null) === 'overdue', fn (Builder $q) => $q->whereHas('challans', fn ($c) => $c->where('status', ChallanStatus::Overdue)->where('balance', '>', 0)))
            ->when(($filters['balance'] ?? null) === 'clear', fn (Builder $q) => $q->whereDoesntHave('challans', fn ($c) => $c->open()->where('balance', '>', 0)))
            ->orderBy('family_code')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('families/index', [
            'families' => FamilyResource::collection($families),
            'filters' => $filters,
            'areas' => Family::query()->whereNotNull('area')->distinct()->orderBy('area')->pluck('area'),
        ]);
    }

    public function show(Family $family, WhatsAppMessenger $whatsapp): Response
    {
        $family->load([
            'students' => fn ($q) => $q->with(['schoolClass', 'section', 'transportRoute'])->orderBy('status')->orderBy('admission_date'),
        ]);

        $open = FeeChallan::query()->where('family_id', $family->id)->open()->with('items.student')->orderBy('due_date')->get();
        $current = $open->last();

        return Inertia::render('families/show', [
            'family' => FamilyResource::make($family),
            'balance' => [
                'outstanding' => $family->outstandingBalance(),
                'advance' => $family->advanceBalance(),
                'net' => $family->netBalance(),
            ],
            'open_challans' => ChallanResource::collection($open),
            'challans' => ChallanResource::collection(
                FeeChallan::query()->where('family_id', $family->id)->latest('issue_date')->latest('id')->limit(12)->get()
            ),
            'payments' => PaymentResource::collection(
                $family->payments()->with('receiver')->latest('received_at')->limit(15)->get()
            ),
            'reminder' => $current && $current->balance > 0 ? [
                'en' => WhatsAppMessenger::link($family->primary_whatsapp_number, $whatsapp->feeReminderText($current, 'en')),
                'ur' => WhatsAppMessenger::link($family->primary_whatsapp_number, $whatsapp->feeReminderText($current, 'ur')),
                'text_en' => $whatsapp->feeReminderText($current, 'en'),
                'text_ur' => $whatsapp->feeReminderText($current, 'ur'),
            ] : null,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('families/form', ['family' => null]);
    }

    public function store(FamilyRequest $request, NumberSequence $numbers): RedirectResponse
    {
        $family = DB::transaction(fn () => Family::create([
            ...$request->validated(),
            'family_code' => $numbers->familyCode(),
        ]));

        return redirect()->route('families.show', $family)
            ->with('success', "Family {$family->family_code} created. Now add the children.");
    }

    public function edit(Family $family): Response
    {
        return Inertia::render('families/form', ['family' => FamilyResource::make($family)]);
    }

    public function update(FamilyRequest $request, Family $family): RedirectResponse
    {
        $family->update($request->validated());

        return redirect()->route('families.show', $family)->with('success', 'Family details updated.');
    }
}
