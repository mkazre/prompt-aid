<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Support\Attention\Attention;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET /staff/attention — live counts for the sidebar and top bar (polled by pa-attention.js). */
class AttentionController extends Controller
{
    public function __invoke(Request $request, Attention $attention): JsonResponse
    {
        $user = $request->user();
        abort_unless($user, 401);
        if (is_string($seen = $request->query('seen')) && str_starts_with($seen, '/')) {
            $attention->markSeen($user, mb_substr($seen, 0, 255));
        }

        return response()->json($attention->payload($user))->header('Cache-Control', 'no-store');
    }
}
