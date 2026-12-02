<?php

declare(strict_types=1);

// Each setting reads SERVIDGE_*; the older LIVINGWEB_* names still work as a fallback.
return [

    // Base URL of the Servidge core, without a trailing slash.
    'base_url' => env('SERVIDGE_BASE_URL', env('LIVINGWEB_BASE_URL', 'https://servidge.com/livingweb')),

    // Connector key (server to server). Minted in the customer portal under
    // API keys; the secret is shown once.
    'key_id' => env('SERVIDGE_KEY_ID', env('LIVINGWEB_KEY_ID')),
    'secret' => env('SERVIDGE_SECRET', env('LIVINGWEB_SECRET')),

    // The site this application syncs to, from the portal's Sites page.
    'site_id' => env('SERVIDGE_SITE_ID', env('LIVINGWEB_SITE_ID')),

    // Widget key (public) embedded by the <x-servidge-widget /> component.
    'widget_key_id' => env('SERVIDGE_WIDGET_KEY_ID', env('LIVINGWEB_WIDGET_KEY_ID')),

    // URL of the widget script. Defaults to the core's CDN path.
    'widget_url' => env('SERVIDGE_WIDGET_URL', env('LIVINGWEB_WIDGET_URL')),

    /*
     * Models whose public records should be indexed, each mapped by a class
     * implementing LivingWeb\Connector\Contracts\DocumentMapper. Example:
     *
     *   App\Models\Page::class => App\Servidge\PageMapper::class,
     */
    'indexable' => [],

    // Push changes as they happen (model observers). Turn off to rely only
    // on the scheduled `servidge:sync` reconciliation.
    'observe' => env('SERVIDGE_OBSERVE', env('LIVINGWEB_OBSERVE', true)),

    // Queue connection and name for observer pushes; null runs them inline.
    'queue' => env('SERVIDGE_QUEUE', env('LIVINGWEB_QUEUE')),

    /*
     * Identity tokens for signed-in users (identity.md). With `auto` on, the
     * <x-servidge-widget /> component mints one for the authenticated user
     * so the assistant can use this application's tools for them. The
     * subject is the user's auth identifier; your tool endpoints receive it
     * back and authorise against it.
     */
    'identity' => [
        'auto' => env('SERVIDGE_IDENTITY_AUTO', env('LIVINGWEB_IDENTITY_AUTO', true)),
        'guard' => env('SERVIDGE_IDENTITY_GUARD', env('LIVINGWEB_IDENTITY_GUARD')),
        'email_attribute' => 'email',
        'name_attribute' => 'name',
        'ttl' => (int) env('SERVIDGE_IDENTITY_TTL', env('LIVINGWEB_IDENTITY_TTL', 3600)),
    ],

    /*
     * Tools this application exposes to the assistant (tools.md). Register
     * them with `php artisan servidge:tools:register`; protect the routes
     * with the `servidge.tools` middleware. Relative endpoints are resolved
     * with url(). Example:
     *
     *   [
     *       'name' => 'order_lookup',
     *       'title' => 'Look up an order',
     *       'description' => 'Status and delivery estimate of one of the signed-in customer\'s orders.',
     *       'endpoint' => '/servidge/tools/order_lookup',
     *       'input_schema' => ['type' => 'object', 'properties' => ['order_id' => ['type' => 'string', 'pattern' => '^[0-9]{1,12}$']], 'required' => ['order_id']],
     *       'requires_identity' => true,
     *       'requires_confirmation' => false,
     *   ],
     */
    'tools' => [],

    // HTTP timeout in seconds for calls to the core.
    'timeout' => (int) env('SERVIDGE_TIMEOUT', env('LIVINGWEB_TIMEOUT', 15)),

];
