<?php

namespace App\Console\Commands;

use App\Http\Middleware\MetricsTokenMiddleware;
use App\Models\User;
use Illuminate\Console\Command;

class CreateMetricsToken extends Command
{
    protected $signature = 'metrics:token
        {email : A superadmin email address}
        {--days=365 : Days until the token expires}
        {--revoke : Only revoke this user\'s metrics tokens}';

    protected $description = 'Issue (or revoke) the bot token for the internal metrics endpoints';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user || ! $user->isSuperAdmin()) {
            $this->error('No superadmin with that email.');
            return self::FAILURE;
        }

        // One live token per superadmin: issuing a new one replaces the old.
        $revoked = $user->tokens()->where('name', 'metrics')->delete();

        if ($this->option('revoke')) {
            $this->info("Revoked {$revoked} metrics token(s).");
            return self::SUCCESS;
        }

        $days = (int) $this->option('days');
        if ($days < 1) {
            $this->error('--days must be at least 1.');
            return self::FAILURE;
        }

        $token = $user->createToken('metrics', [MetricsTokenMiddleware::ABILITY], now()->addDays($days));

        $this->info("Token (shown once, expires in {$days} days):");
        $this->line($token->plainTextToken);

        return self::SUCCESS;
    }
}
