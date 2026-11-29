<?php

namespace Shirahcan\QaKit\Extract;

use Illuminate\Console\Scheduling\Schedule;

/**
 * Each scheduled command as a unit: `#runs` (it runs and finishes), and `#sends` for commands the product names as
 * sending notices (they need their email or message checked, not only their exit code).
 */
class ScheduleExtractor implements UnitExtractor
{
    /** @param  list<string>  $sends  command names (e.g. `porter:deadline-sentinel`) that send notices */
    public function __construct(private Schedule $schedule, private array $sends = []) {}

    public function source(): string
    {
        return 'schedule';
    }

    public function extract(): iterable
    {
        $seen = [];
        foreach ($this->schedule->events() as $event) {
            $name = $this->name((string) $event->command, (string) ($event->description ?? ''));
            if ($name === '' || isset($seen[$name])) {
                continue;
            }
            $seen[$name] = true;
            $key = "schedule:{$name}";
            yield ExtractedUnit::unit($key, 'schedule', $name, ['expression' => $event->expression, 'feature_hint' => str_contains($name, ':') ? strstr($name, ':', true) : 'other']);
            yield ExtractedUnit::atomic($key, 'runs', 'schedule', "{$name} runs and finishes");
            if (in_array($name, $this->sends, true)) {
                yield ExtractedUnit::atomic($key, 'sends', 'schedule', "{$name} sends what it detected to the right people");
            }
        }
    }

    /** `'/usr/bin/php' 'artisan' porter:deadline-sentinel --x` -> `porter:deadline-sentinel`; a closure uses its description. */
    private function name(string $command, string $description): string
    {
        if ($command !== '' && preg_match('/artisan["\']?\s+([a-z0-9:_-]+)/i', $command, $m)) {
            return $m[1];
        }

        return $description !== '' ? 'job:'.$description : '';
    }
}
