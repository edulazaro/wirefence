<?php

namespace EduLazaro\Wirefence\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The answer to a tampered request: an HTTP error, so Laravel renders it with the configured
 * status and never reports it, which keeps the log for the application's own failures.
 */
class TamperedRequest extends HttpException
{
    /**
     * @param  string  $message
     */
    public function __construct(string $message = 'Tampered Livewire request.')
    {
        parent::__construct((int) config('wirefence.status', 400), $message);
    }
}
