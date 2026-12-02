<?php

namespace Lara\Common\Providers;

use Awcodes\Curator\Facades\Curator;
use Awcodes\Curator\Facades\Glide;
use Awcodes\Curator\Models\Media;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Lara\Common\Console\LaraRouteCacheCommand;
use Lara\Common\Console\RefreshMenuRouteNamesCommand;
use Lara\Common\Entities\EntityRegistry;
use Lara\Common\Http\Controllers\Setup\Concerns\HasSetup;
use Lara\Common\Http\Middleware\DateLocale;
use Lara\Common\Http\Middleware\RejectUnpublishedLocale;
use Lara\Common\Models;
use Lara\Common\Models\Entity;
use Lara\Common\Policies;
use Lara\Common\Routes\RouteTagIndex;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRoutes;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationViewPath;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use PragmaRX\Google2FALaravel\Middleware;
use Spatie\Permission\Models\Role;
use Spatie\ResponseCache\Middlewares\CacheResponse;
use Spatie\ResponseCache\Middlewares\DoNotCacheResponse;

class LaraCommonServiceProvider extends ServiceProvider
{
    use HasSetup;

    /**
     * Bootstrap the module services.
     *
     * @return void
     */
    public function boot(Router $router)
    {

        // Trust the proxies in front of the site (Cloudflare, local proxies), see config/lara.php
        TrustProxies::at(config('lara.trusted_proxies', []));

        // Publish Config
        $this->publishes([
            __DIR__.'/../../../config/lara-common.php' => config_path('lara-common.php'),
        ], 'lara');

        // Load Views
        $this->loadViewsFrom(__DIR__.'/../../../resources/views/common', 'lara-common');

        // Load Translations
        $this->loadTranslationsFrom(app()->langPath().'/vendor/lara-common', 'lara-common');

        // register global middleware
        $router->aliasMiddleware('dateLocale', DateLocale::class);

        // $router->aliasMiddleware('lara2fa', Middleware::class);

        $router->aliasMiddleware('localize', LaravelLocalizationRoutes::class);
        $router->aliasMiddleware('localizationRedirect', LaravelLocalizationRedirectFilter::class);
        $router->aliasMiddleware('localeSessionRedirect', LocaleSessionRedirect::class);
        $router->aliasMiddleware('localeViewPath', LaravelLocalizationViewPath::class);

        // only published languages are routed: a URL in an unpublished one is a 404, not a redirect
        // (last in the web group: after the session, before the localization redirects of the route groups)
        $router->pushMiddlewareToGroup('web', RejectUnpublishedLocale::class);

        $router->aliasMiddleware('cacheResponse', CacheResponse::class);
        $router->aliasMiddleware('doNotCacheResponse', DoNotCacheResponse::class);

        Gate::policy(Models\Cta::class, Policies\CtaPolicy::class);
        Gate::policy(Entity::class, Policies\EntityPolicy::class);
        Gate::policy(Models\Menu::class, Policies\MenuPolicy::class);
        Gate::policy(Models\MenuItem::class, Policies\MenuItemPolicy::class);
        Gate::policy(Models\Page::class, Policies\PagePolicy::class);
        Gate::policy(Models\Setting::class, Policies\SettingPolicy::class);
        Gate::policy(Models\Translation::class, Policies\TranslationPolicy::class);
        Gate::policy(Models\Translation::class, Policies\TranslationPolicy::class);
        Gate::policy(Models\LaraWidget::class, Policies\WidgetPolicy::class);

        // 3rd party libraries
        Gate::policy(Role::class, Policies\RolePolicy::class);
        Gate::policy(Media::class, Policies\MediaPolicy::class);

        /**
         * Override Image cache directories
         */
        if (! $this->laraNeedsSetup() && ! App::runningInConsole()) {

            $paths = [];
            $entities = Entity::get();

            foreach ($entities as $entity) {

                $path = Storage::disk('public')->path($entity->resource_slug);

                // check if directory exists
                if (! is_dir($path)) {
                    // create media directory for this entity
                    mkdir($path);
                }
                // add path to array
                $paths[] = $path;
            }

            config(['lara-image-cache.paths' => $paths]);

        }

    }

    /**
     * Register the module services.
     *
     * @return void
     */
    public function register()
    {

        // Merge config
        $this->mergeConfigFrom(__DIR__.'/../../../config/lara.php', 'lara');
        $this->mergeConfigFrom(__DIR__.'/../../../config/lara-common.php', 'lara-common');

        // Entity configuration: one cached copy per request, one cache key overall
        $this->app->singleton(EntityRegistry::class);

        // Routable tags, read once and grouped, instead of one query per
        // entity while the front route files are evaluated
        $this->app->singleton(RouteTagIndex::class);

        // Register commands
        $this->commands([
            LaraRouteCacheCommand::class,
            RefreshMenuRouteNamesCommand::class,
        ]);

        // set media path for Glide (awcodes/curator)
        Glide::basePath('glide');

        // Curator settings for Media Resource
        Curator::maxSize(config('lara.uploads.max_size', 3000));
        Curator::imageResizeMode(config('lara.uploads.images.resize_mode', 'contain'));
        Curator::imageResizeTargetWidth(config('lara.uploads.images.max_width', 1920));
        Curator::imageResizeTargetHeight(config('lara.uploads.images.max_height', 1920));

    }
}
