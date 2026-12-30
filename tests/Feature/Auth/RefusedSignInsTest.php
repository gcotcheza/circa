<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Tests\TestCase;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Illuminate\Contracts\Http\Kernel;
use App\Http\Middleware\CapSignInSize;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Laravel\Horizon\Http\Middleware\Authenticate as HorizonAuthenticate;

/** Sign-ins that are refused, on database sessions as in production. */
final class RefusedSignInsTest extends TestCase
{
    use RefreshDatabase;

    private const string TYPED = 'typed-by-a-visitor';

    protected function setUp(): void
    {
        parent::setUp();

        config(['session.driver' => 'database']);
    }

    /**
     * By what is missing and not by the name `guest`: a door added without any middleware counts too.
     * The phone's door asks for its key and opens no session.
     */
    public function test_the_sign_in_is_the_only_write_a_visitor_can_reach_with_a_session(): void
    {
        // The kernel hands the router its names for middleware; without it `auth` stays a word.
        $this->app->make(Kernel::class);

        $doors = array_filter(
            app('router')->getRoutes()->getRoutes(),
            fn (Route $route): bool => array_diff($route->methods(), ['GET', 'HEAD', 'OPTIONS']) !== [] && ! $this->asksWhoYouAre($route),
        );

        self::assertEqualsCanonicalizing(['login', 'api/ingest'], array_values(array_map(fn (Route $route): string => $route->uri(), $doors)));
    }

    public function test_nothing_typed_is_kept(): void
    {
        foreach ([['email' => 'not an address'], ['email' => 'nobody@example.test', 'password' => 'no'], ['_error_bag' => self::TYPED]] as $fields) {
            $this->asANewVisitor()
                ->post('/login', [...$fields, 'extra' => str_repeat(self::TYPED, 400)])
                ->assertRedirect('/login')
                ->assertSessionHasErrors();
        }

        $this->assertSmallRowsWithNothingTyped(3);
    }

    public function test_a_long_address_of_an_opened_page_is_not_kept(): void
    {
        $long = '?'.self::TYPED.'='.str_repeat('é', 2000);

        foreach (['/login', '/', '/trends', '/no-such-page'] as $page) {
            $this->asANewVisitor()->get($page.$long);
        }
        $this->asANewVisitor()->post('/logout', [], ['Referer' => 'http://localhost/'.$long]);

        $this->assertSmallRowsWithNothingTyped(DB::table('sessions')->count());
        self::assertGreaterThanOrEqual(4, DB::table('sessions')->count());
    }

    public function test_an_ordinary_address_is_still_where_the_sign_in_leads(): void
    {
        $user = User::factory()->create(['password' => 'correct-horse-battery-staple']);

        $this->get('/trends?range=90')->assertRedirect('/login');
        $this->post('/login', ['email' => $user->email, 'password' => 'correct-horse-battery-staple'])->assertRedirect('/trends?range=90');
    }

    public function test_somebody_signed_in_goes_back_to_the_page_they_were_on(): void
    {
        app('router')->post('/refused-in-the-domain', fn () => throw ValidationException::withMessages(['any' => 'Refused.']))->middleware('web');
        $this->actingAs(User::factory()->create())->get('/trends?range=90')->assertOk();

        // One is refused by its form request, which brings its own way back, and one by the answer in bootstrap/app.php.
        $this->put('/profile', ['height_cm' => 1])->assertRedirect('/trends?range=90')->assertSessionHasErrors();
        $this->post('/refused-in-the-domain')->assertRedirect('/trends?range=90')->assertSessionHasErrors('any');
    }

    public function test_a_route_can_still_hold_its_session_for_one_request_at_a_time(): void
    {
        app('router')->get('/one-at-a-time', fn (): string => 'done')->middleware('web')->block(1, 1);

        $this->get('/one-at-a-time')->assertOk();
    }

    /** The own-page check goes first, so only posts that pass it are counted. */
    public function test_the_own_page_check_and_the_size_come_before_the_limits(): void
    {
        $this->app->make(Kernel::class);
        $door = app('router')->getRoutes()->match(Request::create('/login', 'POST'));

        $checks = array_values(array_filter(
            app('router')->gatherRouteMiddleware($door),
            fn (mixed $one): bool => is_string($one) && preg_match('/Forgery|Cap|Throttle/', $one) === 1,
        ));

        self::assertSame([PreventRequestForgery::class, CapSignInSize::class, ThrottleRequests::class.':login'], $checks);
    }

