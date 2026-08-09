<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('common.offline_title') }} — {{ config('app.name') }}</title>
    <meta name="theme-color" content="#C8102E">
    {{--
        Phase 21 PWA polish — deliberately self-contained (inline styles only,
        no @vite CSS link). This exact document is precached by the service
        worker (see public/sw.js, OFFLINE_URL) as the navigation fallback for
        a genuine network-loss scenario, so it must render correctly with
        zero additional network requests — a hashed Vite asset would not be
        in the precache and could fail to load while truly offline.
    --}}
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: "IBM Plex Sans Arabic", ui-sans-serif, system-ui, sans-serif;
            background: #F9FAFB;
            color: #111827;
            min-height: 100vh;
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
        main {
            width: 100%;
            max-width: 28rem;
            text-align: center;
        }
        .brand {
            display: inline-block;
            padding: 8px 16px;
            border-radius: 4px;
            background: #C8102E;
            color: #FFFFFF;
            font-weight: 700;
            margin-bottom: 24px;
        }
        .card {
            background: #FFFFFF;
            border: 1px solid #E5E7EB;
            border-radius: 8px;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
            padding: 24px;
        }
        h1 { font-size: 1.5rem; font-weight: 700; margin: 0 0 12px; }
        p { color: #6B7280; margin: 0; line-height: 1.7; }
    </style>
</head>
<body>
    <main>
        <span class="brand">{{ __('common.brand_name') }}</span>
        <div class="card">
            <h1>{{ __('common.offline_title') }}</h1>
            <p>{{ __('common.offline_body') }}</p>
        </div>
    </main>
</body>
</html>
