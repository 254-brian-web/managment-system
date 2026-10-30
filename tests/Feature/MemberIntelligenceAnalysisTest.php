<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use App\Services\MemberQualityAnalysisService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class MemberIntelligenceAnalysisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Process::fake();
        Process::preventStrayProcesses();
    }

    public function test_valid_national_id_and_phone_formats_are_accepted(): void
    {
        $this->createMember(['national_id' => '1234567', 'phone' => '0712345678']);
        $this->createMember(['national_id' => '12345678', 'phone' => '0112345678']);
        $this->createMember(['national_id' => '8765432', 'phone' => '+254712345678']);
        $this->createMember(['national_id' => '87654321', 'phone' => '+254112345678']);

        $analysis = app(MemberQualityAnalysisService::class)->analyze();

        $this->assertSame(['available', 'summary', 'findings'], array_keys($analysis));
        $this->assertTrue($analysis['available']);
        $this->assertSame([
            'records_analyzed' => 4,
            'finding_count' => 0,
            'invalid_national_id_count' => 0,
            'invalid_phone_count' => 0,
        ], $analysis['summary']);
        $this->assertSame([], $analysis['findings']);
        Process::assertNothingRan();
    }

    public function test_nonblank_invalid_national_ids_are_reported(): void
    {
        foreach (['123456', '123456789', 'ID123456', '123 4567', '１２３４５６７'] as $nationalId) {
            $this->createMember(['national_id' => $nationalId]);
        }

        $analysis = app(MemberQualityAnalysisService::class)->analyze();

        $this->assertSame(5, $analysis['summary']['invalid_national_id_count']);
        $this->assertSame(0, $analysis['summary']['invalid_phone_count']);
        $this->assertSame(5, $analysis['summary']['finding_count']);
        $this->assertSame(
            array_fill(0, 5, 'invalid_national_id_format'),
            array_column($analysis['findings'], 'code'),
        );
        $this->assertSame(array_fill(0, 5, 'national_id'), array_column($analysis['findings'], 'field'));
        Process::assertNothingRan();
    }

    public function test_nonblank_invalid_phone_numbers_are_reported(): void
    {
        foreach (['071234567', '0812345678', '+254812345678', '254712345678', '0712345678 '] as $index => $phone) {
            $this->createMember([
                'national_id' => (string) (7654321 + $index),
                'phone' => $phone,
            ]);
        }

        $analysis = app(MemberQualityAnalysisService::class)->analyze();

        $this->assertSame(0, $analysis['summary']['invalid_national_id_count']);
        $this->assertSame(5, $analysis['summary']['invalid_phone_count']);
        $this->assertSame(5, $analysis['summary']['finding_count']);
        $this->assertSame(
            array_fill(0, 5, 'invalid_phone_format'),
            array_column($analysis['findings'], 'code'),
        );
        $this->assertSame(array_fill(0, 5, 'phone'), array_column($analysis['findings'], 'field'));
        Process::assertNothingRan();
    }

    public function test_null_and_whitespace_only_values_are_ignored(): void
    {
        $this->createMember(['national_id' => null, 'phone' => null]);
        $this->createMember(['national_id' => "\t\n\f\v ", 'phone' => "\u{00A0}\u{2003}"]);

        $analysis = app(MemberQualityAnalysisService::class)->analyze();

        $this->assertSame([
            'records_analyzed' => 2,
            'finding_count' => 0,
            'invalid_national_id_count' => 0,
            'invalid_phone_count' => 0,
        ], $analysis['summary']);
        $this->assertSame([], $analysis['findings']);
        Process::assertNothingRan();
    }

    public function test_one_member_can_have_both_invalid_field_findings(): void
    {
        $member = $this->createMember(['national_id' => 'ID-123456', 'phone' => 'bad-phone']);

        $analysis = app(MemberQualityAnalysisService::class)->analyze();

        $this->assertSame([
            'records_analyzed' => 1,
            'finding_count' => 2,
            'invalid_national_id_count' => 1,
            'invalid_phone_count' => 1,
        ], $analysis['summary']);
        $this->assertSame([
            ['record_ref' => $member->id, 'field' => 'national_id', 'code' => 'invalid_national_id_format'],
            ['record_ref' => $member->id, 'field' => 'phone', 'code' => 'invalid_phone_format'],
        ], array_map(
            static fn (array $finding): array => array_intersect_key($finding, array_flip(['record_ref', 'field', 'code'])),
            $analysis['findings'],
        ));
        $this->assertSame($member->id, $analysis['findings'][0]['member']->id);
        $this->assertSame('ID-123456', $member->fresh()->national_id);
        $this->assertSame('bad-phone', $member->fresh()->phone);
        Process::assertNothingRan();
    }

    public function test_analysis_processes_5000_members_and_returns_unavailable_above_the_limit(): void
    {
        $timestamp = now()->toDateTimeString();
        foreach (array_chunk(range(1, 5000), 250) as $chunk) {
            $rows = array_map(static fn (int $number): array => [
                'member_number' => 'LIMIT-'.str_pad((string) $number, 5, '0', STR_PAD_LEFT),
                'full_name' => 'Synthetic Member',
                'national_id' => str_pad((string) $number, 8, '0', STR_PAD_LEFT),
                'phone' => '07'.str_pad((string) $number, 8, '0', STR_PAD_LEFT),
                'email' => null,
                'date_of_birth' => null,
                'gender' => null,
                'residence' => null,
                'joined_at' => now()->toDateString(),
                'status' => 'active',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ], $chunk);
            DB::table('members')->insert($rows);
        }

        $analysisAtLimit = app(MemberQualityAnalysisService::class)->analyze();
        $this->assertTrue($analysisAtLimit['available']);
        $this->assertSame(5000, $analysisAtLimit['summary']['records_analyzed']);
        $this->assertSame(0, $analysisAtLimit['summary']['finding_count']);

        DB::table('members')->insert([
            'member_number' => 'LIMIT-05001',
            'full_name' => 'Synthetic Member',
            'national_id' => '99999999',
            'phone' => '0719999999',
            'email' => null,
            'date_of_birth' => null,
            'gender' => null,
            'residence' => null,
            'joined_at' => now()->toDateString(),
            'status' => 'active',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        Log::spy();
        $analysisOverLimit = app(MemberQualityAnalysisService::class)->analyze();

        $this->assertFalse($analysisOverLimit['available']);
        $this->assertStringContainsString('5,000-member limit', $analysisOverLimit['message']);
        $this->assertArrayNotHasKey('summary', $analysisOverLimit);
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool =>
            $message === 'Member quality analysis is unavailable.'
            && ($context['reason'] ?? null) === 'record_limit_exceeded'
        );
        Process::assertNothingRan();
    }

    public function test_member_intelligence_page_keeps_existing_report_and_authorization_behavior(): void
    {
        $invalid = $this->createMember(['national_id' => 'ID-123456', 'phone' => 'bad-phone']);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('members.intelligence'))
            ->assertOk()
            ->assertSee('Additional format checks')
            ->assertSee('Duplicate member numbers')
            ->assertSee('Incomplete records')
            ->assertSee('Download CSV report')
            ->assertSee('National ID format is invalid')
            ->assertSee('Mobile number format is invalid')
            ->assertSee(route('members.show', $invalid))
            ->assertDontSee('ID-123456')
            ->assertDontSee('bad-phone');

        $response->assertViewHas('qualityAnalysis', fn (array $analysis): bool =>
            $analysis['available'] === true
            && $analysis['summary']['finding_count'] === 2
        );
        Process::assertNothingRan();
    }

    public function test_unauthorized_users_cannot_view_native_format_analysis(): void
    {
        $this->get(route('members.intelligence'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['status' => 'pending']))
            ->get(route('members.intelligence'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'member']))
            ->get(route('members.intelligence'))->assertForbidden();

        Process::assertNothingRan();
    }

    private function createMember(array $overrides = []): Member
    {
        static $number = 1;

        return Member::create(array_merge([
            'member_number' => 'US-'.str_pad((string) $number++, 5, '0', STR_PAD_LEFT),
            'full_name' => 'Amina Otieno',
            'national_id' => '12345678',
            'phone' => '0712345678',
            'email' => null,
            'date_of_birth' => null,
            'gender' => null,
            'residence' => null,
            'joined_at' => now()->subMonth()->toDateString(),
            'status' => 'active',
        ], $overrides));
    }
}
