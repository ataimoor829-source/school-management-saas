<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\ChallanStatus;
use App\Enums\StudentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\PaymentResource;
use App\Models\Family;
use App\Models\FeeChallan;
use App\Models\FeePayment;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $today = now()->toDateString();
        $monthStart = now()->startOfMonth()->toDateString();

        $props = [
            'today' => $today,
            'students' => [
                'active' => Student::query()->where('status', StudentStatus::Active)->count(),
                'families' => Family::query()->where('is_active', true)->count(),
            ],
        ];

        if (Gate::allows('manage-fees')) {
            $byMethod = FeePayment::query()->valid()->whereDate('paid_on', $today)
                ->selectRaw('method, COUNT(*) as n, SUM(amount) as total')->groupBy('method')->get();

            $monthChallans = FeeChallan::query()->forMonth(now())->where('status', '!=', ChallanStatus::Cancelled)
                ->selectRaw('status, COUNT(*) as n, SUM(total_amount) as total, SUM(balance) as balance')
                ->groupBy('status')->get()->keyBy(fn ($row) => $row->status->value);

            $props['fees'] = [
                'today_total' => (int) $byMethod->sum('total'),
                'today_count' => (int) $byMethod->sum('n'),
                'today_by_method' => $byMethod->map(fn ($r) => ['method' => $r->method->value, 'count' => (int) $r->n, 'total' => (int) $r->total])->values(),
                'month_collected' => (int) FeePayment::query()->valid()->whereDate('paid_on', '>=', $monthStart)->sum('amount'),
                'outstanding' => (int) FeeChallan::query()->open()->sum('balance'),
                'overdue_families' => FeeChallan::query()->where('status', ChallanStatus::Overdue)->where('balance', '>', 0)->distinct()->count('family_id'),
                'month_challans' => [
                    'generated' => (int) $monthChallans->sum('n'),
                    'paid' => (int) ($monthChallans['paid']->n ?? 0),
                    'partial' => (int) ($monthChallans['partial']->n ?? 0),
                    'unpaid' => (int) (($monthChallans['unpaid']->n ?? 0) + ($monthChallans['overdue']->n ?? 0)),
                    'billed' => (int) $monthChallans->sum('total'),
                ],
            ];

            $props['recent_payments'] = PaymentResource::collection(
                FeePayment::query()->with('family')->latest('received_at')->limit(8)->get()
            );

            $props['top_defaulters'] = FeeChallan::query()
                ->open()->where('balance', '>', 0)
                ->with('family')
                ->orderByDesc('balance')->limit(6)->get()
                ->map(fn (FeeChallan $c) => [
                    'family_id' => $c->family_id,
                    'family_code' => $c->family->family_code,
                    'father_name' => $c->family->father_name,
                    'balance' => $c->balance,
                    'due_date' => $c->due_date->toDateString(),
                    'status' => $c->status->value,
                ]);
        }

        return Inertia::render('dashboard', $props);
    }
}
