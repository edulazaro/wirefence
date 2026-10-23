<?php

namespace EduLazaro\Wirefence\Tests;

use EduLazaro\Wirefence\Tests\Fixtures\ProfileForm;
use EduLazaro\Wirefence\WirefenceServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        Route::get('/ping', fn () => 'pong')->middleware('web');
    }

    /**
     * Posts to Livewire's update endpoint, from an address.
     *
     * @param  array<string, mixed>  $updates
     * @param  list<array<string, mixed>>  $calls
     * @param  string  $ip
     * @param  array<string, string>  $headers
     * @return TestResponse
     */
    protected function livewireUpdate(array $updates = [], array $calls = [], string $ip = self::BOT, array $headers = []): TestResponse
    {
        $snapshot = Livewire::test(ProfileForm::class)->snapshot;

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
