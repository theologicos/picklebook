<?php

namespace Tests\Feature;

use App\Enums\OpenPlaySessionStatus;
use App\Models\OpenPlaySession;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CloseEndedOpenPlayCommandTest extends TestCase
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

    public function test_only_sessions_that_are_over_get_closed(): void
    {
        $over = OpenPlaySession::factory()->live()->create([
            'starts_at' => now()->subHours(3)->startOfHour(),
            'ends_at' => now()->subHour()->startOfHour(),
        ]);
        $running = OpenPlaySession::factory()->live()->create([
            'starts_at' => now()->startOfHour(),
            'ends_at' => now()->addHour()->startOfHour(),
        ]);

        $this->artisan('open-play:close-ended')->assertSuccessful();

        $this->assertSame(OpenPlaySessionStatus::Closed, $over->fresh()->status);
        $this->assertSame(OpenPlaySessionStatus::Live, $running->fresh()->status);
    }

    public function test_the_command_is_scheduled(): void
    {
        $commands = collect(app(Schedule::class)->events())->map(fn ($event) => $event->command);

        $this->assertTrue($commands->contains(fn (?string $command) => str_contains((string) $command, 'open-play:close-ended')));
    }
}
