<?php

declare(strict_types=1);

namespace LivingWeb\Connector;

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use LivingWeb\Connector\Console\RegisterToolsCommand;
use LivingWeb\Connector\Console\SyncCommand;
use LivingWeb\Connector\Exceptions\ConnectorException;
use LivingWeb\Connector\Http\CoreClient;
use LivingWeb\Connector\Http\Middleware\VerifyToolRequest;
use LivingWeb\Connector\Http\RequestSigner;
use LivingWeb\Connector\Tools\IdentityToken;
use LivingWeb\Connector\View\Components\Widget;

class ConnectorServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/servidge.php', 'servidge');

        // An app that published the 1.0 config as config/livingweb.php keeps its settings.
        $legacy = $this->app['config']->get('livingweb');
        if (is_array($legacy) && isset($legacy['base_url'])) {
            $this->app['config']->set('servidge', array_replace($this->app['config']->get('servidge', []), $legacy));
        }

        $this->app->singleton(RequestSigner::class, function (): RequestSigner {
            $keyId = (string) config('servidge.key_id');
            $secret = (string) config('servidge.secret');

            if ($keyId === '' || $secret === '') {
                throw ConnectorException::misconfigured('SERVIDGE_KEY_ID and SERVIDGE_SECRET are required');
            }

            return new RequestSigner($keyId, $secret);
        });

        $this->app->singleton(CoreClient::class, fn ($app): CoreClient => new CoreClient(
            $app->make(HttpFactory::class),
            $app->make(RequestSigner::class),
            rtrim((string) config('servidge.base_url'), '/'),
            (int) config('servidge.timeout', 15),
        ));

        $this->app->singleton(IdentityToken::class, fn (): IdentityToken => new IdentityToken(
            (string) config('servidge.key_id'),
            (string) config('servidge.secret'),
        ));

        $this->app->singleton(Syncer::class, function ($app): Syncer {
            $siteId = (string) config('servidge.site_id');

            if ($siteId === '') {
                throw ConnectorException::misconfigured('SERVIDGE_SITE_ID is required');
            }

            return new Syncer($app->make(CoreClient::class), $siteId, config('servidge.indexable', []));
        });
    }

    public function boot(): void
    {
        $this->publishes([__DIR__.'/../config/servidge.php' => config_path('servidge.php')], ['servidge-config', 'livingweb-config']);

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'servidge');
        // The 1.0 names keep working next to the new ones.
        Blade::component('servidge-widget', Widget::class);
        Blade::component('livingweb-widget', Widget::class);

        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('servidge.tools', VerifyToolRequest::class);
        $router->aliasMiddleware('livingweb.tools', VerifyToolRequest::class);

        if ($this->app->runningInConsole()) {
            $this->commands([SyncCommand::class, RegisterToolsCommand::class]);
        }

        if (config('servidge.observe', true)) {
            foreach (array_keys(config('servidge.indexable', [])) as $modelClass) {
                $modelClass::observe(IndexableObserver::class);
            }
        }
    }
}
