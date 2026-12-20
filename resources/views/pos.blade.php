<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="theme-color" content="#0a0a0a">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        <title>{{ $tenantName }} · POS</title>

        <link rel="manifest" href="/pos/manifest.webmanifest">
        <link rel="icon" href="/pos/icon.svg" type="image/svg+xml">

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/pos/main.tsx'])
    </head>
    <body class="bg-neutral-950 font-sans text-neutral-100 antialiased">
        <div
            id="pos-root"
            data-tenant-name="{{ $tenantName }}"
            data-tenant-slug="{{ $tenantSlug }}"
            data-currency="{{ $currency }}"
            data-receipt-footer="{{ $receiptFooter }}"
        ></div>
    </body>
</html>