    public function test_a_caller_that_asks_for_json_still_gets_a_422(): void
    {
        $this->postJson('/login', ['email' => 'not an address', 'password' => 'no'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_fields_that_are_not_proper_text_get_an_ordinary_refusal(): void
    {
        $log = Log::spy();

        foreach ([['a', 'list'], ["\xff"], "\xff@example.test", "a\0b@example.test"] as $odd) {
            $this->post('/login', ['email' => $odd, 'password' => $odd])->assertStatus(302)->assertSessionHasErrors();
        }

        $log->shouldNotHaveReceived('error');
    }

    public function test_a_large_request_is_refused(): void
    {
        $this->sized(CapSignInSize::MAX_BYTES + 1)->assertStatus(413);
        $this->sized(CapSignInSize::MAX_BYTES)->assertStatus(302);
    }

    public function test_one_address_shares_its_limit_over_every_name_and_every_kind_of_refusal(): void
    {
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $this->signIn('2001:db8:1:2::'.$attempt, $attempt % 2 === 0 ? "name{$attempt}@example.test" : "no address {$attempt}")->assertStatus(302);
        }

        $this->signIn('2001:db8:1:2:ffff::1', 'one-more@example.test')->assertStatus(429);
        $this->signIn('2001:db8:1:3::1', 'one-more@example.test')->assertStatus(302);
    }

    public function test_a_neighbouring_ipv4_address_has_a_limit_of_its_own(): void
    {
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $this->signIn('198.51.100.7', "name{$attempt}@example.test")->assertStatus(302);
        }

        $this->signIn('198.51.100.7', 'one-more@example.test')->assertStatus(429);
        $this->signIn('198.51.100.8', 'one-more@example.test')->assertStatus(302);
    }

    public function test_expired_sessions_are_deleted_and_live_ones_stay(): void
    {
        config(['session.lifetime' => 120]);
        $user = User::factory()->create()->id;

        $this->row('visitor-expired', null, 121);
        $this->row('visitor-live', null, 119);
        $this->row('user-expired', $user, 121);
        $this->row('user-live', $user, 119);

        $this->runArtisan('sessions:prune')->expectsOutput('2 expired session(s) deleted.')->assertSuccessful()->run();

        self::assertEqualsCanonicalizing(['visitor-live', 'user-live'], DB::table('sessions')->pluck('id')->all());
    }

    public function test_the_deletion_runs_every_hour_without_overlapping(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains((string) $event->command, 'sessions:prune'));

        self::assertNotNull($event, 'sessions:prune is not scheduled.');
        self::assertSame('0 * * * *', $event->expression);
        self::assertTrue($event->withoutOverlapping);
    }

    /** One session handler serves a whole test and remembers the row it wrote; production starts each request without that. */
    private function asANewVisitor(): self
    {
        app('session')->driver()->setExists(false);

        return $this;
    }

    private function assertSmallRowsWithNothingTyped(int $expected): void
    {
        $rows = DB::table('sessions')->pluck('payload');
        self::assertCount($expected, $rows);

        foreach ($rows as $row) {
            $kept = (string) base64_decode((string) $row, true);
            self::assertStringNotContainsString(self::TYPED, $kept);
            self::assertStringNotContainsString('nobody@example.test', $kept);
            self::assertLessThan(1000, strlen($kept));
        }
    }

    /** @return TestResponse<Response> */
    private function signIn(string $address, string $email): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $address])->post('/login', ['email' => $email, 'password' => 'no']);
    }

    /** @return TestResponse<Response> */
    private function sized(int $bytes): TestResponse
    {
        return $this->call('POST', '/login', ['email' => 'nobody@example.test', 'password' => 'no'], server: ['CONTENT_LENGTH' => (string) $bytes]);
    }

    private function asksWhoYouAre(Route $route): bool
    {
        return array_any(
            app('router')->gatherRouteMiddleware($route),
            fn (mixed $one): bool => is_string($one) && in_array(explode(':', $one)[0], [Authenticate::class, HorizonAuthenticate::class], true),
        );
    }

    private function row(string $id, ?int $user, int $minutesAgo): void
    {
        DB::table('sessions')->insert([
            'id'            => $id,
            'user_id'       => $user,
            'payload'       => '',
            'last_activity' => CarbonImmutable::now()->subMinutes($minutesAgo)->getTimestamp(),
        ]);
    }
}
