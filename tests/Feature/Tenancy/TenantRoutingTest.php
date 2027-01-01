<?php

namespace Tests\Feature\Tenancy;

use App\Enums\UserRole;
use App\Models\School;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\CountFamiliesJob;
use Tests\Fixtures\TenantFamily;
use Tests\TestCase;

class TenantRoutingTest extends TestCase
{
    use RefreshDatabase;

    private School $gulberg;

    private School $township;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->gulberg = School::factory()->create(['slug' => 'gulberg']);
        $this->township = School::factory()->create(['slug' => 'township']);

        // A route using implicit model binding, like real feature routes will.
        Route::middleware(['web', 'tenant', 'auth'])
            ->get('s/{school}/test-families/{family}', fn (TenantFamily $family) => $family->father_name)
            ->name('test.family');
    }

    public function test_member_can_open_their_school(): void
    {
        $user = User::factory()->for($this->gulberg)->create();

        $this->withoutVite()->actingAs($user)->get('/s/gulberg')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('dashboard')->where('school.slug', 'gulberg'));
    }

    public function test_user_cannot_open_another_school(): void
    {
        $user = User::factory()->for($this->gulberg)->create();

        $this->actingAs($user)->get('/s/township')->assertForbidden();
    }

    public function test_unknown_school_is_404(): void
    {
        $user = User::factory()->for($this->gulberg)->create();

        $this->actingAs($user)->get('/s/does-not-exist')->assertNotFound();
    }

    public function test_suspended_school_is_locked_but_super_admin_can_enter(): void
    {
        $suspended = School::factory()->suspended()->create(['slug' => 'late-payer']);

        $this->actingAs(User::factory()->for($suspended)->create())->get('/s/late-payer')->assertStatus(423);
        $this->actingAs(User::factory()->superAdmin()->create())->get('/s/late-payer')->assertOk();
    }

    public function test_route_model_binding_is_scoped_to_the_url_school(): void
    {
        $foreignId = app(TenantContext::class)->runAs($this->township, fn () => TenantFamily::create([
            'family_code' => 'F-1', 'father_name' => 'Abdul Rasheed', 'primary_whatsapp_number' => '923001234567',
        ])->id);
        app(TenantContext::class)->forget();

        $user = User::factory()->for($this->gulberg)->create();

        // Guessing another school's ID through your own school's URL must 404.
        $this->actingAs($user)->get("/s/gulberg/test-families/{$foreignId}")->assertNotFound();

        $owner = User::factory()->for($this->township)->role(UserRole::Owner)->create();
        $this->actingAs($owner)->get("/s/township/test-families/{$foreignId}")->assertOk()->assertSee('Abdul Rasheed');
    }

    public function test_route_helper_fills_school_slug_automatically(): void
    {
        $user = User::factory()->for($this->gulberg)->create();
        $this->withoutVite()->actingAs($user)->get('/s/gulberg')->assertOk();

        $this->assertStringEndsWith('/s/gulberg', route('tenant.home'));
    }

    public function test_queued_jobs_run_as_the_dispatching_school(): void
    {
        config(['queue.default' => 'database']);
        $tenant = app(TenantContext::class);

        $tenant->runAs($this->township, function () {
            TenantFamily::create(['family_code' => 'F-1', 'father_name' => 'A', 'primary_whatsapp_number' => '923000000001']);
            CountFamiliesJob::dispatch();
        });
        $tenant->runAs($this->gulberg, fn () => TenantFamily::create([
            'family_code' => 'F-1', 'father_name' => 'B', 'primary_whatsapp_number' => '923000000002',
        ]));
        $tenant->forget();

        Artisan::call('queue:work', ['--once' => true, '--stop-when-empty' => true]);

        $this->assertSame($this->township->id, Cache::get('job.tenant_id'));
        $this->assertSame(1, Cache::get('job.family_count'));
    }
}
