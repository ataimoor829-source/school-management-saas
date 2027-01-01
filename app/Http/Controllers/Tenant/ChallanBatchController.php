<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\ChallanStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\GenerateChallansRequest;
use App\Http\Resources\BatchResource;
use App\Models\ChallanBatch;
use App\Models\FeeChallan;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Services\Fees\Data\ChallanOptions;
use App\Services\Fees\FeeChallanService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ChallanBatchController extends Controller
{
    public function create(Request $request): Response
    {
        $month = CarbonImmutable::parse(($request->query('month') ?: now()->format('Y-m')).'-01');
        $defaults = ChallanOptions::forMonth(tenant()->schoolOrFail(), $month);

        $familiesPerClass = Student::query()->active()
            ->selectRaw('school_class_id, COUNT(*) as students, COUNT(DISTINCT family_id) as families')
            ->groupBy('school_class_id')->get()->keyBy('school_class_id');

        return Inertia::render('fees/generate', [
            'defaults' => [
                'month' => $month->format('Y-m'),
                'issue_date' => $defaults->issueDate->toDateString(),
                'due_date' => $defaults->dueDate->toDateString(),
            ],
            'classes' => SchoolClass::query()->orderBy('level')->with(['sections' => fn ($q) => $q->orderBy('name')])->get()
                ->map(fn (SchoolClass $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'students' => (int) ($familiesPerClass[$c->id]->students ?? 0),
                    'families' => (int) ($familiesPerClass[$c->id]->families ?? 0),
                    'sections' => $c->sections->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values(),
                ]),
            'month_status' => [
                'existing' => FeeChallan::query()->forMonth($month)->where('status', '!=', ChallanStatus::Cancelled)->count(),
                'families' => Student::query()->active()->distinct()->count('family_id'),
            ],
            'batches' => BatchResource::collection(
                ChallanBatch::query()->with(['schoolClass', 'section', 'creator'])->latest('id')->limit(10)->get()
            ),
        ]);
    }

    public function store(GenerateChallansRequest $request, FeeChallanService $service): RedirectResponse
    {
        $data = $request->validated();

        $batch = $service->startBatch(
            CarbonImmutable::parse($data['month'].'-01'),
            classId: $data['school_class_id'] ?? null,
            sectionId: $data['section_id'] ?? null,
            issueDate: CarbonImmutable::parse($data['issue_date']),
            dueDate: CarbonImmutable::parse($data['due_date']),
            userId: $request->user()->id,
        );

        return redirect()->route('batches.show', $batch)->with('success', 'Challan generation started.');
    }

    public function show(ChallanBatch $batch): Response
    {
        $batch->load(['schoolClass', 'section', 'creator']);

        return Inertia::render('fees/batch', [
            'batch' => BatchResource::make($batch),
        ]);
    }
}
