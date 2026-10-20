<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_list_and_import_page_share_bulk_member_operations(): void
    {
        $staff = User::factory()->create();
        $filters = [
            'search' => 'Amina',
            'status' => 'inactive',
            'sort' => 'full_name',
            'direction' => 'asc',
        ];

        $memberList = $this->actingAs($staff)
            ->get(route('members.index', $filters))
            ->assertOk()
            ->assertSee('Bulk Member Operations')
            ->assertSee('Import Members (CSV)')
            ->assertSee('Export Members (CSV)')
            ->assertSee(route('members.import'))
            ->assertSee(route('members.export', $filters));

        $memberList->assertSee('Register member');

        $this->get(route('members.import'))
            ->assertOk()
            ->assertSee('Bulk Member Operations')
            ->assertSee('Import Members (CSV)')
            ->assertSee('Export Members (CSV)')
            ->assertSee(route('members.import'))
            ->assertSee(route('members.export'))
            ->assertSee('member_number, full_name, national_id, phone, joined_at');
    }

    public function test_guests_and_unsupported_users_cannot_open_bulk_operation_pages(): void
    {
        $this->get(route('members.index'))->assertRedirect(route('login'));
        $this->get(route('members.import'))->assertRedirect(route('login'));

        $unsupported = User::factory()->create(['role' => 'member']);
        $this->actingAs($unsupported)->get(route('members.index'))->assertForbidden();
        $this->get(route('members.import'))->assertForbidden();
    }
}
