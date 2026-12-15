<?php

return [
    /*
     * Route groups for the route extractor and catalog: a group's own URI prefix, and the prefixes every signed-in
     * person calls. A product overrides these in its own config/qa-kit.php.
     */
    'routes' => [
        'groups' => [],
        'shared_prefixes' => [],
        // Middleware (by name, before any `:`) that can refuse a request with 403.
        'refusal_middleware' => ['role', 'permission', 'admin'],
        // Roles a `role:` middleware always lets through (a product's global admin): never "denied" by it.
        'superuser_roles' => [],
        // URI prefixes where that pass does not hold: the route acts on the caller's OWN account of the role (a partner
        // route reading the caller's partner record), so a superuser is refused there and the register says so.
        'superuser_except' => [],
        // A middleware (by its exact name) that admits only certain roles without naming them, e.g. a product's
        // `'admin' => ['admin']`. Its roles are allowed and every other configured role is denied.
        'middleware_roles' => [],
        // Prefixes no person calls (webhooks, machine callbacks): never in the catalog, even under a shared prefix.
        'ignore_prefixes' => [],
    ],

    // The PART kinds a person sees (a page, a journey step, an email): they and every check inside them go through UI/UX
    // testing after developer testing (the non-technical group). Everything else is done once the developers pass it.
    'ux_kinds' => ['page', 'journey_step', 'email'],

    // v0.22.0: what a map node that declares no `curation` is (curated, draft or paused). Only curated work is claimed.
    // `curated` keeps a product that never declares one exactly as before; a product curating turn by turn sets `draft`.
    'curation' => [
        'default' => 'curated',
    ],

    // Where the frontend build publishes its page manifest (read over HTTP at extract time, never from disk).
    'page_manifest_url' => env('QA_KIT_PAGE_MANIFEST_URL'),

    // v0.29.0: work sessions (an assistant working in turns: tests, demos, assists) and their append-only logs, shared
    // from Portify (owner 2026-12-05). A product that already has these tables names them here; the kit's migration
    // creates them only when they do not exist, so nothing is renamed.
    'work' => [
        'sessions_table' => 'qa_work_sessions',
        'steps_table' => 'qa_work_steps',
    ],
];
