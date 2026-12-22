<?php

namespace App\Filament\Pages;

use App\Enums\SupportConversationStatus;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\User;
use App\Services\Support\SupportManager;
use Closure;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\WithFileUploads;

class SupportInbox extends Page
{
    use WithFileUploads;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $navigationLabel = 'Soporte';

    protected static ?string $title = 'Soporte';

    protected static ?string $slug = 'soporte';

    protected static string|\UnitEnum|null $navigationGroup = 'Plataforma';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.support-inbox';

    public ?int $conversationId = null;

    public string $replyBody = '';

    /**
     * @var array<int, UploadedFile>
     */
    public array $replyAttachments = [];

    public string $statusFilter = 'all';

    public string $assignmentFilter = 'all';

    public string $search = '';

    /**
     * @var array<int, array<string, mixed>>
     */
    public array $onlineMembers = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->is_platform_admin;
    }

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();

        if (! $user instanceof User || ! $user->is_platform_admin) {
            return null;
        }

        $count = app(SupportManager::class)->unreadCountForPlatform($user);

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public function mount(): void
    {
        $requested = request()->integer('conversation');

        if ($requested > 0) {
            $exists = SupportConversation::query()
                ->withoutGlobalScope('tenant')
                ->whereKey($requested)
                ->exists();

            if ($exists) {
                $this->conversationId = $requested;
            }
        }
    }

    /**
     * @return array<string, string>
     */
    public function getListeners(): array
    {
        $listeners = [
            'echo-private:support.platform,.support.conversation.updated' => 'refreshInbox',
        ];

        if ($this->conversationId !== null) {
            $channel = 'support.conversation.'.$this->conversationId;

            $listeners['echo-presence:'.$channel.',here'] = 'onPresenceHere';
            $listeners['echo-presence:'.$channel.',joining'] = 'onPresenceJoining';
            $listeners['echo-presence:'.$channel.',leaving'] = 'onPresenceLeaving';
        }

        return $listeners;
    }

    public function refreshInbox(): void
    {
        // La vista se recalcula en el siguiente render y marca como leída la conversación abierta.
    }

    public function selectConversation(int $conversationId): void
    {
        $exists = SupportConversation::query()
            ->withoutGlobalScope('tenant')
            ->whereKey($conversationId)
            ->exists();

        if (! $exists) {
            return;
        }

        $this->conversationId = $conversationId;
        $this->resetErrorBag();
        $this->replyBody = '';
        $this->replyAttachments = [];
        $this->onlineMembers = [];
    }

    public function sendReply(): void
    {
        $admin = auth()->user();

        if (! $admin instanceof User || ! $admin->is_platform_admin || $this->conversationId === null) {
            return;
        }

        $conversation = SupportConversation::query()
            ->withoutGlobalScope('tenant')
            ->find($this->conversationId);

        if ($conversation === null) {
            $this->addError('replyBody', 'La conversación ya no existe.');

            return;
        }

        $this->resetErrorBag();

        if (trim($this->replyBody) === '' && $this->replyAttachments === []) {
            $this->addError('replyBody', 'Escribe una respuesta o adjunta un archivo.');

            return;
        }

        $maxKb = (int) config('support.max_file_size_kb', 10_240);
        $maxAttachments = (int) config('support.max_attachments', 3);

        $this->validate([
            'replyBody' => ['nullable', 'string', 'max:4000'],
            'replyAttachments' => ['array', 'max:'.$maxAttachments],
            'replyAttachments.*' => [
                'file',
                'max:'.$maxKb,
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! $value instanceof UploadedFile) {
                        $fail('El adjunto no es válido.');

                        return;
                    }

                    $extension = strtolower($value->getClientOriginalExtension());
                    $allowed = array_map('strtolower', (array) config('support.allowed_extensions', []));

                    if (! in_array($extension, $allowed, true)) {
                        $fail('Formato de adjunto no soportado. Usa JPG, PNG, WebP o PDF.');
                    }
                },
            ],
        ], [
            'replyBody.max' => 'La respuesta no puede superar 4000 caracteres.',
            'replyAttachments.max' => 'Puedes adjuntar como máximo '.$maxAttachments.' archivos por mensaje.',
            'replyAttachments.*.file' => 'Uno de los adjuntos no es un archivo válido.',
            'replyAttachments.*.max' => 'Uno de los adjuntos supera el tamaño máximo permitido.',
        ]);

        app(SupportManager::class)->sendPlatformMessage(
            $conversation,
            $admin,
            $this->replyBody,
            $this->replyAttachments,
        );

        $this->replyBody = '';
        $this->replyAttachments = [];

        Notification::make()
            ->title('Respuesta enviada')
            ->success()
            ->send();
    }

    public function updateStatus(string $status): void
    {
        $admin = auth()->user();

        if (! $admin instanceof User || ! $admin->is_platform_admin || $this->conversationId === null) {
            return;
        }

        $statusEnum = SupportConversationStatus::tryFrom($status);

        if ($statusEnum === null || $statusEnum === SupportConversationStatus::Ai) {
            return;
        }

        $conversation = SupportConversation::query()
            ->withoutGlobalScope('tenant')
            ->find($this->conversationId);

        if ($conversation === null) {
            return;
        }

        app(SupportManager::class)->updateStatus($conversation, $statusEnum, $admin);

        Notification::make()
            ->title('Estado actualizado')
            ->success()
            ->send();
    }

    public function assignTo(string $userId): void
    {
        $admin = auth()->user();

        if (! $admin instanceof User || ! $admin->is_platform_admin || $this->conversationId === null) {
            return;
        }

        $conversation = SupportConversation::query()
            ->withoutGlobalScope('tenant')
            ->find($this->conversationId);

        if ($conversation === null) {
            return;
        }

        $agent = null;

        if ($userId !== '') {
            $agent = User::query()
                ->where('is_platform_admin', true)
                ->find((int) $userId);

            if ($agent === null) {
                $this->addError('assigned_to', 'El agente seleccionado no es válido.');

                return;
            }
        }

        app(SupportManager::class)->assign($conversation, $agent);

        Notification::make()
            ->title($agent !== null ? 'Conversación asignada' : 'Conversación sin asignar')
            ->success()
            ->send();
    }

    public function assignToMe(): void
    {
        $admin = auth()->user();

        if ($admin instanceof User && $admin->is_platform_admin) {
            $this->assignTo((string) $admin->id);
        }
    }

    public function reactivateAi(): void
    {
        $admin = auth()->user();

        if (! $admin instanceof User || ! $admin->is_platform_admin || $this->conversationId === null) {
            return;
        }

        $conversation = SupportConversation::query()
            ->withoutGlobalScope('tenant')
            ->find($this->conversationId);

        if ($conversation === null) {
            return;
        }

        $this->resetErrorBag('ai');

        try {
            app(SupportManager::class)->reactivateAi($conversation, $admin);

            Notification::make()
                ->title('Asistente IA reactivado')
                ->success()
                ->send();
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first()
                ?? 'No se pudo reactivar el asistente IA.';

            $this->addError('ai', (string) $message);

            Notification::make()
                ->title('No se pudo reactivar la IA')
                ->body((string) $message)
                ->danger()
                ->send();
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $members
     */
    public function onPresenceHere(array $members): void
    {
        $this->onlineMembers = array_values($members);
    }

    /**
     * @param  array<string, mixed>  $member
     */
    public function onPresenceJoining(array $member): void
    {
        $id = $member['id'] ?? null;

        $this->onlineMembers = array_values(array_filter(
            $this->onlineMembers,
            fn (array $existing): bool => ($existing['id'] ?? null) !== $id,
        ));

        $this->onlineMembers[] = $member;
    }

    /**
     * @param  array<string, mixed>  $member
     */
    public function onPresenceLeaving(array $member): void
    {
        $id = $member['id'] ?? null;

        $this->onlineMembers = array_values(array_filter(
            $this->onlineMembers,
            fn (array $existing): bool => ($existing['id'] ?? null) !== $id,
        ));
    }

    protected function getViewData(): array
    {
        $admin = auth()->user();
        $manager = app(SupportManager::class);

        abort_unless($admin instanceof User && $admin->is_platform_admin, 403);

        $selected = null;
        $selectedMessages = [];

        if ($this->conversationId !== null) {
            $selected = SupportConversation::query()
                ->withoutGlobalScope('tenant')
                ->with([
                    'tenant:id,name,slug',
                    'messages.attachments',
                    'assignee:id,name',
                    'latestMessage.attachments',
                ])
                ->find($this->conversationId);

            if ($selected === null) {
                $this->conversationId = null;
            } else {
                $manager->markRead($selected, $admin);

                $selectedMessages = $selected->messages
                    ->map(fn (SupportMessage $message): array => $manager->messagePayload($message))
                    ->values()
                    ->all();
            }
        }

        $search = trim($this->search);
        $statusFilter = $this->statusFilter;
        $assignmentFilter = $this->assignmentFilter;

        $conversations = SupportConversation::query()
            ->withoutGlobalScope('tenant')
            ->with(['tenant:id,name,slug', 'latestMessage.attachments'])
            ->when(
                $statusFilter !== 'all' && SupportConversationStatus::tryFrom($statusFilter) !== null,
                fn ($query) => $query->where('status', $statusFilter),
            )
            ->when(
                $assignmentFilter === 'mine',
                fn ($query) => $query->where('assigned_to_user_id', $admin->id),
            )
            ->when(
                $assignmentFilter === 'unassigned',
                fn ($query) => $query->whereNull('assigned_to_user_id'),
            )
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

                $query->where(function ($query) use ($like): void {
                    $query->where('subject', 'like', $like)
                        ->orWhereHas('tenant', fn ($tenantQuery) => $tenantQuery->where('name', 'like', $like));
                });
            })
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $unread = $manager->unreadCountsForConversations(
            $conversations->pluck('id')->all(),
            $admin,
            SupportMessage::SENDER_TENANT,
        );

        $conversationRows = $conversations
            ->map(function (SupportConversation $conversation) use ($manager, $unread): array {
                $summary = $manager->conversationSummary($conversation);
                $summary['unread_count'] = $unread[$conversation->id] ?? 0;

                return $summary;
            })
            ->values()
            ->all();

        $selectedPayload = null;

        if ($selected !== null) {
            $selectedPayload = $manager->conversationSummary($selected);
            $selectedPayload['unread_count'] = 0;
        }

        return [
            'conversations' => $conversationRows,
            'selectedConversation' => $selectedPayload,
            'selectedMessages' => $selectedMessages,
            'agents' => User::query()
                ->where('is_platform_admin', true)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (User $agent): array => [
                    'id' => $agent->id,
                    'name' => $agent->name,
                ])
                ->values()
                ->all(),
            'statusOptions' => collect(SupportConversationStatus::cases())
                ->mapWithKeys(fn (SupportConversationStatus $status): array => [$status->value => $status->label()])
                ->all(),
            'filterStatusOptions' => collect(SupportConversationStatus::cases())
                ->mapWithKeys(fn (SupportConversationStatus $status): array => [$status->value => $status->label()])
                ->all(),
            'aiAvailable' => $manager->aiAvailable(),
            'onlineMembers' => $this->onlineMembers,
            'maxAttachments' => (int) config('support.max_attachments', 3),
            'maxFileSizeKb' => (int) config('support.max_file_size_kb', 10_240),
        ];
    }
}
