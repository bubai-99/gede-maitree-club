<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Auth\MemberLoginController;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Committee console: only committee members with a committee role.
 */
class EnsureCommittee
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return redirect()->guest(route('admin.login'));
        }

        // Signed in to the member app (both apps share one sign-in): offer the committee sign-in
        // instead of a bare "Forbidden".
        // Signed in with a one-time code (member app) counts as not signed in to the console:
        // a stolen SMS code must never open the books.
        if (! $user->isCommitteeMember() || $request->session()->get(MemberLoginController::BY_CODE) === true) {
            // Opening a page: show the committee sign-in. A form post or the scanner's JSON: refuse.
            abort_unless($request->isMethod('GET') && ! $request->expectsJson(), 403);

            return redirect()->route('admin.login');
        }

        return $next($request);
    }
}
