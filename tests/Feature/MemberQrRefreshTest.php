<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\QrCode;
use App\Models\User;
use App\Services\QrCodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberQrRefreshTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('r', 32))]);
        config(['app.url' => 'https://members.unity.example']);
        config(['services.qr.public_hostname_file' => null]);
    }

    public function test_existing_qr_has_a_visible_fresh_image_action_and_keeps_its_token_hash(): void
    {
        $staff = User::factory()->create();
        $member = $this->createMember();
        $token = hash_hmac('sha256', 'unity-sacco-member:'.$member->id, str_repeat('r', 32));
        $qr = $member->qrCode()->create([
            'token_hash' => hash('sha256', $token),
            'generated_at' => now()->subYear(),
        ]);
        $originalHash = $qr->token_hash;
        $originalGeneratedAt = $qr->generated_at->toDateTimeString();
        $imageUrl = route('members.qr.show', $member);

        $this->actingAs($staff)->get(route('members.show', $member))
            ->assertOk()->assertSee('Open fresh QR image')
            ->assertSee('href="'.$imageUrl.'" target="_blank"', false);

        $this->actingAs($staff)->get($imageUrl)->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml; charset=UTF-8');

        $this->assertSame($originalHash, $qr->fresh()->token_hash);
        $this->assertSame($originalGeneratedAt, $qr->fresh()->generated_at->toDateTimeString());
        $this->assertSame(
            'https://members.unity.example/verify/'.$token,
            app(QrCodeService::class)->verificationUrlFor($member->fresh())
        );
    }

    public function test_revoked_qr_is_not_presented_as_refreshable_or_reactivated_by_generate_action(): void
    {
        $staff = User::factory()->create();
        $member = $this->createMember();
        $token = hash_hmac('sha256', 'unity-sacco-member:'.$member->id, str_repeat('r', 32));
        $qr = $member->qrCode()->create([
            'token_hash' => hash('sha256', $token),
            'generated_at' => now()->subYear(),
            'revoked_at' => now()->subDay(),
        ]);

        $this->actingAs($staff)->get(route('members.show', $member))
            ->assertOk()->assertSee('This QR code has been revoked and cannot be reactivated.')
            ->assertDontSee('Open fresh QR image')->assertDontSee('Generate QR code');

        $this->actingAs($staff)->post(route('members.qr.generate', $member))->assertStatus(409);
        $this->assertSame($qr->token_hash, $qr->fresh()->token_hash);
        $this->assertNotNull($qr->fresh()->revoked_at);
    }

    private function createMember(): Member
    {
        return Member::create([
            'member_number' => 'US-QR-REFRESH-01',
            'full_name' => 'Amina Otieno',
            'national_id' => '12345678',
            'phone' => '0712345678',
            'joined_at' => now()->subMonth()->toDateString(),
            'status' => 'active',
        ]);
    }
}
