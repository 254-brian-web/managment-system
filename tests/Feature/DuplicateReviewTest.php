<?php

namespace Tests\Feature;

use App\Models\DuplicateFlag;
use App\Models\Member;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DuplicateReviewTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    public function test_admin_and_staff_can_view_duplicate_review_and_navigation_link(): void
    {
        [$first, $second] = $this->duplicateMemberNumberPair();

        foreach ([
            User::factory()->create(['role' => 'admin']),
            User::factory()->create(['role' => 'staff']),
        ] as $user) {
            $this->actingAs($user)->get(route('members.duplicate-review.index'))
                ->assertOk()
                ->assertSee('Duplicate Review')
                ->assertSee($first->full_name)
                ->assertSee($second->full_name)
                ->assertSee('Mark reviewed')
                ->assertSee(route('members.duplicate-review.index'));
        }
    }

    public function test_admin_and_staff_can_mark_a_current_match_reviewed_without_changing_members(): void
    {
        [$first, $second] = $this->duplicateMemberNumberPair();
        $firstBefore = $first->only(['member_number', 'full_name', 'national_id', 'status']);
        $secondBefore = $second->only(['member_number', 'full_name', 'national_id', 'status']);

        foreach ([
            User::factory()->create(['role' => 'admin']),
            User::factory()->create(['role' => 'staff']),
        ] as $user) {
            $this->actingAs($user)->post($this->reviewUrl($first, $second), [
                'full_name' => 'Injected name',
                'member_number' => 'INJECTED',
                'status' => 'inactive',
            ])->assertRedirect(route('members.duplicate-review.index'));

            $flag = DuplicateFlag::query()->firstOrFail();
            $this->assertSame('reviewed', $flag->status);
            $this->assertSame($user->id, $flag->resolved_by);
            $this->assertNotNull($flag->resolved_at);
            $this->assertSame(1, DuplicateFlag::query()->count());
        }

        $this->assertSame($firstBefore, $first->fresh()->only(array_keys($firstBefore)));
        $this->assertSame($secondBefore, $second->fresh()->only(array_keys($secondBefore)));
    }

    public function test_guests_pending_and_unsupported_roles_cannot_access_or_review_duplicates(): void
    {
        [$first, $second] = $this->duplicateMemberNumberPair();
        $url = $this->reviewUrl($first, $second);

        $this->get(route('members.duplicate-review.index'))->assertRedirect(route('login'));
        $this->post($url)->assertRedirect(route('login'));

        foreach ([
            User::factory()->create(['status' => 'pending', 'approved_at' => null]),
            User::factory()->create(['role' => 'member']),
        ] as $user) {
            $this->actingAs($user)->get(route('members.duplicate-review.index'))->assertForbidden();
            $this->actingAs($user)->post($url)->assertForbidden();
        }

        $this->assertDatabaseCount('duplicate_flags', 0);
    }

    public function test_stale_matches_and_member_mutation_methods_are_not_available_on_duplicate_review(): void
    {
        [$first, $second] = $this->duplicateMemberNumberPair();
        $other = $this->createMember('US-OTHER', 'Grace Naliaka', '87654321');
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff)->post($this->reviewUrl($first, $other))
            ->assertNotFound();
        $this->delete($this->reviewUrl($first, $second))->assertMethodNotAllowed();
        $this->put($this->reviewUrl($first, $second), ['status' => 'inactive'])
            ->assertMethodNotAllowed();

        $this->assertDatabaseCount('duplicate_flags', 0);
        $this->assertSame('active', $first->fresh()->status);
        $this->assertSame('active', $second->fresh()->status);
        $this->assertSame('active', $other->fresh()->status);
    }

    private function duplicateMemberNumberPair(): array
    {
        Schema::table('members', function (Blueprint $table): void {
            $table->dropUnique('members_member_number_unique');
        });

        $first = $this->createMember('US-DUP-01', 'Amina Otieno', '12345670');
        $second = $this->createMember('US-DUP-01', 'Peter Ouma', '12345671');

        return [$first, $second];
    }

    private function createMember(string $memberNumber, string $name, string $nationalId): Member
    {
        $sequence = ++$this->sequence;

        return Member::create([
            'member_number' => $memberNumber,
            'full_name' => $name,
            'national_id' => $nationalId,
            'phone' => '07123456'.str_pad((string) $sequence, 2, '0', STR_PAD_LEFT),
            'joined_at' => now()->subMonth()->toDateString(),
            'status' => 'active',
        ]);
    }

    private function reviewUrl(Member $first, Member $second): string
    {
        return route('members.duplicate-review.mark-reviewed', [$first, $second, 'member_number']);
    }
}
