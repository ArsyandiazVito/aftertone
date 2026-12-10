<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class MakeAdmin extends Command
{
    protected $signature = 'aftertone:make-admin
        {--email= : Email address}
        {--name= : Display name}
        {--promote : Promote an existing account instead of creating one}';

    protected $description = 'Create the first AFTERTONE administrator (or promote an existing user)';

    public function handle(): int
    {
        $email = $this->option('email') ?: $this->ask('Admin email');

        if ($this->option('promote')) {
            $user = User::where('email', $email)->first();
            if (! $user) {
                $this->error("No user with email {$email}.");

                return self::FAILURE;
            }
            $user->forceFill(['role' => 'admin', 'suspended_at' => null])->save();
            $this->info("{$email} is now an administrator.");

            return self::SUCCESS;
        }

        $name = $this->option('name') ?: $this->ask('Display name', 'Admin');
        $password = $this->secret('Password (min 8 characters)');
        $confirm = $this->secret('Confirm password');

        $validator = Validator::make(
            ['email' => $email, 'name' => $name, 'password' => $password, 'password_confirmation' => $confirm],
            [
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'name' => ['required', 'string', 'max:80'],
                'password' => ['required', 'string', 'min:8', 'confirmed'],
            ]
        );
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user = new User(['name' => $name, 'email' => $email, 'password' => $password]);
        $user->forceFill(['role' => 'admin', 'email_verified_at' => now()])->save();

        $this->info("Administrator {$email} created. Sign in and open /admin.");

        return self::SUCCESS;
    }
}
