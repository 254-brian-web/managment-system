<?php

namespace App\Http\Controllers;

use App\Models\QrCode;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

class PublicMemberVerificationController extends Controller
{
    public function show(string $token): Response
    {
        $qrCode = QrCode::query()
            ->where('token_hash', hash('sha256', $token))
            ->first();

        if (! $qrCode) {
            return $this->page(['result' => 'failure']);
        }

        if ($qrCode->revoked_at) {
            return $this->page(['result' => 'revoked']);
        }

        return $this->page(['result' => null]);
    }

    public function submit(Request $request, string $token): Response
    {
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

        $qrCode = QrCode::query()
            ->where('token_hash', hash('sha256', $token))
            ->first();

        if (! $qrCode) {
            return $this->page(['result' => 'failure']);
        }

        if ($qrCode->revoked_at) {
            return $this->page(['result' => 'revoked']);
        }

        $member = $qrCode->member;
        if (! $member) {
            return $this->page(['result' => 'failure']);
        }

        $memberNumberMatches = hash_equals(
            $this->normalize($member->member_number),
            $this->normalize($data['member_number'])
        );
        $nationalIdMatches = hash_equals(
            $this->normalize($member->national_id),
            $this->normalize($data['national_id'])
        );

        if (! $memberNumberMatches || ! $nationalIdMatches) {
            return $this->page(['result' => 'failure']);
        }

        $status = in_array($member->status, ['active', 'inactive'], true)
            ? $member->status
            : 'unavailable';

        return $this->page([
            'result' => 'success',
            'memberName' => $member->full_name,
            'memberNumber' => $member->member_number,
            'membershipStatus' => $status,
            'membershipDate' => $member->joined_at?->format('d M Y'),
        ]);
    }

    private function normalize(?string $value): string
    {
        $value ??= '';

        return preg_replace('/^\s+|\s+$/u', '', $value) ?? trim($value);
    }

    private function page(array $data, int $status = 200): Response
    {
        return response()->view('verification.show', $data, $status, [
            'Cache-Control' => 'no-store, private, max-age=0',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
