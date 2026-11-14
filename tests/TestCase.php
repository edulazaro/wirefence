<?php

namespace EduLazaro\Wirefence\Tests;

use EduLazaro\Wirefence\Tests\Fixtures\AvatarForm;
use EduLazaro\Wirefence\Tests\Fixtures\ProfileForm;
use EduLazaro\Wirefence\WirefenceServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

/**
 * Requests go to Livewire's real update endpoint with a real snapshot, as a bot sends them: a
 * page's snapshot is valid (its checksum included) and only the updates or calls are forged.
 * Addresses come from 203.0.113.0/24, a documentation range PHP does not count as private.
 */
abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    /** The address the bot in the tests sends from. */
    protected const BOT = '203.0.113.7';

    /**
     * @param  \Illuminate\Foundation\Application  $app
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [LivewireServiceProvider::class, WirefenceServiceProvider::class];
    }

    /**
     * @param  \Illuminate\Foundation\Application  $app
     * @return void
     */
    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $app['config']->set('app.debug', false);
        $app['config']->set('database.default', 'testing');
        $app['config']->set('cache.default', 'array');
    }

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        Livewire::component('profile-form', ProfileForm::class);
        Livewire::component('avatar-form', AvatarForm::class);

        Route::get('/ping', fn () => 'pong')->middleware('web');
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        TrustProxies::flushState();

        parent::tearDown();
    }

    /**
     * Posts to Livewire's update endpoint, from an address.
     *
     * @param  array<string, mixed>  $updates
     * @param  list<array<string, mixed>>  $calls
     * @param  string  $ip
     * @param  array<string, string>  $headers
     * @param  class-string  $component
     * @return TestResponse
     */
    protected function livewireUpdate(array $updates = [], array $calls = [], string $ip = self::BOT, array $headers = [], string $component = ProfileForm::class): TestResponse
    {
        $snapshot = Livewire::test($component)->snapshot;

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->withHeaders(['X-Livewire' => 'true'] + $headers)
            ->postJson(app('livewire')->getUpdateUri(), [
                'components' => [[
                    'snapshot' => json_encode($snapshot),
                    'updates' => $updates,
                    'calls' => $calls,
                ]],
            ]);
    }

    /**
     * A call to a component method, in the shape Livewire's frontend sends it.
     *
     * @param  string  $method
     * @return array<string, mixed>
     */
    protected function methodCall(string $method): array
    {
        return ['path' => '', 'method' => $method, 'params' => [], 'metadata' => []];
    }

    /**
     * The call Livewire's frontend makes when a file is picked: `_startUpload` with the property
     * and the file's name, size and type.
     *
     * @return array<string, mixed>
     */
    protected function uploadCall(): array
    {
        return ['path' => '', 'method' => '_startUpload', 'params' => ['photo', [['name' => 'shell.php', 'size' => 120, 'type' => 'image/png']], false], 'metadata' => []];
    }

    /**
     * Any page, from an address.
     *
     * @param  string  $ip
     * @return TestResponse
     */
    protected function page(string $ip = self::BOT): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->get('/ping');
    }
}
