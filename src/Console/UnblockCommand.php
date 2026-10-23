<?php

namespace EduLazaro\Wirefence\Console;

use EduLazaro\Wirefence\Fence;
use Illuminate\Console\Command;

/**
 * Lets an address back in now, for when a block caught somebody it should not have.
 */
class UnblockCommand extends Command
{
    /** @var string */
    protected $signature = 'wirefence:unblock {ip : The address to let back in}';

    /** @var string */
    protected $description = 'Lift wirefence\'s block on an address';

    /**
     * @return int
     */
    public function handle(): int
    {
        $ip = (string) $this->argument('ip');

        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            $this->error("{$ip} is not an IP address.");

            return self::FAILURE;
        }

        Fence::unblock($ip)
            ? $this->info("{$ip} unblocked.")
            : $this->info("{$ip} was not blocked.");

        return self::SUCCESS;
    }
}
