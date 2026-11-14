<?php

namespace EduLazaro\Wirefence\Tests;

use EduLazaro\Wirefence\Events\ClientBlocked;
use EduLazaro\Wirefence\Fence;
use EduLazaro\Wirefence\Models\Block;
use EduLazaro\Wirefence\Signal;
use EduLazaro\Wirefence\Tests\Fixtures\AvatarForm;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;

/**
 * What a bot probing Livewire meets: a 400 for the tampered request and a 403 on everything
 * afterwards. And what a person never meets.
 */
class FenceTest extends TestCase
{
    /**
     * @return void
     */
    public function test_an_ordinary_update_goes_through(): void
    {
        $this->livewireUpdate(['name' => 'Laura', 'tags' => ['a', 'b'], 'notes' => ['any' => 'thing']])->assertOk();

        $this->page()->assertOk();
        $this->assertSame(0, Block::query()->count());
    }

    /**
     * The probe in the logs: "Cannot assign array to property ... of type string".
     *
     * @return void
     */
    public function test_an_array_for_a_text_property_is_refused_and_the_address_blocked(): void
    {
        Event::fake([ClientBlocked::class]);

        $this->livewireUpdate(['name' => ['x' => 'y']])->assertStatus(400);

        $this->page()->assertStatus(403);
        $this->page('203.0.113.8')->assertOk();

        $block = Block::query()->sole();
        $this->assertSame(self::BOT, $block->ip);
        $this->assertSame('type_mismatch', $block->signal);
        $this->assertSame('profile-form', $block->component);
        $this->assertSame('name', $block->target);
        $this->assertTrue($block->blocked_until->isFuture());

        Event::assertDispatched(ClientBlocked::class, fn (ClientBlocked $event) => $event->ip === self::BOT && $event->signal === Signal::TypeMismatch);
    }

    /**
     * @return void
     */
    public function test_an_array_for_a_nullable_number_is_refused_too(): void
    {
        $this->livewireUpdate(['age' => [1, 2]])->assertStatus(400);

        $this->page()->assertStatus(403);
    }

    /**
     * A letter typed into a number field is a person's mistake, not a probe: it is left to
     * Livewire.
     *
     * @return void
     */
    public function test_text_in_a_number_field_is_not_a_probe(): void
    {
        $this->livewireUpdate(['age' => 'abc']);

        $this->page()->assertOk();
        $this->assertSame(0, Block::query()->count());
    }

    /**
     * @return void
     */
    public function test_a_locked_property_blocks_at_once(): void
    {
        $this->livewireUpdate(['accountId' => 8])->assertStatus(400);

        $this->page()->assertStatus(403);
        $this->assertSame('locked_property', Block::query()->sole()->signal);
    }

    /**
     * A tab left open across a deploy that renamed a method can call it once or twice, so it takes
     * three within the window.
     *
     * @return void
     */
    public function test_an_unknown_method_blocks_on_the_third(): void
    {
        $this->livewireUpdate([], [$this->methodCall('deleteEverything')])->assertStatus(400);
        $this->page()->assertOk();

        $this->livewireUpdate([], [$this->methodCall('deleteEverything')])->assertStatus(400);
        $this->page()->assertOk();

        $this->livewireUpdate([], [$this->methodCall('deleteEverything')])->assertStatus(400);
        $this->page()->assertStatus(403);

        $block = Block::query()->sole();
        $this->assertSame('unknown_method', $block->signal);
        $this->assertSame('deleteEverything', $block->target);
    }

    /**
     * @return void
     */
    public function test_an_unknown_property_counts_like_a_method(): void
    {
        $this->livewireUpdate(['isAdmin' => true])->assertStatus(400);

        $this->page()->assertOk();
    }

    /**
     * @return void
     */
    public function test_a_known_method_goes_through(): void
    {
        $this->livewireUpdate([], [$this->methodCall('save')])->assertOk();
    }

    /**
     * The probe in the logs: "Cannot handle file upload without [Livewire\WithFileUploads]". No
     * page sends an upload to a component that takes no files, so it blocks at once.
     *
     * @return void
     */
    public function test_an_upload_to_a_component_that_takes_no_files_blocks_at_once(): void
    {
        $this->livewireUpdate([], [$this->uploadCall()])->assertStatus(400);

        $this->page()->assertStatus(403);

        $block = Block::query()->sole();
        $this->assertSame('upload_probe', $block->signal);
        $this->assertSame('profile-form', $block->component);
        $this->assertSame('_startUpload', $block->target);
    }

