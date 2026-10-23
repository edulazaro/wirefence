<?php

namespace EduLazaro\Wirefence\Events;

use EduLazaro\Wirefence\Signal;
use Illuminate\Support\Carbon;

/**
 * An address has just been blocked: listen to it to be told, by mail, Slack or anything else.
 */
class ClientBlocked
{
    /**
     * @param  string  $ip
     * @param  Signal  $signal  What gave it away.
     * @param  string|null  $component  The Livewire component it targeted.
     * @param  string|null  $target  The property or method it targeted.
     * @param  Carbon  $until
     * @param  int  $strikes  How many times this address has been blocked, this one included.
     */
    public function __construct(
        public readonly string $ip,
        public readonly Signal $signal,
        public readonly ?string $component,
        public readonly ?string $target,
        public readonly Carbon $until,
        public readonly int $strikes,
    ) {}
}
