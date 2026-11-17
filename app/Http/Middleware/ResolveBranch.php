<?php

namespace App\Http\Middleware;

use App\Support\CurrentBranch;
use App\Support\TenantHost;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Decides which branch this request works in: the one chosen in the top-bar switcher (kept in the session) if the
 * person may use it, otherwise their first branch. From here on every branch-scoped query is filtered by it.
 */
class ResolveBranch
{
    public const SESSION_KEY = 'branch_id';

    public function __construct(private readonly CurrentBranch $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // The platform owner works in the platform panel, not inside any customer's clinic.
        if ($user->is_super_admin) {
            return redirect()->route('platform.organizations.index');
        }
        if (($host = app(TenantHost::class)->organization()) && $user->organization_id !== $host->id) {
            abort(403, 'This address belongs to another clinic.');
        }
        abort_if($user->organization_id === null, 403, 'Your login is not linked to a clinic. Contact support.');

        $branches = $user->accessibleBranches();

        abort_if($branches->isEmpty(), 403, 'No branch is assigned to your login. Ask the administrator to give you a branch.');

        $home = $branches->sortBy('id')->first();   // the oldest branch they may use is where they start
        $chosen = $request->session()->get(self::SESSION_KEY);

        $branch = $chosen === 'all' && $branches->count() > 1
            ? null
            : ($branches->firstWhere('id', (int) $chosen) ?? $home);

        $this->current->set($branch, $home);

        View::share('branchSwitcher', ['branches' => $branches, 'current' => $branch, 'all' => $branch === null]);

        return $next($request);
    }

    /** Nothing after the response (jobs, the test that made the request) should inherit this request's branch. */
    public function terminate(Request $request, Response $response): void
    {
        $this->current->clear();
    }
}
