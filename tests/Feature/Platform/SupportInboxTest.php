<?php

namespace Tests\Feature\Platform;

use App\Enums\SupportConversationStatus;
use App\Filament\Pages\SupportInbox;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Support\SupportManager;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SupportInboxTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'support.disk' => 'local',
            'support.ai.enabled' => false,
            'support.ai.api_key' => null,
            'support.ai.auto_assign' => false,
        ]);

        Storage::fake('local');

        $this->admin = User::factory()->create([
            'name' => 'Admin Soporte',
            'email' => 'soporte@tiendaleva.test',
            'is_platform_admin' => true,
        ]);
    }

    public function test_only_platform_admins_can_access_the_support_inbox(): void
    {
        $regular = User::factory()->create(['is_platform_admin' => false]);

        $this->actingAs($regular)
            ->get('/admin/soporte')
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->get('/admin/soporte')
            ->assertOk()
            ->assertSee('Soporte');
    }

    public function test_platform_admin_lists_reads_replies_assigns_and_changes_status(): void
    {
        [$tenantA, $ownerA] = $this->createTenantOwner('Tienda Alfa');
        [$tenantB, $ownerB] = $this->createTenantOwner('Tienda Beta');

        $manager = app(SupportManager::class);
        $conversationA = $manager->createConversation($tenantA, $ownerA, [
            'subject' => 'Asunto Alfa',
            'category' => 'sales',
            'body' => 'Mensaje de Alfa',
        ]);
        $conversationB = $manager->createConversation($tenantB, $ownerB, [
            'subject' => 'Asunto Beta',
            'category' => 'inventory',
            'body' => 'Mensaje de Beta',
        ]);

        $this->actingAs($this->admin);
        $this->assertSame('2', SupportInbox::getNavigationBadge());
        $this->assertSame(2, $manager->unreadCountForPlatform($this->admin));

        $component = Livewire::actingAs($this->admin)
            ->test(SupportInbox::class)
            ->assertOk()
            ->assertSee('Asunto Alfa')
            ->assertSee('Asunto Beta')
            ->assertSee('Tienda Alfa')
            ->assertSee('Tienda Beta')
            ->call('selectConversation', $conversationA->id)
            ->assertSet('conversationId', $conversationA->id)
            ->assertSee('Mensaje de Alfa');

        $this->assertSame('1', SupportInbox::getNavigationBadge());
        $this->assertSame(1, $manager->unreadCountForPlatform($this->admin));
        $this->assertDatabaseHas('support_conversation_reads', [
            'tenant_id' => $tenantA->id,
            'support_conversation_id' => $conversationA->id,
            'user_id' => $this->admin->id,
        ]);

        $component
            ->set('replyBody', 'Respuesta de soporte')
            ->set('replyAttachments', [
                UploadedFile::fake()->create('solucion.pdf', 80, 'application/pdf'),
            ])
            ->call('sendReply')
            ->assertHasNoErrors()
            ->assertSee('Respuesta de soporte');

        $conversationA->refresh();
        $this->assertSame(SupportConversationStatus::Pending, $conversationA->status);
        $this->assertFalse($conversationA->ai_enabled);
        $this->assertSame($this->admin->id, $conversationA->assigned_to_user_id);
        $this->assertSame('Admin Soporte', $conversationA->assigned_to_name);

        $reply = SupportMessage::query()
            ->where('support_conversation_id', $conversationA->id)
            ->where('sender_type', SupportMessage::SENDER_PLATFORM)
            ->firstOrFail();
        $this->assertSame('Respuesta de soporte', $reply->body);
        $this->assertSame('Admin Soporte', $reply->sender_name);
        $this->assertSame('Soporte', $reply->sender_role_label);
        $attachment = $reply->attachments()->firstOrFail();
        Storage::disk('local')->assertExists($attachment->file_path);

        $otherAdmin = User::factory()->create([
            'name' => 'Agente Dos',
            'email' => 'agente2@tiendaleva.test',
            'is_platform_admin' => true,
        ]);

        $component->call('assignTo', (string) $otherAdmin->id)->assertHasNoErrors();
        $this->assertSame($otherAdmin->id, $conversationA->fresh()->assigned_to_user_id);
        $this->assertSame('Agente Dos', $conversationA->fresh()->assigned_to_name);

        $component->call('assignToMe');
        $this->assertSame($this->admin->id, $conversationA->fresh()->assigned_to_user_id);

        $component->call('updateStatus', 'closed');
        $conversationA->refresh();
        $this->assertSame(SupportConversationStatus::Closed, $conversationA->status);
        $this->assertNotNull($conversationA->closed_at);
        $this->assertFalse($conversationA->ai_enabled);

        $component->call('updateStatus', 'open');
        $conversationA->refresh();
        $this->assertSame(SupportConversationStatus::Open, $conversationA->status);
        $this->assertNull($conversationA->closed_at);

        $component->call('reactivateAi')->assertHasErrors(['ai']);

        config([
            'support.ai.enabled' => true,
            'support.ai.api_key' => 'test-key',
        ]);

        $component->call('reactivateAi')->assertHasNoErrors();
        $conversationA->refresh();
        $this->assertSame(SupportConversationStatus::Ai, $conversationA->status);
        $this->assertTrue($conversationA->ai_enabled);
        $this->assertNull($conversationA->escalated_at);
        $this->assertNull($conversationA->escalation_reason);

        $this->assertSame($conversationB->id, SupportConversation::query()->whereKey($conversationB->id)->value('id'));
    }

    public function test_filters_and_unassigned_conversation_selection(): void
    {
        [$tenant, $owner] = $this->createTenantOwner('Tienda Filtros');
        $manager = app(SupportManager::class);
        $first = $manager->createConversation($tenant, $owner, [
            'subject' => 'Problema de caja',
            'category' => 'cash',
            'body' => 'No cuadra la caja',
        ]);
        $second = $manager->createConversation($tenant, $owner, [
            'subject' => 'Duda de inventario',
            'category' => 'inventory',
            'body' => 'No aparece stock',
        ]);

        Livewire::actingAs($this->admin)
            ->test(SupportInbox::class)
            ->set('search', 'caja')
            ->assertSee('Problema de caja')
            ->assertDontSee('Duda de inventario')
            ->set('search', '')
            ->set('assignmentFilter', 'mine')
            ->assertDontSee('Problema de caja')
            ->assertDontSee('Duda de inventario')
            ->set('assignmentFilter', 'unassigned')
            ->assertSee('Problema de caja')
            ->assertSee('Duda de inventario')
            ->call('selectConversation', $first->id)
            ->assertSee('No cuadra la caja')
            ->call('assignToMe')
            ->assertHasNoErrors();

        $this->assertSame($this->admin->id, $first->fresh()->assigned_to_user_id);
        $this->assertNull($second->fresh()->assigned_to_user_id);
    }

    /**
     * @return array{0: Tenant, 1: User}
     */
    private function createTenantOwner(string $name): array
    {
        $tenant = Tenant::factory()->create(['name' => $name]);
        app(TenantProvisioner::class)->provision($tenant);
        $owner = User::factory()->create(['name' => 'Dueño '.$name]);
        $tenant->memberships()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
        ]);

        return [$tenant, $owner];
    }
}
