<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ $school->name }}</title>
    @vite('resources/css/print.css')
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Segoe UI", Roboto, Arial, sans-serif; color: #000; background: #e2e8f0; }
        .urdu { font-family: "Noto Nastaliq Urdu", serif; direction: rtl; line-height: 1.9; }
        .toolbar { position: sticky; top: 0; display: flex; gap: 8px; align-items: center; padding: 10px 16px; background: #0f172a; color: #fff; font-size: 13px; z-index: 10; }
        .toolbar button, .toolbar a { background: #0f766e; color: #fff; border: 0; border-radius: 6px; padding: 6px 12px; font-size: 13px; cursor: pointer; text-decoration: none; }
        .toolbar a.secondary { background: #334155; }
        .num { font-variant-numeric: tabular-nums; text-align: right; white-space: nowrap; }
        @media print { body { background: #fff; } .toolbar { display: none !important; } }
        @yield('styles')
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">Print</button>
        @yield('toolbar')
        <span style="margin-left:auto;opacity:.7">@yield('title')</span>
    </div>
    @yield('content')
    @if ($autoprint)
        <script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
    @endif
</body>
</html>
