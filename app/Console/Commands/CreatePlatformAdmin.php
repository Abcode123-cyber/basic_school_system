<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;

class CreatePlatformAdmin extends Command
{
    protected $signature = 'platform:create-admin {email} {name?} {--password= : Avoid this on shared machines; you will be prompted if omitted}';

    protected $description = 'Create (or promote) a platform administrator who can create and suspend schools';

    public function handle(): int
    {
        $email = $this->argument('email');
        $user = User::where('email', $email)->first();
        $password = $this->option('password');

        if (! $user) {
            $name = $this->argument('name') ?: $this->ask('Full name');
            $password ??= password('Password (10+ characters, letters and numbers)');
            $v = Validator::make(['password' => $password, 'email' => $email, 'name' => $name], [
                'name' => ['required'], 'email' => ['required', 'email'], 'password' => [Password::min(10)->letters()->numbers()],
            ]);
            if ($v->fails()) {
                $this->error(implode("\n", $v->errors()->all()));

                return self::FAILURE;
            }
            $user = new User(['name' => $name, 'email' => $email, 'password' => $password]);
        }
        $user->is_platform_admin = true;
        $user->platform_role = 'owner';
        $user->status = 'active';
        $user->save();
        $this->info("{$user->email} is now a platform owner.");

        return self::SUCCESS;
    }
}
