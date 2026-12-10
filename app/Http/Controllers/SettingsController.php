<?php

namespace App\Http\Controllers;

use App\Models\UserSetting;
use App\Services\ArtworkStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class SettingsController extends Controller
{
    public function index(Request $request)
    {
        return view('pages.settings', [
            'user' => $request->user(),
            'prefs' => $request->user()->prefs(),
            'accents' => UserSetting::ACCENTS,
            'listenCount' => $request->user()->listens()->count(),
        ]);
    }

    public function profile(Request $request, ArtworkStore $artwork)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'avatar' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_avatar' => ['nullable', 'boolean'],
        ]);

        $user->name = $data['name'];
        if ($user->email !== $data['email']) {
            $user->email = $data['email'];
            $user->email_verified_at = null;
        }
        if ($request->boolean('remove_avatar')) {
            $user->avatar_path = null;
        }
        if ($request->hasFile('avatar')) {
            $stored = $artwork->storeFile($request->file('avatar')->getRealPath(), 'avatars', 400);
            if (! $stored) {
                return back()->withErrors(['avatar' => 'That image could not be read.']);
            }
            $user->avatar_path = $stored;
        }
        $user->save();

        if (! $user->hasVerifiedEmail() && config('aftertone.require_email_verification')) {
            try {
                $user->sendEmailVerificationNotification();
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return redirect()->route('settings')->with('status', 'Profile saved.');
    }

    public function password(Request $request)
    {
        $data = $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);
        $request->user()->update(['password' => $data['password']]);

        return redirect()->route('settings')->with('status', 'Password changed.');
    }

    public function preferences(Request $request)
    {
        $request->validate([
            'theme' => ['nullable', Rule::in(['obsidian', 'oled'])],
            'accent' => ['nullable', Rule::in(array_keys(UserSetting::ACCENTS))],
            'motion' => ['nullable', Rule::in(['full', 'reduced'])],
            'default_volume' => ['nullable', 'integer', 'between:0,100'],
        ]);
        $values = $request->only(['theme', 'accent', 'default_volume']);
        $values['motion'] = $request->input('motion') === 'reduced' ? 'reduced' : 'full';
        foreach (['bg_video', 'visualizer', 'autoplay_next', 'history_paused'] as $flag) {
            $values[$flag] = $request->boolean($flag);
        }
        $request->user()->updatePrefs($values);

        return redirect()->route('settings')->with('status', 'Preferences saved.');
    }

    public function clearHistory(Request $request)
    {
        $user = $request->user();
        $user->listens()->delete();
        $user->searchHistories()->delete();

        return redirect()->route('settings')->with('status', 'Listening and search history cleared.');
    }

    public function destroy(Request $request)
    {
        $request->validateWithBag('deletion', [
            'password' => ['required', 'current_password'],
            'confirm' => ['required', Rule::in(['DELETE'])],
        ], ['confirm.in' => 'Type DELETE to confirm.']);

        $user = $request->user();
        Auth::logout();
        $user->delete();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Your account and all its data were deleted.');
    }
}
