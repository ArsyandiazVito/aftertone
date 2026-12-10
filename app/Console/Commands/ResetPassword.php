<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Set a new password for any account from the server (no email needed). */
class ResetPassword extends Command
{
    protected $signature = 'aftertone:reset-password {email : Email of the account}';

    protected $description = 'Set a new password for an account and sign it out everywhere';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('No user with that email.');

            return self::FAILURE;
        }

        $password = $this->secret('New password (min 8 characters)');
        $confirm = $this->secret('Confirm password');
        $validator = Validator::make(
            ['password' => $password, 'password_confirmation' => $confirm],
            ['password' => ['required', 'string', 'min:8', 'confirmed']]
        );
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user->forceFill(['password' => $password, 'remember_token' => null])->save();
        DB::table('sessions')->where('user_id', $user->id)->delete();

        $this->info("Password for {$user->email} updated; existing sessions signed out.");

        return self::SUCCESS;
    }
}
