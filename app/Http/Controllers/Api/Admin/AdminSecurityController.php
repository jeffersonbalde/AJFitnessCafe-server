<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class AdminSecurityController extends Controller
{
    public function sessions(Request $request): JsonResponse
    {
        $user = $request->user();
        $currentToken = $user?->currentAccessToken();

        $rows = PersonalAccessToken::query()
            ->where('tokenable_type', get_class($user))
            ->where('tokenable_id', $user?->id)
            ->orderByDesc('last_used_at')
            ->orderByDesc('created_at')
            ->get()
            ->map(function (PersonalAccessToken $t) use ($currentToken) {
                return [
                    'id' => $t->id,
                    'name' => $t->name,
                    'abilities' => $t->abilities,
                    'last_used_at' => $t->last_used_at?->toIso8601String(),
                    'created_at' => $t->created_at?->toIso8601String(),
                    'is_current' => $currentToken !== null && $t->id === $currentToken->id,
                ];
            })
            ->values();

        return response()->json(['data' => $rows]);
    }

    public function revokeOtherSessions(Request $request, AuditLogger $audit): JsonResponse
    {
        $user = $request->user();
        $currentToken = $user?->currentAccessToken();

        $deleted = PersonalAccessToken::query()
            ->where('tokenable_type', get_class($user))
            ->where('tokenable_id', $user?->id)
            ->when($currentToken !== null, fn ($q) => $q->where('id', '!=', $currentToken->id))
            ->delete();

        $audit->log(
            action: 'admin.security.sessions.revoke_others',
            targetType: 'user',
            targetId: $user?->id,
            meta: ['deleted_count' => $deleted],
            request: $request,
        );

        return response()->json(['message' => 'Other sessions revoked.', 'deleted_count' => $deleted]);
    }

    public function revokeSession(Request $request, int $tokenId, AuditLogger $audit): JsonResponse
    {
        $user = $request->user();
        $currentToken = $user?->currentAccessToken();
        if ($currentToken !== null && $currentToken->id === $tokenId) {
            return response()->json(['message' => 'Use logout to revoke the current session.'], 422);
        }

        $deleted = PersonalAccessToken::query()
            ->where('id', $tokenId)
            ->where('tokenable_type', get_class($user))
            ->where('tokenable_id', $user?->id)
            ->delete();

        if ($deleted === 0) {
            return response()->json(['message' => 'Session not found.'], 404);
        }

        $audit->log(
            action: 'admin.security.sessions.revoke_one',
            targetType: 'token',
            targetId: $tokenId,
            request: $request,
        );

        return response()->json(['message' => 'Session revoked.']);
    }
}

