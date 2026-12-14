<?php

namespace Shirahcan\QaKit\Extract;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Str;

/**
 * The WRITE actions a person can take, read from the route table, grouped by role. No hand list: a route joins the
 * catalog the moment it is registered.
 *
 * Config `qa-kit.routes`:
 * - `groups`: role => that role's own URI prefix (e.g. `client` => `api/v1/client/`);
 * - `shared_prefixes`: prefixes every signed-in person calls (group `shared`);
 * - `ignore_prefixes`: prefixes no person calls (a provider's webhook, a machine callback), never in the catalog;
 * - `refusal_middleware`: middleware names that can refuse with 403 (role, permission, a case-access check).
 *
 * Each action carries its method, URI with `{placeholders}`, route name, a summary (the controller method's docblock,
 * else the route name in words), the roles its `role:` middleware allows, and its FormRequest rules as fields when the
 * controller takes one (a route that validates inline names its fields in its own 422 instead).
 */
class RouteCatalog
{
    private const WRITES = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /** @var array<string, string> */
    protected array $groups;

    /** @var list<string> */
    protected array $sharedPrefixes;

    /** @var list<array<string, mixed>>|null */
    private ?array $all = null;

    public function __construct(protected Router $router, ?array $groups = null, ?array $sharedPrefixes = null)
    {
        $this->groups = $groups ?? (array) config('qa-kit.routes.groups', []);
        $this->sharedPrefixes = $sharedPrefixes ?? (array) config('qa-kit.routes.shared_prefixes', []);
    }

    /** @return list<string> */
    public function roles(): array
    {
        return array_keys($this->groups);
    }

    /** @return list<array{group: string, method: string, uri: string, name: ?string, summary: string, route: Route}> */
    public function all(): array
    {
        if ($this->all !== null) {
            return $this->all;
        }
        $out = [];
        foreach ($this->router->getRoutes()->getRoutes() as $route) {
            $method = $this->writeMethod($route);
            $group = $method === null ? null : $this->groupOf($route->uri());
            if ($group === null) {
                continue;
            }
            $out[] = ['group' => $group, 'method' => $method, 'uri' => $route->uri(), 'name' => $route->getName(), 'summary' => $this->summary($route), 'route' => $route];
        }

        return $this->all = $out;
    }

    /**
     * The actions whose URI, name or summary match the words, best first.
     *
     * @return list<array{group: string, method: string, uri: string, name: ?string, summary: string, fields: array<string, string>}>
     */
    public function search(string $query, ?string $role = null, int $limit = 12): array
    {
        $words = array_values(array_filter(preg_split('/[^a-z0-9]+/', Str::lower($query)) ?: [], fn ($w) => strlen($w) > 1));
        $scored = [];
        foreach ($this->all() as $a) {
            if ($role !== null && $a['group'] !== $role && $a['group'] !== 'shared') {
                continue;
            }
            $hay = Str::lower($a['uri'].' '.$a['name'].' '.$a['summary']);
            $score = 0;
            foreach ($words as $w) {
                $score += str_contains($hay, $w) ? (str_contains(Str::lower($a['uri']), $w) ? 2 : 1) : 0;
            }
            if ($words === [] || $score > 0) {
                $scored[] = [$score, $a];
            }
        }
        usort($scored, fn ($x, $y) => $y[0] <=> $x[0]);

        return array_map(fn ($s) => $this->present($s[1]), array_slice($scored, 0, $limit));
    }

    /** The catalog action a method + concrete path hits, or null when it is not a person's write action. */
    public function match(string $method, string $uri): ?array
    {
        $method = strtoupper($method);
        $path = '/'.ltrim((string) parse_url($uri, PHP_URL_PATH), '/');
        foreach ($this->all() as $a) {
            if ($a['method'] === $method && preg_match($this->regex($a['uri']), $path) === 1) {
                return $a;
            }
        }

        return null;
    }

    public function present(array $a): array
    {
        return ['group' => $a['group'], 'method' => $a['method'], 'uri' => $a['uri'], 'name' => $a['name'], 'summary' => $a['summary'], 'fields' => $this->fields($a['route'])];
    }

