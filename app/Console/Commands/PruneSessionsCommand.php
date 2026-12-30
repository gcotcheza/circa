<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Every hour, so that it does not depend on traffic. See docs/rationale-app.md § "Signing in". */
final class PruneSessionsCommand extends Command
{
    protected $signature = 'sessions:prune';

    protected $description = 'Delete expired sessions';

    public function handle(): int
    {
        $deleted = DB::table(config()->string('session.table'))
            ->where('last_activity', '<=', CarbonImmutable::now()->subMinutes(config()->integer('session.lifetime'))->getTimestamp())
            ->delete();

        $this->line(sprintf('%d expired session(s) deleted.', $deleted));

        return self::SUCCESS;
    }
}
