<?php

namespace Tests\Feature;

use App\Enums\JobStatus;
use App\Filament\Resources\JobResource\Pages\CreateJob;
use App\Filament\Resources\JobResource\Pages\EditJob;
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
}
