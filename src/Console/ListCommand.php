<?php

namespace EduLazaro\Wirefence\Console;

use EduLazaro\Wirefence\Models\Block;
use Illuminate\Console\Command;

/**
 * The addresses blocked right now, the latest first.
 */
class ListCommand extends Command
{
    /** @var string */
    protected $signature = 'wirefence:list {--all : Also the blocks that have ended}';

    /** @var string */
    protected $description = 'List the addresses wirefence has blocked';

    /**
     * @return int
     */
    public function handle(): int
    {
        $blocks = Block::query()
            ->when(! $this->option('all'), fn ($query) => $query->active())
            ->orderByDesc('updated_at')
            ->get();

        if ($blocks->isEmpty()) {
            $this->info($this->option('all') ? 'No address has been blocked.' : 'No address is blocked right now.');

            return self::SUCCESS;
        }

        $this->table(
            ['IP', 'Signal', 'Component', 'Target', 'Strikes', 'Blocked until'],
            $blocks->map(fn (Block $block) => [
                $block->ip, $block->signal, $block->component, $block->target, $block->strikes,
                $block->blocked_until->toDateTimeString(),
            ])->all(),
        );

        return self::SUCCESS;
    }
}
