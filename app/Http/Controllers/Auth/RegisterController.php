<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\MediaAsset;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

class RegisterController extends Controller
{
    public static function open(): bool
    {
        return SiteSetting::flag('allow_registration', (bool) config('aftertone.allow_registration'));
    }

    public function show()
    {
        return view('auth.register', [
            'bg' => MediaAsset::background('register'),
            'open' => self::open(),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless(self::open(), 403, 'Registration is currently closed.');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'terms' => ['accepted'],
        ], [
            'email.unique' => 'An account with this email already exists.',
            'terms.accepted' => 'Please accept the listening terms to continue.',
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]);

        // Hosting without SSH: the first account may become admin when no admin exists yet.
        // Disable with AFTERTONE_FIRST_USER_ADMIN=false and use `php artisan aftertone:make-admin`.
        if (config('aftertone.first_user_admin') && ! User::where('role', 'admin')->exists() && User::count() === 1) {
            $user->forceFill(['role' => 'admin', 'email_verified_at' => now()])->save();
        }

        Auth::login($user);
        $request->session()->regenerate();

        if (config('aftertone.require_email_verification') && ! $user->hasVerifiedEmail()) {
            try {
                $user->sendEmailVerificationNotification();
            } catch (\Throwable $e) {
                report($e);
                session()->flash('status', 'Account created, but the verification email could not be sent. Ask the administrator to check mail settings.');
            }

            return redirect()->route('verification.notice');
        }

        return redirect()->route('home')->with('status', 'Welcome to AFTERTONE, '.$user->name.'.');
    }
}
