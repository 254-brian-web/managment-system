<?php

namespace App\Http\Controllers;

use App\Models\Member;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;

class PublicMemberStatusFormController extends Controller
{
    public function show(Request $request): Response
    {
        // Clear persistent result data from the older flow; only the one-time flash below is used.
        $request->session()->forget('public_member_status_verification');
        $verification = $request->session()->pull('public_member_status_flash');
        if (is_array($verification) && isset($verification['member_id'], $verification['expires_at'])) {
            $expiresAt = CarbonImmutable::createFromTimestamp((int) $verification['expires_at'], config('app.timezone'));
            if ($expiresAt->isFuture()) {
                $member = Member::query()->find($verification['member_id']);
                if ($member && $member->qrCodes()->whereNull('revoked_at')->exists()) {
                    return $this->verifiedPage($member, $expiresAt);
                }
                return $this->page(['result' => 'failure']);
            }
        }

        return $this->page(['result' => null]);
    }

    public function submit(Request $request): Response|RedirectResponse
    {
        $request->session()->forget(['public_member_status_verification', 'public_member_status_flash']);
        $validator = Validator::make($request->all(), [
            'member_number' => ['required', 'string', 'max:32'],
            'national_id' => ['required', 'string', 'regex:/^\d{7,8}$/'],
        ], [
            'member_number.required' => 'Enter your member number.',
            'national_id.required' => 'Enter your national ID.',
            'national_id.regex' => 'Enter a 7 or 8 digit national ID.',
        ]);

        if ($validator->fails()) {
            return $this->page(['result' => null, 'validationErrors' => $validator->errors()], 422);
        }

        $data = $validator->validated();
        $submittedMemberNumber = $this->normalize($data['member_number']);
        $submittedNationalId = $this->normalize($data['national_id']);
        $member = Member::query()->where('member_number', $submittedMemberNumber)->first();

        if (! $member
            || ! hash_equals($this->normalize($member->member_number), $submittedMemberNumber)
            || ! hash_equals($this->normalize($member->national_id), $submittedNationalId)) {
            return $this->page(['result' => 'failure']);
        }

        if (! $member->qrCodes()->whereNull('revoked_at')->exists()) {
            return $this->page(['result' => 'failure']);
        }

        $cardExpiresAt = CarbonImmutable::now(config('app.timezone'))->addMinutes(10);
        $request->session()->flash('public_member_status_flash', [
            'member_id' => $member->id,
            'expires_at' => $cardExpiresAt->getTimestamp(),
        ]);

        return redirect()->route('membership.status.form');
    }

    private function verifiedPage(Member $member, CarbonImmutable $cardExpiresAt): Response
    {
        $status = in_array($member->status, ['active', 'inactive'], true)
            ? $member->status
            : 'unavailable';

        return $this->page([
            'result' => 'success',
            'memberName' => $member->full_name,
            'memberNumber' => $member->member_number,
            'membershipStatus' => $status,
            'membershipDate' => $member->joined_at?->format('d M Y'),
            'cardViewUrl' => URL::temporarySignedRoute('public.membership.card.show', $cardExpiresAt, ['member' => $member]),
            'cardDownloadUrl' => URL::temporarySignedRoute('public.membership.card.download', $cardExpiresAt, ['member' => $member]),
        ]);
    }

    private function normalize(?string $value): string
    {
        $value ??= '';

        return preg_replace('/^\s+|\s+$/u', '', $value) ?? trim($value);
    }

    private function page(array $data, int $status = 200): Response
    {
        return response()->view('verification.public-status', $data, $status, [
            'Cache-Control' => 'no-store, private, max-age=0',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
