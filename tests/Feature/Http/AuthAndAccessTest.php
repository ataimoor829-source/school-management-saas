<?php

namespace Tests\Feature\Http;

use App\Enums\UserRole;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ActsAsSchoolUser;
use Tests\Concerns\BuildsFeeSetup;
use Tests\TestCase;

class AuthAndAccessTest extends TestCase
{
    use ActsAsSchoolUser, BuildsFeeSetup, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpFeeSchool();
    }

    public function test_guest_is_sent_to_the_school_login_page(): void
    {
        $this->get($this->url('families'))->assertRedirect($this->url('login'));

        $this->get($this->url('login'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('auth/login')->where('school.slug', $this->school->slug));
    }

    public function test_staff_can_sign_in_with_email_or_mobile_number(): void
    {
        $user = $this->userWithRole(UserRole::Clerk, ['email' => 'clerk@example.test', 'phone' => '923001112233']);

        $this->post($this->url('login'), ['login' => 'clerk@example.test', 'password' => 'password'])
            ->assertRedirect($this->url());
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);

        $this->post($this->url('logout'));
        $this->assertGuest();

        $this->post($this->url('login'), ['login' => '0300-1112233', 'password' => 'password'])->assertRedirect($this->url());
        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_inactive_accounts_and_other_schools_staff_are_refused(): void
    {
        $this->userWithRole(UserRole::Clerk, ['email' => 'clerk@example.test']);
        $this->userWithRole(UserRole::Clerk, ['email' => 'gone@example.test', 'is_active' => false]);
        $other = School::factory()->create();
        User::factory()->create(['school_id' => $other->id, 'email' => 'elsewhere@example.test']);

        foreach ([['clerk@example.test', 'wrong'], ['gone@example.test', 'password'], ['elsewhere@example.test', 'password']] as [$login, $password]) {
            $this->from($this->url('login'))
                ->post($this->url('login'), ['login' => $login, 'password' => $password])
                ->assertRedirect($this->url('login'))
                ->assertSessionHasErrors('login');
            $this->assertGuest();
        }
    }

    public function test_a_signed_in_user_cannot_open_another_schools_pages(): void
    {
        $other = School::factory()->create();
        $this->actingAsRole(UserRole::Owner)->get('/s/'.$other->slug.'/families')->assertForbidden();
    }

    public function test_teachers_cannot_reach_fee_or_student_screens(): void
    {
        $this->actingAsRole(UserRole::Teacher);

        $this->get($this->url())->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('dashboard')->missing('fees')->where('auth.can.manage_fees', false));
        $this->get($this->url('fees/challans'))->assertForbidden();
        $this->get($this->url('families'))->assertForbidden();
    }

    public function test_dashboard_shows_fee_figures_to_clerks(): void
    {
        $this->actingAsRole(UserRole::Clerk)->get($this->url())->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('dashboard')
                ->has('fees.month_challans')
                ->where('auth.can.manage_fees', true)
                ->where('auth.can.void_payments', false));
    }
}
