@php
    use App\Support\Fmt;
    use App\Support\Money;
    use App\Support\NumberToWords;
@endphp
@extends('print.layout')

@section('title', 'Salary slips '.$run->month->format('M Y'))

@section('styles')
    @page { size: A4 portrait; margin: 10mm; }
    .sheet { width: 190mm; margin: 12px auto; background: #fff; }
    .slip { height: 132mm; padding: 7mm 8mm; border: 1px dashed #94a3b8; font-size: 9.5pt; display: flex; flex-direction: column; break-inside: avoid; }
    .slip + .slip { margin-top: 6mm; }
    .slip:nth-child(2n) { break-after: page; page-break-after: always; }
    @media print { .sheet { margin: 0; } }
    .head { display: flex; justify-content: space-between; border-bottom: 2px solid #0f172a; padding-bottom: 2mm; }
    .school { font-size: 13pt; font-weight: 700; }
    .muted { color: #475569; font-size: 8.5pt; }
    table { width: 100%; border-collapse: collapse; }
    .info td { padding: 1mm 0; }
    .lines { margin-top: 3mm; }
    .lines td { border-bottom: 1px solid #e2e8f0; padding: 1.3mm 1mm; }
    .lines .net td { border-top: 2px solid #0f172a; border-bottom: 0; font-weight: 700; font-size: 11pt; }
    .sign { margin-top: auto; display: flex; justify-content: space-between; font-size: 8.5pt; }
    .sign div { border-top: 1px solid #0f172a; width: 45mm; text-align: center; padding-top: 1mm; }
@endsection

@section('content')
    <div class="sheet">
        @foreach ($items as $item)
            <div class="slip">
                <div class="head">
                    <div>
                        <div class="school">{{ $school->name }}</div>
                        <div class="muted">{{ $school->campus_name }}{{ $school->address ? ' · '.$school->address : '' }}</div>
                    </div>
                    <div style="text-align:right">
                        <div style="font-weight:700">SALARY SLIP</div>
                        <div class="muted">{{ $run->month->format('F Y') }}</div>
                    </div>
                </div>

                <table class="info" style="margin-top:2mm">
                    <tr><td class="muted" style="width:28%">Name</td><td><strong>{{ $item->staff->name }}</strong> {{ $item->staff->employee_code ? '('.$item->staff->employee_code.')' : '' }}</td>
                        <td class="muted" style="width:22%">Working days</td><td class="num">{{ $item->working_days }}</td></tr>
                    <tr><td class="muted">Designation</td><td>{{ $item->staff->designation }}</td>
                        <td class="muted">Unpaid leave days</td><td class="num">{{ rtrim(rtrim((string) $item->unpaid_leave_days, '0'), '.') ?: '0' }}</td></tr>
                </table>

                <table class="lines">
                    <tr><td>Basic salary</td><td class="num">{{ Money::pkr($item->base_salary) }}</td></tr>
                    @if ($item->allowances)<tr><td>Allowances / bonus</td><td class="num">{{ Money::pkr($item->allowances) }}</td></tr>@endif
                    <tr><td>Unpaid leave deduction</td><td class="num">− {{ Money::pkr($item->leave_deduction) }}</td></tr>
                    @if ($item->advance_deduction)<tr><td>Advance recovery</td><td class="num">− {{ Money::pkr($item->advance_deduction) }}</td></tr>@endif
                    @if ($item->other_deductions)<tr><td>Other deductions{{ $item->notes ? ' ('.$item->notes.')' : '' }}</td><td class="num">− {{ Money::pkr($item->other_deductions) }}</td></tr>@endif
                    <tr class="net"><td>Net salary</td><td class="num">{{ Money::pkr($item->net_salary) }}</td></tr>
                </table>
                <div class="muted" style="margin-top:1.5mm">{{ NumberToWords::rupees($item->net_salary) }}</div>
                <div class="muted" style="margin-top:1mm">
                    @if ($item->paid_on)
                        Paid on {{ Fmt::date($item->paid_on) }} by {{ $item->payment_method === 'cash' ? 'cash' : 'bank transfer' }}{{ $item->staff->bank_account_number && $item->payment_method !== 'cash' ? ' to '.$item->staff->bank_account_number : '' }}
                    @else
                        Not yet paid
                    @endif
                </div>

                <div class="sign">
                    <div>Accounts</div>
                    <div>Principal</div>
                    <div>Received by</div>
                </div>
            </div>
        @endforeach
    </div>
@endsection
