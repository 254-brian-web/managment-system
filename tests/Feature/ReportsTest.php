<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    public function test_administrator_and_approved_staff_can_view_reports_and_the_menu_link(): void
    {
        foreach ([
            User::factory()->create(['role' => 'admin']),
            User::factory()->create(['role' => 'staff']),
        ] as $user) {
            $this->actingAs($user)->get(route('reports.index'))
                ->assertOk()
                ->assertSee('Reports')
                ->assertSee(route('reports.export'))
                ->assertSee('No member records yet')
                ->assertSee('Print / Save PDF');
        }
    }

    public function test_guests_and_unapproved_staff_cannot_view_or_export_reports(): void
    {
        $this->get(route('reports.index'))->assertRedirect(route('login'));
        $this->get(route('reports.export'))->assertRedirect(route('login'));

        $pending = User::factory()->create(['status' => 'pending', 'approved_at' => null]);
        $this->actingAs($pending)->get(route('reports.index'))->assertForbidden();
        $this->actingAs($pending)->get(route('reports.export'))->assertForbidden();
    }

    public function test_report_totals_gender_breakdown_and_monthly_registration_counts_are_correct(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-15 12:00:00', config('app.timezone')));

        $this->createMember('active', 'Female', '2026-11-03 10:00:00');
        $this->createMember('inactive', 'Male', '2026-11-08 10:00:00');
        $this->createMember('inactive', 'Female', '2026-10-22 10:00:00');
        $this->createMember('active', null, '2025-10-22 10:00:00');

        $response = $this->actingAs(User::factory()->create())->get(route('reports.index'))->assertOk();
        $response->assertViewHas('totalMembers', 4)
            ->assertViewHas('activeMembers', 2)
            ->assertViewHas('inactiveMembers', 2)
            ->assertViewHas('registeredThisMonth', 2)
            ->assertViewHas('genderDistribution', [
                'Female' => 2,
                'Male' => 1,
                'Not specified' => 1,
            ])
            ->assertViewHas('registrationsByMonth', function (array $months): bool {
                $counts = collect($months)->keyBy('title');
                $this->assertSame(2, $counts->get('November 2026')['count']);
                $this->assertSame(1, $counts->get('October 2026')['count']);
                $this->assertSame(0, $counts->get('September 2026')['count']);

                return true;
            });
    }

    public function test_registration_history_date_filters_and_invalid_ranges(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-20 12:00:00', config('app.timezone')));
        $this->createMember('active', 'Female', '2026-11-02 10:00:00');
        $inside = $this->createMember('active', 'Male', '2026-11-12 10:00:00');
        $this->createMember('inactive', 'Female', '2026-11-18 10:00:00');

        $this->actingAs(User::factory()->create())
            ->get(route('reports.index', ['from_date' => '2026-11-10', 'to_date' => '2026-11-15']))
            ->assertOk()
            ->assertSee($inside->member_number)
            ->assertDontSee('US-00001')
            ->assertDontSee('US-00003');

        $this->get(route('reports.index', ['from_date' => '2026-11-15', 'to_date' => '2026-11-10']))
            ->assertRedirect()
            ->assertSessionHasErrors('to_date');
    }

    public function test_csv_export_includes_report_metadata_and_filtered_history_without_sensitive_contacts(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-20 12:00:00', config('app.timezone')));
        $this->createMember('active', 'Female', '2026-11-12 10:00:00', [
            'national_id' => '98765432',
            'phone' => '0712345678',
            'email' => 'private@example.test',
        ]);
        $this->createMember('inactive', 'Male', '2026-10-12 10:00:00');

        $response = $this->actingAs(User::factory()->create())
            ->get(route('reports.export', ['from_date' => '2026-11-10', 'to_date' => '2026-11-15']))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertDownload('unity-sacco-reports-2026-11-20.csv');

        $csv = $response->streamedContent();
        $this->assertStringContainsString('Unity SACCO Membership Reports', $csv);
        $this->assertStringContainsString('Generated at', $csv);
        $this->assertStringContainsString('2026-11-10 to 2026-11-15', $csv);
        $this->assertStringContainsString('US-00001', $csv);
        $this->assertStringNotContainsString('US-00002', $csv);
        $this->assertStringNotContainsString('98765432', $csv);
        $this->assertStringNotContainsString('0712345678', $csv);
        $this->assertStringNotContainsString('private@example.test', $csv);
    }

    private function createMember(string $status, ?string $gender, string $createdAt, array $overrides = []): Member
    {
        $number = str_pad((string) ++$this->sequence, 5, '0', STR_PAD_LEFT);
        $timestamp = CarbonImmutable::parse($createdAt, config('app.timezone'));
        $member = Member::create(array_merge([
            'member_number' => 'US-'.$number,
            'full_name' => 'Synthetic Member '.$number,
            'national_id' => '1234'.str_pad((string) $this->sequence, 4, '0', STR_PAD_LEFT),
            'phone' => '071234'.str_pad((string) $this->sequence, 4, '0', STR_PAD_LEFT),
            'email' => 'member'.$number.'@example.test',
            'gender' => $gender,
            'joined_at' => '2026-01-01',
            'status' => $status,
        ], $overrides));
        $member->forceFill(['created_at' => $timestamp, 'updated_at' => $timestamp])->saveQuietly();

        return $member;
    }
}
