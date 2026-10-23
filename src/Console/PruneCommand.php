<?php

namespace EduLazaro\Wirefence\Console;

use EduLazaro\Wirefence\Models\Block;
use Illuminate\Console\Command;

/**
 * Deletes the rows whose block ended more than `keep_days` ago. Scheduled daily by the package;
 * by hand where no scheduler runs.
 */
class PruneCommand extends Command
{
    /** @var string */
    protected $signature = 'wirefence:prune';

    /** @var string */
    protected $description = 'Delete wirefence\'s records of blocks that ended long ago';

    /**
     * @return int
     */
    public function handle(): int
    {
        if (config('wirefence.keep_days') === null) {
            $this->info('wirefence.keep_days is null: every record is kept.');

            return self::SUCCESS;
        }

        return $this->call('model:prune', ['--model' => [Block::class]]);
    }
}
