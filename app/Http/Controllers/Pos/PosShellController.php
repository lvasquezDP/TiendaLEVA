<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;

class PosShellController extends Controller
{
    public function show(): View
    {
        $tenant = app(TenantContext::class)->get();

        abort_if($tenant === null, 404);

        $footer = $tenant->settings()->where('key', 'receipt.footer')->first();

        return view('pos', [
            'tenantName' => $tenant->name,
            'tenantSlug' => $tenant->slug,
            'currency' => $tenant->currency,
            'receiptFooter' => (string) (($footer?->value ?? [])['text'] ?? ''),
        ]);
    }

    public function manifest(): Response
    {
        return response(
            (string) file_get_contents(resource_path('pos/manifest.webmanifest')),
            200,
            [
                'Content-Type' => 'application/manifest+json',
                'Cache-Control' => 'public, max-age=3600',
            ],
        );
    }

    public function serviceWorker(): Response
    {
        return response(
            (string) file_get_contents(resource_path('pos/sw.js')),
            200,
            [
                'Content-Type' => 'application/javascript; charset=utf-8',
                'Service-Worker-Allowed' => '/pos/',
                'Cache-Control' => 'no-cache',
            ],
        );
    }

    public function icon(): Response
    {
        return response(
            (string) file_get_contents(resource_path('pos/icon.svg')),
            200,
            [
                'Content-Type' => 'image/svg+xml',
                'Cache-Control' => 'public, max-age=3600',
            ],
        );
    }
}
