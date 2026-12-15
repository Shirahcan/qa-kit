<?php

namespace Shirahcan\QaKit\Extract;

/**
 * Every write action in the {@see RouteCatalog} as a unit, with its atomic units:
 * - `#field:{name}`: each FormRequest field rule (the rules in detail);
 * - `#refuse:422`; `#refuse:404` when its address names a record (`{id}`); `#refuse:403` when a middleware can refuse;
 * - `#role:{role}:allowed` for the roles it serves, `#role:{role}:denied` for every other configured role (only where a
 *   middleware can actually refuse; a route open to every role has nothing to deny). The config's `superuser_roles`
 *   (a product's global admin) are allowed wherever a `role:` middleware decides.
 */
class RouteExtractor implements UnitExtractor
{
    public function __construct(private RouteCatalog $catalog) {}

    public function source(): string
    {
        return 'routes';
    }

    public function extract(): iterable
    {
        $roles = $this->catalog->roles();
        foreach ($this->catalog->all() as $a) {
            $key = 'route:'.$a['method'].' '.$a['uri'];
            $route = $a['route'];
            yield ExtractedUnit::unit($key, 'route', $a['summary'], ['method' => $a['method'], 'uri' => $a['uri'], 'name' => $a['name'], 'group' => $a['group']]);

            foreach ($this->catalog->fields($route) as $field => $rules) {
                yield ExtractedUnit::atomic($key, 'field:'.$field, 'field', "Field {$field}: {$rules}", ['rules' => $rules]);
            }
            yield ExtractedUnit::atomic($key, 'refuse:422', 'refusal', 'Refuses an invalid request (422)');
            // Only a route whose address names a record can answer "not found" for it. On one that names none
            // (`POST api/v1/partner/onboarding/submit`) the check could never be run or be true (2026-12-13).
            if (str_contains($a['uri'], '{')) {
                yield ExtractedUnit::atomic($key, 'refuse:404', 'refusal', 'Refuses a record that is not there or not theirs (404)');
            }

            if (! $this->catalog->canRefuse($route)) {
                continue;
            }
            yield ExtractedUnit::atomic($key, 'refuse:403', 'refusal', 'Refuses someone not allowed (403)');
            $allowed = $this->catalog->allowedRoles($route) ?: ($a['group'] === 'shared' ? $roles : [$a['group']]);
            // A product's global admin passes every role check (Portify's CheckRole): never "denied" by a role middleware.
            // Except where the route needs the caller to BE that role's account (config `superuser_except`, URI prefixes):
            // Portify's partner routes act on the caller's own partner account, which an admin does not have, so the
            // admin passes the role check and is still refused (2026-12-14: "role:admin:allowed" on partner threads).
            $excepted = false;
            foreach ((array) config('qa-kit.routes.superuser_except', []) as $prefix) {
                if (is_string($prefix) && $prefix !== '' && str_starts_with(ltrim($a['uri'], '/'), ltrim($prefix, '/'))) {
                    $excepted = true;
                    break;
                }
            }
            if ($this->catalog->allowedRoles($route) !== [] && ! $excepted) {
                $allowed = array_values(array_unique([...$allowed, ...(array) config('qa-kit.routes.superuser_roles', [])]));
            }
            foreach ($roles as $role) {
                $ok = in_array($role, $allowed, true);
                yield ExtractedUnit::atomic($key, "role:{$role}:".($ok ? 'allowed' : 'denied'), 'role',
                    ucfirst($role).($ok ? ' may do it' : ' is refused'));
            }
        }
    }
}
