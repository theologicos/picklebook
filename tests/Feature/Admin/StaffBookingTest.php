<?php

namespace Tests\Feature\Admin;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentStatus;
use App\Models\Appointment;
use App\Models\Court;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffBookingTest extends TestCase
{
    use RefreshDatabase;

    protected Court $court;

    protected User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-02 10:30:00'));

        $this->court = Court::factory()->create(['hourly_rate' => 300]);
        $this->owner = User::factory()->admin()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function payload(array $overrides = []): array
    {
        return array_merge([
            'court_id' => $this->court->id,
            'date' => '2026-11-02',
            'hour' => 10, // already started: fine for a walk-in
            'hours' => 2,
            'payment_method' => 'cash',
            'paid' => '1',
            'customer_mobile' => '0917 222 3333',
            'customer_first_name' => 'Walk',
            'customer_last_name' => 'In',
        ], $overrides);
    }

    public function test_the_owner_can_book_a_walk_in_for_a_new_customer(): void
    {
        $this->actingAs($this->owner)
            ->post(route('admin.bookings.store'), $this->payload())
            ->assertRedirect(route('admin.bookings.index'))
            ->assertSessionHas('success');

        $booking = Appointment::sole();
        $this->assertSame(AppointmentStatus::Confirmed, $booking->status);
        $this->assertSame(PaymentStatus::Paid, $booking->payment_status);
        $this->assertSame(600, $booking->total_amount);
        $this->assertSame('09172223333', $booking->user->mobile_number);
        $this->assertSame('Walk', $booking->user->first_name);
        $this->assertFalse($booking->user->isAdmin());
    }

    public function test_an_existing_customer_is_reused(): void
    {
        $regular = User::factory()->create(['mobile_number' => '09172223333', 'first_name' => 'Regular']);

        $this->actingAs($this->owner)->post(route('admin.bookings.store'), $this->payload(['customer_mobile' => '+639172223333']));

        $this->assertTrue(Appointment::sole()->user->is($regular));
        $this->assertSame('Regular', $regular->fresh()->first_name);
    }

    public function test_a_taken_slot_is_refused_and_no_account_is_left_behind(): void
    {
        Appointment::factory()->for($this->court)->at(Carbon::parse('2026-11-02 11:00'))->create();
        $users = User::count();

        $this->actingAs($this->owner)
            ->from(route('admin.bookings.create'))
            ->post(route('admin.bookings.store'), $this->payload())
            ->assertRedirect(route('admin.bookings.create'))
            ->assertSessionHas('error');

        $this->assertSame(1, Appointment::count());
        $this->assertSame($users, User::count());
    }

    public function test_players_cannot_enter_staff_bookings(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('admin.bookings.store'), $this->payload())
            ->assertForbidden();
    }

    public function test_the_owner_can_move_a_booking(): void
    {
        $other = Court::factory()->create(['hourly_rate' => 250]);
        $booking = Appointment::factory()->for($this->court)->at(Carbon::parse('2026-11-03 09:00'))->create();

        $this->actingAs($this->owner)
            ->put(route('admin.bookings.update', $booking), [
                'court_id' => $other->id,
                'date' => '2026-11-04',
                'hour' => 14,
                'hours' => 2,
            ])
            ->assertRedirect(route('admin.bookings.index'));

        $booking->refresh();
        $this->assertTrue($booking->court->is($other));
        $this->assertSame('2026-11-04 14:00:00', $booking->effective_datetime->toDateTimeString());
        $this->assertSame(500, $booking->total_amount);
    }

    public function test_a_cancelled_booking_cannot_be_moved(): void
    {
        $booking = Appointment::factory()->for($this->court)->cancelled()->create();

        $this->actingAs($this->owner)
            ->from(route('admin.bookings.index'))
            ->put(route('admin.bookings.update', $booking), [
                'court_id' => $this->court->id,
                'date' => '2026-11-04',
                'hour' => 14,
                'hours' => 1,
            ])
            ->assertSessionHas('error');
    }
}
