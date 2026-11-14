<?php

namespace EduLazaro\Wirefence;

use EduLazaro\Wirefence\Events\ClientBlocked;
use EduLazaro\Wirefence\Exceptions\TamperedRequest;
use EduLazaro\Wirefence\Models\Block;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Tells tampered Livewire requests apart, counts them by address and blocks the address.
 *
 * The cache answers "is this address blocked" on every request, so a visitor who is not costs a
 * cache miss and nothing else; the `wirefence_blocks` table is the record behind it, for listing,
 * unblocking and history. Losing the cache only lets a blocked bot try once more, which blocks it
 * again.
 */
class Fence
{
    /** Builtin types a form can only fill with a scalar: an array or object sent there is forged. */
    private const SCALAR_TYPES = ['string', 'int', 'float', 'bool', 'false', 'true', 'null'];

    /** The calls Livewire's frontend makes to upload a file, all methods of `WithFileUploads`. */
    private const UPLOAD_CALLS = ['_startUpload', '_finishUpload', '_uploadErrored', '_removeUpload'];

    /** Livewire's routes that take an uploaded file and show its preview, by name: Livewire 4 builds their paths. */
    public const UPLOAD_ROUTES = ['livewire.upload-file', 'livewire.preview-file'];

    /**
     * Livewire's `update` hook, run before Livewire's own listeners and before anything is
     * assigned. A page can only send updates to the component's public properties, never to a
     * locked one, and never an array or object to a property typed only with scalars (inputs
     * send text; checkboxes and multiple selects send arrays only to array properties). Anything
     * else is forged.
     *
     * Checked here and not in Livewire's exceptions: Livewire 4 renders and silences those itself
     * in production (419), so they never reach the application's handler, and Livewire 3 lets the
     * TypeError reach the log as a 500.
     *
     * @param  object  $component
     * @param  string  $path  The property, or a dotted path into it.
     * @param  mixed  $value
     * @return void
     *
     * @throws TamperedRequest
     */
    public static function inspectUpdate(object $component, string $path, mixed $value): void
    {
        if (! config('wirefence.enabled')) {
            return;
        }

        $name = explode('.', $path, 2)[0];
        $property = self::publicProperty($component, $name);

        if ($property === null) {
            self::refuse(Signal::UnknownProperty, $component, $name);
        }

        if ($property->getAttributes(\Livewire\Attributes\Locked::class) !== []) {
            self::refuse(Signal::LockedProperty, $component, $name);
        }

        if ($name === $path && (is_array($value) || is_object($value)) && self::onlyScalars($property->getType())) {
            self::refuse(Signal::TypeMismatch, $component, $name);
        }
    }

    /**
     * Livewire's `call` hook, before any method runs. A page only calls the component's own public
     * methods and Livewire's internal ones, which all start with `$` or `_` (`$refresh`, `$set`,
     * `__dispatch`...): any other name the component lacks is forged. The upload calls are judged
     * apart, since they are internal only on a component that takes files.
     *
     * @param  object  $component
     * @param  string  $method
     * @return void
     *
     * @throws TamperedRequest
     * @throws NotFoundHttpException
     */
    public static function inspectCall(object $component, string $method): void
    {
        if (! config('wirefence.enabled')) {
            return;
        }

        if (in_array($method, self::UPLOAD_CALLS, true)) {
            self::inspectUpload($component, $method);

            return;
        }

        if ($method === '' || str_starts_with($method, '$') || str_starts_with($method, '_') || str_contains($method, '.')) {
            return;
        }

        if (! method_exists($component, $method) || ! (new \ReflectionMethod($component, $method))->isPublic()) {
            self::refuse(Signal::UnknownMethod, $component, $method);
        }
    }

