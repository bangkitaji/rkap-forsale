<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>403 — Akses Dibatasi | {{ \App\Helpers\BrandHelper::companyShortName() }}</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #f8fafc; color: #0f172a; margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px; }
        .card { max-width: 460px; width: 100%; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 36px; text-align: center; box-shadow: 0 10px 30px rgba(15, 23, 42, 0.06); }
        .code { font-size: 56px; font-weight: 800; line-height: 1; color: {{ \App\Helpers\BrandHelper::themePrimary() }}; margin: 0 0 12px; }
        h1 { font-size: 20px; font-weight: 700; margin: 0 0 8px; }
        p { font-size: 14px; color: #475569; margin: 0 0 24px; line-height: 1.5; }
        a { display: inline-block; padding: 10px 18px; border-radius: 8px; background: {{ \App\Helpers\BrandHelper::themePrimary() }}; color: #ffffff; text-decoration: none; font-size: 14px; font-weight: 600; }
        a:hover { opacity: 0.92; }
    </style>
</head>
<body>
    <div class="card">
        <div class="code">403</div>
        <h1>{{ __('Akses Dibatasi') }}</h1>
        <p>{{ $exception->getMessage() ?: __('Anda tidak memiliki hak akses untuk membuka halaman ini.') }}</p>
        <a href="{{ url('/') }}">{{ __('Kembali ke Beranda') }}</a>
    </div>
</body>
</html>