    /**
     * @return void
     */
    public function test_an_upload_to_a_component_that_takes_files_goes_through(): void
    {
        $this->livewireUpdate([], [$this->uploadCall()], component: AvatarForm::class)->assertOk();

        $this->page()->assertOk();
        $this->assertSame(0, Block::query()->count());
    }

    /**
     * An application that takes no files answers every upload call as if Livewire had no uploads,
     * even on a component with `WithFileUploads`, and blocks the address.
     *
     * @return void
     */
    public function test_with_uploads_off_an_upload_call_is_not_found_and_blocks(): void
    {
        config(['wirefence.uploads' => false]);

        $this->livewireUpdate([], [$this->uploadCall()], component: AvatarForm::class)->assertNotFound();

        $this->page()->assertStatus(403);
        $this->assertSame('upload_probe', Block::query()->sole()->signal);
    }

    /**
     * Livewire's upload and preview routes are not found either, and blocking nobody: nothing
     * about a request to them is forged. With uploads on, or the fence off, they are Livewire's,
     * which wants a signature.
     *
     * @return void
     */
    public function test_with_uploads_off_the_upload_routes_are_not_found(): void
    {
        $this->uploadRoutes()->each->assertStatus(401);

        config(['wirefence.uploads' => false]);

        $this->uploadRoutes()->each->assertNotFound();
        $this->page()->assertOk();
        $this->assertSame(0, Block::query()->count());

        config(['wirefence.enabled' => false]);

        $this->uploadRoutes()->each->assertStatus(401);
    }

    /**
     * A private address means the application does not see its visitors' real one: blocking it
     * would block everybody behind it.
     *
     * @return void
     */
    public function test_a_private_address_is_answered_but_never_blocked(): void
    {
        $this->livewireUpdate(['name' => ['x']], [], '10.0.0.5')->assertStatus(400);

        $this->page('10.0.0.5')->assertOk();
        $this->assertSame(0, Block::query()->count());
    }

    /**
     * @return void
     */
    public function test_an_allowed_range_is_never_blocked(): void
    {
        config(['wirefence.allow' => ['203.0.113.0/28']]);

        $this->livewireUpdate(['name' => ['x']])->assertStatus(400);

        $this->page()->assertOk();
    }

    /**
     * Behind Cloudflare the connection comes from its range and the visitor is in a header: the
     * visitor is blocked, never Cloudflare.
     *
     * @return void
     */
    public function test_behind_cloudflare_the_visitor_is_blocked(): void
    {
        config(['wirefence.cloudflare.enabled' => true]);

        $this->livewireUpdate(['name' => ['x']], [], '172.64.1.1', ['CF-Connecting-IP' => self::BOT])->assertStatus(400);

        $this->assertSame(self::BOT, Block::query()->sole()->ip);
        $this->assertFalse(Fence::isBlocked('172.64.1.1'));
        $this->withServerVariables(['REMOTE_ADDR' => '172.64.1.1'])->withHeaders(['CF-Connecting-IP' => self::BOT])->get('/ping')->assertStatus(403);
    }

