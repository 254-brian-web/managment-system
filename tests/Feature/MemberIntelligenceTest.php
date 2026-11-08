<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MemberIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Process::fake();
        Process::preventStrayProcesses();
    }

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
        $this->createMember(['member_number' => "\f", 'national_id' => "\v"]);
        $this->createMember([
            'member_number' => "\f", 'national_id' => "\v", 'full_name' => 'Peter Ouma',
            'phone' => '0712345679',
        ]);

        $this->actingAs(User::factory()->create())->get(route('members.intelligence'))
            ->assertOk()->assertSee('No duplicate member numbers found.')
            ->assertSee('No duplicate national IDs found.');
    }

    public function test_identifier_trimming_only_normalizes_boundaries_and_keeps_internal_whitespace_distinct(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            $table->dropUnique('members_member_number_unique');
            $table->dropUnique('members_national_id_unique');
        });

        $tabSeparated = $this->createMember([
            'member_number' => "AB\t12", 'national_id' => "123\t4567",
        ]);
        $spaceSeparated = $this->createMember([
            'member_number' => "\v AB 12 \f", 'national_id' => "\f 123 4567 \v",
            'full_name' => 'Peter Ouma', 'phone' => '0712345679',
        ]);
        $compact = $this->createMember([
            'member_number' => 'AB12', 'national_id' => '1234567',
            'full_name' => 'Grace Naliaka', 'phone' => '0712345680',
        ]);
        $sameSpacedValue = $this->createMember([
            'member_number' => 'AB 12', 'national_id' => '123 4567',
            'full_name' => 'Daniel Ouma', 'phone' => '0712345681',
        ]);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('members.intelligence'))
            ->assertOk();

        $response->assertViewHas('member_number_duplicates', function ($groups) use ($spaceSeparated, $sameSpacedValue): bool {
            $this->assertCount(1, $groups);
            $this->assertSame([$spaceSeparated->id, $sameSpacedValue->id], $groups->first()->pluck('id')->all());

            return true;
        });
        $response->assertViewHas('national_id_duplicates', function ($groups) use ($spaceSeparated, $sameSpacedValue): bool {
            $this->assertCount(1, $groups);
            $this->assertSame([$spaceSeparated->id, $sameSpacedValue->id], $groups->first()->pluck('id')->all());

            return true;
        });

        $this->assertSame("AB\t12", $tabSeparated->fresh()->member_number);
        $this->assertSame("123\t4567", $tabSeparated->fresh()->national_id);
        $this->assertSame('AB12', $compact->fresh()->member_number);
        $this->assertSame('1234567', $compact->fresh()->national_id);
    }

    public function test_email_phone_and_name_matches_are_normalized_and_read_only(): void
    {
        $first = $this->createMember([
            'member_number' => 'US-9101', 'national_id' => '19101010',
            'email' => 'Shared.Contact@example.test', 'phone' => '0712345678',
        ]);
        $second = $this->createMember([
            'member_number' => 'US-9102', 'national_id' => '19101011',
            'full_name' => "  AMINA\t  OTIENO ", 'email' => ' shared.contact@EXAMPLE.test ',
            'phone' => '+254712345678',
        ]);
        $third = $this->createMember([
            'member_number' => 'US-9103', 'national_id' => '19101012',
            'full_name' => 'Brian Odhiambo', 'phone' => '254712345678',
        ]);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('members.intelligence'))
            ->assertOk()
            ->assertSee('Shared email addresses')
            ->assertSee('Shared phone numbers')
            ->assertSee('Possible name matches')
            ->assertSee(route('members.show', $first))
            ->assertSee(route('members.show', $second))
            ->assertSee(route('members.show', $third))
            ->assertDontSee('Shared.Contact@example.test')
            ->assertDontSee('0712345678')
            ->assertDontSee('254712345678')
            ->assertDontSee('+254712345678');

        $response->assertViewHas('email_duplicates', fn ($groups): bool => $groups->count() === 1 && $groups->first()->count() === 2);
        $response->assertViewHas('phone_duplicates', fn ($groups): bool => $groups->count() === 1 && $groups->first()->count() === 3);
        $response->assertViewHas('possible_name_matches', fn ($groups): bool => $groups->count() === 1 && $groups->first()->count() === 2);

        $this->assertSame('Shared.Contact@example.test', $first->fresh()->email);
        $this->assertSame(' shared.contact@EXAMPLE.test ', $second->fresh()->email);
        $this->assertSame('0712345678', $first->fresh()->phone);
        $this->assertSame('+254712345678', $second->fresh()->phone);
        $this->assertSame('254712345678', $third->fresh()->phone);
        $this->assertSame("  AMINA\t  OTIENO ", $second->fresh()->full_name);
    }

    public function test_01_phone_formats_are_normalized_across_local_and_international_prefixes(): void
    {
        foreach (['0112345678', '+254112345678', '254112345678'] as $index => $phone) {
            $this->createMember([
                'member_number' => 'US-PHONE-01-'.$index,
                'national_id' => '765432'.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
                'phone' => $phone,
            ]);
        }

        $response = $this->actingAs(User::factory()->create())->get(route('members.intelligence'))->assertOk();
        $response->assertViewHas('phone_duplicates', fn ($groups): bool =>
            $groups->count() === 1 && $groups->first()->count() === 3
        );
    }

    public function test_blank_contacts_and_names_are_ignored_in_normalized_matching(): void
    {
        $this->createMember([
            'member_number' => 'US-9201', 'national_id' => '19201010',
            'full_name' => "\f\v", 'email' => "\f", 'phone' => "\v",
        ]);
        $this->createMember([
            'member_number' => 'US-9202', 'national_id' => '19201011',
            'full_name' => "\f", 'email' => "\f", 'phone' => "\v",
        ]);

        $response = $this->actingAs(User::factory()->create())->get(route('members.intelligence'))
            ->assertOk()
            ->assertSee('No shared email addresses found.')
            ->assertSee('No shared phone numbers found.')
            ->assertSee('No possible name matches found.');

        $response->assertViewHas('email_duplicates', fn ($groups): bool => $groups->isEmpty());
        $response->assertViewHas('phone_duplicates', fn ($groups): bool => $groups->isEmpty());
        $response->assertViewHas('possible_name_matches', fn ($groups): bool => $groups->isEmpty());
    }

    public function test_incomplete_records_list_only_genuinely_required_fields(): void
    {
        $incomplete = $this->createMember([
            'member_number' => "\t\n\f\v ", 'full_name' => null, 'national_id' => null,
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
