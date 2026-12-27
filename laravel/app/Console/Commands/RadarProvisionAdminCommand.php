<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class RadarProvisionAdminCommand extends Command
{
    protected $signature = 'radar:provision-admin {email} {--name=Administrator} {--password=}';

    protected $description = 'Create or update a private Filament administrator';

    public function handle(): int
    {
        $password = (string) ($this->option('password') ?: Str::password(20));
        $user = User::query()->updateOrCreate(
            ['email' => (string) $this->argument('email')],
            [
                'name' => (string) $this->option('name'),
                'password' => Hash::make($password),
                'is_admin' => true,
            ],
        );

        $this->info('Administrator '.$user->email.' is ready.');
        if (! $this->option('password')) {
            $this->warn('Generated password: '.$password);
        }

        return self::SUCCESS;
    }
}
