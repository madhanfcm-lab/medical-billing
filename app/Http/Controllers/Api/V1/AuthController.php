<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\LoginRequest;
use App\Http\Resources\Api\UserResource;
use App\Models\Organization;
use App\Models\User;
use App\Services\ApiTokenService;
use App\Support\CurrentBranch;
use App\Support\TenantHost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends ApiController
{
    /** A real bcrypt hash, checked when the e-mail is unknown so that "no such person" and "wrong password" take the same time. */
    private const DECOY = '$2y$12$F4Zvcu3j3PsFtxV5UN6FzeeZh2NjiQ/TQj.flbAE4vb4cEj3u6eIu';

    public function __construct(private readonly ApiTokenService $tokens) {}

    /** The only unauthenticated endpoint. Throttled harder than the rest (route middleware "throttle:api-login"). */
    public function login(LoginRequest $request): JsonResponse
    {
        app(CurrentBranch::class)->clear();   // looking a person up by e-mail must not be filtered by anyone's clinic

        $user = User::query()->where('email', $request->validated('email'))->first();
        $passwordOk = Hash::check($request->validated('password'), $user?->password ?? self::DECOY);

        // On a clinic's own address only that clinic's people may sign in (the platform owner is refused: no API for the platform panel).
        $host = app(TenantHost::class)->organization();

        if (! $user || ! $passwordOk || ($host && $user->organization_id !== $host->id)) {
            return response()->json(['message' => 'These credentials do not match our records.'], 401);
        }
        if ($reason = $this->tokens->denial($user)) {
            return response()->json(['message' => $reason], 403);
        }

        [$token, $plain] = $this->tokens->issue(
            $user, $request->validated('device_name') ?: 'API client', $request->validated('abilities') ?: null, $request->ip(),
        );
        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        return response()->json([
            'data' => [
                'token' => $plain,   // shown once: only its hash is stored
                'token_type' => 'Bearer',
                'expires_at' => $token->expires_at->toIso8601String(),
                'abilities' => $token->abilities,
                'user' => (new UserResource($user))->resolve(),
                'branches' => $this->branches($user),
            ],
            'message' => 'Signed in.',
        ], 201);
    }

    /** Who am I, what may I do, where do I work, and is the clinic read-only. */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $org = Organization::query()->find($user->organization_id);
        $current = app(CurrentBranch::class);
        $state = $org?->subscriptionState();
        $token = $request->attributes->get('api_token');

        return response()->json(['data' => [
            'user' => (new UserResource($user))->resolve(),
            'clinic' => ['name' => $org?->name],
            'branches' => $this->branches($user),
            'current_branch' => $current->isAll() ? 'all' : ['id' => $current->model()?->id, 'name' => $current->model()?->name],
            'subscription' => [
                'state' => $state, 'read_only' => $state === 'readonly',
                'covered_until' => $org?->coveredUntil()?->toDateString(),
            ],
            'current_token' => ['name' => $token->name, 'abilities' => $token->abilities, 'expires_at' => $token->expires_at?->toIso8601String(), 'last_used_at' => $token->last_used_at?->toIso8601String()],
        ]]);
    }

    /** Revoke the token that made this request. */
    public function logout(Request $request): JsonResponse
    {
        $this->tokens->revoke($request->attributes->get('api_token'));

        return response()->json(['message' => 'Signed out.']);
    }

    /** Revoke every token of this person (all their devices). */
    public function logoutAll(Request $request): JsonResponse
    {
        $count = $this->tokens->revokeAll($request->user());

        return response()->json(['message' => 'Signed out of all devices.', 'meta' => ['revoked' => $count]]);
    }

    /** @return list<array{id: int, name: string, code: string|null}> */
    private function branches(User $user): array
    {
        return $user->accessibleBranches()->map(fn ($b) => ['id' => $b->id, 'name' => $b->name, 'code' => $b->code])->values()->all();
    }
}
