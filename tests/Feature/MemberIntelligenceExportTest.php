<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use App\Services\MemberIntelligenceService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MemberIntelligenceExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Process::fake();
        Process::preventStrayProcesses();
    }

    public function test_approved_staff_and_admin_can_download_the_intelligence_csv(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            $table->dropUnique('members_member_number_unique');
            $table->dropUnique('members_national_id_unique');
        });

        $this->createMember(['member_number' => 'US-1001', 'national_id' => '11112222']);
        $this->createMember([
            'member_number' => 'US-1001', 'national_id' => '11112222',
            'full_name' => 'Peter Ouma', 'phone' => '0712345679',
        ]);

        foreach ([User::factory()->create(), User::factory()->create(['role' => 'admin'])] as $user) {
            $response = $this->actingAs($user)->get(route('members.intelligence.export'))
                ->assertOk()
                ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertDownload('member-intelligence-'.now()->format('Y-m-d').'.csv');

            $rows = $this->csvRows($response->streamedContent());
            $this->assertSame([
                'Finding', 'Member Number', 'Member Name', 'National ID (masked)', 'Missing Required Fields',
            ], $rows[0]);
            $this->assertContains(['Duplicate member number', 'US-1001', 'Amina Otieno', '••••22', ''], $rows);
            $this->assertContains(['Duplicate national ID', 'US-1001', 'Amina Otieno', '••••22', ''], $rows);
            $this->assertStringNotContainsString('11112222', $response->streamedContent());
            $this->assertDatabaseHas('audit_logs', [
                'user_id' => $user->id,
                'action' => 'member.intelligence_exported',
                'record_id' => null,
                'details' => null,
            ]);
        }
    }

    public function test_guests_pending_users_and_unsupported_roles_cannot_download(): void
    {
        $this->get(route('members.intelligence.export'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create(['status' => 'pending']))
            ->get(route('members.intelligence.export'))->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'member']))
            ->get(route('members.intelligence.export'))->assertForbidden();
    }

    public function test_intelligence_page_shows_the_download_action(): void
    {
        $this->actingAs(User::factory()->create())->get(route('members.intelligence'))
            ->assertOk()
            ->assertSee('Download CSV report')
            ->assertSee(route('members.intelligence.export'));
    }

    public function test_export_rows_follow_the_existing_report_and_withhold_hidden_contacts(): void
    {
        $this->createMember([
            'member_number' => 'US-2001', 'national_id' => '22223333', 'email' => 'shared@example.test',
        ]);
        $this->createMember([
            'member_number' => 'US-2002', 'national_id' => '22223334', 'full_name' => 'Amina Otieno',
            'phone' => '+254712345678', 'email' => 'SHARED@example.test',
        ]);
        $this->createMember([
            'member_number' => 'US-2003', 'national_id' => '22223335', 'full_name' => 'Peter Ouma',
            'phone' => '0712345678',
        ]);

        $report = app(MemberIntelligenceService::class)->report();
        $expectedFindingRows = $report['member_number_duplicates']->flatten(1)->count()
            + $report['national_id_duplicates']->flatten(1)->count()
            + $report['email_duplicates']->flatten(1)->count()
            + $report['phone_duplicates']->flatten(1)->count()
            + $report['possible_name_matches']->flatten(1)->count()
            + $report['incomplete_members']->count();

        $content = $this->actingAs(User::factory()->create())
            ->get(route('members.intelligence.export'))->assertOk()->streamedContent();
        $rows = $this->csvRows($content);

        $this->assertCount($expectedFindingRows + 1, $rows);
        $findingLabels = array_column(array_slice($rows, 1), 0);
        $this->assertContains('Shared email address', $findingLabels);
        $this->assertContains('Shared phone number', $findingLabels);
        $this->assertContains('Possible name match', $findingLabels);
        $this->assertStringNotContainsString('shared@example.test', strtolower($content));
        $this->assertStringNotContainsString('0712345678', $content);
        $this->assertStringNotContainsString('password', strtolower($content));
        $this->assertStringNotContainsString('token', strtolower($content));
        $this->assertStringNotContainsString('audit', strtolower($content));
    }

    public function test_empty_report_returns_header_only_and_formula_text_is_neutralized(): void
    {
        $empty = $this->actingAs(User::factory()->create())
            ->get(route('members.intelligence.export'))->assertOk()->streamedContent();
        $this->assertCount(1, $this->csvRows($empty));

        $this->createMember([
            'member_number' => "\t=1+1", 'full_name' => '=HYPERLINK("https://example.test")',
            'national_id' => '12345678', 'phone' => null, 'joined_at' => null,
        ]);

        $content = $this->actingAs(User::factory()->create())
            ->get(route('members.intelligence.export'))->assertOk()->streamedContent();
        $rows = $this->csvRows($content);

        $this->assertContains([
            'Incomplete record', "'\t=1+1", "'=HYPERLINK(\"https://example.test\")", '••••78', 'Phone, Joined At',
        ], $rows);
    }

    public function test_csv_escapes_commas_quotes_and_line_breaks_in_member_names(): void
    {
        $name = "Amina, \"Unity\"\nSociety";
        $this->createMember(['member_number' => 'US-3001', 'full_name' => $name, 'phone' => null]);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('members.intelligence.export'))->assertOk();

        $this->assertSame($name, $this->csvRows($response->streamedContent())[1][2]);
    }

    private function csvRows(string $contents): array
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $contents);
        rewind($stream);

        $rows = [];
        while (($row = fgetcsv($stream, null, ',', '"', '')) !== false) {
            $rows[] = $row;
        }

        fclose($stream);

        return $rows;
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
