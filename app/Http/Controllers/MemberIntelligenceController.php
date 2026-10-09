<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Services\MemberIntelligenceService;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class MemberIntelligenceController extends Controller
{
    public function __invoke(MemberIntelligenceService $intelligence): View
    {
        Gate::authorize('viewIntelligence', Member::class);

        return view('members.intelligence', $intelligence->report());
    }
}
