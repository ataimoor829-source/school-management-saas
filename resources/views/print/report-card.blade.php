@php
    use App\Support\Fmt;
    $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    $ordinal = fn (?int $n) => $n === null ? '—' : $n.(in_array($n % 100, [11, 12, 13]) ? 'th' : (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th'));
@endphp
@extends('print.layout')

@section('title', $exam->name.' report cards')

@section('styles')
    @page { size: A4 portrait; margin: 10mm; }
    .card { width: 190mm; min-height: 270mm; margin: 12px auto; padding: 8mm 9mm; background: #fff; display: flex; flex-direction: column;
        font-size: 9.5pt; page-break-after: always; break-after: page; border: 1px solid #cbd5e1; }
    .card:last-child { page-break-after: auto; break-after: auto; }
    @media print { .card { border: 0; margin: 0; padding: 0; } }
    .head { display: flex; align-items: center; gap: 4mm; border-bottom: 2px solid #0f172a; padding-bottom: 3mm; }
    .head img { width: 18mm; height: 18mm; object-fit: contain; }
    .school { font-size: 16pt; font-weight: 700; line-height: 1.1; }
    .muted { color: #475569; font-size: 8.5pt; }
    .title { margin: 4mm 0 3mm; text-align: center; }
    .title .en { font-size: 12pt; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; }
    .bi { display: flex; justify-content: space-between; gap: 3mm; }
    .bi .urdu { font-size: 9pt; line-height: 1.7; }
    table { width: 100%; border-collapse: collapse; }
    .info td { padding: 1.2mm 1.5mm; border: 1px solid #cbd5e1; }
    .info td.k { background: #f1f5f9; width: 24%; font-size: 8.5pt; }
    .marks { margin-top: 4mm; }
    .marks th { background: #0f172a; color: #fff; font-size: 8.5pt; padding: 1.6mm 1.5mm; text-align: left; }
    .marks th.urdu { font-weight: 400; font-size: 8pt; line-height: 1.5; }
    .marks td { border: 1px solid #cbd5e1; padding: 1.5mm; }
    .marks tfoot td { font-weight: 700; background: #f1f5f9; }
    .fail { color: #b91c1c; font-weight: 700; }
    .summary { display: grid; grid-template-columns: repeat(5, 1fr); gap: 2mm; margin-top: 4mm; }
    .box { border: 1px solid #cbd5e1; border-radius: 1.5mm; padding: 2mm; text-align: center; }
    .box .v { font-size: 13pt; font-weight: 700; }
    .box .l { font-size: 7.5pt; color: #475569; text-transform: uppercase; letter-spacing: .05em; }
    .result-pass { color: #047857; }
    .result-fail { color: #b91c1c; }
    .remarks { margin-top: 4mm; display: grid; grid-template-columns: 1fr 1fr; gap: 3mm; }
    .remarks .r { border: 1px solid #cbd5e1; border-radius: 1.5mm; padding: 2mm 2.5mm; min-height: 17mm; }
    .remarks .r .l { font-size: 7.5pt; color: #475569; text-transform: uppercase; letter-spacing: .05em; margin-bottom: 1mm; display: flex; justify-content: space-between; }
    .scale { margin-top: 3mm; font-size: 7.5pt; color: #475569; }
    .sign { margin-top: auto; padding-top: 14mm; display: flex; justify-content: space-between; font-size: 8.5pt; }
    .sign div { border-top: 1px solid #0f172a; width: 45mm; text-align: center; padding-top: 1mm; }
@endsection

@section('content')
    @foreach ($results as $result)
        @php
            $student = $result->student;
            $studentMarks = ($marks[$student->id] ?? collect())->keyBy('exam_subject_id');
        @endphp
        <div class="card">
            <div class="head">
                @if ($school->logo_path)<img src="{{ Storage::url($school->logo_path) }}" alt="">@endif
                <div style="flex:1">
                    <div class="school">{{ $school->name }}</div>
                    <div class="muted">{{ $school->campus_name }}{{ $school->address ? ' · '.$school->address : '' }}{{ $school->phone ? ' · '.$school->phone : '' }}</div>
                </div>
                @if ($school->name_ur)<div class="urdu" style="font-size:14pt">{{ $school->name_ur }}</div>@endif
            </div>

            <div class="title">
                <div class="en">Progress Report · {{ $exam->name }}</div>
                @if ($exam->name_ur)<div class="urdu" style="font-size:11pt">رزلٹ کارڈ · {{ $exam->name_ur }}</div>@endif
                <div class="muted">Session {{ $exam->academicSession?->name }}</div>
            </div>

            <table class="info">
                <tr>
                    <td class="k">Student name <span class="urdu">/ نام</span></td><td><strong>{{ $student->name }}</strong>@if ($student->name_ur) <span class="urdu">{{ $student->name_ur }}</span>@endif</td>
                    <td class="k">Class <span class="urdu">/ جماعت</span></td><td>{{ $student->schoolClass->name }} {{ $student->section?->name }}</td>
                </tr>
                <tr>
                    <td class="k">Father's name <span class="urdu">/ ولدیت</span></td><td>{{ $student->family->father_name }}</td>
                    <td class="k">Roll / Adm. No.</td><td>{{ $student->roll_no ?? '—' }} / {{ $student->admission_no }}</td>
                </tr>
            </table>

            <table class="marks">
                <thead>
                    <tr>
                        <th>Subject <span class="urdu">/ مضمون</span></th>
                        <th class="num" style="text-align:right">Total</th>
                        <th class="num" style="text-align:right">Pass</th>
                        <th class="num" style="text-align:right">Obtained</th>
                        <th class="num" style="text-align:right">%</th>
                        <th class="num" style="text-align:right">Highest</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($papers as $paper)
                        @php
                            $mark = $studentMarks->get($paper->id);
                            $absent = $mark?->is_absent;
                            $score = $mark && ! $absent ? (float) $mark->obtained_marks : null;
                            $failed = $absent || $score === null || ($paper->passing_marks && $score < $paper->passing_marks);
                        @endphp
                        <tr>
                            <td>{{ $paper->subject->name }}@if ($paper->subject->name_ur) <span class="urdu muted"> · {{ $paper->subject->name_ur }}</span>@endif</td>
                            <td class="num">{{ $paper->total_marks }}</td>
                            <td class="num">{{ $paper->passing_marks ?? '—' }}</td>
                            <td class="num {{ $failed ? 'fail' : '' }}">{{ $absent ? 'Absent' : ($score === null ? '—' : $num($score)) }}</td>
                            <td class="num">{{ $score === null ? '—' : $num($score / $paper->total_marks * 100) }}</td>
                            <td class="num">{{ isset($highest[$paper->id]) ? $num($highest[$paper->id]) : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td>Grand total <span class="urdu">/ کل نمبر</span></td>
                        <td class="num">{{ $result->total_marks }}</td>
                        <td></td>
                        <td class="num">{{ $num($result->total_obtained) }}</td>
                        <td class="num">{{ $num($result->percentage) }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>

            <div class="summary">
                <div class="box"><div class="v">{{ $num($result->percentage) }}%</div><div class="l">Percentage</div></div>
                <div class="box"><div class="v">{{ $result->grade ?? '—' }}</div><div class="l">Grade</div></div>
                <div class="box"><div class="v">{{ $ordinal($result->class_position) }}</div><div class="l">Class position{{ $classSize ? ' / '.$classSize : '' }}</div></div>
                <div class="box"><div class="v">{{ $result->days_total ? $result->days_present.'/'.$result->days_total : '—' }}</div><div class="l">Attendance</div></div>
                <div class="box"><div class="v {{ $result->is_pass ? 'result-pass' : 'result-fail' }}">{{ $result->is_pass ? 'PASS' : 'FAIL' }}</div><div class="l urdu" style="text-transform:none">{{ $result->is_pass ? 'کامیاب' : 'ناکام' }}</div></div>
            </div>

            <div class="remarks">
                <div class="r">
                    <div class="l"><span>Class teacher's remarks</span><span class="urdu" style="text-transform:none">استاد کی رائے</span></div>
                    <div>{{ $result->teacher_remarks_en }}</div>
                    @if ($result->teacher_remarks_ur)<div class="urdu">{{ $result->teacher_remarks_ur }}</div>@endif
                </div>
                <div class="r">
                    <div class="l"><span>Principal's remarks</span><span class="urdu" style="text-transform:none">پرنسپل کی رائے</span></div>
                    <div>{{ $result->principal_remarks_en }}</div>
                    @if ($result->principal_remarks_ur)<div class="urdu">{{ $result->principal_remarks_ur }}</div>@endif
                </div>
            </div>

            @if ($scale)
                <div class="scale">
                    Grading: @foreach ($scale->bands as $band){{ $band->grade }} {{ $num($band->min_percentage) }}%+{{ ! $loop->last ? ' · ' : '' }}@endforeach
                    · Pass: every paper at its pass marks and {{ $scale->pass_percentage }}% overall.
                </div>
            @endif

            <div class="sign">
                <div>Class teacher</div>
                <div>Principal{{ $exam->result_date ? ' · '.Fmt::date($exam->result_date) : '' }}</div>
                <div>Parent's signature</div>
            </div>
        </div>
    @endforeach
@endsection
