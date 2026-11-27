<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\Admin\OpenPlayController as AdminOpenPlayController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\OpenPlayController;
use App\Models\Appointment;
use App\Models\Court;
use App\Models\OpenPlaySession;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RouteProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-02 10:30:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** Which controller action answers this request? */
    protected function actionFor(string $method, string $uri): string
    {
        return Route::getRoutes()->match(Request::create($uri, $method))->getActionName();
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    protected function adminEndpoints(Appointment $booking, OpenPlaySession $session): array
    {
        return [
            ['GET', '/admin/courts'],
            ['POST', '/admin/courts'],
            ['GET', '/admin/bookings'],
            ['POST', "/admin/bookings/{$booking->reference_code}/confirm"],
            ['POST', "/admin/bookings/{$booking->reference_code}/cancel"],
            ['GET', '/admin/open-play'],
            ['POST', "/admin/open-play/{$session->id}/start"],
            ['POST', "/admin/open-play/{$session->id}/cancel"],
        ];
    }

    public function test_guests_cannot_reach_admin_actions(): void
    {
        $booking = Appointment::factory()->create();
        $session = OpenPlaySession::factory()->create();

        foreach ($this->adminEndpoints($booking, $session) as [$method, $uri]) {
            $this->call($method, $uri)->assertRedirect(route('login'));
        }

        $this->assertSame(AppointmentStatus::Confirmed, $booking->fresh()->status);
    }

    public function test_players_cannot_reach_admin_actions(): void
    {
        $booking = Appointment::factory()->create();
        $session = OpenPlaySession::factory()->create();
        $player = User::factory()->create();

        foreach ($this->adminEndpoints($booking, $session) as [$method, $uri]) {
            $this->actingAs($player)->call($method, $uri)->assertForbidden();
        }
    }

    public function test_player_and_admin_pages_no_longer_share_urls(): void
    {
        $this->assertSame(BookingController::class.'@index', $this->actionFor('GET', '/bookings'));
        $this->assertSame(BookingController::class.'@cancel', $this->actionFor('POST', '/bookings/PB-AAAAAA/cancel'));
        $this->assertSame(AdminBookingController::class.'@index', $this->actionFor('GET', '/admin/bookings'));

        $this->assertSame(OpenPlayController::class.'@index', $this->actionFor('GET', '/open-play'));
        $this->assertSame(OpenPlayController::class.'@show', $this->actionFor('GET', '/open-play/1'));
        $this->assertSame(AdminOpenPlayController::class.'@index', $this->actionFor('GET', '/admin/open-play'));
        $this->assertSame(AdminOpenPlayController::class.'@show', $this->actionFor('GET', '/admin/open-play/1'));
    }

    public function test_a_player_cancelling_is_still_held_to_the_cutoff(): void
    {
        $player = User::factory()->create();
        // Starts in 2 hours, inside the 6 hour cut-off.
        $booking = Appointment::factory()->for($player)->at(now()->addHours(2)->startOfHour())->create();

        $this->actingAs($player)
            ->from(route('bookings.show', $booking))
            ->post(route('bookings.cancel', $booking))
            ->assertSessionHas('error');

        $this->assertSame(AppointmentStatus::Confirmed, $booking->fresh()->status);
    }

    public function test_the_owner_can_confirm_a_payment(): void
    {
        $booking = Appointment::factory()->forVerification()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->from('/admin/bookings')
            ->post(route('admin.bookings.confirm', $booking))
            ->assertRedirect('/admin/bookings')
            ->assertSessionHas('success');

        $this->assertSame(PaymentStatus::Paid, $booking->fresh()->payment_status);
    }

    public function test_saving_a_court_returns_to_the_court_list(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.courts.store'), ['name' => 'Court 9', 'hourly_rate' => 300, 'is_active' => '1'])
            ->assertRedirect(route('admin.courts.index'));

        $this->assertDatabaseHas('courts', ['name' => 'Court 9']);
    }

    public function test_scheduling_open_play_opens_its_admin_page(): void
    {
        $court = Court::factory()->create();

        $response = $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.open-play.store'), [
                'court_id' => $court->id,
                'title' => 'Friday Night',
                'date' => '2026-11-03',
                'hour' => 18,
                'hours' => 2,
                'max_players' => 16,
                'fee_per_player' => 100,
                'skill_level' => 'all',
            ]);

        $session = OpenPlaySession::sole();
        $response->assertRedirect(route('admin.open-play.show', $session));
    }

    public function test_a_player_can_submit_a_gcash_reference(): void
    {
        $player = User::factory()->create();
        $booking = Appointment::factory()->for($player)->pending()->at(now()->addDay()->setTime(10, 0))->create();

        $this->actingAs($player)
            ->from(route('bookings.show', $booking))
            ->post(route('bookings.payment', $booking), ['gcash_reference' => '1234 567 890123'])
            ->assertSessionHas('success');

        $this->assertSame(PaymentStatus::ForVerification, $booking->fresh()->payment_status);
    }
}
