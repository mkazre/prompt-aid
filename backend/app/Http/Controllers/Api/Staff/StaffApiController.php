<?php

namespace App\Http\Controllers\Api\Staff;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AppWorkspace;
use Illuminate\Http\Request;

/**
 * Base for the mobile app's staff API (/api/staff/*): Prompt Aid's sales reps and field officers. Every action goes
 * through the same services the /staff web pages use, so the rules (permissions, POPIA consent, GPS checks) match.
 */
abstract class StaffApiController extends Controller
{
    protected function me(Request $request): User
    {
        $u = $request->user();
        abort_unless($u && AppWorkspace::sales($u), 403, 'This part of the app is for the Prompt Aid sales and field team.');

        return $u;
    }

    protected static function iso($d): ?string
    {
        return $d ? $d->toIso8601String() : null;
    }

    protected static function date($d): ?string
    {
        return $d ? $d->toDateString() : null;
    }
}
