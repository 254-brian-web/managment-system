<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DashboardMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_real_member_counts_and_distinct_intelligence_counts(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            $table->dropUnique('members_member_number_unique');
            $table->dropUnique('members_national_id_unique');
        });

        $this->createMember(['member_number' => 'US-1001', 'national_id' => '11112222', 'status' => 'active']);
        $this->createMember(['member_number' => ' US-1001 ', 'national_id' => '33334444', 'status' => 'active']);
        $this->createMember(['member_number' => 'US-1003', 'national_id' => ' 33334444 ', 'status' => 'inactive']);
        $this->createMember(['member_number' => 'US-1004', 'national_id' => null, 'phone' => null, 'joined_at' => null]);

        $response = $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('4</strong><small>Registered member records', false)
            ->assertSee('3</strong><small>Current active status', false)
            ->assertSee('3</strong><small>Distinct members in duplicate groups', false)
            ->assertSee('1</strong><small>Missing required information', false)
            ->assertSee(route('members.intelligence'))
            ->assertDontSee('11112222')
            ->assertDontSee('33334444');

        $response->assertViewHas('duplicateMembers', 3);
    }

    public function test_monthly_trend_uses_member_creation_timestamps_and_includes_zero_months(): void
    {
        $now = CarbonImmutable::parse('2026-10-15 12:00:00');
        $this->travelTo($now);

        $this->createMember(['member_number' => 'US-2001', 'national_id' => '20000001', 'created_at' => $now->startOfMonth()->addDays(2)]);
        $this->createMember(['member_number' => 'US-2002', 'national_id' => '20000002', 'created_at' => $now->subMonths(2)->startOfMonth()->addDays(3)]);
        $this->createMember(['member_number' => 'US-2003', 'national_id' => '20000003', 'created_at' => $now->subMonths(2)->startOfMonth()->addDays(4)]);
        $this->createMember(['member_number' => 'US-2004', 'national_id' => '20000004', 'created_at' => $now->subMonths(13)]);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('staff.dashboard'))
            ->assertOk();

        $response->assertViewHas('registrationsByMonth', function (array $months): bool {
            $this->assertCount(12, $months);
            $this->assertSame('Oct', $months[11]['label']);
            $this->assertSame(1, $months[11]['count']);
            $this->assertSame('Aug', $months[9]['label']);
            $this->assertSame(2, $months[9]['count']);
            $this->assertSame(0, $months[10]['count']);

            return true;
        });
    }

    public function test_empty_dashboard_has_zero_metrics_and_a_zero_filled_trend(): void
    {
        $response = $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('0</strong><small>Registered member records', false)
            ->assertSee('0</strong><small>Current active status', false)
            ->assertSee('0</strong><small>Distinct members in duplicate groups', false)
            ->assertSee('0</strong><small>Missing required information', false);

        $response->assertViewHas('registrationsByMonth', function (array $months): bool {
            $this->assertCount(12, $months);
            $this->assertSame([], array_filter(array_column($months, 'count')));

            return true;
        });
    }

    public function test_dashboard_routes_keep_existing_authentication_and_role_requirements(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['status' => 'pending']))
            ->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs(User::factory()->create())
            ->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('staff.dashboard'))->assertForbidden();
    }

    private function createMember(array $overrides = []): Member
    {
        $attributes = array_merge([
            'member_number' => 'US-0001',
            'full_name' => 'Amina Otieno',
            'national_id' => '12345678',
            'phone' => '0712345678',
            'joined_at' => now()->subMonth()->toDateString(),
            'status' => 'active',
        ], $overrides);
        $createdAt = $attributes['created_at'] ?? now();
        unset($attributes['created_at']);

        $member = Member::create($attributes);
        $member->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->saveQuietly();

        return $member;
    }
}
