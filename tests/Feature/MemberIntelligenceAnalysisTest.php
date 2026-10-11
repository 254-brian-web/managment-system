<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\ProcessResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyTimedOutException;
use Symfony\Component\Process\Exception\ProcessStartFailedException;
use Symfony\Component\Process\Process as SymfonyProcess;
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

    public function test_python_analysis_uses_minimal_input_and_renders_safe_findings(): void
    {
        $invalid = $this->createMember(['national_id' => 'ID-123456', 'phone' => 'bad-phone']);
        $valid = $this->createMember([
            'member_number' => 'US-0002', 'national_id' => '12345678',
            'phone' => '+254712345678', 'email' => 'private@example.test',
        ]);
        $capturedInput = null;
        $capturedEnvironment = null;

        Process::fake(function ($process) use ($invalid, &$capturedInput, &$capturedEnvironment) {
            $capturedInput = $process->input;
            $capturedEnvironment = $process->environment;

            return Process::result(json_encode([
                'version' => 1,
                'summary' => [
                    'records_analyzed' => 2,
                    'finding_count' => 2,
                    'invalid_national_id_count' => 1,
                    'invalid_phone_count' => 1,
                ],
                'findings' => [
                    ['record_ref' => $invalid->id, 'field' => 'national_id', 'code' => 'invalid_national_id_format'],
                    ['record_ref' => $invalid->id, 'field' => 'phone', 'code' => 'invalid_phone_format'],
                ],
            ], JSON_THROW_ON_ERROR));
        });

        $this->actingAs(User::factory()->create())
            ->get(route('members.intelligence'))
            ->assertOk()
            ->assertSee('Additional format checks (Python)')
            ->assertSee('National ID format is invalid')
            ->assertSee('Mobile number format is invalid')
            ->assertSee(route('members.show', $invalid))
            ->assertDontSee('ID-123456')
            ->assertDontSee('bad-phone')
            ->assertDontSee('private@example.test');

        $this->assertSame([
            'version' => 1,
            'records' => [
                ['record_ref' => $invalid->id, 'national_id' => 'ID-123456', 'phone' => 'bad-phone'],
                ['record_ref' => $valid->id, 'national_id' => '12345678', 'phone' => '+254712345678'],
            ],
        ], json_decode($capturedInput, true, 512, JSON_THROW_ON_ERROR));
        $this->assertFalse($capturedEnvironment['APP_KEY'] ?? false);
        $this->assertFalse($capturedEnvironment['DB_DATABASE'] ?? false);
        Process::assertRan(fn ($process): bool => is_array($process->command)
            && $process->command[0] === config('services.member_quality.python')
            && $process->command[1] === '-I'
            && $process->command[2] === '-S'
            && $process->command[3] === base_path('python/member_quality.py')
            && $process->timeout === 5
            && $process->path === base_path());
    }

    public function test_process_failure_keeps_existing_report_and_does_not_leak_subprocess_output(): void
    {
        $this->createMember();
        Process::fake(fn () => Process::result('secret national id output', 'private diagnostic output', 1));
        Log::spy();

        $response = $this->actingAs(User::factory()->create())->get(route('members.intelligence'));

        $response->assertOk()
            ->assertSee('Duplicate member numbers')
            ->assertSee('Python data-quality analysis is currently unavailable.')
            ->assertDontSee('secret national id output')
            ->assertDontSee('private diagnostic output');
        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context): bool {
            return $message === 'Member quality analysis is unavailable.'
                && ($context['reason'] ?? null) === 'process_failed'
                && ! array_key_exists('output', $context);
        });
    }

    public function test_timeout_missing_interpreter_and_invalid_json_are_controlled_failures(): void
    {
        $this->createMember();
        $user = User::factory()->create();

        $process = new SymfonyProcess(['python', 'member_quality.py']);
        $process->setTimeout(5);
        $timeout = new ProcessTimedOutException(
            new SymfonyTimedOutException($process, SymfonyTimedOutException::TYPE_GENERAL),
            new ProcessResult($process),
        );
        $missingInterpreter = new ProcessStartFailedException(
            new SymfonyProcess(['missing-python-interpreter', 'python/member_quality.py']),
            'executable not found',
        );

        foreach ([
            fn () => $timeout,
            fn () => $missingInterpreter,
            fn () => Process::result('not-json'),
        ] as $failure) {
            Process::fake($failure);

            $this->actingAs($user)->get(route('members.intelligence'))
                ->assertOk()
                ->assertSee('Duplicate member numbers')
                ->assertSee('Python data-quality analysis is currently unavailable.')
                ->assertDontSee('missing-python-interpreter')
                ->assertDontSee('executable not found');
        }
    }

    public function test_invalid_python_result_schema_is_not_rendered_as_a_successful_analysis(): void
    {
        $this->createMember();
        Process::fake(fn () => Process::result('{"version":1,"summary":{},"findings":[]}'));

        $this->actingAs(User::factory()->create())->get(route('members.intelligence'))
            ->assertOk()
            ->assertSee('Duplicate member numbers')
            ->assertSee('Python data-quality analysis is currently unavailable.')
            ->assertDontSee('No additional format issues found');
    }

    public function test_oversized_python_output_is_rejected_without_echoing_it(): void
    {
        $this->createMember();
        Process::fake(fn () => Process::result(str_repeat('sensitive-output', 70_000)));

        $this->actingAs(User::factory()->create())->get(route('members.intelligence'))
            ->assertOk()
            ->assertSee('Duplicate member numbers')
            ->assertSee('Python data-quality analysis is currently unavailable.')
            ->assertDontSee('sensitive-output');
    }

    public function test_unauthorized_users_cannot_run_python_analysis(): void
    {
        $this->get(route('members.intelligence'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['status' => 'pending']))
            ->get(route('members.intelligence'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'member']))
            ->get(route('members.intelligence'))->assertForbidden();

        Process::assertNothingRan();
    }

    public function test_export_remains_available_without_invoking_python(): void
    {
        $this->createMember();

        $this->actingAs(User::factory()->create())
            ->get(route('members.intelligence.export'))
            ->assertOk()
            ->assertDownload('member-intelligence-'.now()->format('Y-m-d').'.csv');

        Process::assertNothingRan();
    }

    public function test_dataset_over_record_limit_is_not_sent_to_python(): void
    {
        $timestamp = now()->toDateTimeString();
        foreach (array_chunk(range(1, 5001), 250) as $chunk) {
            $rows = array_map(fn (int $number): array => [
                'member_number' => 'LIMIT-'.str_pad((string) $number, 5, '0', STR_PAD_LEFT),
                'full_name' => null,
                'national_id' => null,
                'phone' => null,
                'email' => null,
                'date_of_birth' => null,
                'gender' => null,
                'residence' => null,
                'joined_at' => null,
                'status' => 'active',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ], $chunk);
            DB::table('members')->insert($rows);
        }

        $this->actingAs(User::factory()->create())->get(route('members.intelligence'))
            ->assertOk()
            ->assertSee('Python data-quality analysis is currently unavailable.')
            ->assertSee('Duplicate member numbers');

        Process::assertNothingRan();
    }

    private function createMember(array $overrides = []): Member
    {
        static $number = 1;

        return Member::create(array_merge([
            'member_number' => 'US-'.str_pad((string) $number++, 4, '0', STR_PAD_LEFT),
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
