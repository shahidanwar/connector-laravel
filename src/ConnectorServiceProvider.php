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
        $this->mergeConfigFrom(__DIR__.'/../config/livingweb.php', 'livingweb');

        $this->app->singleton(RequestSigner::class, function (): RequestSigner {
            $keyId = (string) config('livingweb.key_id');
            $secret = (string) config('livingweb.secret');

            if ($keyId === '' || $secret === '') {
                throw ConnectorException::misconfigured('LIVINGWEB_KEY_ID and LIVINGWEB_SECRET are required');
            }

            return new RequestSigner($keyId, $secret);
        });

        $this->app->singleton(CoreClient::class, fn ($app): CoreClient => new CoreClient(
            $app->make(HttpFactory::class),
            $app->make(RequestSigner::class),
            rtrim((string) config('livingweb.base_url'), '/'),
            (int) config('livingweb.timeout', 15),
        ));

        $this->app->singleton(IdentityToken::class, fn (): IdentityToken => new IdentityToken(
            (string) config('livingweb.key_id'),
            (string) config('livingweb.secret'),
        ));

        $this->app->singleton(Syncer::class, function ($app): Syncer {
            $siteId = (string) config('livingweb.site_id');

            if ($siteId === '') {
                throw ConnectorException::misconfigured('LIVINGWEB_SITE_ID is required');
            }

            return new Syncer($app->make(CoreClient::class), $siteId, config('livingweb.indexable', []));
        });
    }

    public function boot(): void
    {
        $this->publishes([__DIR__.'/../config/livingweb.php' => config_path('livingweb.php')], 'livingweb-config');

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'livingweb');
        Blade::component('livingweb-widget', Widget::class);

        $this->app->make(Router::class)->aliasMiddleware('livingweb.tools', VerifyToolRequest::class);

        if ($this->app->runningInConsole()) {
            $this->commands([SyncCommand::class, RegisterToolsCommand::class]);
        }

        if (config('livingweb.observe', true)) {
            foreach (array_keys(config('livingweb.indexable', [])) as $modelClass) {
                $modelClass::observe(IndexableObserver::class);
            }
        }
    }
}