    public function groupOf(string $uri): ?string
    {
        foreach ((array) config('qa-kit.routes.ignore_prefixes', []) as $prefix) {
            if (str_starts_with($uri, $prefix)) {
                return null;
            }
        }
        foreach ($this->groups as $role => $prefix) {
            if (str_starts_with($uri, $prefix)) {
                return $role;
            }
        }
        foreach ($this->sharedPrefixes as $prefix) {
            if (str_starts_with($uri, $prefix)) {
                return 'shared';
            }
        }

        return null;
    }

    /**
     * @return list<string> the roles a route's `role:` middleware names, plus the roles a named middleware stands for
     *                      (`routes.middleware_roles`, e.g. a product's `admin` middleware = admins only); empty when none
     */
    public function allowedRoles(Route $route): array
    {
        $roles = [];
        // 2026-12-14: a route behind a product's admin-only middleware (no `role:`) read as open to every role, so the
        // register said a client, consultant, employer and partner were each ALLOWED on admin routes.
        $named = (array) config('qa-kit.routes.middleware_roles', []);
        foreach ($route->gatherMiddleware() as $m) {
            if (! is_string($m)) {
                continue;
            }
            if (str_starts_with($m, 'role:')) {
                $roles = array_merge($roles, array_map('trim', preg_split('/[,|]/', substr($m, 5)) ?: []));
            } elseif (isset($named[$m])) {
                $roles = array_merge($roles, (array) $named[$m]);
            }
        }

        return array_values(array_unique(array_filter($roles)));
    }

    public function canRefuse(Route $route): bool
    {
        $names = (array) config('qa-kit.routes.refusal_middleware', ['role', 'permission', 'admin']);
        foreach ($route->gatherMiddleware() as $m) {
            if (is_string($m) && in_array(explode(':', $m, 2)[0], $names, true)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, string> field => its rules, from the controller's FormRequest; empty when it validates inline */
    public function fields(Route $route): array
    {
        $method = $this->method($route);
        if ($method === null) {
            return [];
        }
        foreach ($method->getParameters() as $p) {
            $type = $p->getType();
            $class = $type instanceof \ReflectionNamedType && ! $type->isBuiltin() ? $type->getName() : null;
            if ($class === null || ! is_subclass_of($class, FormRequest::class) || ! method_exists($class, 'rules')) {
                continue;
            }
            try {
                $rules = (new \ReflectionClass($class))->newInstanceWithoutConstructor()->rules();
            } catch (\Throwable) {
                return []; // rules() that read the request cannot be read without one; its own 422 names them.
            }

            return array_map(fn ($r) => is_array($r) ? implode('|', array_map(fn ($x) => is_string($x) ? $x : class_basename($x), $r)) : (is_string($r) ? $r : class_basename($r)), (array) $rules);
        }

        return [];
    }

    private function regex(string $uri): string
    {
        return '#^/'.preg_replace('/\\\\\{[^}]+\\\\\}/', '[^/]+', preg_quote($uri, '#')).'$#';
    }

    private function writeMethod(Route $route): ?string
    {
        foreach ($route->methods() as $m) {
            if (in_array($m, self::WRITES, true)) {
                return $m;
            }
        }

        return null;
    }

    private function summary(Route $route): string
    {
        $doc = preg_replace(['#^\s*/\*\*#', '#\*/\s*$#'], '', $this->method($route)?->getDocComment() ?: '');
        $lines = array_values(array_filter(array_map(fn ($l) => trim(ltrim(trim($l), '/*')), explode("\n", $doc)),
            fn ($l) => $l !== '' && ! str_starts_with($l, '@') && ! preg_match('#^(GET|POST|PUT|PATCH|DELETE)\s+/#', $l)));
        $text = trim(implode(' ', array_slice($lines, 0, 2)));

        return $text !== '' ? Str::limit($text, 220) : Str::headline(str_replace(['.', '-'], ' ', (string) ($route->getName() ?? $route->uri())));
    }

    private function method(Route $route): ?\ReflectionMethod
    {
        $uses = $route->getAction('uses');
        if (! is_string($uses) || ! str_contains($uses, '@')) {
            return null;
        }
        [$class, $fn] = explode('@', $uses, 2);
        try {
            return new \ReflectionMethod($class, $fn);
        } catch (\Throwable) {
            return null;
        }
    }
}
