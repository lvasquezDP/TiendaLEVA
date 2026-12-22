<?php

namespace Tests\Feature\Tenancy;

use App\Mail\ScheduledReportMail;
use App\Models\ReportSchedule;
use App\Models\ReportScheduleRun;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Reports\ReportCsvExporter;
use App\Services\Tenancy\TenantProvisioner;
use App\Tenancy\TenantContext;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReportScheduleTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create([
            'name' => 'Tienda Programada',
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

        $this->actingAs($this->owner);
        $this->withHeader('X-Tenant', $this->tenant->slug);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_owner_can_manage_multiple_schedules_per_tenant(): void
    {
        $branchId = $this->tenant->branches()->firstOrFail()->id;

        $this->get(route('tenant.reports.schedule.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/reports/schedule')
                ->has('schedules', 0)
                ->has('options.frequencies', 3)
                ->has('options.weekdays', 7)
                ->has('options.sections', count(ReportCsvExporter::SECTIONS))
                ->has('options.formats', 2)
                ->where('owners.0.email', 'duena@ejemplo.test'));

        $this->post(route('tenant.reports.schedule.store'), [
            'name' => 'A Mensual dueño',
            'enabled' => true,
            'frequency' => 'monthly',
            'day_of_month' => 1,
            'send_time' => '08:00',
            'branch_id' => $branchId,
            'include_owners' => true,
            'recipients' => ['Contador@Ejemplo.com', 'contador@ejemplo.com'],
            'content_mode' => 'custom',
            'sections' => ['summary', 'inventory'],
            'formats' => ['csv', 'xls'],
        ])->assertRedirect(route('tenant.reports.schedule.index'))
            ->assertSessionHas('success');

        $monthly = ReportSchedule::query()->where('name', 'A Mensual dueño')->firstOrFail();
        $this->assertSame($this->tenant->id, $monthly->tenant_id);
        $this->assertTrue($monthly->enabled);
        $this->assertSame('monthly', $monthly->frequency);
        $this->assertSame(1, $monthly->day_of_month);
        $this->assertNull($monthly->weekday);
        $this->assertSame('08:00', $monthly->send_time);
        $this->assertSame($branchId, $monthly->branch_id);
        $this->assertTrue($monthly->include_owners);
        $this->assertSame(['contador@ejemplo.com'], $monthly->recipients);
        $this->assertSame('custom', $monthly->content_mode);
        $this->assertSame(['summary', 'inventory'], $monthly->sections);
        $this->assertSame(['csv', 'xls'], $monthly->formats);

        $this->post(route('tenant.reports.schedule.store'), [
            'name' => 'B Diario externo',
            'enabled' => true,
            'frequency' => 'daily',
            'send_time' => '09:30',
            'include_owners' => false,
            'recipients' => ['externo@ejemplo.test'],
            'content_mode' => 'all',
            'sections' => [],
            'formats' => ['xls'],
        ])->assertSessionHasNoErrors()->assertRedirect(route('tenant.reports.schedule.index'));

        $this->assertSame(2, ReportSchedule::query()->count());

        $this->get(route('tenant.reports.schedule.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('schedules', 2)
                ->where('schedules.0.name', 'A Mensual dueño')
                ->where('schedules.0.branch_name', 'Sucursal principal')
                ->where('schedules.1.name', 'B Diario externo')
                ->where('schedules.1.include_owners', false)
                ->where('schedules.1.formats.0', 'xls'));

        $this->put(route('tenant.reports.schedule.update', $monthly), [
            'name' => 'A Semanal actualizado',
            'enabled' => false,
            'frequency' => 'weekly',
            'weekday' => 5,
            'send_time' => '10:15',
            'branch_id' => null,
            'include_owners' => false,
            'recipients' => ['otro@ejemplo.com'],
            'content_mode' => 'custom',
            'sections' => ['inventory'],
            'formats' => ['csv'],
        ])->assertRedirect(route('tenant.reports.schedule.index'))
            ->assertSessionHas('success');

        $monthly->refresh();
        $this->assertSame('A Semanal actualizado', $monthly->name);
        $this->assertFalse($monthly->enabled);
        $this->assertSame('weekly', $monthly->frequency);
        $this->assertSame(5, $monthly->weekday);
        $this->assertNull($monthly->day_of_month);
        $this->assertNull($monthly->branch_id);
        $this->assertFalse($monthly->include_owners);
        $this->assertSame(['otro@ejemplo.com'], $monthly->recipients);
        $this->assertSame(['inventory'], $monthly->sections);
        $this->assertSame(['csv'], $monthly->formats);

        $daily = ReportSchedule::query()->where('name', 'B Diario externo')->firstOrFail();
        $this->delete(route('tenant.reports.schedule.destroy', $daily))
            ->assertRedirect(route('tenant.reports.schedule.index'))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('report_schedules', ['id' => $daily->id]);
    }

    public function test_schedule_validation_permissions_and_tenant_isolation(): void
    {
        $otherTenant = Tenant::factory()->create();
        app(TenantContext::class)->set($otherTenant);
        app(TenantProvisioner::class)->provision($otherTenant);
        $otherOwner = User::factory()->create();
        $otherTenant->memberships()->create(['user_id' => $otherOwner->id, 'role' => 'owner']);
        $otherSchedule = ReportSchedule::query()->create([
            'tenant_id' => $otherTenant->id,
            'name' => 'Ajeno',
            'enabled' => true,
            'frequency' => 'daily',
            'day_of_month' => null,
            'weekday' => null,
            'send_time' => '08:00',
            'branch_id' => null,
            'include_owners' => true,
            'recipients' => [],
            'content_mode' => 'all',
            'sections' => [],
            'formats' => ['csv'],
        ]);
        app(TenantContext::class)->forget();

        $otherBranch = $otherTenant->branches()->firstOrFail();

        $this->post(route('tenant.reports.schedule.store'), [
            'name' => '',
            'enabled' => true,
            'frequency' => 'weekly',
            'send_time' => '99:99',
            'branch_id' => $otherBranch->id,
            'include_owners' => false,
            'recipients' => [],
            'content_mode' => 'custom',
            'sections' => [],
            'formats' => [],
        ])->assertSessionHasErrors([
            'name',
            'weekday',
            'send_time',
            'branch_id',
            'recipients',
            'sections',
            'formats',
        ]);

        $this->post(route('tenant.reports.schedule.store'), [
            'name' => 'Invalid recipient',
            'enabled' => false,
            'frequency' => 'monthly',
            'day_of_month' => 31,
            'send_time' => '08:00',
            'include_owners' => true,
            'recipients' => ['no-es-correo'],
            'content_mode' => 'all',
            'formats' => ['pdf'],
        ])->assertSessionHasErrors(['day_of_month', 'recipients.0', 'formats.0']);

        $cashier = User::factory()->create();
        $this->tenant->memberships()->create(['user_id' => $cashier->id, 'role' => 'cashier']);
        $warehouse = User::factory()->create();
        $this->tenant->memberships()->create(['user_id' => $warehouse->id, 'role' => 'warehouse']);

        $this->actingAs($cashier)->get(route('tenant.reports.schedule.index'))->assertForbidden();
        $this->actingAs($cashier)->post(route('tenant.reports.schedule.store'), [])->assertForbidden();
        $this->actingAs($warehouse)->get(route('tenant.reports.schedule.index'))->assertForbidden();

        $admin = User::factory()->create();
        $this->tenant->memberships()->create(['user_id' => $admin->id, 'role' => 'admin']);
        $this->actingAs($admin)->get(route('tenant.reports.schedule.index'))->assertOk();

        $this->actingAs($this->owner);
        $this->get(route('tenant.reports.schedule.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('schedules', 0));
        $this->put(route('tenant.reports.schedule.update', $otherSchedule), [
            'name' => 'Hack',
            'frequency' => 'daily',
            'send_time' => '08:00',
            'include_owners' => true,
            'recipients' => [],
            'content_mode' => 'all',
            'formats' => ['csv'],
        ])->assertNotFound();
        $this->post(route('tenant.reports.schedule.test', $otherSchedule))->assertNotFound();
        $this->delete(route('tenant.reports.schedule.destroy', $otherSchedule))->assertNotFound();
        $this->assertSame('Ajeno', $otherSchedule->fresh()->name);
    }

    public function test_custom_schedule_requires_at_least_one_section_with_spanish_message(): void
    {
        $this->post(route('tenant.reports.schedule.store'), [
            'name' => 'Personalizado vacío',
            'enabled' => true,
            'frequency' => 'monthly',
            'day_of_month' => 1,
            'send_time' => '08:00',
            'include_owners' => true,
            'recipients' => [],
            'content_mode' => 'custom',
            'sections' => [],
            'formats' => ['csv', 'xls'],
        ])->assertSessionHasErrors('sections');

        $this->assertSame(
            'Selecciona al menos una sección para el reporte personalizado.',
            session('errors')->first('sections'),
        );
        $this->assertSame(0, ReportSchedule::query()->count());
    }

    public function test_test_send_resolves_recipients_and_attaches_selected_formats(): void
    {
        Mail::fake();

        $schedule = $this->createSchedule([
            'name' => 'Prueba parcial',
            'enabled' => false,
            'include_owners' => false,
            'recipients' => ['externo@ejemplo.test'],
            'content_mode' => 'custom',
            'sections' => ['summary', 'inventory'],
            'formats' => ['csv', 'xls'],
        ]);

        $this->post(route('tenant.reports.schedule.test', $schedule))
            ->assertRedirect()
            ->assertSessionHas('success');

        Mail::assertQueued(ScheduledReportMail::class, 1);
        Mail::assertQueued(ScheduledReportMail::class, function (ScheduledReportMail $mail): bool {
            return $mail->hasTo('externo@ejemplo.test')
                && ! $mail->hasTo('duena@ejemplo.test')
                && $mail->isTest
                && str_starts_with($mail->envelope()->subject, '[Prueba] ')
                && count($mail->attachmentsData) === 3
                && str_contains($mail->attachmentsData[0]['content'], 'Métrica,Valor')
                && str_contains($mail->attachmentsData[2]['content'], '<Workbook');
        });

        $mail = Mail::queued(ScheduledReportMail::class)->firstOrFail();
        $rendered = $mail->render();
        $this->assertStringContainsString('Reporte programado: Prueba parcial', $rendered);
        $this->assertStringContainsString('envío de prueba', $rendered);

        $run = ReportScheduleRun::query()->firstOrFail();
        $this->assertSame('test', $run->kind);
        $this->assertSame('queued', $run->status);
        $this->assertNull($run->period_key);
        $this->assertSame(['externo@ejemplo.test'], $run->recipients);

        $ownersSchedule = $this->createSchedule([
            'name' => 'Con dueños',
            'include_owners' => true,
            'recipients' => ['externo@ejemplo.test', 'externo@ejemplo.test'],
            'content_mode' => 'custom',
            'sections' => ['summary'],
            'formats' => ['csv'],
        ]);

        $this->post(route('tenant.reports.schedule.test', $ownersSchedule))
            ->assertRedirect()
            ->assertSessionHas('success');

        Mail::assertQueued(ScheduledReportMail::class, 3);
        Mail::assertQueued(ScheduledReportMail::class, fn (ScheduledReportMail $mail): bool => $mail->hasTo('duena@ejemplo.test'));
        Mail::assertQueued(ScheduledReportMail::class, fn (ScheduledReportMail $mail): bool => $mail->hasTo('externo@ejemplo.test'));

        $noRecipients = $this->createSchedule([
            'name' => 'Sin destinatarios',
            'include_owners' => false,
            'recipients' => [],
            'content_mode' => 'custom',
            'sections' => ['summary'],
            'formats' => ['csv'],
        ]);

        $this->post(route('tenant.reports.schedule.test', $noRecipients))
            ->assertRedirect()
            ->assertSessionHas('error');
        Mail::assertQueued(ScheduledReportMail::class, 3);
    }

    public function test_scheduled_command_sends_monthly_report_once_with_csv_and_excel_attachments(): void
    {
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-03-01 14:05:00', 'UTC'));

        $this->createSchedule([
            'name' => 'Mensual completo',
            'day_of_month' => 1,
            'send_time' => '08:00',
            'include_owners' => true,
            'recipients' => ['contador@ejemplo.test'],
            'content_mode' => 'custom',
            'sections' => ['summary', 'inventory'],
            'formats' => ['csv', 'xls'],
        ]);
        $this->createSchedule([
            'name' => 'Mensual inactivo',
            'enabled' => false,
            'day_of_month' => 1,
            'send_time' => '08:00',
            'include_owners' => true,
            'recipients' => [],
        ]);

        app(TenantContext::class)->forget();
        $this->artisan('reports:send-scheduled')->assertSuccessful();

        Mail::assertQueued(ScheduledReportMail::class, 2);
        Mail::assertQueued(ScheduledReportMail::class, fn (ScheduledReportMail $mail): bool => $mail->hasTo('duena@ejemplo.test'));
        Mail::assertQueued(ScheduledReportMail::class, fn (ScheduledReportMail $mail): bool => $mail->hasTo('contador@ejemplo.test'));

        $mail = Mail::queued(ScheduledReportMail::class)->firstOrFail();
        $this->assertFalse($mail->isTest);
        $this->assertCount(3, $mail->attachmentsData);
        $this->assertStringContainsString('Resumen y utilidad', $mail->attachmentsData[2]['content']);
        $this->assertStringContainsString('Inventario valorizado', $mail->attachmentsData[2]['content']);

        $run = ReportScheduleRun::query()->firstOrFail();
        $this->assertSame('scheduled', $run->kind);
        $this->assertSame('queued', $run->status);
        $this->assertSame('2026-02-01', $run->period_from?->toDateString());
        $this->assertSame('2026-02-28', $run->period_to?->toDateString());
        $this->assertSame('2026-02-01|2026-02-28', $run->period_key);
        $this->assertContains('duena@ejemplo.test', $run->recipients);
        $this->assertContains('contador@ejemplo.test', $run->recipients);

        $this->artisan('reports:send-scheduled')->assertSuccessful();

        Mail::assertQueued(ScheduledReportMail::class, 2);
        $this->assertSame(1, ReportScheduleRun::query()->count());

        Carbon::setTestNow(Carbon::parse('2026-04-01 14:05:00', 'UTC'));
        $this->artisan('reports:send-scheduled')->assertSuccessful();

        Mail::assertQueued(ScheduledReportMail::class, 4);
        $this->assertSame(2, ReportScheduleRun::query()->count());
        $marchRun = ReportScheduleRun::query()->where('period_key', '2026-03-01|2026-03-31')->firstOrFail();
        $this->assertSame('2026-03-01', $marchRun->period_from?->toDateString());
        $this->assertSame('2026-03-31', $marchRun->period_to?->toDateString());
    }

    public function test_scheduled_command_handles_daily_weekly_periods_and_owner_opt_out(): void
    {
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-03-02 15:06:00', 'UTC'));

        $daily = $this->createSchedule([
            'name' => 'Diario externo',
            'frequency' => 'daily',
            'day_of_month' => null,
            'weekday' => null,
            'send_time' => '09:00',
            'include_owners' => false,
            'recipients' => ['diario@ejemplo.test'],
            'content_mode' => 'custom',
            'sections' => ['summary'],
            'formats' => ['csv'],
        ]);
        $weekly = $this->createSchedule([
            'name' => 'Semanal dueña',
            'frequency' => 'weekly',
            'day_of_month' => null,
            'weekday' => 1,
            'send_time' => '09:00',
            'include_owners' => true,
            'recipients' => [],
            'content_mode' => 'custom',
            'sections' => ['summary'],
            'formats' => ['xls'],
        ]);
        $this->createSchedule([
            'name' => 'Diario tarde',
            'frequency' => 'daily',
            'day_of_month' => null,
            'weekday' => null,
            'send_time' => '10:00',
            'include_owners' => false,
            'recipients' => ['tarde@ejemplo.test'],
            'content_mode' => 'custom',
            'sections' => ['summary'],
            'formats' => ['csv'],
        ]);

        app(TenantContext::class)->forget();
        $this->artisan('reports:send-scheduled')->assertSuccessful();

        Mail::assertQueued(ScheduledReportMail::class, 2);
        Mail::assertQueued(ScheduledReportMail::class, fn (ScheduledReportMail $mail): bool => $mail->hasTo('diario@ejemplo.test'));
        Mail::assertQueued(ScheduledReportMail::class, fn (ScheduledReportMail $mail): bool => $mail->hasTo('duena@ejemplo.test'));
        Mail::assertNotQueued(ScheduledReportMail::class, fn (ScheduledReportMail $mail): bool => $mail->hasTo('tarde@ejemplo.test'));

        $dailyRun = ReportScheduleRun::query()->where('report_schedule_id', $daily->id)->firstOrFail();
        $this->assertSame('2026-03-01', $dailyRun->period_from?->toDateString());
        $this->assertSame('2026-03-01', $dailyRun->period_to?->toDateString());
        $this->assertSame(['diario@ejemplo.test'], $dailyRun->recipients);

        $weeklyRun = ReportScheduleRun::query()->where('report_schedule_id', $weekly->id)->firstOrFail();
        $this->assertSame('2026-02-23', $weeklyRun->period_from?->toDateString());
        $this->assertSame('2026-03-01', $weeklyRun->period_to?->toDateString());
        $this->assertSame(['duena@ejemplo.test'], $weeklyRun->recipients);

        Carbon::setTestNow(Carbon::parse('2026-03-03 15:01:00', 'UTC'));
        $this->artisan('reports:send-scheduled')->assertSuccessful();

        Mail::assertQueued(ScheduledReportMail::class, 3);
        $this->assertSame(1, ReportScheduleRun::query()->where('report_schedule_id', $weekly->id)->count());
        $nextDailyRun = ReportScheduleRun::query()
            ->where('report_schedule_id', $daily->id)
            ->where('period_key', '2026-03-02|2026-03-02')
            ->firstOrFail();
        $this->assertSame('2026-03-02', $nextDailyRun->period_from?->toDateString());
        $this->assertSame('2026-03-02', $nextDailyRun->period_to?->toDateString());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createSchedule(array $overrides = []): ReportSchedule
    {
        return ReportSchedule::query()->create(array_merge([
            'tenant_id' => $this->tenant->id,
            'name' => 'Reporte '.uniqid(),
            'enabled' => true,
            'frequency' => 'monthly',
            'day_of_month' => 1,
            'weekday' => null,
            'send_time' => '08:00',
            'branch_id' => null,
            'include_owners' => true,
            'recipients' => [],
            'content_mode' => 'custom',
            'sections' => ['summary'],
            'formats' => ['csv'],
        ], $overrides));
    }
}
