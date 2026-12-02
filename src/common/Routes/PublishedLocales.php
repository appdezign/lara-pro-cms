<?php

namespace Lara\Common\Routes;

use Illuminate\Database\QueryException;
use Lara\Common\Models\Language;
use Mcamara\LaravelLocalization\LaravelLocalization;
use WeakMap;

/**
 * The front is routed only in the published languages (`lara_sys_languages.publish`).
 *
 * The locales of `config/laravellocalization.php` are what a site can have; the published
 * languages are what it shows. Limiting the localization's supported locales to the published
 * ones (the default locale always stays) before the routes load means no routes and no route
 * cache for an unpublished language: `/en/...` is then a path of the default locale, and a plain
 * 404. The config is not changed, so the admin still works in every configured language.
 */
final class PublishedLocales
{
    /**
     * The localizations already limited: the route providers each load routes, one query is enough.
     *
     * @var WeakMap<LaravelLocalization, true>|null
     */
    private static ?WeakMap $applied = null;

    public static function apply(LaravelLocalization $localization): void
    {
        self::$applied ??= new WeakMap;

        if (isset(self::$applied[$localization])) {
            return;
        }

        self::$applied[$localization] = true;

        $publishedCodes = self::publishedCodes();

        if ($publishedCodes === null) {
            return;
        }

        $defaultLocale = $localization->getDefaultLocale();

        $locales = array_filter(
            $localization->getSupportedLocales(),
            fn (string $code): bool => $code === $defaultLocale || in_array($code, $publishedCodes, true),
            ARRAY_FILTER_USE_KEY,
        );

        $localization->setSupportedLocales($locales);
    }

    /**
     * @return list<string>|null null before setup, when there are no languages to go by
     */
    private static function publishedCodes(): ?array
    {
        try {
            $codes = Language::isPublished()->pluck('code')->all();
        } catch (QueryException) {
            return null;
        }

        return $codes === [] ? null : $codes;
    }
}