    /**
     * An upload call. With `uploads` off the application takes no files, so every one is a probe,
     * answered with a 404 as if Livewire had no uploads. With it on, these methods exist only on a
     * component using `WithFileUploads`, and a page sends them to no other: Livewire would answer
     * that one with a 500 in the log.
     *
     * @param  object  $component
     * @param  string  $method
     * @return void
     *
     * @throws TamperedRequest
     * @throws NotFoundHttpException
     */
    private static function inspectUpload(object $component, string $method): void
    {
        if (! config('wirefence.uploads', true)) {
            self::strike(Signal::UploadProbe, self::componentName($component), $method);

            throw new NotFoundHttpException;
        }

        if (! method_exists($component, $method)) {
            self::refuse(Signal::UploadProbe, $component, $method);
        }
    }

    /**
     * Livewire's upload and preview routes when the application takes no files: a 404, as if they
     * did not exist. Not a strike, since nothing about a request to them is forged.
     *
     * @param  string|null  $route  The matched route's name.
     * @return void
     *
     * @throws NotFoundHttpException
     */
    public static function inspectRoute(?string $route): void
    {
        if (config('wirefence.enabled') && ! config('wirefence.uploads', true) && in_array($route, self::UPLOAD_ROUTES, true)) {
            throw new NotFoundHttpException;
        }
    }

    /**
     * A strike for the signal, then the tampered request is answered.
     *
     * @param  Signal  $signal
     * @param  object  $component
     * @param  string  $target
     * @return never
     *
     * @throws TamperedRequest
     */
    private static function refuse(Signal $signal, object $component, string $target): never
    {
        self::strike($signal, self::componentName($component), $target);

        throw new TamperedRequest;
    }

    /**
     * The component's public, non-static property of that name, or null: the only ones Livewire
     * lets a request update.
     *
     * @param  object  $component
     * @param  string  $name
     * @return \ReflectionProperty|null
     */
    private static function publicProperty(object $component, string $name): ?\ReflectionProperty
    {
        if ($name === '' || ! property_exists($component, $name)) {
            return null;
        }

        $property = new \ReflectionProperty($component, $name);

        return $property->isPublic() && ! $property->isStatic() ? $property : null;
    }

    /**
     * One more strike for the request's address on this signal, blocking it once the signal's
     * threshold is reached within the window. Writes one warning line either way.
     *
     * @param  Signal  $signal
     * @param  string|null  $component
     * @param  string|null  $target  The property or method.
     * @param  Request|null  $request
     * @return bool Whether the address is now blocked.
     */
    public static function strike(Signal $signal, ?string $component = null, ?string $target = null, ?Request $request = null): bool
    {
        $request ??= request();
        $ip = self::ip($request);
        $threshold = $signal->threshold();

        $context = ['ip' => $ip, 'signal' => $signal->value, 'component' => $component, 'target' => $target];

        if ($threshold < 1) {
            return false;
        }

        if (self::protects($ip)) {
            self::log()->warning('wirefence: tampered Livewire request from an address it never blocks (private, allowed or Cloudflare): check that the application sees its visitors\' real address.', $context);

            return false;
        }

        $key = "wirefence:strikes:{$signal->value}:{$ip}";
        self::cache()->add($key, 0, now()->addMinutes((int) config('wirefence.window_minutes', 10)));
        $count = (int) self::cache()->increment($key);

        self::log()->warning('wirefence: tampered Livewire request.', $context + ['count' => $count, 'threshold' => $threshold]);

        if ($count < $threshold) {
            return false;
        }

        self::cache()->forget($key);
        self::block($ip, $signal, $component, $target);

        return true;
    }

    /**
     * Blocks an address until `block_minutes` from now: in the cache, which every request reads,
     * and in the table, which keeps the record. A table that cannot be written (not migrated
     * yet) still leaves the block in the cache.
     *
     * @param  string  $ip
     * @param  Signal  $signal
     * @param  string|null  $component
     * @param  string|null  $target
     * @return Carbon Until when.
     */
    public static function block(string $ip, Signal $signal, ?string $component = null, ?string $target = null): Carbon
    {
        $until = now()->addMinutes((int) config('wirefence.block_minutes', 1440));

        self::cache()->put(self::blockKey($ip), $until->getTimestamp(), $until);

        $strikes = rescue(function () use ($ip, $signal, $component, $target, $until) {
            $block = Block::query()->firstOrNew(['ip' => $ip]);
            $block->fill(['signal' => $signal->value, 'component' => $component, 'target' => $target, 'blocked_until' => $until]);
            $block->strikes = $block->exists ? $block->strikes + 1 : 1;
            $block->save();

            return $block->strikes;
        }, 1);

        self::log()->warning('wirefence: address blocked.', [
            'ip' => $ip, 'signal' => $signal->value, 'until' => $until->toIso8601String(), 'strikes' => $strikes,
        ]);

        event(new ClientBlocked($ip, $signal, $component, $target, $until, $strikes));

        return $until;
    }

