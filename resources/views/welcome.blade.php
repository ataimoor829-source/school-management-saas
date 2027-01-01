<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0F172A">
    <link rel="icon" href="/icon.svg" type="image/svg+xml">
    <title>{{ config('app.name') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f8fafc; color: #0f172a;
            font-family: ui-sans-serif, system-ui, "Segoe UI", Roboto, Arial, sans-serif; }
        main { max-width: 26rem; padding: 2rem; text-align: center; }
        img { width: 48px; height: 48px; }
        h1 { font-size: 1.125rem; margin: 1rem 0 .25rem; }
        p { color: #475569; font-size: .875rem; line-height: 1.6; }
        code { background: #e2e8f0; padding: .1rem .35rem; border-radius: .25rem; }
    </style>
</head>
<body>
    <main>
        <img src="/icon.svg" alt="">
        <h1>{{ config('app.name') }}</h1>
        <p>Fees, attendance and exams for schools.</p>
        <p>Staff sign in through their school's own link, for example <code>{{ url('/s/your-school/login') }}</code>. Ask your principal for it.</p>
    </main>
</body>
</html>
