<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\MailTestMail;
use App\Services\AuditService;
use App\Support\MailSetup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The Admin's mail test (online registration R3): shows how mail is set up (from .env; never the
 * user name or password) and sends one test e-mail to an address the Admin types, only when mail
 * is really set up. Limited to 5 a minute, audited with the address masked.
 */
class MailTestController extends Controller
{
    public function show()
    {
        return view('admin.mail-test', ['mail' => MailSetup::summary()]);
    }

    public function send(Request $request, AuditService $audit)
    {
        // Sent from System Settings › Email: go back to that section.
        if ($request->boolean('from_settings')) {
            session()->flash('settings_tab', 'email');
        }
        $data = $request->validate(['to' => ['required', 'email:rfc', 'max:255']], [], ['to' => 'address']);

        if (! MailSetup::configured()) {
            return back()->withInput()->with('warning', "Email isn't set up yet, so no test was sent. Set MAIL_MAILER=smtp and the MAIL_ settings in the server's .env, then try again.");
        }

        $key = 'mail-test:'.$request->user()->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withInput()->with('warning', 'Five tests a minute at most. Please wait a moment.');
        }
        RateLimiter::hit($key, 60);

        $masked = preg_replace('/(?<=.).(?=[^@]*@)/u', '•', $data['to']);
        try {
            Mail::to($data['to'])->send(new MailTestMail($request->user()->name));
        } catch (\Throwable $e) {
            $audit->log($request->user(), 'Mail test failed', 'User', $request->user()->id, ['to' => $masked, 'error' => class_basename($e)]);

            return back()->withInput()->with('warning', 'The mail server refused the test: '.mb_strimwidth($e->getMessage(), 0, 200, '…').' Check the MAIL_ settings in .env.');
        }
        $audit->log($request->user(), 'Sent mail test', 'User', $request->user()->id, ['to' => $masked]);

        return back()->with('status', "Test e-mail sent to {$data['to']}. If it doesn't arrive in a few minutes, check the spam folder and the MAIL_ settings.");
    }
}
