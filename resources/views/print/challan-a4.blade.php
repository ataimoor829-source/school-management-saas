@php
    use App\Enums\ChallanLineType;
    use App\Support\Fmt;
    use App\Support\Money;
    use App\Support\NumberToWords;
    use App\Support\Phone;
    $copies = ['BANK COPY', 'SCHOOL COPY', 'PARENT COPY'];
@endphp
@extends('print.layout')

@section('title', $challans->count() === 1 ? 'Challan '.$challans->first()->challan_no : $challans->count().' challans')

@section('styles')
    @page { size: A4 landscape; margin: 6mm; }
    .sheet { width: 285mm; min-height: 196mm; margin: 12px auto; background: #fff; display: grid; grid-template-columns: repeat(3, 1fr); page-break-after: always; break-after: page; }
    .sheet:last-child { page-break-after: auto; break-after: auto; }
    .copy { padding: 4mm 4mm; border-right: 1px dashed #64748b; font-size: 8.4pt; display: flex; flex-direction: column; }
    .copy:last-child { border-right: 0; }
    .copy-label { text-align: center; font-size: 7pt; letter-spacing: .12em; font-weight: 700; border: 1px solid #000; padding: 1px 0; margin-bottom: 2mm; }
    .head { display: flex; gap: 2mm; align-items: center; border-bottom: 1.5px solid #000; padding-bottom: 1.5mm; }
    .head img { width: 11mm; height: 11mm; object-fit: contain; }
    .school { font-size: 11pt; font-weight: 700; line-height: 1.1; }
    .muted { color: #334155; font-size: 7.2pt; }
    .bank { margin: 1.5mm 0; padding: 1mm 1.5mm; border: 1px solid #000; font-size: 7.6pt; }
    table { width: 100%; border-collapse: collapse; }
    .meta td { padding: .4mm 0; vertical-align: top; }
    .meta td:first-child { color: #334155; width: 34%; }
    .fees { margin-top: 1.5mm; }
    .fees th { text-align: left; font-size: 7.2pt; border-bottom: 1px solid #000; padding: .5mm 0; }
    .fees td { padding: .35mm 0; border-bottom: .5px dotted #94a3b8; }
    .fees .student td { font-weight: 700; padding-top: 1mm; border-bottom: 0; }
    .fees .disc td { color: #334155; font-style: italic; }
    .totals td { padding: .4mm 0; }
    .totals .grand td { border-top: 1.5px solid #000; border-bottom: 1.5px solid #000; font-size: 10pt; font-weight: 700; padding: 1mm 0; }
    .words { font-size: 7.2pt; margin-top: 1mm; font-style: italic; }
    .foot { margin-top: auto; padding-top: 3mm; display: flex; justify-content: space-between; font-size: 7pt; }
    .sign { border-top: 1px solid #000; width: 28mm; text-align: center; padding-top: .5mm; }
    .stamp { position: absolute; }
    .cancelled { color: #b91c1c; font-weight: 700; text-align: center; border: 2px solid #b91c1c; margin: 1mm 0; }
@endsection

@section('content')
    @foreach ($challans as $challan)
        @php
            $lines = $challan->items;
            $byStudent = $lines->whereNotNull('student_id')->groupBy('student_id');
            $familyLines = $lines->whereNull('student_id');
            $lateNote = $school->late_fee_per_day > 0
                ? Money::pkr($school->late_fee_per_day).' per day after due date'.($school->late_fee_cap ? ' (max '.Money::pkr($school->late_fee_cap).')' : '')
                : ($school->late_fee_fixed > 0 ? Money::pkr($school->late_fee_fixed).' after due date' : null);
        @endphp
        <div class="sheet">
            @foreach ($copies as $copy)
                <div class="copy">
                    <div class="copy-label">{{ $copy }}</div>
                    <div class="head">
                        @if ($school->logo_path)
                            <img src="{{ Storage::url($school->logo_path) }}" alt="">
                        @endif
                        <div>
                            <div class="school">{{ $school->name }}</div>
                            @if ($school->name_ur)<div class="urdu" style="font-size:8.5pt;line-height:2.1;margin:-1mm 0 .5mm">{{ $school->name_ur }}</div>@endif
                            <div class="muted">{{ $school->campus_name }}{{ $school->campus_name && $school->address ? ' · ' : '' }}{{ $school->address }}{{ $school->phone ? ' · '.$school->phone : '' }}</div>
                        </div>
                    </div>

                    @if ($school->bank_name)
                        <div class="bank">
                            <strong>{{ $school->bank_name }}</strong>{{ $school->bank_branch ? ', '.$school->bank_branch : '' }}<br>
                            A/C Title: {{ $school->bank_account_title }} · A/C No: <strong>{{ $school->bank_account_number }}</strong>
                        </div>
                    @endif

                    @if ($challan->status->value === 'cancelled')
                        <div class="cancelled">CANCELLED</div>
                    @endif

                    <table class="meta">
                        <tr><td>Challan No.</td><td><strong>{{ $challan->challan_no }}</strong></td></tr>
                        <tr><td>Family</td><td><strong>{{ $challan->family->family_code }}</strong> · {{ $challan->family->father_name }}</td></tr>
                        <tr><td>Mobile</td><td>{{ Phone::display($challan->family->primary_whatsapp_number) }}</td></tr>
                        <tr><td>Fee month</td><td>{{ $challan->billing_month ? Fmt::month($challan->billing_month) : ucfirst(str_replace('_', ' ', $challan->type->value)) }}</td></tr>
                        <tr><td>Issue / Due</td><td>{{ Fmt::date($challan->issue_date) }} · <strong>{{ Fmt::date($challan->due_date) }}</strong></td></tr>
                        @if ($challan->valid_until)<tr><td>Valid until</td><td>{{ Fmt::date($challan->valid_until) }}</td></tr>@endif
                    </table>

                    <table class="fees">
                        <tr><th>Particulars</th><th class="num">PKR</th></tr>
                        @foreach ($byStudent as $items)
                            @php $student = $items->first()->student; @endphp
                            <tr class="student"><td colspan="2">{{ $student->name }} <span class="muted">({{ $student->schoolClass?->name }}{{ $student->section ? ' '.$student->section->name : '' }}, Adm# {{ $student->admission_no }})</span></td></tr>
                            @foreach ($items as $item)
                                <tr class="{{ $item->line_type === ChallanLineType::Discount ? 'disc' : '' }}">
                                    <td>{{ preg_replace('/ - [A-Z][a-z]{2} \d{4}$/', '', $item->description) }}</td>
                                    <td class="num">{{ number_format($item->amount) }}</td>
                                </tr>
                            @endforeach
                        @endforeach
                        @foreach ($familyLines as $item)
                            <tr><td>{{ $item->description }}</td><td class="num">{{ number_format($item->amount) }}</td></tr>
                        @endforeach
                    </table>

                    <table class="totals" style="margin-top:1.5mm">
                        <tr><td>Total</td><td class="num">{{ number_format($challan->total_amount) }}</td></tr>
                        @if ($challan->paid_amount)<tr><td>Already paid</td><td class="num">-{{ number_format($challan->paid_amount) }}</td></tr>@endif
                        <tr class="grand"><td>Payable by {{ Fmt::date($challan->due_date) }}</td><td class="num">{{ Money::pkr($challan->balance) }}</td></tr>
                    </table>
                    <div class="words">{{ NumberToWords::rupees($challan->balance) }}</div>
                    @if ($lateNote)<div class="muted" style="margin-top:1mm">Late fee: {{ $lateNote }}.</div>@endif

                    <div class="foot">
                        <div class="sign">{{ $copy === 'BANK COPY' ? 'Depositor' : 'Accounts' }}</div>
                        <div class="sign">{{ $copy === 'BANK COPY' ? 'Bank stamp & sign' : 'Stamp' }}</div>
                    </div>
                </div>
            @endforeach
        </div>
    @endforeach
@endsection
