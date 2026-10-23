<?php

namespace EduLazaro\Wirefence\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

/**
 * An address that sent a tampered Livewire request: what gave it away the last time, how many
 * times it has been blocked and until when.
 *
 * @property string $ip
 * @property string $signal
 * @property string|null $component
 * @property string|null $target
 * @property int $strikes
 * @property \Illuminate\Support\Carbon $blocked_until
 */
class Block extends Model
{
    use Prunable;

    /** @var string */
    protected $table = 'wirefence_blocks';

    /** @var list<string> */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'strikes' => 'integer',
            'blocked_until' => 'datetime',
        ];
    }

    /**
     * Rows whose block ended more than `wirefence.keep_days` ago: an address is personal data and
     * is not kept without a reason. Null keeps them all.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        $days = config('wirefence.keep_days');

        return $days === null
            ? static::query()->whereRaw('1 = 0')
            : static::query()->where('blocked_until', '<=', now()->subDays((int) $days));
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('blocked_until', '>', now());
    }
}