    /**
     * @param  string  $ip
     * @return bool
     */
    public static function isBlocked(string $ip): bool
    {
        return self::cache()->has(self::blockKey($ip));
    }

    /**
     * Lifts a block now, from the cache and the table, and clears the address's strikes. The row
     * stays, as the record of what happened.
     *
     * @param  string  $ip
     * @return bool Whether it was blocked.
     */
    public static function unblock(string $ip): bool
    {
        $wasBlocked = self::isBlocked($ip);

        self::cache()->forget(self::blockKey($ip));

        foreach (Signal::cases() as $signal) {
            self::cache()->forget("wirefence:strikes:{$signal->value}:{$ip}");
        }

        $rows = Block::query()->where('ip', $ip)->active()->update(['blocked_until' => now()]);

        return $wasBlocked || $rows > 0;
    }

    /**
     * The visitor's address: Laravel's, which already honours the trusted proxies, or, with the
     * Cloudflare option on and the request coming from one of its ranges, its CF-Connecting-IP.
     *
     * @param  Request  $request
     * @return string
     */
    public static function ip(Request $request): string
    {
        $ip = (string) $request->ip();
        $forwarded = (string) $request->headers->get('CF-Connecting-IP', '');

        if (config('wirefence.cloudflare.enabled')
            && $forwarded !== ''
            && filter_var($forwarded, FILTER_VALIDATE_IP)
            && IpUtils::checkIp((string) $request->server('REMOTE_ADDR'), self::cloudflareRanges())) {
            return $forwarded;
        }

        return $ip;
    }

    /**
     * Addresses never blocked: private and reserved ones (the application is not seeing the
     * visitor's real address, and blocking one would block everybody behind it), Cloudflare's
     * when that option is on, and the configured `allow` list.
     *
     * @param  string  $ip
     * @return bool
     */
    public static function protects(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return true;
        }

        $allowed = (array) config('wirefence.allow', []);

        if ($allowed !== [] && IpUtils::checkIp($ip, $allowed)) {
            return true;
        }

        return config('wirefence.cloudflare.enabled') && IpUtils::checkIp($ip, self::cloudflareRanges());
    }

    /**
     * Whether the declared type admits only scalars. Untyped admits anything.
     *
     * @param  \ReflectionType|null  $type
     * @return bool
     */
    private static function onlyScalars(?\ReflectionType $type): bool
    {
        if ($type === null) {
            return false;
        }

        $types = $type instanceof \ReflectionUnionType ? $type->getTypes() : [$type];

        foreach ($types as $member) {
            if (! $member instanceof \ReflectionNamedType || ! $member->isBuiltin() || ! in_array($member->getName(), self::SCALAR_TYPES, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  object  $component
     * @return string
     */
    private static function componentName(object $component): string
    {
        return method_exists($component, 'getName') ? (string) $component->getName() : $component::class;
    }

    /**
     * @return list<string>
     */
    private static function cloudflareRanges(): array
    {
        return array_values((array) config('wirefence.cloudflare.ranges', []));
    }

    /**
     * @param  string  $ip
     * @return string
     */
    private static function blockKey(string $ip): string
    {
        return "wirefence:ip:{$ip}";
    }

    /**
     * @return Repository
     */
    private static function cache(): Repository
    {
        return Cache::store(config('wirefence.cache_store'));
    }

    /**
     * @return \Psr\Log\LoggerInterface
     */
    private static function log(): \Psr\Log\LoggerInterface
    {
        return Log::channel(config('wirefence.log_channel'));
    }
}
