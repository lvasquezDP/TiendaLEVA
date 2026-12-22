<?php

namespace App\Services\Support;

use App\Enums\SupportConversationStatus;
use App\Events\SupportConversationUpdated;
use App\Events\SupportMessageSent;
use App\Jobs\GenerateSupportAiReply;
use App\Models\SupportAttachment;
use App\Models\SupportConversation;
use App\Models\SupportConversationRead;
use App\Models\SupportMessage;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class SupportManager
{
    public function __construct(private readonly SupportAiResponder $aiResponder) {}

    public function aiAvailable(): bool
    {
        return $this->aiResponder->isAvailable();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $files
     */
    public function createConversation(Tenant $tenant, User $actor, array $data, array $files = []): SupportConversation
    {
        $aiAvailable = $this->aiResponder->isAvailable();
        $autoAssign = (bool) config('support.ai.auto_assign', true);
        $assignedAdmin = (! $aiAvailable && $autoAssign) ? $this->pickLeastLoadedAdmin() : null;

        [$conversation, $message] = DB::transaction(function () use ($tenant, $actor, $data, $files, $aiAvailable, $assignedAdmin) {
            $conversation = $tenant->supportConversations()->create([
                'subject' => (string) $data['subject'],
                'category' => (string) ($data['category'] ?? SupportConversation::CATEGORY_GENERAL),
                'status' => $aiAvailable ? SupportConversationStatus::Ai : SupportConversationStatus::Open,
                'ai_enabled' => $aiAvailable,
                'created_by_user_id' => $actor->id,
                'created_by_name' => $actor->name,
                'created_by_email' => $actor->email,
                'assigned_to_user_id' => $assignedAdmin?->id,
                'assigned_to_name' => $assignedAdmin?->name,
            ]);

            $message = $this->createMessageInternal($conversation, [
                'sender_type' => SupportMessage::SENDER_TENANT,
                'sender_user_id' => $actor->id,
                'sender_name' => $actor->name,
                'sender_email' => $actor->email,
                'sender_role_label' => $this->roleLabelFor($tenant, $actor),
                'body' => $this->normalizeBody($data['body'] ?? null),
            ], $files, $actor->id);

            $conversation->forceFill(['last_message_at' => $message->created_at])->save();
            $this->markReadInternal($conversation, $actor);

            return [$conversation->fresh(), $message];
        });

        $this->broadcastMessage($message);
        $this->broadcastConversation($conversation, 'created');

        if ($conversation->status === SupportConversationStatus::Ai && $conversation->ai_enabled) {
            GenerateSupportAiReply::dispatch($conversation->id);
        }

        return $conversation;
    }

    /**
     * @param  list<UploadedFile>  $files
     */
    public function sendTenantMessage(SupportConversation $conversation, User $actor, ?string $body, array $files = []): SupportMessage
    {
        return $this->withTenantContext($conversation->tenant_id, function () use ($conversation, $actor, $body, $files): SupportMessage {
            $tenant = Tenant::query()->findOrFail($conversation->tenant_id);

            [$fresh, $message] = DB::transaction(function () use ($conversation, $actor, $tenant, $body, $files) {
                $fresh = SupportConversation::query()
                    ->withoutGlobalScope('tenant')
                    ->whereKey($conversation->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $message = $this->createMessageInternal($fresh, [
                    'sender_type' => SupportMessage::SENDER_TENANT,
                    'sender_user_id' => $actor->id,
                    'sender_name' => $actor->name,
                    'sender_email' => $actor->email,
                    'sender_role_label' => $this->roleLabelFor($tenant, $actor),
                    'body' => $this->normalizeBody($body),
                ], $files, $actor->id);

                $updates = [
                    'last_message_at' => $message->created_at,
                    'closed_at' => null,
                ];

                if ($fresh->ai_enabled) {
                    $updates['status'] = SupportConversationStatus::Ai;
                } else {
                    $updates['status'] = SupportConversationStatus::Open;

                    if ($fresh->assigned_to_user_id === null && (bool) config('support.ai.auto_assign', true)) {
                        $admin = $this->pickLeastLoadedAdmin();

                        if ($admin !== null) {
                            $updates['assigned_to_user_id'] = $admin->id;
                            $updates['assigned_to_name'] = $admin->name;
                        }
                    }
                }

                $fresh->update($updates);
                $this->markReadInternal($fresh, $actor);

                return [$fresh->fresh(), $message];
            });

            $this->broadcastMessage($message);
            $this->broadcastConversation($fresh, 'message');

            if ($fresh->status === SupportConversationStatus::Ai && $fresh->ai_enabled) {
                GenerateSupportAiReply::dispatch($fresh->id);
            }

            return $message;
        });
    }

    /**
     * @param  list<UploadedFile>  $files
     */
    public function sendPlatformMessage(SupportConversation $conversation, User $agent, ?string $body, array $files = []): SupportMessage
    {
        if (! $agent->is_platform_admin) {
            throw new RuntimeException('Solo un administrador de plataforma puede responder desde soporte.');
        }

        return $this->withTenantContext($conversation->tenant_id, function () use ($conversation, $agent, $body, $files): SupportMessage {
            [$fresh, $message] = DB::transaction(function () use ($conversation, $agent, $body, $files) {
                $fresh = SupportConversation::query()
                    ->withoutGlobalScope('tenant')
                    ->whereKey($conversation->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $message = $this->createMessageInternal($fresh, [
                    'sender_type' => SupportMessage::SENDER_PLATFORM,
                    'sender_user_id' => $agent->id,
                    'sender_name' => $agent->name,
                    'sender_email' => $agent->email,
                    'sender_role_label' => 'Soporte',
                    'body' => $this->normalizeBody($body),
                ], $files, $agent->id);

                $fresh->update([
                    'status' => SupportConversationStatus::Pending,
                    'ai_enabled' => false,
                    'closed_at' => null,
                    'last_message_at' => $message->created_at,
                    'assigned_to_user_id' => $fresh->assigned_to_user_id ?? $agent->id,
                    'assigned_to_name' => $fresh->assigned_to_name ?? $agent->name,
                ]);

                $this->markReadInternal($fresh, $agent);

                return [$fresh->fresh(), $message];
            });

            $this->broadcastMessage($message);
            $this->broadcastConversation($fresh, 'message');

            return $message;
        });
    }

    public function markRead(SupportConversation $conversation, User $user): void
    {
        $this->withTenantContext($conversation->tenant_id, function () use ($conversation, $user): void {
            $fresh = SupportConversation::query()
                ->withoutGlobalScope('tenant')
                ->findOrFail($conversation->id);

            $this->markReadInternal($fresh, $user);
        });
    }

    public function updateStatus(SupportConversation $conversation, SupportConversationStatus $status, User $agent): void
    {
        if (! $agent->is_platform_admin) {
            throw new RuntimeException('Solo un administrador de plataforma puede cambiar el estado de soporte.');
        }

        if ($status === SupportConversationStatus::Ai) {
            throw new RuntimeException('Usa la acción de reactivar IA para ese estado.');
        }

        $this->withTenantContext($conversation->tenant_id, function () use ($conversation, $status, $agent): void {
            $fresh = DB::transaction(function () use ($conversation, $status, $agent) {
                $fresh = SupportConversation::query()
                    ->withoutGlobalScope('tenant')
                    ->whereKey($conversation->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $updates = [
                    'status' => $status,
                    'ai_enabled' => false,
                    'closed_at' => $status === SupportConversationStatus::Closed ? now() : null,
                ];

                if ($status === SupportConversationStatus::Pending && $fresh->assigned_to_user_id === null) {
                    $updates['assigned_to_user_id'] = $agent->id;
                    $updates['assigned_to_name'] = $agent->name;
                }

                if (
                    $status === SupportConversationStatus::Open
                    && $fresh->assigned_to_user_id === null
                    && (bool) config('support.ai.auto_assign', true)
                ) {
                    $admin = $this->pickLeastLoadedAdmin();

                    if ($admin !== null) {
                        $updates['assigned_to_user_id'] = $admin->id;
                        $updates['assigned_to_name'] = $admin->name;
                    }
                }

                $fresh->update($updates);

                return $fresh->fresh();
            });

            $this->broadcastConversation($fresh, 'status');
        });
    }

    public function assign(SupportConversation $conversation, ?User $agent): void
    {
        if ($agent !== null && ! $agent->is_platform_admin) {
            throw new RuntimeException('Solo un administrador de plataforma puede ser asignado a soporte.');
        }

        $this->withTenantContext($conversation->tenant_id, function () use ($conversation, $agent): void {
            $fresh = SupportConversation::query()
                ->withoutGlobalScope('tenant')
                ->whereKey($conversation->id)
                ->firstOrFail();

            $fresh->update([
                'assigned_to_user_id' => $agent?->id,
                'assigned_to_name' => $agent?->name,
            ]);

            $this->broadcastConversation($fresh->fresh(), 'assigned');
        });
    }

    public function reactivateAi(SupportConversation $conversation, User $agent): void
    {
        if (! $agent->is_platform_admin) {
            throw new RuntimeException('Solo un administrador de plataforma puede reactivar el asistente IA.');
        }

        if (! $this->aiResponder->isAvailable()) {
            throw ValidationException::withMessages([
                'ai' => 'El asistente IA no está configurado. Define SUPPORT_AI_ENABLED=true y SUPPORT_AI_API_KEY.',
            ]);
        }

        $conversationId = $this->withTenantContext($conversation->tenant_id, function () use ($conversation): int {
            $fresh = SupportConversation::query()
                ->withoutGlobalScope('tenant')
                ->whereKey($conversation->id)
                ->firstOrFail();

            $fresh->update([
                'status' => SupportConversationStatus::Ai,
                'ai_enabled' => true,
                'escalated_at' => null,
                'escalation_reason' => null,
                'closed_at' => null,
            ]);

            $this->broadcastConversation($fresh->fresh(), 'ai_reactivated');

            return $fresh->id;
        });

        $fresh = SupportConversation::query()->withoutGlobalScope('tenant')->find($conversationId);
        $latest = SupportMessage::query()
            ->withoutGlobalScope('tenant')
            ->where('support_conversation_id', $conversationId)
            ->orderByDesc('id')
            ->first();

        if ($fresh !== null && $latest !== null && $latest->isFromTenant()) {
            GenerateSupportAiReply::dispatch($fresh->id);
        }
    }

    public function processAiReply(SupportConversation $conversation): void
    {
        $this->withTenantContext($conversation->tenant_id, function () use ($conversation): void {
            $fresh = SupportConversation::query()
                ->withoutGlobalScope('tenant')
                ->find($conversation->id);

            if (
                $fresh === null
                || $fresh->status !== SupportConversationStatus::Ai
                || ! $fresh->ai_enabled
            ) {
                return;
            }

            $latest = SupportMessage::query()
                ->withoutGlobalScope('tenant')
                ->where('tenant_id', $fresh->tenant_id)
                ->where('support_conversation_id', $fresh->id)
                ->orderByDesc('id')
                ->first();

            if ($latest === null || ! $latest->isFromTenant()) {
                return;
            }

            try {
                $result = $this->aiResponder->reply($fresh);
            } catch (Throwable $exception) {
                report($exception);

                $this->escalateToHuman(
                    $fresh,
                    'Asistente IA no disponible.',
                    'En este momento no puedo procesar tu consulta automáticamente. Te atenderá una persona del equipo de soporte.',
                );

                return;
            }

            if ($result['needs_human'] || $result['reply'] === null || trim($result['reply']) === '') {
                $this->escalateToHuman(
                    $fresh,
                    $result['reason'] ?? 'Escalado por el asistente IA.',
                    $result['reply'] ?: 'Gracias por tu mensaje. Voy a canalizar tu consulta con una persona del equipo de soporte; te responderemos por aquí.',
                );

                return;
            }

            [$updatedConversation, $message] = DB::transaction(function () use ($fresh, $result) {
                $locked = SupportConversation::query()
                    ->withoutGlobalScope('tenant')
                    ->whereKey($fresh->id)
                    ->lockForUpdate()
                    ->first();

                if (
                    $locked === null
                    || $locked->status !== SupportConversationStatus::Ai
                    || ! $locked->ai_enabled
                ) {
                    return [null, null];
                }

                $latest = SupportMessage::query()
                    ->withoutGlobalScope('tenant')
                    ->where('tenant_id', $locked->tenant_id)
                    ->where('support_conversation_id', $locked->id)
                    ->orderByDesc('id')
                    ->first();

                if ($latest === null || ! $latest->isFromTenant()) {
                    return [null, null];
                }

                $message = $this->createMessageInternal($locked, [
                    'sender_type' => SupportMessage::SENDER_AI,
                    'sender_user_id' => null,
                    'sender_name' => 'Asistente TiendaLEVA',
                    'sender_email' => null,
                    'sender_role_label' => 'Asistente IA',
                    'body' => trim($result['reply']),
                ], [], null);

                $locked->update(['last_message_at' => $message->created_at]);

                return [$locked->fresh(), $message];
            });

            if ($updatedConversation !== null && $message !== null) {
                $this->broadcastMessage($message);
                $this->broadcastConversation($updatedConversation, 'message');

                $latestAfterReply = SupportMessage::query()
                    ->withoutGlobalScope('tenant')
                    ->where('tenant_id', $updatedConversation->tenant_id)
                    ->where('support_conversation_id', $updatedConversation->id)
                    ->orderByDesc('id')
                    ->first();

                if (
                    $latestAfterReply !== null
                    && $latestAfterReply->isFromTenant()
                    && $updatedConversation->status === SupportConversationStatus::Ai
                    && $updatedConversation->ai_enabled
                ) {
                    GenerateSupportAiReply::dispatch($updatedConversation->id);
                }
            }
        });
    }

    public function unreadCountForTenant(Tenant $tenant, User $user): int
    {
        return SupportMessage::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->whereIn('sender_type', [SupportMessage::SENDER_AI, SupportMessage::SENDER_PLATFORM])
            ->whereRaw(
                'support_messages.id > COALESCE((SELECT last_read_message_id FROM support_conversation_reads WHERE support_conversation_reads.support_conversation_id = support_messages.support_conversation_id AND support_conversation_reads.user_id = ? LIMIT 1), 0)',
                [$user->id],
            )
            ->count();
    }

    public function unreadCountForPlatform(User $admin): int
    {
        return SupportMessage::query()
            ->withoutGlobalScope('tenant')
            ->where('sender_type', SupportMessage::SENDER_TENANT)
            ->whereRaw(
                'support_messages.id > COALESCE((SELECT last_read_message_id FROM support_conversation_reads WHERE support_conversation_reads.support_conversation_id = support_messages.support_conversation_id AND support_conversation_reads.user_id = ? LIMIT 1), 0)',
                [$admin->id],
            )
            ->count();
    }

    /**
     * @param  list<int>  $conversationIds
     * @param  string|list<string>  $incomingSenderTypes
     * @return array<int, int>
     */
    public function unreadCountsForConversations(array $conversationIds, User $user, string|array $incomingSenderTypes): array
    {
        if ($conversationIds === []) {
            return [];
        }

        return SupportMessage::query()
            ->withoutGlobalScope('tenant')
            ->whereIn('support_messages.support_conversation_id', $conversationIds)
            ->whereIn('support_messages.sender_type', (array) $incomingSenderTypes)
            ->leftJoin('support_conversation_reads as reads', function ($join) use ($user): void {
                $join->on('reads.support_conversation_id', '=', 'support_messages.support_conversation_id')
                    ->where('reads.user_id', '=', $user->id);
            })
            ->whereRaw('support_messages.id > COALESCE(reads.last_read_message_id, 0)')
            ->selectRaw('support_messages.support_conversation_id as conversation_id, COUNT(*) as unread')
            ->groupBy('support_messages.support_conversation_id')
            ->pluck('unread', 'conversation_id')
            ->map(fn ($value): int => (int) $value)
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function messagePayload(SupportMessage $message): array
    {
        $message->loadMissing('attachments');

        return [
            'id' => $message->id,
            'support_conversation_id' => $message->support_conversation_id,
            'sender_type' => $message->sender_type,
            'sender_user_id' => $message->sender_user_id,
            'sender_name' => $message->sender_name,
            'sender_role_label' => $message->sender_role_label,
            'body' => $message->body,
            'attachments' => $message->attachments
                ->map(fn (SupportAttachment $attachment): array => $this->attachmentPayload($attachment))
                ->values()
                ->all(),
            'created_at' => $message->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function attachmentPayload(SupportAttachment $attachment): array
    {
        return [
            'id' => $attachment->id,
            'original_name' => $attachment->original_name,
            'mime_type' => $attachment->mime_type,
            'size' => (int) $attachment->size,
            'is_image' => $attachment->isImage(),
            'preview_url' => $attachment->isImage()
                ? route('support.attachments.download', ['supportAttachment' => $attachment->id, 'preview' => 1])
                : null,
            'download_url' => route('support.attachments.download', ['supportAttachment' => $attachment->id]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function conversationSummary(SupportConversation $conversation): array
    {
        $conversation->loadMissing(['tenant', 'latestMessage.attachments']);

        $status = $conversation->status instanceof SupportConversationStatus
            ? $conversation->status
            : SupportConversationStatus::from((string) $conversation->status);
        $latest = $conversation->latestMessage;
        $preview = '';

        if ($latest !== null) {
            $body = trim((string) ($latest->body ?? ''));

            if ($body !== '') {
                $preview = Str::limit(preg_replace('/\s+/', ' ', $body) ?? $body, 120);
            } elseif ($latest->attachments->isNotEmpty()) {
                $preview = '[Adjunto] '.$latest->attachments->first()->original_name;
            }
        }

        return [
            'id' => $conversation->id,
            'tenant_id' => $conversation->tenant_id,
            'tenant_name' => $conversation->tenant?->name,
            'subject' => $conversation->subject,
            'category' => $conversation->category,
            'category_label' => SupportConversation::categoryLabel($conversation->category),
            'status' => $status->value,
            'status_label' => $status->label(),
            'status_color' => $status->color(),
            'ai_enabled' => (bool) $conversation->ai_enabled,
            'created_by_user_id' => $conversation->created_by_user_id,
            'created_by_name' => $conversation->created_by_name,
            'assigned_to_user_id' => $conversation->assigned_to_user_id,
            'assigned_to_name' => $conversation->assigned_to_name,
            'escalated_at' => $conversation->escalated_at?->toIso8601String(),
            'escalation_reason' => $conversation->escalation_reason,
            'last_message_at' => $conversation->last_message_at?->toIso8601String(),
            'last_message_preview' => $preview,
            'last_message_sender_type' => $latest?->sender_type,
            'created_at' => $conversation->created_at?->toIso8601String(),
            'closed_at' => $conversation->closed_at?->toIso8601String(),
        ];
    }

    public function roleLabelFor(Tenant $tenant, User $user): string
    {
        if ($user->is_platform_admin) {
            return 'Soporte';
        }

        $membership = $tenant->memberships()->where('user_id', $user->id)->first();

        return $membership?->roleEnum()?->label() ?? 'Usuario';
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<UploadedFile>  $files
     */
    private function createMessageInternal(
        SupportConversation $conversation,
        array $attributes,
        array $files,
        ?int $uploadedByUserId,
    ): SupportMessage {
        $message = $conversation->messages()->create([
            'tenant_id' => $conversation->tenant_id,
            'sender_type' => $attributes['sender_type'],
            'sender_user_id' => $attributes['sender_user_id'] ?? null,
            'sender_name' => $attributes['sender_name'],
            'sender_email' => $attributes['sender_email'] ?? null,
            'sender_role_label' => $attributes['sender_role_label'] ?? null,
            'body' => $attributes['body'] ?? null,
        ]);

        foreach ($files as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }

            $attachment = $this->storeAttachment($conversation, $file);

            $message->attachments()->create([
                'tenant_id' => $conversation->tenant_id,
                'uploaded_by_user_id' => $uploadedByUserId,
                ...$attachment,
            ]);
        }

        return $message->load('attachments');
    }

    /**
     * @return array{original_name: string, mime_type: string, size: int, file_path: string}
     */
    private function storeAttachment(SupportConversation $conversation, UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $allowed = array_map('strtolower', (array) config('support.allowed_extensions', []));

        if (! in_array($extension, $allowed, true)) {
            throw ValidationException::withMessages([
                'attachments' => 'Formato de adjunto no soportado. Usa JPG, PNG, WebP o PDF.',
            ]);
        }

        $mimeType = match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'pdf' => 'application/pdf',
            default => 'application/octet-stream',
        };

        $disk = (string) config('support.disk', 'local');
        $path = $file->storeAs(
            'support/'.$conversation->tenant_id.'/'.$conversation->id,
            Str::uuid()->toString().'.'.$extension,
            $disk,
        );

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('No se pudo guardar el adjunto de soporte.');
        }

        $originalName = basename($file->getClientOriginalName());
        $originalName = $originalName !== '' ? $originalName : 'adjunto.'.$extension;

        return [
            'original_name' => mb_substr($originalName, 0, 255),
            'mime_type' => $mimeType,
            'size' => (int) $file->getSize(),
            'file_path' => $path,
        ];
    }

    private function markReadInternal(SupportConversation $conversation, User $user): void
    {
        $maxId = (int) SupportMessage::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $conversation->tenant_id)
            ->where('support_conversation_id', $conversation->id)
            ->max('id');

        SupportConversationRead::query()
            ->withoutGlobalScope('tenant')
            ->updateOrCreate(
                [
                    'tenant_id' => $conversation->tenant_id,
                    'support_conversation_id' => $conversation->id,
                    'user_id' => $user->id,
                ],
                ['last_read_message_id' => $maxId],
            );
    }

    private function escalateToHuman(SupportConversation $conversation, string $reason, string $handoffMessage): void
    {
        $this->withTenantContext($conversation->tenant_id, function () use ($conversation, $reason, $handoffMessage): void {
            [$fresh, $message] = DB::transaction(function () use ($conversation, $reason, $handoffMessage) {
                $fresh = SupportConversation::query()
                    ->withoutGlobalScope('tenant')
                    ->whereKey($conversation->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $message = $this->createMessageInternal($fresh, [
                    'sender_type' => SupportMessage::SENDER_AI,
                    'sender_user_id' => null,
                    'sender_name' => 'Asistente TiendaLEVA',
                    'sender_email' => null,
                    'sender_role_label' => 'Asistente IA',
                    'body' => trim($handoffMessage),
                ], [], null);

                $admin = null;

                if ($fresh->assigned_to_user_id === null && (bool) config('support.ai.auto_assign', true)) {
                    $admin = $this->pickLeastLoadedAdmin();
                }

                $fresh->update([
                    'status' => SupportConversationStatus::Open,
                    'ai_enabled' => false,
                    'escalated_at' => now(),
                    'escalation_reason' => mb_substr($reason, 0, 255),
                    'last_message_at' => $message->created_at,
                    'closed_at' => null,
                    'assigned_to_user_id' => $admin?->id ?? $fresh->assigned_to_user_id,
                    'assigned_to_name' => $admin?->name ?? $fresh->assigned_to_name,
                ]);

                return [$fresh->fresh(), $message];
            });

            $this->broadcastMessage($message);
            $this->broadcastConversation($fresh, 'escalated');
        });
    }

    private function pickLeastLoadedAdmin(): ?User
    {
        $admins = User::query()
            ->where('is_platform_admin', true)
            ->orderBy('id')
            ->get();

        if ($admins->isEmpty()) {
            return null;
        }

        $counts = SupportConversation::query()
            ->withoutGlobalScope('tenant')
            ->whereIn('status', [SupportConversationStatus::Open->value, SupportConversationStatus::Pending->value])
            ->whereNotNull('assigned_to_user_id')
            ->selectRaw('assigned_to_user_id, COUNT(*) as aggregate')
            ->groupBy('assigned_to_user_id')
            ->pluck('aggregate', 'assigned_to_user_id');

        return $admins->sort(function (User $a, User $b) use ($counts): int {
            $countA = (int) ($counts[$a->id] ?? 0);
            $countB = (int) ($counts[$b->id] ?? 0);

            return $countA === $countB ? $a->id <=> $b->id : $countA <=> $countB;
        })->first();
    }

    private function normalizeBody(?string $body): ?string
    {
        $trimmed = trim((string) $body);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function broadcastMessage(SupportMessage $message): void
    {
        SupportMessageSent::dispatch(
            $message->tenant_id,
            $message->support_conversation_id,
            $this->messagePayload($message),
        );
    }

    private function broadcastConversation(SupportConversation $conversation, string $reason): void
    {
        SupportConversationUpdated::dispatch(
            $conversation->tenant_id,
            $conversation->id,
            $this->conversationSummary($conversation),
            $reason,
        );
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withTenantContext(int $tenantId, callable $callback): mixed
    {
        $context = app(TenantContext::class);
        $previous = $context->get();
        $changed = $previous === null || (int) $previous->id !== $tenantId;

        if ($changed) {
            $tenant = Tenant::query()->find($tenantId);

            if ($tenant === null) {
                throw new RuntimeException('No se encontró la tienda del ticket de soporte.');
            }

            $context->set($tenant);
        }

        try {
            return $callback();
        } finally {
            if ($changed) {
                if ($previous !== null) {
                    $context->set($previous);
                } else {
                    $context->forget();
                }
            }
        }
    }
}
