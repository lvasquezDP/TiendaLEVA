<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Requests\Tenant\StoreSupportConversationRequest;
use App\Http\Requests\Tenant\StoreSupportMessageRequest;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Services\Support\SupportManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;

class SupportController extends TenantController
{
    public function index(Request $request, SupportManager $manager): Response
    {
        $tenant = $this->tenant();
        $user = $request->user();

        $conversations = $tenant->supportConversations()
            ->with(['latestMessage.attachments', 'assignee:id,name'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->get();

        $unread = $manager->unreadCountsForConversations(
            $conversations->pluck('id')->all(),
            $user,
            [SupportMessage::SENDER_AI, SupportMessage::SENDER_PLATFORM],
        );

        return Inertia::render('tenant/support/index', [
            'conversations' => $conversations
                ->map(function (SupportConversation $conversation) use ($manager, $unread): array {
                    $summary = $manager->conversationSummary($conversation);
                    $summary['unread_count'] = $unread[$conversation->id] ?? 0;

                    return $summary;
                })
                ->values()
                ->all(),
            'categories' => SupportConversation::CATEGORIES,
            'aiEnabled' => $manager->aiAvailable(),
            'maxAttachments' => (int) config('support.max_attachments', 3),
            'maxFileSizeKb' => (int) config('support.max_file_size_kb', 10_240),
        ]);
    }

    public function store(StoreSupportConversationRequest $request, SupportManager $manager): RedirectResponse
    {
        $conversation = $manager->createConversation(
            $this->tenant(),
            $request->user(),
            $request->safe()->only(['subject', 'category', 'body']),
            $this->attachmentFiles($request),
        );

        return to_route('tenant.support.show', $conversation)
            ->with('success', 'Consulta enviada a soporte.');
    }

    public function show(Request $request, SupportConversation $supportConversation, SupportManager $manager): Response
    {
        $tenant = $this->tenant();

        abort_if((int) $supportConversation->tenant_id !== (int) $tenant->id, 404);

        $supportConversation->loadMissing([
            'messages.attachments',
            'assignee:id,name',
            'latestMessage',
        ]);

        $summary = $manager->conversationSummary($supportConversation);
        $summary['assigned_to_user_id'] = $supportConversation->assigned_to_user_id;
        $summary['assigned_to_name'] = $supportConversation->assigned_to_name;

        return Inertia::render('tenant/support/show', [
            'conversation' => $summary,
            'messages' => $supportConversation->messages
                ->map(fn (SupportMessage $message): array => $manager->messagePayload($message))
                ->values()
                ->all(),
            'aiEnabled' => $manager->aiAvailable(),
            'maxAttachments' => (int) config('support.max_attachments', 3),
            'maxFileSizeKb' => (int) config('support.max_file_size_kb', 10_240),
            'currentUserId' => $request->user()?->id,
        ]);
    }

    public function reply(
        StoreSupportMessageRequest $request,
        SupportConversation $supportConversation,
        SupportManager $manager,
    ): RedirectResponse {
        $manager->sendTenantMessage(
            $supportConversation,
            $request->user(),
            $request->validated('body'),
            $this->attachmentFiles($request),
        );

        return back()->with('success', 'Mensaje enviado.');
    }

    public function markRead(
        Request $request,
        SupportConversation $supportConversation,
        SupportManager $manager,
    ): JsonResponse|RedirectResponse {
        $manager->markRead($supportConversation, $request->user());
        $unread = $manager->unreadCountForTenant($this->tenant(), $request->user());

        if ($request->expectsJson()) {
            return response()->json(['unread_count' => $unread]);
        }

        return back();
    }

    /**
     * @return list<UploadedFile>
     */
    private function attachmentFiles(Request $request): array
    {
        $files = $request->file('attachments', []);

        if (! is_array($files)) {
            return $files !== null ? [$files] : [];
        }

        return array_values(array_filter($files));
    }
}
