<?php

namespace App\Console\Commands;

use App\Concerns\ProfileValidationRules;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

#[Signature('app:create-owner {name : Nama pemilik} {email : Email untuk login}')]
#[Description('Create the first owner account, since self-registration is turned off')]
class CreateOwner extends Command
{
    use ProfileValidationRules;

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = Str::lower((string) $this->argument('email'));

        $identity = Validator::make(
            ['name' => $this->argument('name'), 'email' => $email],
            $this->profileRules(),
        );

        if ($identity->fails()) {
            $this->reportErrors($identity->errors()->all());

            return self::FAILURE;
        }

        $password = (string) $this->secret('Kata sandi');

        $passwordCheck = Validator::make(
            ['password' => $password],
            ['password' => ['required', 'string', Password::default()]],
        );

        if ($passwordCheck->fails()) {
            $this->reportErrors($passwordCheck->errors()->all());

            return self::FAILURE;
        }

        User::query()->create([
            'name' => $this->argument('name'),
            'email' => $email,
            'password' => $password,
            'role' => UserRole::Owner,
            'is_active' => true,
        ]);

        $this->info("Akun pemilik {$email} berhasil dibuat.");

        return self::SUCCESS;
    }

    /**
     * Print each validation message on its own line.
     *
     * @param  array<int, string>  $messages
     */
    private function reportErrors(array $messages): void
    {
        foreach ($messages as $message) {
            $this->error($message);
        }
    }
}
