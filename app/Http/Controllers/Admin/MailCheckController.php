<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\MailCheck;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Console → Email (the Admin): which email setup is in use, and a test email to yourself.
 * The settings themselves live in the server's .env (passwords never in the database).
 */
class MailCheckController extends Controller
{
    public function show(Request $request): View
    {
        Gate::authorize('roles.manage');

        $user = $request->user();
        assert($user instanceof User);

        return view('admin.mail-check', [
            'status' => MailCheck::status(),
            'email' => str_ends_with($user->email, '.invalid') ? '' : $user->email,
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        Gate::authorize('roles.manage');

        $data = $request->validate(['to' => ['required', 'email', 'max:255']]);
        $error = MailCheck::send($data['to']);

        activity('settings')->causedBy($request->user())->event('mail_test')
            ->withProperties(['to' => $data['to'], 'ok' => $error === null])->log('Test email '.($error === null ? 'sent' : 'failed'));

        return $error === null
            ? back()->withInput()->with('status', MailCheck::status()['works_live']
                ? 'Test email sent. Check the inbox (and the spam folder) in a minute.'
                : 'Written to the log only: email is not set up to send yet.')
            : back()->withInput()->with('error', __('The email could not be sent: :reason', ['reason' => $error]));
    }
}
