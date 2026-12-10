<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\MediaAsset;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;

class VerificationController extends Controller
{
    public function notice(Request $request)
    {
        if ($request->user()->hasVerifiedEmail() || ! config('aftertone.require_email_verification')) {
            return redirect()->route('home');
        }

        return view('auth.verify-email', ['bg' => MediaAsset::background('register')]);
    }

    public function verify(EmailVerificationRequest $request)
    {
        $request->fulfill();

        return redirect()->route('home')->with('status', 'Email verified. Welcome to AFTERTONE.');
    }

    public function send(Request $request)
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('home');
        }

        try {
            $request->user()->sendEmailVerificationNotification();
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['email' => 'The email could not be sent. Please contact the administrator.']);
        }

        return back()->with('status', 'A fresh verification link has been sent.');
    }
}
