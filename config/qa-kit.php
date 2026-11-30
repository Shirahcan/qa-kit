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
    ],

    // The unit kinds a PERSON sees, which go through UI/UX testing after developer testing (the non-technical group).
    // Every other kind (API actions, jobs, switches...) is done once the developers pass it.
    'ux_kinds' => ['page', 'step', 'email'],

    // Where the frontend build publishes its page manifest (read over HTTP at extract time, never from disk).
    'page_manifest_url' => env('QA_KIT_PAGE_MANIFEST_URL'),
];
