<?php

namespace Shirahcan\QaKit\Walk\Bootstrap;

/**
 * Every entity a walk can start from, declared once (v0.72.0). The product fills it in a provider; its drift test asks
 * {@see undeclared()} and {@see duplicates()} for its full model list and fails on any answer, so coverage cannot
 * quietly fall behind the code. Shared services declare theirs with `service: '<name>'`.
 */
final class EntityCatalogue
{
    /** @var array<string, EntityDeclaration> */
    private array $entries = [];

    public function declare(EntityDeclaration ...$declarations): self
    {
        foreach ($declarations as $d) {
            if (isset($this->entries[$d->key])) {
                throw new \InvalidArgumentException("The entity \"{$d->key}\" is declared twice.");
            }
            $this->entries[$d->key] = $d;
        }

        return $this;
    }

    /** @return array<string, EntityDeclaration> */
    public function all(): array
    {
        return $this->entries;
    }

    public function get(string $key): ?EntityDeclaration
    {
        return $this->entries[$key] ?? null;
    }

    /** The entry that covers a model, or null. */
    public function of(string $model, string $service = 'host'): ?EntityDeclaration
    {
        foreach ($this->entries as $d) {
            if ($d->service === $service && in_array($model, $d->models, true)) {
                return $d;
            }
        }

        return null;
    }

    /**
     * Models nobody declared.
     *
     * @param  list<string>  $models
     * @return list<string>
     */
    public function undeclared(array $models, string $service = 'host'): array
    {
        $covered = [];
        foreach ($this->entries as $d) {
            if ($d->service === $service) {
                foreach ($d->models as $m) {
                    $covered[$m] = true;
                }
            }
        }

        return array_values(array_filter($models, fn ($m) => ! isset($covered[$m])));
    }

    /**
     * Models two entries both claim (each model has ONE way in).
     *
     * @return array<string, list<string>> model => entity keys
     */
    public function duplicates(string $service = 'host'): array
    {
        $by = [];
        foreach ($this->entries as $d) {
            if ($d->service === $service) {
                foreach ($d->models as $m) {
                    $by[$m][] = $d->key;
                }
            }
        }

        return array_filter($by, fn ($keys) => count($keys) > 1);
    }

    /**
     * Counts for a coverage report: per tier, and how many state entities have no state built yet.
     *
     * @return array{tiers: array<string, int>, models: int, states_built: int, states_planned: int}
     */
    public function summary(): array
    {
        $tiers = array_fill_keys(EntityDeclaration::TIERS, 0);
        $models = $built = $planned = 0;
        foreach ($this->entries as $d) {
            $tiers[$d->tier] += count($d->models);
            $models += count($d->models);
            $built += count($d->states);
            $planned += count($d->planned);
        }

        return ['tiers' => $tiers, 'models' => $models, 'states_built' => $built, 'states_planned' => $planned];
    }
}
