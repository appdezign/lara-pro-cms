<?php

namespace Lara\Front\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The cache key prefix of every widget.
 *
 * The prefix holds a generation, so all cached widget HTML can be dropped at once (after a deploy
 * with changed views) without clearing the whole cache: the file store cannot forget keys by prefix
 * or tag. Entries of an older generation are no longer read and expire with `widget_cache_time`.
 */
final class WidgetCache
{
    private const GENERATION_KEY = 'lara.widgets.generation';

    public static function prefix(): string
    {
        return 'lara.widgets.'.Cache::rememberForever(self::GENERATION_KEY, fn (): string => Str::random(8)).'.';
    }

    public static function flush(): void
    {
        Cache::forever(self::GENERATION_KEY, Str::random(8));
    }
}
