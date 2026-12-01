<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Website import for custom agents
    |--------------------------------------------------------------------------
    | Reading a website uses many AI tokens, so it can be switched off here
    | and later offered as a paid feature.
    */

    'custom_agent_website_import' => (bool) env('FEATURE_CUSTOM_AGENT_WEBSITE_IMPORT', true),
];
