<?php

return [
    /*
     * Route groups for the route extractor and catalog: a group's own URI prefix, and the prefixes every signed-in
     * person calls. A product overrides these in its own config/qa-kit.php.
     */
    'routes' => [
        'groups' => [],
        'shared_prefixes' => [],
    ],

    // Where the frontend build publishes its page manifest (read over HTTP at extract time, never from disk).
    'page_manifest_url' => env('QA_KIT_PAGE_MANIFEST_URL'),
];
