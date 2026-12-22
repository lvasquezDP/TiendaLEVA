<?php

namespace Tests\Feature\Tenancy;

use App\Enums\SupportConversationStatus;
use App\Events\SupportConversationUpdated;
use App\Events\SupportMessageSent;
use App\Models\SupportAttachment;
use App\Models\SupportConversation;
use App\Models\SupportConversationRead;
use App\Models\SupportMessage;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Support\SupportManager;
use App\Services\Tenancy\TenantProvisioner;
use App\Tenancy\TenantContext;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SupportChatTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private User $platformAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'support.disk' => 'local',
            'support.ai.enabled' => false,
            'support.ai.api_key' => null,
            'support.ai.auto_assign' => true,
        ]);

        Storage::fake('local');

        $this->tenant = Tenant::factory()->create([
            'name' => 'Tienda Soporte',
            'timezone' => 'America/Mexico_City',
        ]);
        $this->owner = User::factory()->create([
            'name' => 'Dueña Uno',
            'email' => 'duena@ejemplo.test',
        ]);
        $this->tenant->memberships()->create([
            'user_id' => $this->owner->id,
            'role' => 'owner',
        ]);
        app(TenantProvisioner::class)->provision($this->tenant);

        $this->platformAdmin = User::factory()->create([
            'name' => 'Admin Soporte',
            'email' => 'soporte@tiendaleva.test',
            'is_platform_admin' => true,
        ]);

        $this->actingAs($this->owner);
        $this->withHeader('X-Tenant', $this->tenant->slug);
    }

    public function test_member_creates_conversation_with_attachment_and_other_tenant_is_isolated(): void
    {
        Event::fake([SupportMessageSent::class, SupportConversationUpdated::class]);

        $this->post(route('tenant.support.store'), [
            'subject' => 'No puedo abrir caja',
            'category' => 'cash',
            'body' => 'Me aparece un error al abrir la sesión.',
            'attachments' => [
                UploadedFile::fake()->create('captura.png', 50, 'image/png'),
            ],
        ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $conversation = SupportConversation::query()->firstOrFail();
        $this->assertSame($this->tenant->id, $conversation->tenant_id);
        $this->assertSame('No puedo abrir caja', $conversation->subject);
        $this->assertSame('cash', $conversation->category);
        $this->assertSame(SupportConversationStatus::Open, $conversation->status);
        $this->assertFalse($conversation->ai_enabled);
        $this->assertSame($this->platformAdmin->id, $conversation->assigned_to_user_id);
        $this->assertSame('Admin Soporte', $conversation->assigned_to_name);
        $this->assertSame($this->owner->id, $conversation->created_by_user_id);
        $this->assertSame('Dueña Uno', $conversation->created_by_name);

        $message = SupportMessage::query()->firstOrFail();
        $this->assertSame(SupportMessage::SENDER_TENANT, $message->sender_type);
        $this->assertSame($this->owner->id, $message->sender_user_id);
        $this->assertSame('Dueña Uno', $message->sender_name);
        $this->assertSame('Dueño', $message->sender_role_label);
        $this->assertSame('Me aparece un error al abrir la sesión.', $message->body);

        $attachment = SupportAttachment::query()->firstOrFail();
        $this->assertSame('captura.png', $attachment->original_name);
        $this->assertSame('image/png', $attachment->mime_type);
        $this->assertStringStartsWith('support/'.$this->tenant->id.'/'.$conversation->id.'/', $attachment->file_path);
        Storage::disk('local')->assertExists($attachment->file_path);

        Event::assertDispatched(SupportMessageSent::class, function (SupportMessageSent $event) use ($conversation): bool {
            return $event->tenantId === $this->tenant->id
                && $event->conversationId === $conversation->id
                && $event->message['sender_type'] === SupportMessage::SENDER_TENANT
                && count($event->message['attachments']) === 1
                && $event->broadcastOn()[0]->name === 'presence-support.conversation.'.$conversation->id;
        });
        Event::assertDispatched(SupportConversationUpdated::class, function (SupportConversationUpdated $event) use ($conversation): bool {
            $channels = array_map(fn ($channel): string => $channel->name, $event->broadcastOn());

            return $event->tenantId === $this->tenant->id
                && $event->conversationId === $conversation->id
                && $event->reason === 'created'
                && in_array('private-support.tenant.'.$this->tenant->id, $channels, true)
                && in_array('private-support.platform', $channels, true);
        });

        $this->get(route('tenant.support.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/support/index')
                ->has('conversations', 1)
                ->where('conversations.0.id', $conversation->id)
                ->where('conversations.0.unread_count', 0)
                ->where('conversations.0.assigned_to_name', 'Admin Soporte')
                ->where('aiEnabled', false));

        $this->get(route('tenant.support.show', $conversation))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/support/show')
                ->where('conversation.id', $conversation->id)
                ->where('conversation.status', 'open')
                ->has('messages', 1)
                ->where('messages.0.sender_type', 'tenant')
                ->has('messages.0.attachments', 1));

        $this->get(route('support.attachments.download', $attachment->id))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $this->get(route('support.attachments.download', ['supportAttachment' => $attachment->id, 'preview' => 1]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $otherTenant = Tenant::factory()->create(['name' => 'Otra Tienda']);
        app(TenantContext::class)->forget();
        app(TenantProvisioner::class)->provision($otherTenant);
        $otherOwner = User::factory()->create();
        $otherTenant->memberships()->create(['user_id' => $otherOwner->id, 'role' => 'owner']);

        $this->actingAs($otherOwner)
            ->withHeader('X-Tenant', $otherTenant->slug)
            ->get(route('tenant.support.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('conversations', 0));

        $this->actingAs($otherOwner)
            ->withHeader('X-Tenant', $otherTenant->slug)
            ->get(route('tenant.support.show', $conversation))
            ->assertNotFound();

        $this->actingAs($otherOwner)
            ->withHeader('X-Tenant', $otherTenant->slug)
            ->post(route('tenant.support.reply', $conversation), ['body' => 'Intrusión'])
            ->assertNotFound();

        $this->actingAs($otherOwner)
            ->withHeader('X-Tenant', $otherTenant->slug)
            ->get(route('support.attachments.download', $attachment->id))
            ->assertForbidden();

        $this->actingAs($this->platformAdmin)
            ->get(route('support.attachments.download', $attachment->id))
            ->assertOk();
    }

    public function test_validation_unread_markers_and_tenant_replies(): void
    {
        $this->post(route('tenant.support.store'), [])
            ->assertSessionHasErrors(['subject', 'category', 'body']);

        $this->post(route('tenant.support.store'), [
            'subject' => str_repeat('a', 151),
            'category' => 'invalid',
            'body' => str_repeat('b', 4001),
            'attachments' => [
                UploadedFile::fake()->create('uno.txt', 10, 'text/plain'),
            ],
        ])->assertSessionHasErrors(['subject', 'category', 'body', 'attachments.0']);

        $this->post(route('tenant.support.store'), [
            'subject' => 'Muchos adjuntos',
            'category' => 'general',
            'body' => 'Adjuntos',
            'attachments' => [
                UploadedFile::fake()->create('1.png', 10, 'image/png'),
                UploadedFile::fake()->create('2.png', 10, 'image/png'),
                UploadedFile::fake()->create('3.png', 10, 'image/png'),
                UploadedFile::fake()->create('4.png', 10, 'image/png'),
            ],
        ])->assertSessionHasErrors(['attachments']);

        $this->post(route('tenant.support.store'), [
            'subject' => 'Consulta sin texto',
            'category' => 'general',
            'body' => '   ',
            'attachments' => [],
        ])->assertSessionHasErrors(['body']);

        $this->post(route('tenant.support.store'), [
            'subject' => 'Consulta válida',
            'category' => 'sales',
            'body' => 'Necesito ayuda con una venta.',
        ])->assertRedirect()->assertSessionHas('success');

        $conversation = SupportConversation::query()->firstOrFail();
        $this->assertSame(1, SupportConversationRead::query()->where('support_conversation_id', $conversation->id)->where('user_id', $this->owner->id)->count());

        $manager = app(SupportManager::class);
        $this->assertSame(0, $manager->unreadCountForTenant($this->tenant, $this->owner));
        $this->assertSame(1, $manager->unreadCountForPlatform($this->platformAdmin));

        $manager->sendPlatformMessage($conversation, $this->platformAdmin, 'Estamos revisando tu venta.');

        $conversation->refresh();
        $this->assertSame(SupportConversationStatus::Pending, $conversation->status);
        $this->assertFalse($conversation->ai_enabled);
        $this->assertSame($this->platformAdmin->id, $conversation->assigned_to_user_id);
        $this->assertSame(1, $manager->unreadCountForTenant($this->tenant, $this->owner));

        $this->get(route('tenant.support.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('supportUnreadCount', 1)
                ->where('conversations.0.unread_count', 1)
                ->where('conversations.0.status', 'pending'));

        $this->postJson(route('tenant.support.read', $conversation))
            ->assertOk()
            ->assertJson(['unread_count' => 0]);

        $this->assertSame(0, $manager->unreadCountForTenant($this->tenant, $this->owner));

        $manager->markRead($conversation, $this->platformAdmin);
        $this->assertSame(0, $manager->unreadCountForPlatform($this->platformAdmin));

        $this->post(route('tenant.support.reply', $conversation), [
            'body' => 'Gracias, quedo atento.',
        ])->assertRedirect()->assertSessionHas('success');

        $conversation->refresh();
        $this->assertSame(SupportConversationStatus::Open, $conversation->status);
        $lastMessage = SupportMessage::query()->where('support_conversation_id', $conversation->id)->orderByDesc('id')->firstOrFail();
        $this->assertSame(SupportMessage::SENDER_TENANT, $lastMessage->sender_type);
        $this->assertSame(1, $manager->unreadCountForPlatform($this->platformAdmin));
    }

    public function test_ai_responds_first_and_escalates_to_human_when_needed(): void
    {
        config([
            'support.ai.enabled' => true,
            'support.ai.api_key' => 'test-key',
            'support.ai.base_url' => 'https://ai.test/v1',
            'support.ai.model' => 'test-model',
        ]);

        Http::fakeSequence()
            ->push([
                'choices' => [[
                    'message' => [
                        'content' => '{"reply":"Para abrir la caja ve al POS y pulsa Abrir caja.","needs_human":false,"reason":null}',
                    ],
                ]],
            ], 200)
            ->push([
                'choices' => [[
                    'message' => [
                        'content' => '{"reply":"Te paso con una persona del equipo.","needs_human":true,"reason":"Solicitó atención humana"}',
                    ],
                ]],
            ], 200);

        Event::fake([SupportMessageSent::class, SupportConversationUpdated::class]);

        $this->post(route('tenant.support.store'), [
            'subject' => 'Ayuda con el POS',
            'category' => 'sales',
            'body' => '¿Cómo abro la caja?',
        ])->assertRedirect()->assertSessionHas('success');

        $conversation = SupportConversation::query()->firstOrFail();
        $this->assertSame(SupportConversationStatus::Ai, $conversation->status);
        $this->assertTrue($conversation->ai_enabled);
        $this->assertNull($conversation->assigned_to_user_id);
        $this->assertSame(2, SupportMessage::query()->where('support_conversation_id', $conversation->id)->count());

        $aiMessage = SupportMessage::query()
            ->where('support_conversation_id', $conversation->id)
            ->where('sender_type', SupportMessage::SENDER_AI)
            ->firstOrFail();
        $this->assertSame('Asistente TiendaLEVA', $aiMessage->sender_name);
        $this->assertSame('Asistente IA', $aiMessage->sender_role_label);
        $this->assertStringContainsString('Abrir caja', (string) $aiMessage->body);

        Http::assertSent(function ($request): bool {
            $messages = $request->data()['messages'] ?? [];

            return $request->url() === 'https://ai.test/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer test-key')
                && ($request->data()['model'] ?? null) === 'test-model'
                && str_contains((string) ($messages[0]['content'] ?? ''), 'Asistente de soporte de TiendaLEVA')
                && collect($messages)->contains(fn (array $message): bool => $message['role'] === 'user' && str_contains($message['content'], '¿Cómo abro la caja?'));
        });

        $this->get(route('tenant.support.show', $conversation))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('conversation.status', 'ai')
                ->has('messages', 2)
                ->where('messages.1.sender_type', 'ai'));

        Event::assertDispatched(SupportMessageSent::class, function (SupportMessageSent $event) use ($conversation): bool {
            return $event->conversationId === $conversation->id
                && $event->message['sender_type'] === SupportMessage::SENDER_AI;
        });

        $this->post(route('tenant.support.reply', $conversation), [
            'body' => 'Quiero hablar con una persona',
        ])->assertRedirect();

        $conversation->refresh();
        $this->assertSame(SupportConversationStatus::Open, $conversation->status);
        $this->assertFalse($conversation->ai_enabled);
        $this->assertNotNull($conversation->escalated_at);
        $this->assertNotNull($conversation->escalation_reason);
        $this->assertSame($this->platformAdmin->id, $conversation->assigned_to_user_id);
        $this->assertSame('Admin Soporte', $conversation->assigned_to_name);
        $this->assertSame(4, SupportMessage::query()->where('support_conversation_id', $conversation->id)->count());

        $handoff = SupportMessage::query()
            ->where('support_conversation_id', $conversation->id)
            ->where('sender_type', SupportMessage::SENDER_AI)
            ->orderByDesc('id')
            ->firstOrFail();
        $this->assertSame('Te paso con una persona del equipo.', $handoff->body);

        Event::assertDispatched(SupportConversationUpdated::class, function (SupportConversationUpdated $event) use ($conversation): bool {
            return $event->conversationId === $conversation->id
                && $event->reason === 'escalated'
                && $event->conversation['status'] === 'open'
                && $event->conversation['assigned_to_name'] === 'Admin Soporte';
        });

        $this->post(route('tenant.support.reply', $conversation), [
            'body' => 'Gracias, espero.',
        ])->assertRedirect();

        Http::assertSentCount(2);
        $conversation->refresh();
        $this->assertSame(SupportConversationStatus::Open, $conversation->status);
        $this->assertFalse($conversation->ai_enabled);
    }

    public function test_ai_failure_escalates_to_human_instead_of_losing_the_conversation(): void
    {
        config([
            'support.ai.enabled' => true,
            'support.ai.api_key' => 'test-key',
            'support.ai.base_url' => 'https://ai.test/v1',
        ]);
        Http::fake([
            'https://ai.test/v1/chat/completions' => Http::response(['error' => 'boom'], 500),
        ]);

        $this->post(route('tenant.support.store'), [
            'subject' => 'No responde la IA',
            'category' => 'general',
            'body' => 'Ayuda por favor',
        ])->assertRedirect();

        $conversation = SupportConversation::query()->firstOrFail();
        $this->assertSame(SupportConversationStatus::Open, $conversation->status);
        $this->assertFalse($conversation->ai_enabled);
        $this->assertNotNull($conversation->escalated_at);
        $this->assertSame('Admin Soporte', $conversation->assigned_to_name);
        $this->assertSame(
            2,
            SupportMessage::query()->where('support_conversation_id', $conversation->id)->count(),
        );
        $this->assertDatabaseHas('support_messages', [
            'support_conversation_id' => $conversation->id,
            'sender_type' => SupportMessage::SENDER_AI,
            'sender_name' => 'Asistente TiendaLEVA',
        ]);
        Http::assertSentCount(1);
    }

    public function test_auto_assignment_picks_the_least_loaded_platform_admin(): void
    {
        config([
            'support.ai.enabled' => false,
            'support.ai.api_key' => null,
            'support.ai.auto_assign' => true,
        ]);

        $secondAdmin = User::factory()->create([
            'name' => 'Admin Dos',
            'email' => 'soporte2@tiendaleva.test',
            'is_platform_admin' => true,
        ]);

        $manager = app(SupportManager::class);

        $first = $manager->createConversation($this->tenant, $this->owner, [
            'subject' => 'Primera',
            'category' => 'general',
            'body' => 'Mensaje uno',
        ]);

        $this->assertSame($this->platformAdmin->id, $first->assigned_to_user_id);

        $second = $manager->createConversation($this->tenant, $this->owner, [
            'subject' => 'Segunda',
            'category' => 'general',
            'body' => 'Mensaje dos',
        ]);

        $this->assertSame($secondAdmin->id, $second->assigned_to_user_id);

        $manager->updateStatus($second, SupportConversationStatus::Closed, $this->platformAdmin);
        $third = $manager->createConversation($this->tenant, $this->owner, [
            'subject' => 'Tercera',
            'category' => 'general',
            'body' => 'Mensaje tres',
        ]);

        $this->assertSame($secondAdmin->id, $third->assigned_to_user_id);
    }

    public function test_channel_authorization_isolates_tenants_and_platform_admins(): void
    {
        $conversation = app(SupportManager::class)->createConversation($this->tenant, $this->owner, [
            'subject' => 'Autorización',
            'category' => 'general',
            'body' => 'Probar canales',
        ]);

        $otherTenant = Tenant::factory()->create();
        app(TenantProvisioner::class)->provision($otherTenant);
        $otherOwner = User::factory()->create();
        $otherTenant->memberships()->create(['user_id' => $otherOwner->id, 'role' => 'owner']);

        $this->usePusherBroadcasting();

        $this->actingAs($this->owner)
            ->withHeader('X-Tenant', $this->tenant->slug)
            ->post('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-support.tenant.'.$this->tenant->id,
            ])->assertOk();

        $presenceResponse = $this->actingAs($this->owner)
            ->withHeader('X-Tenant', $this->tenant->slug)
            ->post('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'presence-support.conversation.'.$conversation->id,
            ]);

        $presenceResponse->assertOk();
        $channelData = json_decode((string) $presenceResponse->json('channel_data'), true);
        $this->assertSame((int) $this->owner->id, (int) ($channelData['user_id'] ?? 0));
        $this->assertSame('tenant', $channelData['user_info']['type'] ?? null);
        $this->assertSame('Dueño', $channelData['user_info']['role'] ?? null);

        $this->actingAs($this->owner)
            ->withHeader('X-Tenant', $this->tenant->slug)
            ->post('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-support.platform',
            ])->assertForbidden();

        $this->actingAs($otherOwner)
            ->withHeader('X-Tenant', $otherTenant->slug)
            ->post('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-support.tenant.'.$this->tenant->id,
            ])->assertForbidden();

        $this->actingAs($otherOwner)
            ->withHeader('X-Tenant', $otherTenant->slug)
            ->post('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'presence-support.conversation.'.$conversation->id,
            ])->assertForbidden();

        $this->actingAs($this->platformAdmin)
            ->post('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-support.platform',
            ])->assertOk();

        $this->actingAs($this->platformAdmin)
            ->post('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'presence-support.conversation.'.$conversation->id,
            ])->assertOk();
    }

    private function usePusherBroadcasting(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
            'broadcasting.connections.reverb.options.host' => 'localhost',
            'broadcasting.connections.reverb.options.port' => 8080,
            'broadcasting.connections.reverb.options.scheme' => 'http',
            'broadcasting.connections.reverb.options.useTLS' => false,
        ]);

        app(BroadcastManager::class)->purge('reverb');
        app(BroadcastManager::class)->purge();

        require base_path('routes/channels.php');
    }
}
