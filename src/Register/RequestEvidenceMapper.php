<?php

namespace Shirahcan\QaKit\Register;

/**
 * Turns one recorded request into the unit keys it exercised (the same keys RouteExtractor writes):
 * - 2xx: the route unit and `#role:{role}:allowed` for the actor's roles;
 * - 422: `#refuse:422` and `#field:{name}` for each field that failed;
 * - 403: `#refuse:403` and `#role:{role}:denied`; 404: `#refuse:404`.
 * Anything else (a 5xx, a redirect) exercises only the route unit: it is evidence, never coverage of a refusal.
 */
class RequestEvidenceMapper
{
    /**
     * @param  list<string>  $failedFields
     * @param  list<string>  $roles
     * @return list<string>
     */
    public function keys(string $method, string $uri, int $status, array $failedFields = [], array $roles = []): array
    {
        $unit = 'route:'.strtoupper($method).' '.ltrim($uri, '/');
        $keys = [$unit];
        if ($status >= 200 && $status < 300) {
            foreach ($roles as $role) {
                $keys[] = "{$unit}#role:{$role}:allowed";
            }
        } elseif ($status === 422) {
            $keys[] = "{$unit}#refuse:422";
            foreach ($failedFields as $field) {
                // `items.0.name` is the rule `items.*.name`
                $keys[] = "{$unit}#field:".preg_replace('/\.\d+(?=\.|$)/', '.*', $field);
            }
        } elseif ($status === 403) {
            $keys[] = "{$unit}#refuse:403";
            foreach ($roles as $role) {
                $keys[] = "{$unit}#role:{$role}:denied";
            }
        } elseif ($status === 404) {
            $keys[] = "{$unit}#refuse:404";
        }

        return array_values(array_unique($keys));
    }
}
