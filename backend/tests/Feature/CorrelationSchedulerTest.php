<?php

namespace Tests\Feature;

use App\Support\CorrelationScheduler;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CorrelationSchedulerTest extends TestCase
{
    use RefreshDatabase;

    public function test_scheduler_is_disabled_when_environment_flag_is_false(): void
    {
        config(['correlation.scheduler_enabled' => false]);

        $this->assertCount(0, $this->correlationEvents());
        $this->assertFalse((bool) config('correlation.scheduler_enabled'));
    }

    public function test_missing_environment_variable_keeps_scheduler_disabled(): void
    {
        $this->assertNull(env('CORRELATION_SCHEDULER_ENABLED'));
        $this->assertFalse((bool) config('correlation.scheduler_enabled'));
        $this->assertCount(0, $this->correlationEvents(app(Schedule::class)));
    }

    public function test_scheduler_registers_command_with_overlap_protection_when_enabled(): void
    {
        config(['correlation.scheduler_enabled' => true]);
        $schedule = new Schedule(config('app.timezone'));
        CorrelationScheduler::register($schedule);

        $events = $this->correlationEvents($schedule);
        $this->assertCount(1, $events);
        $this->assertTrue($events[0]->withoutOverlapping);
    }

    /**
     * @return list<Event>
     */
    private function correlationEvents(?Schedule $schedule = null): array
    {
        $schedule ??= tap(new Schedule(config('app.timezone')), function (Schedule $fresh): void {
            CorrelationScheduler::register($fresh);
        });

        return array_values(array_filter(
            $schedule->events(),
            fn (Event $event) => str_contains((string) $event->command, 'correlation:evaluate'),
        ));
    }
}
