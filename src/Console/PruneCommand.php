<?php

namespace Dong\FreeEmailAuth\Console;

use Dong\FreeEmailAuth\Models\LoginCode;
use Dong\FreeEmailAuth\Models\TrustedIp;
use Illuminate\Console\Command;

class PruneCommand extends Command
{
    protected $signature = 'free-email-auth:prune';

    protected $description = 'Delete expired login codes and expired trusted IP addresses';

    public function handle(): int
    {
        $codes = LoginCode::query()
            ->where(fn ($q) => $q->where('expires_at', '<', now())->orWhereNotNull('used_at'))
            ->delete();

        $ips = TrustedIp::query()->where('trusted_until', '<', now())->delete();

        $this->info("Deleted {$codes} login codes and {$ips} trusted IP addresses.");

        return self::SUCCESS;
    }
}
