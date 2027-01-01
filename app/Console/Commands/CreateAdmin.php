<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\InteractsWithOperator;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Creates the platform's super admin: the account that activates hidden
 * businesses, curates directory categories and can open any business in the
 * panel. A production installation has none, because the demo seed never
 * runs there, so this is how the operator gets one.
 */
class CreateAdmin extends Command
{
    use InteractsWithOperator;

    protected $signature = 'nobat:admin:create
        {--email= : Sign-in e-mail; an existing account is promoted and keeps its password}
        {--name= : Name for a new account}';

    protected $description = 'Create the platform super admin, or promote an existing account';

    public function handle(): int
    {
        return $this->inEnglish(fn (): int => $this->create());
    }

    private function create(): int
    {
        $email = Str::lower($this->orAsk($this->filled('email'), 'E-mail'));
        $existing = $email !== '' ? User::query()->where('email', $email)->first() : null;
        $name = $existing !== null ? $existing->name : $this->orAsk($this->filled('name'), 'Name');

        $validator = Validator::make(['email' => $email, 'name' => $name], [
            'email' => ['required', 'string', 'email', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        }

        if ($existing !== null && $existing->isSuperAdmin()) {
            $this->components->info("{$existing->email} is already a super admin. Nothing changed.");

            return self::SUCCESS;
        }

        $password = $existing === null ? $this->oneTimePassword() : null;

        /** @var User $admin */
        $admin = DB::transaction(function () use ($existing, $email, $name, $password): User {
            $admin = $existing ?? User::query()->create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
            ]);

            $admin->assignRole(Role::findOrCreate(User::ROLE_SUPER_ADMIN, 'web'));

            return $admin;
        });

        $this->components->info($existing === null ? 'Super admin created.' : "{$admin->email} is now a super admin.");
        $this->components->twoColumnDetail('Sign-in page', route('login'));
        $this->components->twoColumnDetail('Super admin', "{$admin->name} <{$admin->email}>");
        $this->components->twoColumnDetail('Password', $password ?? 'unchanged, the account already existed');

        if ($password !== null) {
            $this->newLine();
            $this->components->warn('The password is shown only once: keep it somewhere safe and change it in Settings after signing in.');
        }

        $this->components->bulletList([
            'Next, create the first business: php artisan nobat:business:create',
        ]);

        return self::SUCCESS;
    }
}
