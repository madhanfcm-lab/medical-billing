<?php

namespace App\Http\Middleware\Api;

use App\Support\CurrentBranch;
use App\Support\TenantHost;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The API twin of ResolveBranch: decides which branch this request works in, so every branch-scoped query is filtered
 * exactly as on the web. The web remembers the choice in the session; the API has none, so the client sends it on each
 * request: header "X-Branch: 3" (or "all"), or ?branch=3. Nothing sent = the person's home branch (their oldest).
 * A branch the person cannot work in is refused (403), never silently replaced.
 */
class ResolveApiBranch
{
    public function __construct(private readonly CurrentBranch $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (($host = app(TenantHost::class)->organization()) && $user->organization_id !== $host->id) {
            abort(403, 'This address belongs to another clinic.');
        }
        abort_if($user->organization_id === null, 403, 'Your login is not linked to a clinic. Contact support.');

        $branches = $user->accessibleBranches();
        abort_if($branches->isEmpty(), 403, 'No branch is assigned to your login. Ask the administrator to give you a branch.');

        $home = $branches->sortBy('id')->first();
        $choice = $request->header('X-Branch', $request->query('branch'));

        if ($choice === null || $choice === '') {
            $branch = $home;
        } elseif (is_string($choice) && strtolower($choice) === 'all') {
            abort_if($branches->count() < 2, 403, 'You only work in one branch.');
            $branch = null;
        } elseif (is_string($choice) && ctype_digit($choice)) {
            $branch = $branches->firstWhere('id', (int) $choice);
            abort_if($branch === null, 403, 'You do not have access to that branch.');
        } else {
            throw ValidationException::withMessages(['branch' => 'The branch must be a branch id or "all".']);
        }

        $this->current->set($branch, $home);

        return $next($request);
    }

    /** Nothing after the response (jobs, the test that made the request) should inherit this request's branch. */
    public function terminate(Request $request, Response $response): void
    {
        $this->current->clear();
    }
}
