<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Support\Business;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function payload(array $overrides = []): array
    {
        return array_merge([
            'business_name' => 'Dink Courts',
            'address' => 'Quezon City',
            'contact_number' => '0917 555 0000',
            'open_hour' => 7,
            'close_hour' => 23,
            'peak_hours' => ['18', '19', '20'],
            'max_duration_hours' => 3,
            'advance_booking_days' => 7,
            'payment_hold_minutes' => 30,
            'cancellation_hours_before' => 12,
            'gcash_number' => '+63 917 123 4567',
            'gcash_account_name' => 'Dink Courts',
            'messenger_page' => 'dinkcourts',
            'default_locale' => 'fil',
        ], $overrides);
    }

    public function test_players_cannot_change_settings(): void
    {
        $this->actingAs(User::factory()->create())
            ->put(route('admin.settings.update'), $this->payload())
            ->assertForbidden();
    }

    public function test_the_owner_can_save_settings(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->put(route('admin.settings.update'), $this->payload())
            ->assertRedirect(route('admin.settings.edit'))
            ->assertSessionHas('success');

        $business = app(Business::class);
        $business->refresh();

        $this->assertSame('Dink Courts', $business->name());
        $this->assertSame(7, $business->openHour());
        $this->assertSame(23, $business->closeHour());
        $this->assertSame([18, 19, 20], $business->peakHours());
        $this->assertSame('09171234567', $business->gcashNumber());
        $this->assertFalse($business->allowPayAtCourt()); // checkbox left unticked
        $this->assertSame('fil', $business->defaultLocale());
    }

    public function test_closing_time_must_be_after_opening_time(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->put(route('admin.settings.update'), $this->payload(['open_hour' => 20, 'close_hour' => 8]))
            ->assertSessionHasErrors('close_hour');
    }

    public function test_values_falls_back_to_config_defaults(): void
    {
        $values = app(Business::class)->values();

        $this->assertSame(config('picklebook.open_hour'), (int) $values['open_hour']);
        $this->assertSame(config('picklebook.peak_hours'), $values['peak_hours']);
        $this->assertTrue($values['allow_pay_at_court']);
    }
}
