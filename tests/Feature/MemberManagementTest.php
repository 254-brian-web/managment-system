<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Member;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_register_a_member_and_registration_is_audited(): void
    {
        $staff = User::factory()->create();
        $otherStaff = User::factory()->create();

        $this->actingAs($staff)->post(route('members.store'), $this->validMember([
            'created_by' => $otherStaff->id,
        ]))
            ->assertRedirect();

        $member = Member::where('member_number', 'US-0001')->firstOrFail();
        $this->assertSame($staff->id, $member->created_by);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'member.created',
            'record_type' => Member::class,
            'record_id' => $member->id,
            'user_id' => $staff->id,
        ]);
    }

    public function test_invalid_member_identifiers_are_rejected(): void
    {
        $staff = User::factory()->create();

        $this->actingAs($staff)->from(route('members.create'))->post(route('members.store'), $this->validMember([
            'national_id' => '1234',
            'phone' => '12345',
        ]))->assertRedirect(route('members.create'))
            ->assertSessionHasErrors(['national_id', 'phone']);

        $this->assertDatabaseCount('members', 0);
    }

    public function test_registration_and_edit_accept_supported_kenyan_07_and_01_phone_formats(): void
    {
        $staff = User::factory()->create();
        $formats = ['0712345601', '0112345602', '+254712345603', '254712345604', '+254112345605', '254112345606'];

        foreach ($formats as $index => $phone) {
            $memberNumber = 'US-PHONE-'.str_pad((string) $index, 2, '0', STR_PAD_LEFT);
            $nationalId = '765432'.str_pad((string) $index, 2, '0', STR_PAD_LEFT);
            $this->actingAs($staff)->post(route('members.store'), $this->validMember([
                'member_number' => $memberNumber,
                'national_id' => $nationalId,
                'phone' => $phone,
            ]))->assertRedirect();
            $member = Member::where('member_number', $memberNumber)->firstOrFail();
            $this->assertSame($phone, $member->phone);

            $replacement = $index % 2 === 0 ? '0112345699' : '254112345699';
            $this->actingAs($staff)->put(route('members.update', $member), $this->validMember([
                'member_number' => $memberNumber,
                'national_id' => $nationalId,
                'phone' => $replacement,
            ]))->assertRedirect(route('members.show', $member));
            $this->assertSame($replacement, $member->fresh()->phone);
        }
    }

    public function test_member_phone_input_accepts_supported_local_and_international_browser_formats(): void
    {
        $this->actingAs(User::factory()->create())->get(route('members.create'))->assertOk()
            ->assertSee('pattern="(?:\\+?254|0)[17][0-9]{8}"', false)
            ->assertSee('minlength="10"', false)
            ->assertSee('maxlength="13"', false);
    }

    public function test_registration_rejects_unsupported_kenyan_phone_prefixes_and_lengths(): void
    {
        $staff = User::factory()->create();
        foreach (['0812345678', '254812345678', '071234567', '+25411234567899'] as $index => $phone) {
            $this->actingAs($staff)->from(route('members.create'))->post(route('members.store'), $this->validMember([
                'member_number' => 'US-BAD-PHONE-'.$index,
                'national_id' => '876543'.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
                'phone' => $phone,
            ]))->assertRedirect(route('members.create'))->assertSessionHasErrors('phone');
        }
    }

    public function test_member_edit_rejects_an_unsupported_kenyan_phone_prefix(): void
    {
        $staff = User::factory()->create();
        $member = $this->createMember();

        $this->actingAs($staff)->from(route('members.edit', $member))->put(route('members.update', $member), $this->validMember([
            'member_number' => $member->member_number,
            'national_id' => $member->national_id,
            'phone' => '0812345678',
        ]))->assertRedirect(route('members.edit', $member))->assertSessionHasErrors('phone');

        $this->assertSame('0712345678', $member->fresh()->phone);
    }

    public function test_registration_accepts_a_member_who_is_exactly_18(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-08 12:00:00', config('app.timezone')));

        try {
            $staff = User::factory()->create();
            $this->actingAs($staff)->post(route('members.store'), $this->validMember([
                'date_of_birth' => '2008-11-08',
            ]))->assertRedirect();

            $member = Member::where('member_number', 'US-0001')->firstOrFail();
            $this->assertSame('2008-11-08', $member->date_of_birth->format('Y-m-d'));
        } finally {
            $this->travelBack();
        }
    }

    public function test_registration_accepts_a_member_turning_18_today_in_the_configured_timezone(): void
    {
        config(['app.timezone' => 'Pacific/Kiritimati']);
        $this->travelTo(CarbonImmutable::parse('2026-11-06 12:30:00', 'UTC'));

        try {
            $staff = User::factory()->create();
            $this->actingAs($staff)->post(route('members.store'), $this->validMember([
                'date_of_birth' => '2008-11-07',
            ]))->assertRedirect();

            $member = Member::where('member_number', 'US-0001')->firstOrFail();
            $this->assertSame('2008-11-07', $member->date_of_birth->format('Y-m-d'));
        } finally {
            $this->travelBack();
        }
    }

    public function test_registration_accepts_a_member_who_turned_18_yesterday(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-08 12:00:00', config('app.timezone')));

        try {
            $staff = User::factory()->create();
            $this->actingAs($staff)->post(route('members.store'), $this->validMember([
                'date_of_birth' => '2008-11-07',
            ]))->assertRedirect();

            $this->assertSame('2008-11-07', Member::where('member_number', 'US-0001')->firstOrFail()->date_of_birth->format('Y-m-d'));
        } finally {
            $this->travelBack();
        }
    }

    public function test_registration_accepts_the_earliest_permitted_birth_date(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-08 12:00:00', config('app.timezone')));

        try {
            $staff = User::factory()->create();
            $this->actingAs($staff)->post(route('members.store'), $this->validMember([
                'date_of_birth' => '1900-01-01',
            ]))->assertRedirect();

            $this->assertSame('1900-01-01', Member::where('member_number', 'US-0001')->firstOrFail()->date_of_birth->format('Y-m-d'));
        } finally {
            $this->travelBack();
        }
    }

    public function test_registration_accepts_adults_born_in_1990_2001_and_2003(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-08 12:00:00', config('app.timezone')));

        try {
            $staff = User::factory()->create();
            foreach (['1990-06-23', '1998-12-31', '2001-06-23', '2003-06-23', '2006-06-23'] as $index => $dateOfBirth) {
                $memberNumber = 'US-ADULT-'.($index + 1);
                $this->actingAs($staff)->post(route('members.store'), $this->validMember([
                    'member_number' => $memberNumber,
                    'national_id' => '123456'.($index + 10),
                    'phone' => ['0712345678', '0712345679', '0712345680', '0712345681', '0712345682'][$index],
                    'email' => 'adult'.($index + 1).'@example.test',
                    'date_of_birth' => $dateOfBirth,
                ]))->assertRedirect();

                $member = Member::where('member_number', $memberNumber)->firstOrFail();
                $this->assertSame($dateOfBirth, $member->date_of_birth->format('Y-m-d'));
            }
        } finally {
            $this->travelBack();
        }
    }

    public function test_registration_rejects_a_17_year_old(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-08 12:00:00', config('app.timezone')));

        try {
            $staff = User::factory()->create();
            $this->actingAs($staff)->from(route('members.create'))
                ->post(route('members.store'), $this->validMember(['date_of_birth' => '2009-11-06']))
                ->assertRedirect(route('members.create'))
                ->assertSessionHasErrors(['date_of_birth' => 'Member must be 18 years old or above.']);

            $this->assertDatabaseCount('members', 0);
        } finally {
            $this->travelBack();
        }
    }

    public function test_registration_rejects_someone_turning_18_tomorrow(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-08 12:00:00', config('app.timezone')));

        try {
            $staff = User::factory()->create();
            $this->actingAs($staff)->from(route('members.create'))
                ->post(route('members.store'), $this->validMember(['date_of_birth' => '2008-11-09']))
                ->assertRedirect(route('members.create'))
                ->assertSessionHasErrors(['date_of_birth' => 'Member must be 18 years old or above.']);

            $this->assertDatabaseCount('members', 0);
        } finally {
            $this->travelBack();
        }
    }

    public function test_registration_shows_the_age_message_for_2018_birth_dates(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-08 12:00:00', config('app.timezone')));

        try {
            $staff = User::factory()->create();
            $this->actingAs($staff)->from(route('members.create'))
                ->post(route('members.store'), $this->validMember(['date_of_birth' => '2018-06-23']))
                ->assertRedirect(route('members.create'))
                ->assertSessionHasErrors(['date_of_birth' => 'Member must be 18 years old or above.']);

            $this->get(route('members.create'))->assertOk()->assertSeeText('Member must be 18 years old or above.');
        } finally {
            $this->travelBack();
        }
    }

    public function test_member_edit_shows_the_age_message_for_2018_birth_dates(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-08 12:00:00', config('app.timezone')));

        try {
            $staff = User::factory()->create();
            $member = $this->createMember();

            $this->actingAs($staff)->from(route('members.edit', $member))
                ->put(route('members.update', $member), $this->validMember([
                    'member_number' => $member->member_number,
                    'national_id' => $member->national_id,
                    'date_of_birth' => '2018-06-23',
                ]))
                ->assertRedirect(route('members.edit', $member))
                ->assertSessionHasErrors(['date_of_birth' => 'Member must be 18 years old or above.']);

            $this->get(route('members.edit', $member))->assertOk()->assertSeeText('Member must be 18 years old or above.');

            $this->assertSame('2008-01-01', $member->fresh()->date_of_birth->format('Y-m-d'));
        } finally {
            $this->travelBack();
        }
    }

    public function test_browser_dob_validation_uses_the_age_message_for_native_range_errors(): void
    {
        $script = file_get_contents(public_path('js/app.js'));

        $this->assertIsString($script);
        $this->assertStringContainsString("dateInput.setCustomValidity('Member must be 18 years old or above.')", $script);
        $this->assertStringContainsString("dateInput.addEventListener('invalid', syncDateOfBirthValidity)", $script);
        $this->assertStringContainsString("dateInput.addEventListener('input', syncDateOfBirthValidity)", $script);
        $this->assertStringContainsString('dateInput.dataset.dobMax', $script);
        $this->assertStringNotContainsString('dateInput.max', $script);
    }

    public function test_registration_rejects_invalid_and_future_birth_dates(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-07 12:00:00', config('app.timezone')));

        try {
            $staff = User::factory()->create();
            foreach (['not-a-date', '1899-12-31', '2026-01-01', '2026-11-09', '2028-01-01', '2029-01-01', '2030-12-31', null] as $index => $dateOfBirth) {
                $response = $this->actingAs($staff)->from(route('members.create'))
                    ->post(route('members.store'), $this->validMember([
                        'member_number' => 'US-000'.($index + 1),
                        'date_of_birth' => $dateOfBirth,
                    ]))
                    ->assertRedirect(route('members.create'));

                if ($dateOfBirth === '1899-12-31') {
                    $response->assertSessionHasErrors(['date_of_birth' => 'The date of birth cannot be earlier than 1 January 1900.']);
                } elseif (is_string($dateOfBirth) && $dateOfBirth !== 'not-a-date') {
                    $response->assertSessionHasErrors(['date_of_birth' => 'Member must be 18 years old or above.']);
                } else {
                    $response->assertSessionHasErrors('date_of_birth');
                }
            }

            $this->assertDatabaseCount('members', 0);
        } finally {
            $this->travelBack();
        }
    }

    public function test_member_cannot_be_updated_to_a_date_of_birth_under_18(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-07 12:00:00', config('app.timezone')));

        try {
            $staff = User::factory()->create();
            $member = $this->createMember();

            $this->actingAs($staff)->from(route('members.edit', $member))
                ->put(route('members.update', $member), $this->validMember([
                    'member_number' => $member->member_number,
                    'national_id' => $member->national_id,
                    'date_of_birth' => '2009-11-06',
                ]))
                ->assertRedirect(route('members.edit', $member))
                ->assertSessionHasErrors(['date_of_birth' => 'Member must be 18 years old or above.']);

            $this->assertSame('2008-01-01', $member->fresh()->date_of_birth->format('Y-m-d'));
        } finally {
            $this->travelBack();
        }
    }

    public function test_member_edit_uses_the_same_birth_date_boundaries_as_registration(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-08 12:00:00', config('app.timezone')));

        try {
            $staff = User::factory()->create();
            $member = $this->createMember();
            $base = $this->validMember([
                'member_number' => $member->member_number,
                'national_id' => $member->national_id,
            ]);

            $this->actingAs($staff)->put(route('members.update', $member), array_merge($base, ['date_of_birth' => '2008-11-08']))
                ->assertRedirect();
            $this->assertSame('2008-11-08', $member->fresh()->date_of_birth->format('Y-m-d'));

            foreach (['1990-06-23', '1998-12-31', '2001-06-23', '2003-06-23', '2006-06-23'] as $dateOfBirth) {
                $this->put(route('members.update', $member), array_merge($base, ['date_of_birth' => $dateOfBirth]))
                    ->assertRedirect();
                $this->assertSame($dateOfBirth, $member->fresh()->date_of_birth->format('Y-m-d'));
            }

            foreach (['1899-12-31', '2008-11-09', '2018-06-23', '2026-01-01', '2026-11-09', '2028-01-01', '2029-01-01', '2030-12-31'] as $dateOfBirth) {
                $response = $this->from(route('members.edit', $member))
                    ->put(route('members.update', $member), array_merge($base, ['date_of_birth' => $dateOfBirth]))
                    ->assertRedirect(route('members.edit', $member));

                $expectedMessage = $dateOfBirth === '1899-12-31'
                    ? 'The date of birth cannot be earlier than 1 January 1900.'
                    : 'Member must be 18 years old or above.';
                $response->assertSessionHasErrors(['date_of_birth' => $expectedMessage]);
            }

            $this->assertSame('2006-06-23', $member->fresh()->date_of_birth->format('Y-m-d'));
        } finally {
            $this->travelBack();
        }
    }

    public function test_registration_and_edit_forms_allow_picker_navigation_through_2030(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-08 12:00:00', config('app.timezone')));

        try {
            $staff = User::factory()->create();
            $member = $this->createMember();

            $this->actingAs($staff)->get(route('members.create'))
                ->assertOk()
                ->assertSee('min="1900-01-01" data-dob-max="2008-11-08"', false)
                ->assertSee('name="date_of_birth" type="date"', false)
                ->assertSee('value="1900"', false)
                ->assertSee('value="1990"', false)
                ->assertSee('value="2001"', false)
                ->assertSee('value="2003"', false)
                ->assertSee('value="2008"', false)
                ->assertDontSee('<option value="2026"', false);
            $this->actingAs($staff)->get(route('members.edit', $member))
                ->assertOk()
                ->assertSee('min="1900-01-01" data-dob-max="2008-11-08"', false)
                ->assertSee('name="date_of_birth" type="date"', false)
                ->assertSee('value="1990"', false)
                ->assertSee('value="2001"', false)
                ->assertSee('value="2003"', false)
                ->assertSee('value="2008"', false)
                ->assertDontSee('<option value="2026"', false);
        } finally {
            $this->travelBack();
        }
    }

    public function test_eligible_birth_date_and_picker_year_range_advance_with_the_current_date(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-11-08 12:00:00', config('app.timezone')));

        try {
            $staff = User::factory()->create();
            $this->actingAs($staff)->get(route('members.create'))
                ->assertOk()
                ->assertSee('min="1900-01-01" data-dob-max="2009-11-08"', false)
                ->assertSee('<option value="2009"', false);

            $this->post(route('members.store'), $this->validMember([
                'member_number' => 'US-DYNAMIC-18',
                'date_of_birth' => '2009-11-08',
            ]))->assertRedirect();

            $this->from(route('members.create'))->post(route('members.store'), $this->validMember([
                'member_number' => 'US-DYNAMIC-UNDERAGE',
                'date_of_birth' => '2009-11-09',
            ]))->assertRedirect(route('members.create'))
                ->assertSessionHasErrors(['date_of_birth' => 'Member must be 18 years old or above.']);
        } finally {
            $this->travelBack();
        }
    }

    public function test_future_dob_within_picker_navigation_range_is_rejected_on_registration_and_edit(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-08 12:00:00', config('app.timezone')));

        try {
            $staff = User::factory()->create();
            $this->actingAs($staff)->from(route('members.create'))
                ->post(route('members.store'), $this->validMember(['date_of_birth' => '2027-01-01']))
                ->assertRedirect(route('members.create'))
                ->assertSessionHasErrors('date_of_birth');

            $member = $this->createMember();
            $this->from(route('members.edit', $member))
                ->put(route('members.update', $member), $this->validMember([
                    'member_number' => $member->member_number,
                    'national_id' => $member->national_id,
                    'date_of_birth' => '2030-12-31',
                ]))
                ->assertRedirect(route('members.edit', $member))
                ->assertSessionHasErrors('date_of_birth');
        } finally {
            $this->travelBack();
        }
    }

    public function test_duplicate_member_number_is_rejected(): void
    {
        $staff = User::factory()->create();
        $this->createMember(['member_number' => 'US-0001']);

        $this->actingAs($staff)->from(route('members.create'))->post(route('members.store'), $this->validMember())
            ->assertRedirect(route('members.create'))
            ->assertSessionHasErrors('member_number');
    }

    public function test_duplicate_national_id_is_rejected(): void
    {
        $staff = User::factory()->create();
        $this->createMember(['national_id' => '12345678']);

        $this->actingAs($staff)->from(route('members.create'))->post(route('members.store'), $this->validMember())
            ->assertRedirect(route('members.create'))
            ->assertSessionHasErrors('national_id');
    }

    public function test_edit_rejects_another_members_member_number(): void
    {
        $staff = User::factory()->create();
        $first = $this->createMember(['member_number' => 'US-0001']);
        $second = $this->createMember(['member_number' => 'US-0002', 'national_id' => '87654321']);

        $this->actingAs($staff)->from(route('members.edit', $first))
            ->put(route('members.update', $first), $this->validMember([
                'member_number' => $second->member_number,
                'national_id' => $first->national_id,
            ]))
            ->assertRedirect(route('members.edit', $first))
            ->assertSessionHasErrors('member_number');

        $this->assertSame('US-0001', $first->fresh()->member_number);
    }

    public function test_edit_rejects_another_members_national_id(): void
    {
        $staff = User::factory()->create();
        $first = $this->createMember(['member_number' => 'US-0001']);
        $second = $this->createMember(['member_number' => 'US-0002', 'national_id' => '87654321']);

        $this->actingAs($staff)->from(route('members.edit', $first))
            ->put(route('members.update', $first), $this->validMember([
                'member_number' => $first->member_number,
                'national_id' => $second->national_id,
            ]))
            ->assertRedirect(route('members.edit', $first))
            ->assertSessionHasErrors('national_id');

        $this->assertSame('12345678', $first->fresh()->national_id);
    }

    public function test_member_list_search_and_status_filter_work(): void
    {
        $staff = User::factory()->create();
        $this->createMember(['member_number' => 'US-001', 'full_name' => 'Amina Otieno']);
        $this->createMember(['member_number' => 'US-002', 'full_name' => 'Peter Ouma', 'national_id' => '87654321', 'phone' => '0712345679', 'status' => 'inactive']);

        $this->actingAs($staff)->get(route('members.index'))
            ->assertOk()->assertSee('Amina Otieno')->assertSee('Peter Ouma');

        $this->actingAs($staff)->get(route('members.index', ['search' => 'US-002', 'status' => 'inactive']))
            ->assertOk()->assertSee('Peter Ouma')->assertDontSee('Amina Otieno');
    }

    public function test_mobile_members_listing_uses_a_page_specific_compact_layout(): void
    {
        $staff = User::factory()->create();

        $this->actingAs($staff)->get(route('members.index'))->assertOk()
            ->assertSee('class="members-index-page"', false)
            ->assertSee('class="panel member-list-panel"', false);

        $css = file_get_contents(public_path('css/app.css'));
        $this->assertMatchesRegularExpression('/@media\\s*\\(max-width:\\s*520px\\)\\s*\\{[^}]*\\.members-index-page\\s*\\{[^}]*margin:\\s*-24px\\s+-18px\\s+-36px;[^}]*padding:\\s*18px\\s+10px\\s+16px;/s', $css);
        $this->assertStringContainsString('.members-index-page .table-scroll { max-width: 100%; }', $css);
    }

    public function test_staff_can_open_member_registration_and_edit_forms(): void
    {
        $staff = User::factory()->create();
        $member = $this->createMember();

        $this->actingAs($staff)->get(route('members.create'))
            ->assertOk()->assertSee('Register member')->assertSee('National ID');
        $this->actingAs($staff)->get(route('members.edit', $member))
            ->assertOk()->assertSee('Edit member')->assertSee('Amina Otieno');
    }

    public function test_member_profile_shows_details_and_audit_history(): void
    {
        $staff = User::factory()->create();
        $member = $this->createMember(['full_name' => 'Amina Otieno']);
        AuditLog::create([
            'user_id' => $staff->id,
            'action' => 'member.created',
            'record_type' => Member::class,
            'record_id' => $member->id,
            'details' => ['fields' => ['member_number', 'full_name']],
            'created_at' => now(),
        ]);

        $response = $this->actingAs($staff)->get(route('members.show', $member))
            ->assertOk()->assertSee('Amina Otieno')->assertSee('12345678')->assertSee('Member information')->assertSee('Membership status')->assertSee('Member documents')->assertSee('Record history');

        $this->assertMatchesRegularExpression(
            '/<div class="member-profile-column">\s*<section class="panel status-panel".*?<section class="panel" aria-labelledby="member-documents-title">/s',
            $response->getContent()
        );
        $response->assertSee('accept=".pdf,.jpg,.jpeg,.png"', false)
            ->assertSee('value="identity"', false)
            ->assertSee('value="application"', false)
            ->assertSee('value="photo"', false)
            ->assertSee('value="other"', false)
            ->assertSee('Upload securely');
    }

    public function test_member_can_be_edited_and_existing_unique_values_are_allowed(): void
    {
        $staff = User::factory()->create();
        $otherStaff = User::factory()->create();
        $member = $this->createMember(['full_name' => 'Amina Otieno']);
        $member->created_by = $staff->id;
        $member->save();
        $data = $this->validMember([
            'full_name' => 'Amina O. Otieno',
            'national_id' => $member->national_id,
            'member_number' => $member->member_number,
            'created_by' => $otherStaff->id,
            'status' => 'inactive',
        ]);

        $this->actingAs($staff)->put(route('members.update', $member), $data)
            ->assertRedirect(route('members.show', $member));

        $this->assertSame('Amina O. Otieno', $member->fresh()->full_name);
        $this->assertSame($staff->id, $member->fresh()->created_by);
        $this->assertSame('active', $member->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'member.updated', 'record_id' => $member->id]);
    }

    public function test_member_status_can_be_changed_and_is_audited(): void
    {
        $staff = User::factory()->create();
        $member = $this->createMember(['status' => 'active']);

        $this->actingAs($staff)->patch(route('members.status', $member), ['status' => 'inactive'])
            ->assertRedirect(route('members.show', $member));

        $this->assertSame('inactive', $member->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'member.status_changed', 'record_id' => $member->id]);
    }

    public function test_no_op_updates_do_not_change_timestamps_or_create_audit_events(): void
    {
        $staff = User::factory()->create();
        $member = $this->createMember();
        $originalUpdatedAt = $member->updated_at->toDateTimeString();

        $this->travel(1)->minute();
        $unchangedData = $this->validMember([
            'national_id' => $member->national_id,
            'member_number' => $member->member_number,
            'email' => $member->email,
        ]);
        unset($unchangedData['status']);

        $this->actingAs($staff)->put(route('members.update', $member), $unchangedData)
            ->assertRedirect(route('members.show', $member));
        $this->actingAs($staff)->patch(route('members.status', $member), ['status' => $member->status])
            ->assertRedirect(route('members.show', $member));

        $this->assertSame($originalUpdatedAt, $member->fresh()->updated_at->toDateTimeString());
        $this->assertDatabaseCount('audit_logs', 0);
        $this->travelBack();
    }

    public function test_pending_staff_and_guests_cannot_access_member_management(): void
    {
        $member = $this->createMember();

        $this->get(route('members.index'))->assertRedirect(route('login'));

        $pending = User::factory()->create(['status' => 'pending']);
        $this->actingAs($pending)->get(route('members.index'))->assertForbidden();
        $this->actingAs($pending)->get(route('members.create'))->assertForbidden();
        $this->actingAs($pending)->post(route('members.store'), $this->validMember(['member_number' => 'US-0002']))->assertForbidden();
        $this->actingAs($pending)->get(route('members.show', $member))->assertForbidden();
        $this->actingAs($pending)->put(route('members.update', $member), $this->validMember(['member_number' => 'US-0001']))->assertForbidden();
        $this->actingAs($pending)->patch(route('members.status', $member), ['status' => 'inactive'])->assertForbidden();
        $this->assertDatabaseCount('members', 1);
    }

    public function test_authenticated_user_with_unsupported_role_cannot_access_member_management(): void
    {
        $member = $this->createMember();
        $user = User::factory()->create(['role' => 'member', 'status' => 'active']);

        $this->assertTrue($user->isApproved());

        $this->actingAs($user)->get(route('members.index'))->assertForbidden();
        $this->actingAs($user)->get(route('members.create'))->assertForbidden();
        $this->actingAs($user)->post(route('members.store'), $this->validMember(['member_number' => 'US-0002']))->assertForbidden();
        $this->actingAs($user)->get(route('members.show', $member))->assertForbidden();
        $this->actingAs($user)->get(route('members.edit', $member))->assertForbidden();
        $this->actingAs($user)->put(route('members.update', $member), $this->validMember())->assertForbidden();
        $this->actingAs($user)->patch(route('members.status', $member), ['status' => 'inactive'])->assertForbidden();
        $this->assertDatabaseCount('members', 1);
    }

    private function validMember(array $overrides = []): array
    {
        return array_merge([
            'member_number' => 'US-0001',
            'full_name' => 'Amina Otieno',
            'national_id' => '12345678',
            'phone' => '0712345678',
            'email' => 'amina@example.com',
            'date_of_birth' => '2008-01-01',
            'gender' => 'Female',
            'residence' => 'Kisumu',
            'joined_at' => now()->subMonth()->toDateString(),
            'status' => 'active',
        ], $overrides);
    }

    private function createMember(array $overrides = []): Member
    {
        return Member::create(array_merge([
            'member_number' => 'US-0001',
            'full_name' => 'Amina Otieno',
            'national_id' => '12345678',
            'phone' => '0712345678',
            'email' => null,
            'date_of_birth' => '2008-01-01',
            'gender' => 'Female',
            'residence' => 'Kisumu',
            'joined_at' => now()->subMonth()->toDateString(),
            'status' => 'active',
        ], $overrides));
    }
}
