<?php

namespace App\Http\Controllers;

use App\Models\SupportAttachment;
use App\Models\Tenant;
use App\Tenancy\TenantAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupportAttachmentController extends Controller
{
    public function download(
        Request $request,
        int $supportAttachment,
        TenantAccess $access,
    ): Response|StreamedResponse {
        $attachment = SupportAttachment::query()
            ->withoutGlobalScope('tenant')
            ->findOrFail($supportAttachment);

        $user = $request->user();

        abort_if($user === null, 403);

        $allowed = (bool) $user->is_platform_admin;

        if (! $allowed) {
            $tenant = Tenant::query()->find($attachment->tenant_id);
            $allowed = $tenant !== null && $access->can($user, $tenant, 'support.view');
        }

        abort_unless($allowed, 403);

        $diskName = (string) config('support.disk', 'local');
        $disk = Storage::disk($diskName);

        abort_unless($disk->exists($attachment->file_path), 404);

        $headers = [
            'Content-Type' => $attachment->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];

        if ($request->boolean('preview') && $attachment->isImage()) {
            $contents = $disk->get($attachment->file_path);
            $filename = str_replace(['"', '\\', "\r", "\n"], '', $attachment->original_name);

            return response($contents, 200, $headers + [
                'Content-Disposition' => 'inline; filename="'.$filename.'"',
            ]);
        }

        return $disk->download($attachment->file_path, $attachment->original_name, $headers);
    }
}
