<?php

namespace Shirahcan\QaKit\Extract;

/**
 * Each status a model can hold, as a unit, with the transitions out of it as atomic units.
 *
 * The statuses are the model's own constants with a prefix (`STATUS_*`). Transitions come ONLY from a provider the
 * product supplies (a list, or a callable returning `from => [to, ...]`): without one, the statuses are yielded with no
 * transitions. This never invents a transition the platform does not allow.
 *
 * Config shape (per entry): ['model' => Class::class, 'prefix' => 'STATUS_', 'transitions' => array|callable|null]
 */
class StatusExtractor implements UnitExtractor
{
    /** @param  list<array{model: class-string, prefix: string, transitions?: array<string, list<string>>|callable|null}>  $models */
    public function __construct(private array $models) {}

    public function source(): string
    {
        return 'statuses';
    }

    public function extract(): iterable
    {
        foreach ($this->models as $entry) {
            $class = $entry['model'];
            if (! class_exists($class)) {
                throw new \RuntimeException("The status source {$class} does not exist.");
            }
            $short = class_basename($class);
            $values = [];
            foreach ((new \ReflectionClass($class))->getReflectionConstants() as $const) {
                if (str_starts_with($const->getName(), $entry['prefix']) && is_string($const->getValue())) {
                    $values[] = $const->getValue();
                }
            }
            $transitions = $entry['transitions'] ?? null;
            $transitions = is_callable($transitions) ? $transitions() : (array) $transitions;

            foreach (array_values(array_unique($values)) as $value) {
                $key = "status:{$short}:{$value}";
                yield ExtractedUnit::unit($key, 'status', "{$short} {$value}", ['model' => $class, 'value' => $value, 'feature_hint' => $short]);
                foreach ((array) ($transitions[$value] ?? []) as $to) {
                    yield ExtractedUnit::atomic($key, "to:{$to}", 'transition', "{$value} -> {$to}");
                }
            }
        }
    }
}
