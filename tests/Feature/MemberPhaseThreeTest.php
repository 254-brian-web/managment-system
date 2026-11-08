<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\QrCode;
use App\Models\User;
use App\Models\ImportBatch;
use App\Services\AuditLogger;
use App\Services\MemberCsvImportService;
use App\Services\QrCodeService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MemberPhaseThreeTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_member_gets_a_private_opaque_qr_code(): void
    {
        config(['app.key' => 'base64:'.base64_encode(str_repeat('q', 32))]);
        $staff = User::factory()->create();
        $data = $this->validMember();

        $this->actingAs($staff)->post(route('members.store'), $data)->assertRedirect();
        $member = Member::firstOrFail();
        $qr = QrCode::where('member_id', $member->id)->firstOrFail();
        $this->assertSame(64, strlen($qr->token_hash));
        $this->assertArrayNotHasKey('token_hash', $qr->toArray());
        $opaqueToken = hash_hmac('sha256', 'unity-sacco-member:'.$member->id, str_repeat('q', 32));
        $this->assertSame(hash('sha256', $opaqueToken), $qr->token_hash);

        $response = $this->actingAs($staff)->get(route('members.qr.show', $member))->assertOk();
        $response->assertHeader('Content-Type', 'image/svg+xml; charset=UTF-8');
        $svg = $response->getContent();
        $this->assertStringStartsWith('<svg', $svg);
        $this->assertStringNotContainsString('<?xml', $svg);
        $this->assertStringContainsString('</svg>', $svg);
        $this->assertStringContainsString('<path', $svg);
        foreach ([$member->full_name, $member->national_id, $member->phone, $member->email, $member->residence] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $response->getContent());
        }
        $this->assertNotSame($opaqueToken, $qr->token_hash);
    }

    public function test_qr_image_requires_an_authorized_session(): void
    {
        $member = $this->createMember();
        $this->get(route('members.qr.show', $member))->assertRedirect(route('login'));
        $unsupported = User::factory()->create(['role' => 'member']);
        $this->actingAs($unsupported)->get(route('members.qr.show', $member))->assertForbidden();
    }

    public function test_member_search_includes_email(): void
    {
        $staff = User::factory()->create();
        $this->createMember(['email' => 'unique-contact@unity.test']);
        $this->actingAs($staff)->get(route('members.index', ['search' => 'unique-contact@unity.test']))
            ->assertOk()->assertSee('Amina Otieno');
    }

    public function test_documents_are_stored_privately_and_scoped_to_the_member(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create();
        $member = $this->createMember();
        $other = $this->createMember(['member_number' => 'US-0002', 'national_id' => '87654321']);

        $this->actingAs($staff)->post(route('members.documents.store', $member), [
            'document' => UploadedFile::fake()->create('identity.pdf', 20, 'application/pdf'),
            'category' => 'identity',
        ])->assertRedirect();

        $document = $member->documents()->firstOrFail();
        Storage::disk('local')->assertExists($document->storage_path);
        $this->actingAs($staff)->get(route('members.documents.download', [$member, $document]))->assertOk();
        $this->actingAs($staff)->get(route('members.documents.download', [$other, $document]))->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['action' => 'member.document_uploaded', 'record_id' => $member->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'member.document_downloaded', 'record_id' => $member->id]);
    }

    public function test_member_documents_render_with_download_delete_and_authorized_image_preview(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create();
        $member = $this->createMember();
        $this->actingAs($staff)->post(route('members.documents.store', $member), [
            'document' => UploadedFile::fake()->create('member-photo.png', 20, 'image/png'),
            'category' => 'photo',
        ])->assertRedirect();
        $document = $member->documents()->firstOrFail();

        $this->get(route('members.show', $member))->assertOk()
            ->assertSee('documents-table', false)
            ->assertSee('data-label="Document"', false)
            ->assertSee('Preview image')
            ->assertSee('Download')
            ->assertSee('Delete')
            ->assertSee('data-confirm="Delete this document permanently?', false);
        $this->assertStringContainsString('.documents-table td::before', file_get_contents(public_path('css/app.css')));
        $this->assertTrue(\Illuminate\Support\Facades\Route::has('members.documents.preview'));
        $preview = $this->get(route('members.documents.preview', [$member, $document]))->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $cacheDirectives = array_map('trim', explode(',', $preview->headers->get('Cache-Control')));
        sort($cacheDirectives);
        $this->assertSame(['no-store', 'private'], $cacheDirectives);
        $this->assertStringStartsWith('inline', $preview->headers->get('Content-Disposition'));
        $this->get(route('members.documents.download', [$member, $document]))->assertOk();
    }

    public function test_document_preview_is_authorized_private_and_only_serves_existing_images(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create();
        $pending = User::factory()->create(['status' => 'pending', 'approved_at' => null]);
        $member = $this->createMember();

        $this->actingAs($staff)->post(route('members.documents.store', $member), [
            'document' => UploadedFile::fake()->create('member-photo.jpg', 20, 'image/jpeg'),
        ])->assertRedirect();
        $image = $member->documents()->firstOrFail();

        $this->actingAs($pending)->get(route('members.documents.preview', [$member, $image]))->assertForbidden();
        $this->actingAs($staff)->get(route('members.documents.preview', [$member, $image]))->assertOk();
        $otherMember = $this->createMember(['member_number' => 'US-0002', 'national_id' => '87654321']);
        $this->actingAs($staff)->get(route('members.documents.preview', [$otherMember, $image]))->assertNotFound();

        Storage::disk('local')->delete($image->storage_path);
        $this->actingAs($staff)->get(route('members.documents.preview', [$member, $image]))->assertNotFound();

        $this->actingAs($staff)->post(route('members.documents.store', $member), [
            'document' => UploadedFile::fake()->create('identity.pdf', 20, 'application/pdf'),
        ])->assertRedirect();
        $pdf = $member->documents()->where('original_name', 'identity.pdf')->firstOrFail();
        $this->actingAs($staff)->get(route('members.documents.preview', [$member, $pdf]))->assertNotFound();
    }

    public function test_document_upload_validates_file_type_and_role(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create();
        $member = $this->createMember();
        $this->actingAs($staff)->from(route('members.show', $member))->post(route('members.documents.store', $member), [
            'document' => UploadedFile::fake()->create('script.php', 10, 'text/php'),
        ])->assertRedirect(route('members.show', $member))->assertSessionHasErrors('document');

        $pending = User::factory()->create(['status' => 'pending']);
        $this->actingAs($pending)->post(route('members.documents.store', $member), [
            'document' => UploadedFile::fake()->create('identity.pdf', 10, 'application/pdf'),
        ])->assertForbidden();
    }

    public function test_document_upload_rejects_files_over_five_megabytes(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create();
        $member = $this->createMember();

        $this->actingAs($staff)->from(route('members.show', $member))->post(route('members.documents.store', $member), [
            'document' => UploadedFile::fake()->create('large.pdf', 5121, 'application/pdf'),
        ])->assertRedirect(route('members.show', $member))->assertSessionHasErrors('document');
        $this->assertDatabaseCount('documents', 0);
    }

    public function test_approved_staff_can_delete_owned_document_and_admin_cannot_delete_another_members_document(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $member = $this->createMember();
        $otherMember = $this->createMember(['member_number' => 'US-0002', 'national_id' => '87654321']);
        $this->actingAs($staff)->post(route('members.documents.store', $member), [
            'document' => UploadedFile::fake()->create('identity.pdf', 20, 'application/pdf'),
        ])->assertRedirect();
        $document = $member->documents()->firstOrFail();

        $this->actingAs($staff)->delete(route('members.documents.destroy', [$member, $document]))->assertRedirect();
        Storage::disk('local')->assertMissing($document->storage_path);
        $this->assertDatabaseMissing('documents', ['id' => $document->id]);

        $this->actingAs($staff)->post(route('members.documents.store', $member), [
            'document' => UploadedFile::fake()->create('second.pdf', 20, 'application/pdf'),
        ])->assertRedirect();
        $document = $member->documents()->firstOrFail();
        $this->actingAs($staff)->get(route('members.show', $member))->assertOk()
            ->assertSee('data-confirm="Delete this document permanently?', false)
            ->assertSee('name="_method" value="DELETE"', false)
            ->assertSee('name="_token"', false);
        $this->actingAs($admin)->delete(route('members.documents.destroy', [$otherMember, $document]))->assertNotFound();
        Storage::disk('local')->assertExists($document->storage_path);
        $this->assertDatabaseHas('documents', ['id' => $document->id]);

        $this->actingAs($admin)->delete(route('members.documents.destroy', [$member, $document]))->assertRedirect();
        Storage::disk('local')->assertMissing($document->storage_path);
        $this->assertDatabaseMissing('documents', ['id' => $document->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'member.document_deleted', 'record_id' => $member->id]);
    }

    public function test_pending_staff_cannot_delete_member_documents(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create();
        $member = $this->createMember();
        $this->actingAs($staff)->post(route('members.documents.store', $member), [
            'document' => UploadedFile::fake()->create('identity.pdf', 20, 'application/pdf'),
        ])->assertRedirect();
        $document = $member->documents()->firstOrFail();
        $pending = User::factory()->create(['status' => 'pending', 'approved_at' => null]);

        $this->actingAs($pending)->delete(route('members.documents.destroy', [$member, $document]))->assertForbidden();
        Storage::disk('local')->assertExists($document->storage_path);
        $this->assertDatabaseHas('documents', ['id' => $document->id]);
    }

    public function test_guest_cannot_delete_member_documents(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create();
        $member = $this->createMember();
        $this->actingAs($staff)->post(route('members.documents.store', $member), [
            'document' => UploadedFile::fake()->create('identity.pdf', 20, 'application/pdf'),
        ])->assertRedirect();
        $document = $member->documents()->firstOrFail();

        auth()->logout();
        $this->delete(route('members.documents.destroy', [$member, $document]))->assertRedirect();
        Storage::disk('local')->assertExists($document->storage_path);
        $this->assertDatabaseHas('documents', ['id' => $document->id]);
    }

    public function test_document_delete_keeps_record_when_file_cannot_be_quarantined(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $member = $this->createMember();
        $this->actingAs($admin)->post(route('members.documents.store', $member), [
            'document' => UploadedFile::fake()->create('identity.pdf', 20, 'application/pdf'),
        ])->assertRedirect();
        $document = $member->documents()->firstOrFail();

        $failedDisk = \Mockery::mock();
        $failedDisk->shouldReceive('exists')->once()->with($document->storage_path)->andReturnTrue();
        $failedDisk->shouldReceive('move')->once()->with(
            $document->storage_path,
            \Mockery::on(fn (string $path): bool => str_starts_with($path, 'members/'.$member->id.'/documents/.') && str_ends_with($path, '.delete-quarantine')),
        )->andReturnFalse();
        $failedDisk->shouldReceive('exists')->twice()->with(\Mockery::type('string'))->andReturnFalse();
        $failedDisk->shouldReceive('exists')->once()->with($document->storage_path)->andReturnTrue();
        Storage::shouldReceive('disk')->once()->with('local')->andReturn($failedDisk);
        Log::shouldReceive('error')->once()->with(
            'A member document quarantine operation failed.',
            \Mockery::on(fn (array $context): bool => $context['member_id'] === $member->id &&
                $context['document_id'] === $document->id &&
                $context['reason'] === 'The storage disk refused to quarantine the file.'),
        );

        $this->from(route('members.show', $member))
            ->delete(route('members.documents.destroy', [$member, $document]))
            ->assertRedirect(route('members.show', $member))
            ->assertSessionHas('error', 'The document file could not be safely prepared for deletion. Its record was retained. Please try again or contact an administrator.')
            ->assertSessionMissing('status')
            ->assertDontSee('identity.pdf');

        $this->assertDatabaseHas('documents', ['id' => $document->id]);
    }

    public function test_document_file_is_restored_when_database_deletion_fails(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create();
        $member = $this->createMember();
        $this->actingAs($staff)->post(route('members.documents.store', $member), [
            'document' => UploadedFile::fake()->create('identity.pdf', 20, 'application/pdf'),
        ])->assertRedirect();
        $document = $member->documents()->firstOrFail();
        $originalPath = $document->storage_path;

        $this->mock(AuditLogger::class)
            ->shouldReceive('record')
            ->once()
            ->andThrow(new \RuntimeException('Audit storage failed.'));
        $this->withoutExceptionHandling();

        try {
            $this->actingAs($staff)->delete(route('members.documents.destroy', [$member, $document]));
            $this->fail('The database transaction exception should be propagated.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Audit storage failed.', $exception->getMessage());
        }

        $this->assertDatabaseHas('documents', ['id' => $document->id, 'storage_path' => $originalPath]);
        Storage::disk('local')->assertExists($originalPath);
        $this->assertSame([$originalPath], Storage::disk('local')->allFiles('members/'.$member->id.'/documents'));
    }

    public function test_missing_document_file_can_be_deleted_without_deleting_another_member_record(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create();
        $member = $this->createMember();
        $otherMember = $this->createMember(['member_number' => 'US-0002', 'national_id' => '87654321']);
        $this->actingAs($staff)->post(route('members.documents.store', $member), [
            'document' => UploadedFile::fake()->create('identity.pdf', 20, 'application/pdf'),
        ])->assertRedirect();
        $document = $member->documents()->firstOrFail();
        Storage::disk('local')->delete($document->storage_path);

        $this->actingAs($staff)->delete(route('members.documents.destroy', [$member, $document]))->assertRedirect();
        $this->assertDatabaseMissing('documents', ['id' => $document->id]);
        $this->assertDatabaseHas('members', ['id' => $otherMember->id]);
    }

    public function test_document_upload_compensates_if_database_audit_write_fails(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create();
        $member = $this->createMember();
        $this->mock(\App\Services\AuditLogger::class)->shouldReceive('record')->once()->andThrow(new \RuntimeException('Audit storage failed.'));
        $this->withoutExceptionHandling();

        try {
            $this->actingAs($staff)->post(route('members.documents.store', $member), [
                'document' => UploadedFile::fake()->create('identity.pdf', 20, 'application/pdf'),
            ]);
            $this->fail('The audit write exception should be propagated.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Audit storage failed.', $exception->getMessage());
        }

        $this->assertDatabaseCount('documents', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('members/'.$member->id.'/documents'));
    }

    public function test_csv_import_reviews_then_imports_only_valid_records(): void
    {
        config(['app.key' => 'base64:'.base64_encode(str_repeat('i', 32))]);
        Storage::fake('local');
        $staff = User::factory()->create();
        $this->createMember();
        $csv = "member_number,full_name,national_id,phone,email,date_of_birth,gender,residence,joined_at,status\n".
            "US-0002,Peter Ouma,87654321,0712345679,peter@example.test,,,,2026-09-01,active\n".
            "US-0001,Existing Member,11112222,0712345670,,,,,2026-09-01,active\n".
            "US-0003,Grace Naliaka,76543210,0712345671,,,,,2026-09-02,active\n".
            "US-0003,Duplicate Grace,76543211,0712345672,,,,,2026-09-03,active\n".
            "US-0004,Invalid Member,bad-id,0712345673,,,,,2026-09-03,active\n";

        $response = $this->actingAs($staff)->post(route('members.import.store'), [
            'csv' => UploadedFile::fake()->createWithContent('roster.csv', $csv),
        ])->assertRedirect();
        $batch = \App\Models\ImportBatch::latest('id')->firstOrFail();
        $this->assertSame(5, $batch->total_rows);
        $this->assertSame(2, $batch->valid_rows);
        $this->assertSame(2, $batch->duplicate_rows);
        $this->assertSame(1, $batch->invalid_rows);
        $this->assertSame('validated', $batch->status);
        $stagedPath = $batch->summary['csv_path'];
        Storage::disk('local')->assertExists($stagedPath);

        $this->actingAs($staff)->get(route('members.import.show', $batch))->assertOk()->assertSee('Error report')->assertSee('national id field format is invalid');
        $this->actingAs($staff)->post(route('members.import.confirm', $batch))->assertRedirect(route('members.import.show', $batch));
        $this->assertSame('completed', $batch->fresh()->status);
        $this->assertSame(2, $batch->fresh()->imported_rows);
        $this->assertDatabaseHas('members', ['member_number' => 'US-0002', 'import_batch_id' => $batch->id]);
        $this->assertDatabaseHas('members', ['member_number' => 'US-0003', 'full_name' => 'Grace Naliaka']);
        $this->assertDatabaseHas('qr_codes', ['member_id' => Member::where('member_number', 'US-0002')->value('id')]);
        Storage::disk('local')->assertMissing($stagedPath);
        $this->assertArrayNotHasKey('csv_path', $batch->fresh()->summary);
    }

    public function test_csv_import_accepts_valid_01_and_bare_international_254_phone_formats(): void
    {
        $csv = "member_number,full_name,national_id,phone,joined_at\n".
            "US-CSV-01-01,Local Mobile,87654321,0112345678,2026-09-01\n".
            "US-CSV-01-02,International Mobile,87654322,254112345678,2026-09-02\n";
        $upload = UploadedFile::fake()->createWithContent('mobile-formats.csv', $csv);

        $inspection = app(MemberCsvImportService::class)->inspect($upload->getRealPath());

        $this->assertSame(2, $inspection['valid']);
        $this->assertSame(0, $inspection['invalid']);
        $this->assertSame(['0112345678', '254112345678'], array_column(array_column($inspection['valid_rows'], 'data'), 'phone'));
    }

    public function test_csv_import_accepts_sample_iso_dates_all_supported_phone_formats_and_mixed_status_case(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-08 12:00:00', config('app.timezone')));

        try {
        $csv = "member_number,full_name,national_id,phone,email,date_of_birth,gender,residence,joined_at,status\n".
            "US-SAMPLE-01,Local Seven,87654321,0712345678,one@example.test,2006-06-23,Female,Nairobi,2026-09-01, Active \n".
            "US-SAMPLE-02,Local One,87654322,0112345678,two@example.test,2008-11-08,Male,Nairobi,2026-09-01,INACTIVE\n".
            "US-SAMPLE-03,Plus Seven,87654323,+254712345678,three@example.test,2003-06-23,Female,Nairobi,2026-09-01,active\n".
            "US-SAMPLE-04,Plus One,87654324,+254112345678,four@example.test,1998-12-31,Male,Nairobi,2026-09-01,Inactive\n".
            "US-SAMPLE-05,Bare Seven,87654325,254712345678,five@example.test,2006-06-23,Female,Nairobi,2026-09-01, ACTIVE \n".
            "US-SAMPLE-06,Bare One,87654326,254112345678,six@example.test,2003-06-23,Male,Nairobi,2026-09-01,inactive\n";
        $upload = UploadedFile::fake()->createWithContent('sample-members.csv', $csv);

        $inspection = app(MemberCsvImportService::class)->inspect($upload->getRealPath());

        $this->assertSame(6, $inspection['valid']);
        $this->assertSame(0, $inspection['invalid']);
        $this->assertSame([
            '0712345678', '0112345678', '+254712345678', '+254112345678', '254712345678', '254112345678',
        ], array_column(array_column($inspection['valid_rows'], 'data'), 'phone'));
        $this->assertSame(['2006-06-23', '2008-11-08', '2003-06-23', '1998-12-31', '2006-06-23', '2003-06-23'], array_column(array_column($inspection['valid_rows'], 'data'), 'date_of_birth'));
        $this->assertSame(['active', 'inactive', 'active', 'inactive', 'active', 'inactive'], array_column(array_column($inspection['valid_rows'], 'data'), 'status'));

        config(['app.key' => 'base64:'.base64_encode(str_repeat('s', 32))]);
        Storage::fake('local');
        $staff = User::factory()->create();
        $this->actingAs($staff)->post(route('members.import.store'), [
            'csv' => UploadedFile::fake()->createWithContent('sample-members.csv', $csv),
        ])->assertRedirect();
        $batch = ImportBatch::latest('id')->firstOrFail();
        $this->assertSame(6, $batch->valid_rows);
        $this->actingAs($staff)->post(route('members.import.confirm', $batch))
            ->assertRedirect(route('members.import.show', $batch));

        $this->assertDatabaseHas('members', [
            'member_number' => 'US-SAMPLE-01', 'phone' => '0712345678',
            'status' => 'active',
        ]);
        $this->assertSame('2006-06-23', Member::where('member_number', 'US-SAMPLE-01')->firstOrFail()->date_of_birth->format('Y-m-d'));
        $this->assertDatabaseHas('members', [
            'member_number' => 'US-SAMPLE-02', 'phone' => '0112345678',
            'status' => 'inactive',
        ]);
        $this->assertSame('2008-11-08', Member::where('member_number', 'US-SAMPLE-02')->firstOrFail()->date_of_birth->format('Y-m-d'));
        $this->assertDatabaseHas('members', [
            'member_number' => 'US-SAMPLE-04', 'phone' => '+254112345678',
            'status' => 'inactive',
        ]);
        $this->assertSame('1998-12-31', Member::where('member_number', 'US-SAMPLE-04')->firstOrFail()->date_of_birth->format('Y-m-d'));
        } finally {
            $this->travelBack();
        }
    }

    public function test_csv_import_reports_invalid_phone_dob_age_and_status_values_by_row(): void
    {
        $csv = "member_number,full_name,national_id,phone,email,date_of_birth,gender,residence,joined_at,status\n".
            "US-INVALID-PHONE,Invalid Phone,87654331,0812345678,,2003-06-23,,,2026-09-01,active\n".
            "US-INVALID-DATE,Invalid Date,87654332,0712345678,,23-06-2003,,,2026-09-01,active\n".
            "US-UNDERAGE,Underage,87654333,0712345679,,2018-06-23,,,2026-09-01,active\n".
            "US-INVALID-STATUS,Invalid Status,87654334,0712345680,,2003-06-23,,,2026-09-01,Unknown\n".
            "US-FUTURE,Future DOB,87654335,0712345681,,2027-01-01,,,2026-09-01,active\n";
        $upload = UploadedFile::fake()->createWithContent('invalid-members.csv', $csv);

        $inspection = app(MemberCsvImportService::class)->inspect($upload->getRealPath());

        $this->assertSame(0, $inspection['valid']);
        $this->assertSame(5, $inspection['invalid']);
        $this->assertContains('Enter a Kenyan mobile number, for example 0712345678, 0112345678, +254712345678, +254112345678, 254712345678, or 254112345678.', $inspection['results'][0]['errors']);
        $this->assertStringContainsString('YYYY-MM-DD', implode(' ', $inspection['results'][1]['errors']));
        $this->assertContains('Member must be 18 years old or above.', $inspection['results'][2]['errors']);
        $this->assertContains('Status must be Active or Inactive.', $inspection['results'][3]['errors']);
        $this->assertContains('Member must be 18 years old or above.', $inspection['results'][4]['errors']);
    }

    public function test_csv_staging_failure_rolls_back_batch_audit_and_staged_file(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create();
        $csv = "member_number,full_name,national_id,phone,joined_at\n".
            "US-0001,Amina Otieno,12345678,0712345678,2026-09-01\n";

        $this->mock(AuditLogger::class)->shouldReceive('record')->once()->andThrow(new \RuntimeException('Audit storage failed.'));
        $this->withoutExceptionHandling();

        try {
            $this->actingAs($staff)->post(route('members.import.store'), [
                'csv' => UploadedFile::fake()->createWithContent('roster.csv', $csv),
            ]);
            $this->fail('The audit write exception should be propagated.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Audit storage failed.', $exception->getMessage());
        }

        $this->assertDatabaseCount('import_batches', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
    }

    public function test_csv_upload_rejects_executable_content_with_a_csv_extension(): void
    {
        $staff = User::factory()->create();
        $this->actingAs($staff)->from(route('members.import'))->post(route('members.import.store'), [
            'csv' => UploadedFile::fake()->createWithContent('payload.csv', "<?php echo 'not csv'; ?>"),
        ])->assertRedirect(route('members.import'))->assertSessionHasErrors('csv');
        $this->actingAs($staff)->from(route('members.import'))->post(route('members.import.store'), [
            'csv' => UploadedFile::fake()->createWithContent('payload.csv', "const payload = 'script';"),
        ])->assertRedirect(route('members.import'))->assertSessionHasErrors('csv');
        $this->assertDatabaseCount('import_batches', 0);
    }

    public function test_csv_upload_accepts_utf8_bom_before_first_header(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create();
        $csv = "\xEF\xBB\xBFmember_number,full_name,national_id,phone,joined_at\n".
            "US-BOM-0001,Test Member,99999999,0700000000,2026-01-01\n";

        $this->actingAs($staff)->post(route('members.import.store'), [
            'csv' => UploadedFile::fake()->createWithContent('bom-roster.csv', $csv),
        ])->assertRedirect();

        $batch = ImportBatch::latest('id')->firstOrFail();
        $this->assertSame(1, $batch->total_rows);
        $this->assertSame(1, $batch->valid_rows);
        $this->assertSame(0, $batch->invalid_rows);
    }

    public function test_csv_import_parses_standard_escaped_quotes_after_backslashes(): void
    {
        $name = 'Taylor\\"Unity Cooperative';
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, MemberCsvImportService::HEADERS, ',', '"', '');
        fputcsv($stream, ['US-QUOTE-0001', $name, '98765432', '0712345678', '', '', '', '', '2026-09-01', 'active'], ',', '"', '');
        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);

        $upload = UploadedFile::fake()->createWithContent('quoted.csv', $contents);
        $inspection = app(MemberCsvImportService::class)->inspect($upload->getRealPath());

        $this->assertSame(1, $inspection['valid']);
        $this->assertSame($name, $inspection['valid_rows'][0]['data']['full_name']);
    }

    public function test_csv_import_detects_duplicate_national_ids_within_the_file(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create();
        $csv = "member_number,full_name,national_id,phone,joined_at\n".
            "US-0001,Amina Otieno,12345678,0712345678,2026-09-01\n".
            "US-0002,Peter Ouma,12345678,0712345679,2026-09-02\n";
        $this->actingAs($staff)->post(route('members.import.store'), [
            'csv' => UploadedFile::fake()->createWithContent('roster.csv', $csv),
        ])->assertRedirect();
        $batch = ImportBatch::latest('id')->firstOrFail();
        $this->assertSame(1, $batch->valid_rows);
        $this->assertSame(1, $batch->duplicate_rows);
        $this->assertStringContainsString('National ID already exists', implode(' ', $batch->summary['results'][1]['errors']));
    }

    public function test_csv_import_detects_national_id_already_in_register(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create();
        $this->createMember(['national_id' => '12345678']);
        $csv = "member_number,full_name,national_id,phone,joined_at\nUS-0002,Peter Ouma,12345678,0712345679,2026-09-02\n";
        $this->actingAs($staff)->post(route('members.import.store'), [
            'csv' => UploadedFile::fake()->createWithContent('roster.csv', $csv),
        ])->assertRedirect();
        $batch = ImportBatch::latest('id')->firstOrFail();
        $this->assertSame(0, $batch->valid_rows);
        $this->assertSame(1, $batch->duplicate_rows);
        $this->assertStringContainsString('National ID already exists', implode(' ', $batch->summary['results'][0]['errors']));
    }

    public function test_import_transaction_rolls_back_records_and_keeps_staged_csv_on_failure(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create();
        $existing = $this->createMember();
        $csv = "member_number,full_name,national_id,phone,joined_at\nUS-0002,Peter Ouma,87654321,0712345679,2026-09-02\n";
        $this->actingAs($staff)->post(route('members.import.store'), [
            'csv' => UploadedFile::fake()->createWithContent('roster.csv', $csv),
        ])->assertRedirect();
        $batch = ImportBatch::latest('id')->firstOrFail();
        $stagedPath = $batch->summary['csv_path'];
        Storage::disk('local')->assertExists($stagedPath);

        $this->mock(QrCodeService::class)->shouldReceive('ensureFor')->once()->andThrow(new \RuntimeException('QR persistence failed.'));
        $this->withoutExceptionHandling();
        try {
            $this->actingAs($staff)->post(route('members.import.confirm', $batch));
            $this->fail('The QR persistence exception should be propagated.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('QR persistence failed.', $exception->getMessage());
        }

        $this->assertSame(1, Member::count());
        $this->assertDatabaseHas('members', ['id' => $existing->id]);
        $this->assertDatabaseMissing('members', ['member_number' => 'US-0002']);
        $this->assertSame('validated', $batch->fresh()->status);
        $this->assertSame(0, \App\Models\AuditLog::where('action', 'member.created')->count());
        Storage::disk('local')->assertExists($stagedPath);
    }

    public function test_upload_expires_abandoned_staged_csv_after_thirty_days(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create();
        $path = 'imports/11111111-1111-4111-8111-111111111111.csv';
        Storage::disk('local')->put($path, "staged data");
        $batch = $staff->importBatches()->create([
            'original_filename' => 'old.csv', 'status' => 'validated',
            'summary' => ['csv_path' => $path, 'results' => []],
        ]);
        $batch->forceFill(['created_at' => now()->subDays(31)])->saveQuietly();

        $csv = "member_number,full_name,national_id,phone,joined_at\n".
            "US-NEW-0001,New Test Member,88888888,0700000001,2026-01-02\n";
        $this->actingAs($staff)->post(route('members.import.store'), [
            'csv' => UploadedFile::fake()->createWithContent('new-roster.csv', $csv),
        ])->assertRedirect();
        $this->assertSame('expired', $batch->fresh()->status);
        $this->assertArrayNotHasKey('csv_path', $batch->fresh()->summary);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_import_batches_are_not_visible_to_other_staff(): void
    {
        $staff = User::factory()->create();
        $otherStaff = User::factory()->create();
        $batch = $staff->importBatches()->create(['original_filename' => 'records.csv', 'status' => 'validated']);
        $this->actingAs($otherStaff)->get(route('members.import.show', $batch))->assertNotFound();
        $this->actingAs($otherStaff)->post(route('members.import.confirm', $batch))->assertNotFound();
    }

    private function validMember(array $overrides = []): array
    {
        return array_merge([
            'member_number' => 'US-0001', 'full_name' => 'Amina Otieno', 'national_id' => '12345678',
            'phone' => '0712345678', 'email' => 'amina@example.com', 'date_of_birth' => '2008-01-01',
            'gender' => 'Female', 'residence' => 'Kisumu', 'joined_at' => now()->subMonth()->toDateString(),
            'status' => 'active',
        ], $overrides);
    }

    private function createMember(array $overrides = []): Member
    {
        return Member::create(array_merge([
            'member_number' => 'US-0001', 'full_name' => 'Amina Otieno', 'national_id' => '12345678',
            'phone' => '0712345678', 'joined_at' => now()->subMonth()->toDateString(), 'status' => 'active',
        ], $overrides));
    }
}
