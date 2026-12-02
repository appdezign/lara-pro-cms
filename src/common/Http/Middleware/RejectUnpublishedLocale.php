<?php

namespace Lara\Common\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use LaravelLocalization;
use Symfony\Component\HttpFoundation\Response;

/**
 * A URL in a language that is configured but not published is a plain 404.
 *
 * An unpublished language has no routes (PublishedLocales), so `/en/...` reaches the catch-all
 * 404 route of the default language, where the localization middleware would redirect it to
 * the default language. This runs last in the web group (the 404 page needs the session),
 * before those redirects.
 */
class RejectUnpublishedLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $firstSegment = $request->segment(1);

        $isUnpublishedLocale = $firstSegment !== null
            && array_key_exists($firstSegment, config('laravellocalization.supportedLocales'))
            && ! in_array($firstSegment, LaravelLocalization::getSupportedLanguagesKeys(), true);

        if ($isUnpublishedLocale) {
            abort(404);
        }

        return $next($request);
    }
}
