<?php

namespace Tests\Feature;

use App\Enums\JobStatus;
use App\Filament\Resources\ClientResource\RelationManagers\JobsRelationManager as ClientJobsRelationManager;
use App\Filament\Resources\ClientResource\RelationManagers\SitesRelationManager;
use App\Filament\Resources\JobResource\Pages\CreateJob;
use App\Filament\Resources\JobResource\Pages\EditJob;
use App\Filament\Resources\JobResource\Pages\ViewJob;
use App\Filament\Resources\JobResource\RelationManagers\TimesheetsRelationManager as JobTimesheetsRelationManager;
use App\Filament\Resources\TechnicianResource\Pages\ViewTechnician;
use App\Filament\Resources\TechnicianResource\RelationManagers\TimesheetsRelationManager as TechnicianTimesheetsRelationManager;
use App\Models\Client;
use App\Models\Job;
use App\Models\Site;
use App\Models\Technician;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Not exhaustive coverage (out of scope per the brief) — just confirms the importer
 * runs cleanly against a fresh DB and every panel page renders for a logged-in user,
 * which is the "does this actually work end to end" check a browser walkthrough would
 * otherwise cover.
 */
class PanelSmokeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('import:workbook')->assertSuccessful();

        $this->user = User::factory()->create();
    }

    public function test_import_produces_the_expected_record_counts(): void
    {
        $this->assertSame(8, Client::count());
        $this->assertSame(30, Job::count());
        $this->assertSame(6, Technician::count());
    }

    public function test_job_pages_render(): void
    {
        $job = Job::query()->first();

        $this->actingAs($this->user);

        $this->get('/admin/jobs')->assertSuccessful();
        $this->get('/admin/jobs/create')->assertSuccessful();
        $this->get("/admin/jobs/{$job->id}")->assertSuccessful();
        $this->get("/admin/jobs/{$job->id}/edit")->assertSuccessful();
    }

    public function test_client_pages_render(): void
    {
        $client = Client::query()->first();

        $this->actingAs($this->user);

        $this->get('/admin/clients')->assertSuccessful();
        $this->get('/admin/clients/create')->assertSuccessful();
        $this->get("/admin/clients/{$client->id}")->assertSuccessful();
        $this->get("/admin/clients/{$client->id}/edit")->assertSuccessful();
    }

    public function test_technician_pages_render(): void
    {
        $technician = Technician::query()->first();

        $this->actingAs($this->user);

        $this->get('/admin/technicians')->assertSuccessful();
        $this->get('/admin/technicians/create')->assertSuccessful();
        $this->get("/admin/technicians/{$technician->id}")->assertSuccessful();
        $this->get("/admin/technicians/{$technician->id}/edit")->assertSuccessful();
    }

    public function test_unauthenticated_users_are_redirected_to_login(): void
    {
        $this->get('/admin/jobs')->assertRedirect('/admin/login');
    }

    public function test_a_job_can_be_created_through_the_panel_form(): void
    {
        $this->actingAs($this->user);

        $site = Site::query()->first();

        Livewire::test(CreateJob::class)
            ->fillForm([
                'job_no' => 'J-9001',
                'site_id' => $site->id,
                'job_type' => 'Repair',
                'status' => JobStatus::Open->value,
                'date_booked' => '2026-01-01',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('jobs', ['job_no' => 'J-9001']);
    }

    public function test_date_completed_is_required_when_status_is_complete(): void
    {
        $this->actingAs($this->user);

        $site = Site::query()->first();

        Livewire::test(CreateJob::class)
            ->fillForm([
                'job_no' => 'J-9002',
                'site_id' => $site->id,
                'job_type' => 'Repair',
                'status' => JobStatus::Complete->value,
                'date_booked' => '2026-01-01',
                'date_completed' => null,
            ])
            ->call('create')
            ->assertHasFormErrors(['date_completed' => 'required']);
    }

    public function test_editing_a_job_status_back_from_complete_clears_date_completed(): void
    {
        $this->actingAs($this->user);

        $job = Job::query()->where('status', JobStatus::Complete->value)->firstOrFail();
        $this->assertNotNull($job->date_completed);

        Livewire::test(EditJob::class, ['record' => $job->id])
            ->fillForm(['status' => JobStatus::InProgress->value])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($job->refresh()->date_completed);
    }

    public function test_outstanding_tab_shows_a_nothing_outstanding_empty_state_when_everything_is_complete(): void
    {
        $this->actingAs($this->user);

        Job::query()->update([
            'status' => JobStatus::Complete->value,
            'date_completed' => '2026-01-01',
        ]);

        Livewire::test(\App\Filament\Resources\JobResource\Pages\ListJobs::class)
            ->assertSee('Nothing outstanding');
    }

    public function test_an_unstarted_job_shows_a_context_aware_empty_timesheets_state(): void
    {
        $this->actingAs($this->user);

        // J-3029: Open, unassigned, no timesheets — see docs/findings.md.
        $job = Job::query()->where('job_no', 'J-3029')->firstOrFail();
        $this->assertSame(0, $job->timesheets()->count());

        Livewire::test(JobTimesheetsRelationManager::class, [
            'ownerRecord' => $job,
            'pageClass' => ViewJob::class,
        ])->assertSee('Nothing to log until this job is scheduled and staffed.');
    }

    public function test_an_inactive_technician_with_no_hours_shows_a_distinct_empty_state(): void
    {
        $this->actingAs($this->user);

        $technician = Technician::query()->where('name', 'Ben Cartwright')->firstOrFail();
        $this->assertFalse($technician->active);
        $this->assertSame(0, $technician->timesheets()->count());

        Livewire::test(TechnicianTimesheetsRelationManager::class, [
            'ownerRecord' => $technician,
            'pageClass' => ViewTechnician::class,
        ])->assertSee('No work on record for this technician.');
    }

    public function test_a_client_with_no_sites_or_job_history_shows_empty_states(): void
    {
        $this->actingAs($this->user);

        $client = Client::query()->create([
            'name' => 'Brand New Client',
            'phone' => '0400 000 000',
            'email' => 'new@example.com',
        ]);

        Livewire::test(SitesRelationManager::class, [
            'ownerRecord' => $client,
            'pageClass' => \App\Filament\Resources\ClientResource\Pages\ViewClient::class,
        ])->assertSee('No sites yet');

        Livewire::test(ClientJobsRelationManager::class, [
            'ownerRecord' => $client,
            'pageClass' => \App\Filament\Resources\ClientResource\Pages\ViewClient::class,
        ])->assertSee('No job history yet');
    }
}
