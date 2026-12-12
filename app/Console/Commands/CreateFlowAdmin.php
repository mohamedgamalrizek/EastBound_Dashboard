<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateFlowAdmin extends Command
{
    protected $signature = 'flow:create-admin {email} {--name=General Manager}';

    protected $description = 'Create a FLOW general manager with a securely prompted password';

    public function handle(): int
    {
        $data = ['email' => strtolower($this->argument('email')), 'name' => $this->option('name'), 'password' => $this->secret('Password (at least 12 characters)')];
        $validator = Validator::make($data, ['email' => 'required|email|max:255|unique:users', 'name' => 'required|string|max:255', 'password' => 'required|string|min:12|max:255']);
        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }
        $user = new User;
        $user->forceFill([...$data, 'role' => 'gm', 'active' => true, 'email_verified_at' => now()])->save();
        $this->info('General manager created.');

        return self::SUCCESS;
    }
}
