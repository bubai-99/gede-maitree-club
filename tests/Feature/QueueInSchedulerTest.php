<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class QueueInSchedulerTest extends TestCase
{
    private function queueEvent(): Event
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event): bool => str_contains((string) $event->command, 'queue:work'));

        $this->assertInstanceOf(Event::class, $event);

        return $event;
    }

    public function test_the_scheduler_leaves_the_queue_alone_by_default(): void
    {
        config(['queue.in_scheduler' => false]);

        $this->assertFalse($this->queueEvent()->filtersPass($this->app));
    }

    public function test_on_shared_hosting_the_scheduler_works_through_the_queue_every_minute(): void
    {
        config(['queue.in_scheduler' => true]);
        $event = $this->queueEvent();

        $this->assertTrue($event->filtersPass($this->app));
        $this->assertSame('* * * * *', $event->expression);
        $this->assertStringContainsString('--stop-when-empty', (string) $event->command);
    }
}
