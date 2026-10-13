<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberCsvExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_staff_can_download_member_csv_with_expected_headers_and_data(): void
    {
        $this->createMember();
        $staff = User::factory()->create();

        $response = $this->actingAs($staff)
            ->get(route('members.export'))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertDownload('members-'.now()->format('Y-m-d').'.csv');

        $rows = $this->csvRows($response->streamedContent());

        $this->assertSame([
            'Member Number', 'Full Name', 'National ID', 'Phone', 'Email',
            'Date of Birth', 'Gender', 'Residence', 'Joined At', 'Status',
        ], $rows[0]);
        $this->assertSame([
            'US-0001', 'Amina Otieno', '12345678', '0712345678', 'amina@example.test',
            '1990-06-15', 'Female', 'Kisumu', '2026-09-01', 'active',
        ], $rows[1]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $staff->id,
            'action' => 'members.csv_exported',
            'record_id' => null,
            'details' => null,
        ]);
    }

    public function test_authorized_admin_can_download_member_csv(): void
    {
        $this->createMember();

        $response = $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('members.export'))
            ->assertOk()
            ->assertDownload('members-'.now()->format('Y-m-d').'.csv');

        $rows = $this->csvRows($response->streamedContent());
        $this->assertSame('US-0001', $rows[1][0]);
    }

    public function test_csv_writer_preserves_unicode_commas_quotes_and_line_breaks(): void
    {
        $this->createMember([
            'full_name' => "Zoë Naliaka, \"Unity\"\nSociety",
            'residence' => "Kisumu, Kenya\nWest",
            'email' => 'zoe@example.test',
        ]);

        $response = $this->actingAs(User::factory()->create())->get(route('members.export'))->assertOk();
        $rows = $this->csvRows($response->streamedContent());

        $this->assertSame("Zoë Naliaka, \"Unity\"\nSociety", $rows[1][1]);
        $this->assertSame("Kisumu, Kenya\nWest", $rows[1][7]);
        $this->assertSame('zoe@example.test', $rows[1][4]);
    }

    public function test_formula_like_values_with_whitespace_or_control_prefixes_are_neutralized(): void
    {
        $this->createMember([
            'full_name' => '=HYPERLINK("https://example.test")',
            'national_id' => '-1+1',
            'gender' => '+SUM(1,1)',
            'residence' => "\t@SUM(1,1)",
        ]);

        $response = $this->actingAs(User::factory()->create())->get(route('members.export'))->assertOk();
        $rows = $this->csvRows($response->streamedContent());

        $this->assertSame("'=HYPERLINK(\"https://example.test\")", $rows[1][1]);
        $this->assertSame("'-1+1", $rows[1][2]);
        $this->assertSame("'+SUM(1,1)", $rows[1][6]);
        $this->assertSame("'\t@SUM(1,1)", $rows[1][7]);
    }

    public function test_export_has_only_the_explicit_member_fields_and_no_security_columns(): void
    {
        $this->createMember();

        $response = $this->actingAs(User::factory()->create())->get(route('members.export'))->assertOk();
        $rows = $this->csvRows($response->streamedContent());
        $header = implode(',', $rows[0]);

        foreach (['password', 'token', 'secret', 'session', 'audit', 'created_by', 'import_batch'] as $excluded) {
            $this->assertStringNotContainsString($excluded, strtolower($header));
        }
        $this->assertCount(10, $rows[0]);
    }

    public function test_guest_and_unsupported_or_pending_users_cannot_export(): void
    {
        $this->get(route('members.export'))->assertRedirect(route('login'));

        $unsupported = User::factory()->create(['role' => 'member']);
        $this->actingAs($unsupported)->get(route('members.export'))->assertForbidden();

        $pending = User::factory()->create(['status' => 'pending']);
        $this->actingAs($pending)->get(route('members.export'))->assertForbidden();
    }

    public function test_empty_register_returns_a_valid_csv_header(): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('members.export'))->assertOk();
        $rows = $this->csvRows($response->streamedContent());

        $this->assertCount(1, $rows);
        $this->assertSame('Member Number', $rows[0][0]);
        $this->assertSame('Status', $rows[0][9]);
    }

    public function test_null_member_fields_are_serialized_as_empty_csv_fields(): void
    {
        $this->createMember([
            'full_name' => null,
            'national_id' => null,
            'phone' => null,
            'email' => null,
            'date_of_birth' => null,
            'gender' => null,
            'residence' => null,
            'joined_at' => null,
        ]);

        $response = $this->actingAs(User::factory()->create())->get(route('members.export'))->assertOk();
        $rows = $this->csvRows($response->streamedContent());

        $this->assertSame([
            'US-0001', '', '', '', '', '', '', '', '', 'active',
        ], $rows[1]);
    }

    public function test_invalid_export_filters_redirect_with_validation_errors_instead_of_exporting_unfiltered_data(): void
    {
        $this->createMember();
        $staff = User::factory()->create();

        $response = $this->actingAs($staff)
            ->from(route('members.index'))
            ->get(route('members.export', ['status' => 'suspended', 'sort' => 'private_column']));

        $response->assertRedirect(route('members.index'))
            ->assertSessionHasErrors(['status', 'sort']);
        $this->assertFalse($response->baseResponse->headers->has('Content-Disposition'));
        $this->assertStringNotContainsString('Member Number', $response->getContent());
    }

    public function test_export_respects_the_member_list_search_and_status_filters(): void
    {
        $this->createMember(['member_number' => 'US-0001', 'full_name' => 'Amina Active']);
        $this->createMember([
            'member_number' => 'US-0002', 'full_name' => 'Amina Inactive',
            'national_id' => '87654321', 'status' => 'inactive',
        ]);
        $this->createMember([
            'member_number' => 'US-0003', 'full_name' => 'Peter Inactive',
            'national_id' => '76543210', 'email' => 'peter@example.test', 'status' => 'inactive',
        ]);

        $staff = User::factory()->create();
        $listResponse = $this->actingAs($staff)->get(route('members.index', [
            'search' => 'Amina', 'status' => 'inactive', 'sort' => 'member_number', 'direction' => 'asc',
        ]))->assertOk();
        $listResponse->assertSee('Amina Inactive')->assertDontSee('Peter Inactive');
        $listResponse->assertSee(route('members.export', [
            'search' => 'Amina', 'status' => 'inactive', 'sort' => 'member_number', 'direction' => 'asc',
        ]));

        $response = $this->actingAs($staff)->get(route('members.export', [
            'search' => 'Amina', 'status' => 'inactive', 'sort' => 'member_number', 'direction' => 'asc',
        ]))->assertOk();
        $rows = $this->csvRows($response->streamedContent());

        $this->assertSame([['US-0002', 'Amina Inactive']], array_map(
            static fn (array $row): array => [$row[0], $row[1]],
            array_slice($rows, 1)
        ));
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
            'member_number' => 'US-0001',
            'full_name' => 'Amina Otieno',
            'national_id' => '12345678',
            'phone' => '0712345678',
            'email' => 'amina@example.test',
            'date_of_birth' => '1990-06-15',
            'gender' => 'Female',
            'residence' => 'Kisumu',
            'joined_at' => '2026-09-01',
            'status' => 'active',
        ], $overrides));
    }
}
