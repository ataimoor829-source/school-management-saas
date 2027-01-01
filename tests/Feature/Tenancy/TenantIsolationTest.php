<?php

namespace Tests\Feature\Tenancy;

use App\Models\School;
use App\Support\Tenancy\CrossTenantWriteException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantNotResolvedException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\TenantFamily;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private School $gulberg;

    private School $township;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gulberg = School::factory()->create(['slug' => 'gulberg']);
        $this->township = School::factory()->create(['slug' => 'township']);

        $this->tenant()->runAs($this->gulberg, function () {
            $this->family('Muhammad Aslam');
            $this->family('Tariq Mehmood');
        });
        $this->tenant()->runAs($this->township, fn () => $this->family('Abdul Rasheed'));
    }

    public function test_queries_only_see_the_current_schools_rows(): void
    {
        $this->tenant()->set($this->gulberg);
        $this->assertSame(['Muhammad Aslam', 'Tariq Mehmood'], TenantFamily::orderBy('id')->pluck('father_name')->all());

        $this->tenant()->set($this->township);
        $this->assertSame(['Abdul Rasheed'], TenantFamily::pluck('father_name')->all());
    }

    public function test_queries_fail_closed_without_a_tenant(): void
    {
        $this->tenant()->forget();

        $this->assertSame(0, TenantFamily::count());
        $this->assertNull(TenantFamily::find(1));
    }

    public function test_bypass_and_across_schools_see_every_tenant(): void
    {
        $this->tenant()->set($this->gulberg);

        $this->assertSame(3, $this->tenant()->withoutTenancy(fn () => TenantFamily::count()));
        $this->assertSame(3, TenantFamily::acrossSchools()->count());
        $this->assertSame(2, TenantFamily::count(), 'bypass must not leak past the closure');
    }

    public function test_create_stamps_school_id_and_ignores_mass_assigned_school_id(): void
    {
        $this->tenant()->set($this->gulberg);

        $family = TenantFamily::create([
            'school_id' => $this->township->id,   // attacker-supplied, must be ignored
            'family_code' => 'F-9', 'father_name' => 'Imran Khalid', 'primary_whatsapp_number' => '923001112233',
        ]);

        $this->assertSame($this->gulberg->id, (int) $family->school_id);
    }

    public function test_create_without_tenant_throws(): void
    {
        $this->tenant()->forget();
        $this->expectException(TenantNotResolvedException::class);

        $this->family('No School');
    }

    public function test_cannot_update_or_delete_another_schools_row(): void
    {
        $foreign = TenantFamily::acrossSchools()->where('school_id', $this->township->id)->firstOrFail();
        $this->tenant()->set($this->gulberg);

        try {
            $foreign->update(['father_name' => 'Hacked']);
            $this->fail('Cross-tenant update was allowed.');
        } catch (CrossTenantWriteException) {
        }

        $this->expectException(CrossTenantWriteException::class);
        $foreign->delete();
    }

    public function test_rows_cannot_be_moved_between_schools(): void
    {
        $this->tenant()->set($this->gulberg);
        $family = TenantFamily::firstOrFail();
        $family->school_id = $this->township->id;

        $this->expectException(CrossTenantWriteException::class);
        $family->save();
    }

    public function test_run_as_restores_the_previous_tenant(): void
    {
        $this->tenant()->set($this->gulberg);
        $inner = $this->tenant()->runAs($this->township, fn () => TenantFamily::count());

        $this->assertSame(1, $inner);
        $this->assertSame($this->gulberg->id, $this->tenant()->id());
    }

    private function tenant(): TenantContext
    {
        return app(TenantContext::class);
    }

    private function family(string $father): TenantFamily
    {
        static $n = 0;

        return TenantFamily::create([
            'family_code' => 'F-'.(++$n),
            'father_name' => $father,
            'primary_whatsapp_number' => '9230012345'.str_pad((string) $n, 2, '0', STR_PAD_LEFT),
        ]);
    }
}
