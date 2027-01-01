@php
    use App\Support\Fmt;
    use App\Support\Money;
    $w = $width;   // 58 or 80 (mm)
@endphp
@extends('print.layout')

@section('title', 'Receipt '.$payment->receipt_no)

@section('toolbar')
    <a class="secondary" href="?width=58">58 mm</a>
    <a class="secondary" href="?width=80">80 mm</a>
@endsection

@section('styles')
    @page { size: {{ $w }}mm auto; margin: 0; }
    .receipt { width: {{ $w }}mm; margin: 12px auto; padding: {{ $w === 58 ? '2mm' : '3mm 4mm' }}; background: #fff;
        font-family: "Consolas", "Courier New", monospace; font-size: {{ $w === 58 ? '10.5px' : '12px' }}; line-height: 1.35; }
    .c { text-align: center; }
    .b { font-weight: 700; }
    .big { font-size: {{ $w === 58 ? '15px' : '18px' }}; font-weight: 700; }
    .hr { border-top: 1px dashed #000; margin: 2mm 0; }
    .row { display: flex; justify-content: space-between; gap: 2mm; }
    .row span:last-child { text-align: right; }
    .void { border: 2px solid #000; text-align: center; font-weight: 700; margin: 2mm 0; }
    @media print { .receipt { margin: 0; } }
@endsection

@section('content')
    <div class="receipt">
        <div class="c b" style="font-size:{{ $w === 58 ? '12px' : '14px' }}">{{ $school->name }}</div>
        @if ($school->campus_name)<div class="c">{{ $school->campus_name }}</div>@endif
        @if ($school->phone)<div class="c">Ph: {{ $school->phone }}</div>@endif
        <div class="hr"></div>
        <div class="c b">FEE RECEIPT</div>
        @if ($payment->voided_at)<div class="void">VOID</div>@endif
        <div class="row"><span>Receipt#</span><span class="b">{{ $payment->receipt_no }}</span></div>
        <div class="row"><span>Date</span><span>{{ Fmt::dateTime($payment->received_at) }}</span></div>
        <div class="row"><span>Family</span><span>{{ $payment->family->family_code }}</span></div>
        <div>{{ $payment->family->father_name }}</div>
        @foreach ($payment->family->activeStudents as $student)
            <div>- {{ $student->name }} ({{ $student->schoolClass?->name }})</div>
        @endforeach
        <div class="hr"></div>
        @foreach ($payment->allocations as $allocation)
            <div class="row">
                <span>{{ $allocation->challan->challan_no }}{{ $allocation->challan->billing_month ? ' '.$allocation->challan->billing_month->format('M y') : '' }}</span>
                <span>{{ number_format($allocation->amount) }}</span>
            </div>
        @endforeach
        @if ($payment->unallocated_amount > 0)
            <div class="row"><span>Advance</span><span>{{ number_format($payment->unallocated_amount) }}</span></div>
        @endif
        <div class="hr"></div>
        <div class="row big"><span>PAID</span><span>{{ Money::pkr($payment->amount) }}</span></div>
        <div class="row"><span>Method</span><span>{{ ucwords(str_replace('_', ' ', $payment->method->value)) }}</span></div>
        @if ($payment->reference_no)<div class="row"><span>Ref</span><span>{{ $payment->reference_no }}</span></div>@endif
        <div class="row b"><span>Balance due</span><span>{{ Money::pkr($outstanding) }}</span></div>
        <div class="hr"></div>
        <div class="row"><span>Received by</span><span>{{ $payment->receiver?->name }}</span></div>
        <div class="c" style="margin-top:2mm">Computer generated receipt.<br>Thank you! JazakAllah.</div>
    </div>
@endsection
