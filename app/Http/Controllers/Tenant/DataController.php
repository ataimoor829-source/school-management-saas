<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\DataImport;
use App\Services\DataTransfer\ExportService;
use App\Services\DataTransfer\ImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DataController extends Controller
{
    public function __construct(private readonly ImportService $imports) {}

    public function index(): Response
    {
        return Inertia::render('data/index', [
            'columns' => collect(ImportService::TYPES)->mapWithKeys(fn ($t) => [$t => ImportService::columns($t)]),
            'imports' => DataImport::query()->latest()->limit(15)->get()->map(fn (DataImport $i) => [
                'id' => $i->id,
                'type' => $i->type,
                'file' => $i->original_filename,
                'status' => $i->status,
                'total_rows' => $i->total_rows,
                'failed_rows' => $i->failed_rows,
                'imported_rows' => $i->imported_rows,
                'errors' => $i->errors ?? [],
                'created_at' => $i->created_at->toIso8601String(),
            ]),
        ]);
    }

    public function template(string $type): \Illuminate\Http\Response
    {
        abort_unless(in_array($type, ImportService::TYPES, true), 404);

        return response(ImportService::template($type), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$type}-template.csv\"",
        ]);
    }

    /** Upload and check a file; nothing is imported yet. */
    public function upload(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(ImportService::TYPES)],
            'file' => ['required', 'file', 'max:5120', 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel,text/x-csv'],
        ], ['file.mimetypes' => 'Save the spreadsheet as CSV (File → Save As → CSV UTF-8) and upload that.']);

        $file = $data['file'];
        $import = DataImport::create([
            'type' => $data['type'],
            'original_filename' => Str::limit($file->getClientOriginalName(), 200, ''),
            'file_path' => $file->storeAs('imports/'.tenant()->id(), Str::uuid().'.csv'),
            'created_by' => $request->user()->id,
        ]);

        $import = $this->imports->validate($import);

        return back()->with($import->status === 'validated' ? 'success' : 'error', $import->status === 'validated'
            ? "{$import->total_rows} rows checked with no problems. Press Import to add them."
            : 'The file has problems. Fix the rows listed below and upload it again.');
    }

    public function run(Request $request, DataImport $import): RedirectResponse
    {
        abort_unless($import->status === 'validated', 422, 'Only a checked file can be imported.');
        $counts = $this->imports->run($import, $request->user()->id);

        if ($import->fresh()->status !== 'completed') {
            return back()->with('error', 'Import failed; nothing was added. See the errors below.');
        }

        $message = $import->type === 'staff'
            ? "{$counts['staff']} staff members imported."
            : "{$counts['students']} students imported into {$counts['families']} new families".($counts['opening_balances'] ? ", with {$counts['opening_balances']} opening balances" : '').'.';

        return back()->with('success', $message);
    }

    public function export(Request $request, ExportService $exports): BinaryFileResponse
    {
        $path = $exports->fullExport($request->user()->id);
        $name = Str::slug(tenant()->schoolOrFail()->name).'-backup-'.now()->format('Y-m-d').'.zip';

        return response()->download($path, $name, ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }
}
