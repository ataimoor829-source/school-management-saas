<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\ChallanStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReasonRequest;
use App\Http\Resources\ChallanResource;
use App\Models\FeeChallan;
use App\Models\SchoolClass;
use App\Services\Fees\FeeChallanService;
use App\Services\WhatsApp\WhatsAppMessenger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class ChallanController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'status' => ['nullable', Rule::in(['open', ...array_column(ChallanStatus::cases(), 'value')])],
            'class_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $query = FeeChallan::query()
            ->when($filters['month'] ?? null, fn (Builder $q, $m) => $q->forMonth(CarbonImmutable::parse("{$m}-01")))
            ->when(($filters['status'] ?? null) === 'open', fn (Builder $q) => $q->open())
            ->when(($filters['status'] ?? 'open') !== 'open' && isset($filters['status']), fn (Builder $q) => $q->where('status', $filters['status']))
            ->when($filters['class_id'] ?? null, fn (Builder $q, $id) => $q->whereHas('family.activeStudents', fn ($s) => $s->where('school_class_id', $id)))
            ->when($filters['search'] ?? null, fn (Builder $q, $term) => $q->where(fn (Builder $q) => $q
                ->where('challan_no', 'like', "%{$term}%")
                ->orWhereHas('family', fn (Builder $f) => $f->search($term))));

        $summary = (clone $query)->selectRaw('COUNT(*) as n, COALESCE(SUM(total_amount),0) as total, COALESCE(SUM(paid_amount),0) as paid, COALESCE(SUM(balance),0) as balance')->first();

        return Inertia::render('fees/challans/index', [
            'challans' => ChallanResource::collection(
                $query->with('family')->latest('issue_date')->latest('id')->paginate(30)->withQueryString()
            ),
            'summary' => [
                'count' => (int) $summary->n,
                'total' => (int) $summary->total,
                'paid' => (int) $summary->paid,
                'balance' => (int) $summary->balance,
            ],
            'filters' => $filters,
            'classes' => SchoolClass::query()->orderBy('level')->get(['id', 'name']),
        ]);
    }

    public function show(FeeChallan $challan, WhatsAppMessenger $whatsapp): Response
    {
        $challan->load(['family', 'student', 'items.student', 'allocations.payment', 'carriedFrom', 'carriedForwardTo']);
        $canRemind = $challan->isOpen() && $challan->balance > 0;

        return Inertia::render('fees/challans/show', [
            'challan' => ChallanResource::make($challan),
            'reminder' => $canRemind ? [
                'en' => WhatsAppMessenger::link($challan->family->primary_whatsapp_number, $whatsapp->feeReminderText($challan, 'en')),
                'ur' => WhatsAppMessenger::link($challan->family->primary_whatsapp_number, $whatsapp->feeReminderText($challan, 'ur')),
            ] : null,
        ]);
    }

    public function cancel(ReasonRequest $request, FeeChallan $challan, FeeChallanService $service): RedirectResponse
    {
        try {
            $service->cancel($challan, $request->validated('reason'), $request->user()->id);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Challan {$challan->challan_no} cancelled.");
    }
}
