<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MemberIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_review_duplicates_after_surrounding_whitespace_is_normalized(): void
    {
        // Unique indexes prevent ordinary duplicate inserts; this simulates legacy rows
        // created before those constraints were enforced, using only the isolated test DB.
        Schema::table('members', function (Blueprint $table): void {
            $table->dropUnique('members_member_number_unique');
            $table->dropUnique('members_national_id_unique');
        });

        $first = $this->createMember(['member_number' => 'US-9001', 'national_id' => '12345678']);
        $second = $this->createMember([
            'member_number' => ' US-9001 ',
            'national_id' => ' 12345678 ',
            'full_name' => 'Peter Ouma',
            'phone' => '0712345679',
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('members.intelligence'))
            ->assertOk()
            ->assertSee('Duplicate member numbers')
            ->assertSee('Duplicate national IDs')
            ->assertSee('2</strong><small>Member records involved', false)
            ->assertSee(route('members.show', $first))
            ->assertSee(route('members.show', $second));
    }

    public function test_blank_duplicate_values_are_ignored(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            $table->dropUnique('members_member_number_unique');
            $table->dropUnique('members_national_id_unique');
        });
        $this->createMember(['member_number' => ' ', 'national_id' => null]);
        $this->createMember(['member_number' => '  ', 'national_id' => '']);

        $this->actingAs(User::factory()->create())->get(route('members.intelligence'))
            ->assertOk()->assertSee('No duplicate member numbers found.')
            ->assertSee('No duplicate national IDs found.');
    }

    public function test_incomplete_records_list_only_genuinely_required_fields(): void
    {
        $incomplete = $this->createMember([
            'member_number' => '', 'full_name' => null, 'national_id' => null,
            'phone' => null, 'joined_at' => null,
        ]);
        $complete = $this->createMember([
            'member_number' => 'US-9002', 'national_id' => '87654321',
            'phone' => '0712345679', 'email' => null, 'date_of_birth' => null,
            'gender' => null, 'residence' => null,
        ]);

        $response = $this->actingAs(User::factory()->create())->get(route('members.intelligence'))
            ->assertOk()->assertSee('Incomplete records')
            ->assertSee('Member Number, Full Name, National Id, Phone, Joined At')
            ->assertSee(route('members.show', $incomplete))
            ->assertDontSee(route('members.show', $complete));

        $response->assertSee('1</strong><small>Missing required information', false);
    }

    public function test_complete_member_with_optional_fields_empty_is_not_flagged(): void
    {
        $member = $this->createMember([
            'email' => null, 'date_of_birth' => null, 'gender' => null, 'residence' => null,
        ]);

        $response = $this->actingAs(User::factory()->create())->get(route('members.intelligence'))
            ->assertOk()->assertSee('Total members reviewed')
            ->assertSee('No missing required information found.');
        $response->assertSee('0</strong><small>Missing required information', false);
    }

    public function test_empty_member_register_has_a_graceful_empty_state(): void
    {
        $this->actingAs(User::factory()->create())->get(route('members.intelligence'))
            ->assertOk()->assertSee('No member records yet')
            ->assertSee('0</strong>', false);
    }

    public function test_intelligence_page_requires_an_approved_admin_or_staff_role(): void
    {
        $this->get(route('members.intelligence'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create(['status' => 'pending']))
            ->get(route('members.intelligence'))->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'member']))
            ->get(route('members.intelligence'))->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('members.intelligence'))->assertOk();
    }

    public function test_national_id_values_are_masked_on_the_intelligence_page(): void
    {
        Schema::table('members', fn (Blueprint $table) => $table->dropUnique('members_national_id_unique'));
        $this->createMember(['national_id' => '98765432']);
        $this->createMember([
            'member_number' => 'US-0002', 'national_id' => '98765432',
            'full_name' => 'Peter Ouma', 'phone' => '0712345679',
        ]);

        $this->actingAs(User::factory()->create())->get(route('members.intelligence'))
            ->assertOk()->assertDontSee('98765432')->assertSee('••••32');
    }

    private function createMember(array $overrides = []): Member
    {
        return Member::create(array_merge([
            'member_number' => 'US-0001', 'full_name' => 'Amina Otieno', 'national_id' => '12345678',
            'phone' => '0712345678', 'email' => null, 'date_of_birth' => null,
            'gender' => null, 'residence' => null, 'joined_at' => now()->subMonth()->toDateString(),
            'status' => 'active',
        ], $overrides));
    }
}
