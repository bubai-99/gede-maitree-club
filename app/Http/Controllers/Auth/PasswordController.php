<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/**
 * Change password (member app: Family & profile; console: the name in the sidebar). Needs the
 * current password; afterwards every other device signed in to the account is signed out.
 */
class PasswordController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        assert($user instanceof User);

        $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8), 'different:current_password'],
        ], [
            'current_password.current_password' => __('The current password is not right.'),
        ]);

        $user->forceFill(['password' => Hash::make($request->string('password')->toString())])->save();

        Auth::logoutOtherDevices($request->string('password')->toString());
        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
        }

        activity('auth')->performedOn($user)->causedBy($user)->event('password')->log('Password changed');

        return back()->with('status', 'Password changed. Other phones signed in to this account are signed out.');
    }
}
