<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_staff_can_view_audit_events_with_safe_summaries(): void
    {
        $staff = User::factory()->create(['name' => 'Sam Staff']);
        $member = Member::create([
            'member_number' => 'US-8001', 'full_name' => 'Test Member', 'national_id' => '88000001',
            'phone' => '0712345678', 'joined_at' => '2026-09-01', 'status' => 'active',
        ]);
        $this->record($staff, 'member.status_changed', Member::class, $member->id, ['from' => 'active', 'to' => 'inactive']);

        $this->actingAs($staff)->get(route('audit-logs.index'))
            ->assertOk()
            ->assertSee('Sam Staff')
            ->assertSee('member.status_changed')
            ->assertSee('Member #'.$member->id)
            ->assertSee('From: active')
            ->assertSee('To: inactive')
            ->assertDontSee('Delete audit')
            ->assertDontSee('Edit audit');
    }

    public function test_audit_log_page_rejects_guests_pending_users_and_unsupported_roles(): void
    {
        $this->get(route('audit-logs.index'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['status' => 'pending']))
            ->get(route('audit-logs.index'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'member']))
            ->get(route('audit-logs.index'))->assertForbidden();
    }

    public function test_audit_filters_match_actor_action_entity_and_date_range(): void
    {
        $alice = User::factory()->create(['name' => 'Alice Auditor']);
        $bob = User::factory()->create(['name' => 'Bob Staff']);
        $this->record($alice, 'member.created', Member::class, 10, [], '2026-10-04 09:00:00');
        $this->record($alice, 'member.updated', Member::class, 11, [], '2026-10-06 09:00:00');
        $this->record($bob, 'member.created', Member::class, 12, [], '2026-10-05 09:00:00');
        $this->record($alice, 'user.updated', User::class, 13, [], '2026-10-05 09:00:00');

        $this->actingAs($alice)->get(route('audit-logs.index', [
            'actor' => 'Alice', 'action' => 'member.created', 'entity' => 'member',
            'date_from' => '2026-10-04', 'date_to' => '2026-10-05',
        ]))->assertOk()
            ->assertSee('Member #10')
            ->assertDontSee('Member #11')
            ->assertDontSee('Member #12')
            ->assertDontSee('User #13');

        $this->get(route('audit-logs.index', ['date_to' => '2026-10-04']))
            ->assertOk()->assertSee('Member #10')->assertDontSee('Member #11');
    }

    public function test_invalid_audit_filters_are_rejected(): void
    {
        $staff = User::factory()->create();

        $this->actingAs($staff)->from(route('audit-logs.index'))->get(route('audit-logs.index', [
            'entity' => 'private_table', 'date_from' => '2026-10-10', 'date_to' => '2026-10-01',
        ]))->assertRedirect(route('audit-logs.index'))->assertSessionHasErrors(['entity', 'date_to']);
    }

    public function test_audit_logs_are_paginated(): void
    {
        $staff = User::factory()->create();
        for ($index = 0; $index < 27; $index++) {
            $this->record($staff, 'test.event.'.str_pad((string) $index, 2, '0', STR_PAD_LEFT), null, null, [], '2026-10-05 09:00:00');
        }

        $this->actingAs($staff)->get(route('audit-logs.index'))->assertOk()
            ->assertSee('test.event.26')->assertDontSee('test.event.00');
        $this->get(route('audit-logs.index', ['page' => 2]))->assertOk()
            ->assertSee('test.event.00')->assertDontSee('test.event.26');
    }

    public function test_raw_sensitive_audit_details_are_never_rendered(): void
    {
        $staff = User::factory()->create();
        $this->record($staff, 'security.reviewed', User::class, $staff->id, [
            'password' => 'TEST_ONLY_PASSWORD_VALUE',
            'token' => 'TEST_ONLY_TOKEN_VALUE',
            'national_id' => 'TEST_ONLY_ID_VALUE',
            'ip_address' => 'TEST_ONLY_IP_VALUE',
            'user_agent' => 'TEST_ONLY_AGENT_VALUE',
            'document_path' => 'TEST_ONLY_DOCUMENT_PATH',
            'identifier_hash' => 'TEST_ONLY_HASH_VALUE',
        ]);

        $response = $this->actingAs($staff)->get(route('audit-logs.index'))->assertOk()->assertSee('security.reviewed');
        foreach (['TEST_ONLY_PASSWORD_VALUE', 'TEST_ONLY_TOKEN_VALUE', 'TEST_ONLY_ID_VALUE', 'TEST_ONLY_IP_VALUE', 'TEST_ONLY_AGENT_VALUE', 'TEST_ONLY_DOCUMENT_PATH', 'TEST_ONLY_HASH_VALUE'] as $secret) {
            $response->assertDontSee($secret);
        }
    }

    public function test_actor_and_event_content_is_html_escaped(): void
    {
        $actor = User::factory()->create(['name' => '<img src=x onerror=alert(1)>']);
        $this->record($actor, '<script>alert(1)</script>');

        $this->actingAs($actor)->get(route('audit-logs.index'))->assertOk()
            ->assertSee('&lt;img src=x onerror=alert(1)&gt;', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_dashboard_shows_recent_recorded_audit_events(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Dashboard Admin']);
        $this->record($admin, 'staff.account_approved', User::class, 99);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('staff.account_approved')
            ->assertSee('Dashboard Admin')
            ->assertSee(route('audit-logs.index'));
    }

    public function test_member_creation_event_is_still_recorded_and_available_in_audit_log(): void
    {
        $staff = User::factory()->create();
        $this->actingAs($staff)->post(route('members.store'), [
            'member_number' => 'US-9001',
            'full_name' => 'Audit Test Member',
            'national_id' => '99000001',
            'phone' => '0712345678',
            'date_of_birth' => '2008-01-01',
            'joined_at' => '2026-09-01',
            'status' => 'active',
        ])->assertRedirect();

        $member = Member::where('member_number', 'US-9001')->firstOrFail();
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'member.created', 'record_type' => Member::class,
            'record_id' => $member->id, 'user_id' => $staff->id,
        ]);

        $this->get(route('audit-logs.index'))->assertOk()->assertSee('member.created')->assertSee('Member #'.$member->id);
    }

    private function record(?User $actor, string $action, ?string $recordType = null, ?int $recordId = null, array $details = [], ?string $createdAt = null): AuditLog
    {
        return AuditLog::create([
            'user_id' => $actor?->id,
            'action' => $action,
            'record_type' => $recordType,
            'record_id' => $recordId,
            'details' => $details ?: null,
            'created_at' => $createdAt ?? '2026-10-05 09:00:00',
        ]);
    }
}