    /**
     * Behind a proxy Laravel trusts, the visitor is in X-Forwarded-For: the address blocked for
     * the probe is the one turned away afterwards, not the proxy's. Each request starts with no
     * trusted proxy, as under PHP-FPM, and not with the ones the previous request in this process
     * left behind.
     *
     * @return void
     */
    public function test_behind_a_trusted_proxy_the_visitor_is_turned_away(): void
    {
        TrustProxies::at('10.0.0.1');

        $this->livewireUpdate(['name' => ['x']], [], '10.0.0.1', ['X-Forwarded-For' => self::BOT])->assertStatus(400);
        $this->assertSame(self::BOT, Block::query()->sole()->ip);

        Request::setTrustedProxies([], 0);
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])->withHeaders(['X-Forwarded-For' => self::BOT])->get('/ping')->assertStatus(403);

        Request::setTrustedProxies([], 0);
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])->withHeaders(['X-Forwarded-For' => '203.0.113.8'])->get('/ping')->assertOk();
    }

    /**
     * The header counts only coming from Cloudflare: anybody else could write it.
     *
     * @return void
     */
    public function test_the_cloudflare_header_from_elsewhere_is_ignored(): void
    {
        config(['wirefence.cloudflare.enabled' => true]);

        $this->livewireUpdate(['name' => ['x']], [], self::BOT, ['CF-Connecting-IP' => '198.51.100.9'])->assertStatus(400);

        $this->assertSame(self::BOT, Block::query()->sole()->ip);
    }

    /**
     * @return void
     */
    public function test_a_signal_at_zero_is_off(): void
    {
        config(['wirefence.signals.type_mismatch' => 0]);

        $this->livewireUpdate(['name' => ['x']])->assertStatus(400);

        $this->page()->assertOk();
    }

    /**
     * @return void
     */
    public function test_disabled_it_stays_out_of_the_way(): void
    {
        config(['wirefence.enabled' => false]);

        $this->assertNotSame(400, $this->livewireUpdate(['name' => ['x']])->status());

        $this->page()->assertOk();
    }

    /**
     * The same TypeError raised by the component's own code is the application's bug, not a
     * probe: it is never answered for, and nobody is blocked for it.
     *
     * @return void
     */
    public function test_the_applications_own_type_error_is_left_alone(): void
    {
        $response = $this->livewireUpdate([], [$this->methodCall('breakOnPurpose')]);

        $this->assertNotSame(400, $response->status());
        $this->page()->assertOk();
        $this->assertSame(0, Block::query()->count());
    }

    /**
     * @return void
     */
    public function test_a_blocked_address_comes_back_with_more_strikes(): void
    {
        $this->livewireUpdate(['name' => ['x']]);
        $this->assertTrue(Fence::unblock(self::BOT));
        $this->page()->assertOk();

        $this->livewireUpdate(['name' => ['x']]);

        $this->assertSame(2, Block::query()->sole()->strikes);
        $this->page()->assertStatus(403);
    }

    /**
     * Losing the cache lets a blocked bot try once more, and that try blocks it again.
     *
     * @return void
     */
    public function test_a_cleared_cache_blocks_again_on_the_next_try(): void
    {
        $this->livewireUpdate(['name' => ['x']]);
        cache()->flush();

        $this->page()->assertOk();
        $this->livewireUpdate(['name' => ['x']])->assertStatus(400);

        $this->page()->assertStatus(403);
    }

    /**
     * @return void
     */
    public function test_the_commands_list_and_unblock(): void
    {
        $this->livewireUpdate(['name' => ['x']]);

        $this->artisan('wirefence:list')->expectsOutputToContain(self::BOT)->assertSuccessful();
        $this->artisan('wirefence:unblock', ['ip' => self::BOT])->expectsOutput(self::BOT.' unblocked.')->assertSuccessful();
        $this->artisan('wirefence:list')->expectsOutput('No address is blocked right now.')->assertSuccessful();

        $this->page()->assertOk();
    }

    /**
     * An address is personal data: rows go thirty days after their block ended.
     *
     * @return void
     */
    public function test_old_records_are_pruned(): void
    {
        Block::query()->create(['ip' => '203.0.113.20', 'signal' => 'type_mismatch', 'blocked_until' => now()->subDays(31)]);
        Block::query()->create(['ip' => '203.0.113.21', 'signal' => 'type_mismatch', 'blocked_until' => now()->subDays(29)]);
        Block::query()->create(['ip' => '203.0.113.22', 'signal' => 'type_mismatch', 'blocked_until' => now()->addDay()]);

        $this->artisan('wirefence:prune')->assertSuccessful();

        $this->assertSame(['203.0.113.21', '203.0.113.22'], Block::query()->orderBy('ip')->pluck('ip')->all());
    }

    /**
     * A file posted to Livewire's upload route and a preview asked from it, unsigned, from the bot.
     *
     * @return Collection<int, TestResponse>
     */
    private function uploadRoutes(): Collection
    {
        $client = $this->withServerVariables(['REMOTE_ADDR' => self::BOT]);

        return collect([
            $client->post(route('livewire.upload-file')),
            $client->get(route('livewire.preview-file', ['filename' => 'x.png'])),
        ]);
    }
}
