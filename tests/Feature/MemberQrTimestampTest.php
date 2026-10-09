<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\QrCode;
use App\Models\User;
use App\Services\QrCodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MemberQrTimestampTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('g', 32))]);
        config(['app.url' => 'https://members.unity.example']);
    }

    public function test_revoking_a_qr_preserves_its_original_generated_at_time(): void
    {
        $issuedAt = Carbon::parse('2024-04-05 10:11:12');
        Carbon::setTestNow($issuedAt);

        try {
            $staff = User::factory()->create();
            $member = $this->createMember();
            $qr = app(QrCodeService::class)->ensureFor($member, $staff);
            $qr->forceFill(['generated_at' => $issuedAt])->save();

            $this->actingAs($staff)->post(route('members.qr.revoke', $member))->assertRedirect();

            $this->assertSame(
                $issuedAt->toDateTimeString(),
                $qr->fresh()->generated_at->toDateTimeString()
            );
            $this->assertNotNull($qr->fresh()->revoked_at);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_replacement_qr_keeps_its_issuance_time_after_hash_finalization(): void
    {
        $issuedAt = Carbon::parse('2024-06-07 08:09:10');
        Carbon::setTestNow($issuedAt);

        try {
            $staff = User::factory()->create();
            $member = $this->createMember();
            $oldQr = app(QrCodeService::class)->ensureFor($member, $staff);
            $oldQr->update(['revoked_at' => $issuedAt]);

            $replacement = app(QrCodeService::class)->replaceRevokedFor($member, $staff);

            $this->assertSame(
                $issuedAt->toDateTimeString(),
                $replacement->fresh()->generated_at->toDateTimeString()
            );
            $this->assertNull($replacement->fresh()->revoked_at);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_mysql_generated_at_column_has_no_automatic_update_clause(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('This schema assertion requires MySQL; SQLite does not model automatic timestamp updates.');
        }

        $column = DB::selectOne(
            'SELECT COLUMN_DEFAULT, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['qr_codes', 'generated_at']
        );

        $this->assertNotNull($column);
        $this->assertNotNull($column->COLUMN_DEFAULT);
        $this->assertStringNotContainsString('on update', strtolower($column->EXTRA));
    }

    private function createMember(): Member
    {
        return Member::create([
            'member_number' => 'US-QR-TIME-01',
            'full_name' => 'Amina Otieno',
            'national_id' => '12345678',
            'phone' => '0712345678',
            'joined_at' => now()->subMonth()->toDateString(),
            'status' => 'active',
        ]);
    }
}
