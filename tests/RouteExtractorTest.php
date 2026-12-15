<?php

namespace Shirahcan\QaKit\Tests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Controller;
use Shirahcan\QaKit\Extract\RouteCatalog;
use Shirahcan\QaKit\Extract\RouteExtractor;

class RouteExtractorTest extends RegisterTestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('qa-kit.routes.groups', ['client' => 'api/v1/client/', 'consultant' => 'api/v1/consultant/']);
        $app['config']->set('qa-kit.routes.shared_prefixes', ['api/v1/cases/']);
    }

    protected function defineRoutes($router): void
    {
        $router->post('api/v1/client/cases/{caseId}/notes', [FakeNotesController::class, 'store'])->middleware(['auth', 'role:client']);
        $router->post('api/v1/cases/{caseId}/messages', [FakeNotesController::class, 'message'])->middleware(['auth']);
        $router->get('api/v1/client/cases', [FakeNotesController::class, 'message']);
        $router->post('api/v1/admin/x', [FakeNotesController::class, 'message']);
        $router->post('api/v1/client/notes/submit', [FakeNotesController::class, 'message'])->middleware(['auth', 'role:client']);
    }

    public function test_each_write_route_yields_its_unit_fields_refusals_and_roles(): void
    {
        $units = iterator_to_array((function () {
            foreach (app(RouteExtractor::class)->extract() as $u) {
                yield $u->key => $u;
            }
        })());
        $note = 'route:POST api/v1/client/cases/{caseId}/notes';

        $this->assertSame([
            $note,
            $note.'#field:body',
            $note.'#field:pinned',
            $note.'#refuse:422',
            $note.'#refuse:404',
            $note.'#refuse:403',
            $note.'#role:client:allowed',
            $note.'#role:consultant:denied',
            'route:POST api/v1/cases/{caseId}/messages',
            'route:POST api/v1/cases/{caseId}/messages#refuse:422',
            'route:POST api/v1/cases/{caseId}/messages#refuse:404',
            // It names no record, so it cannot answer "not found": no #refuse:404 (2026-12-13).
            'route:POST api/v1/client/notes/submit',
            'route:POST api/v1/client/notes/submit#refuse:422',
            'route:POST api/v1/client/notes/submit#refuse:403',
            'route:POST api/v1/client/notes/submit#role:client:allowed',
            'route:POST api/v1/client/notes/submit#role:consultant:denied',
        ], array_keys($units), 'no GET, no admin route; an open shared route has nothing to deny');
        $this->assertSame('required|string|max:5000', $units[$note.'#field:body']->detail['rules']);
        $this->assertSame('Add a note to a case.', $units[$note]->title, 'the summary is the controller docblock');
    }

    public function test_a_superuser_role_is_never_denied_by_a_role_middleware(): void
    {
        config()->set('qa-kit.routes.superuser_roles', ['consultant']);
        $keys = [];
        foreach (app(RouteExtractor::class)->extract() as $u) {
            $keys[] = $u->key;
        }
        $note = 'route:POST api/v1/client/cases/{caseId}/notes';

        $this->assertContains($note.'#role:consultant:allowed', $keys);
        $this->assertNotContains($note.'#role:consultant:denied', $keys);
    }

    /** 2026-12-14: Portify's partner routes act on the caller's own partner account, so an admin is refused there. */
    public function test_a_superuser_is_denied_where_the_route_needs_their_own_account(): void
    {
        config()->set('qa-kit.routes.superuser_roles', ['consultant']);
        config()->set('qa-kit.routes.superuser_except', ['api/v1/client/']);
        $keys = [];
        foreach (app(RouteExtractor::class)->extract() as $u) {
            $keys[] = $u->key;
        }
        $note = 'route:POST api/v1/client/cases/{caseId}/notes';

        $this->assertContains($note.'#role:consultant:denied', $keys);
        $this->assertNotContains($note.'#role:consultant:allowed', $keys);
    }

    /** 2026-12-14: an admin-only middleware that names no role read as open to everyone ("client allowed"). */
    public function test_a_middleware_that_stands_for_roles_allows_only_those(): void
    {
        $route = (new \Illuminate\Routing\Route(['POST'], 'api/v1/cases/{caseId}/lock', fn () => null))->middleware(['auth', 'admin']);
        $catalog = app(RouteCatalog::class);

        $this->assertSame([], $catalog->allowedRoles($route), 'without the mapping it names no role');

        config()->set('qa-kit.routes.middleware_roles', ['admin' => ['admin']]);
        $this->assertSame(['admin'], $catalog->allowedRoles($route));
    }

    public function test_an_ignored_prefix_never_reaches_the_catalog(): void
    {
        config()->set('qa-kit.routes.ignore_prefixes', ['api/v1/cases/']);
        $keys = [];
        foreach (app(RouteExtractor::class)->extract() as $u) {
            $keys[] = $u->key;
        }

        $this->assertNotContains('route:POST api/v1/cases/{caseId}/messages', $keys);
        $this->assertContains('route:POST api/v1/client/cases/{caseId}/notes', $keys);
    }

    public function test_match_finds_a_route_from_its_concrete_path(): void
    {
        $catalog = app(RouteCatalog::class);
        $this->assertSame('api/v1/client/cases/{caseId}/notes', $catalog->match('post', '/api/v1/client/cases/abc_1/notes')['uri']);
        $this->assertNull($catalog->match('POST', 'api/v1/admin/x'));
        $this->assertSame(['client', 'consultant'], $catalog->roles());
    }
}

class FakeNoteRequest extends FormRequest
{
    public function rules(): array
    {
        return ['body' => 'required|string|max:5000', 'pinned' => ['nullable', 'boolean']];
    }
}

class FakeNotesController extends Controller
{
    /** Add a note to a case. */
    public function store(FakeNoteRequest $request, string $caseId) {}

    public function message(string $caseId = '') {}
}
