<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateAdmin extends Command
{
    protected $signature = 'shopping:create-admin {account : Sign-in account} {--name= : Display name, defaults to the account}';

    protected $description = 'Create an administrator; the password is only asked for interactively.';

    public function handle(AuditLogService $auditLogService): int
    {
        $data = [
            'account' => $this->argument('account'),
            'name' => $this->option('name') ?: $this->argument('account'),
            'password' => $this->secret('Password (at least 10 characters, with letters and numbers)'),
            'password_confirmation' => $this->secret('Confirm password'),
        ];
        app()->setLocale('en');
        $validator = Validator::make($data, [
            'account' => ['required', 'string', 'max:64', 'alpha_dash', 'unique:users,account'],
            'name' => ['required', 'string', 'max:80'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $admin = User::create($validator->validated() + ['role' => 'admin', 'status' => 'active']);
        $auditLogService->writeLog('admin.created', $admin, ['account' => $admin->account]);
        $this->info("Administrator {$admin->account} created.");

        return self::SUCCESS;
    }
}
