<?php

namespace Lara\Front\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Lara\Common\Models\Entity;
use Lara\Common\Models\Menu;
use Lara\Common\Models\MenuItem;
use Lara\Common\Models\ObjectRelated;
use Lara\Common\Models\Page;
use Lara\Common\Models\User;
use Lara\Front\Http\Lara\FrontActiveRoute;
use stdClass;
use Usamamuneerchaudhary\FilaRank\Schema\JsonLd;

/**
 * Loads single content objects, their SEO data, related items and page metadata.
 *
 * Extracted from the HasFrontObject trait, which is now a delegating shim.
 */
final class FrontObjectRepository
{
    public function __construct(
        private readonly FrontRouteResolver $routeResolver,
    ) {}

    /**
     * A missing object is a 404, rendered as the CMS error page on the requested URL.
     *
     * @return mixed
     */
    public function getSingleFrontObject(string $language, object $entity, string $slug)
    {

        $modelClass = $entity->getEntityModelClass();
        $collection = $modelClass::query();

        // eager loading
        if ($entity->hasImages()) {
            $collection = $collection->with('images');
        }
        if ($entity->hasVideos()) {
            $collection = $collection->with('videos');
        }
        if ($entity->hasVideoFiles()) {
            $collection = $collection->with('videofiles');
        }
        if ($entity->hasFiles()) {
            $collection = $collection->with('files');
        }

        // a slug can be numeric (a date, a year): only without a record of that slug is it taken for an id
        $object = (clone $collection)->where('language', $language)->where('slug', $slug)->first();

        if (! $object && ctype_digit($slug)) {
            $object = $collection->where('id', $slug)->first();
        }

        if (! $object) {
            abort(404);
        }

        return $object;

    }

    /**
     * @return int|string
     */
    public function getPageObjectId(?int $id, FrontActiveRoute $activeroute)
    {

        // first check the ID from the request (preview page)
        if ($id) {
            return $id;
        } else {
            // assume it is a page with a named route, inluding the ID !
            if (! empty($activeroute->getObjectId())) {
                return $activeroute->getObjectId();
            } else {
                abort(404);
            }
        }
    }

    /**
     * @return object
     */
    public function getHeroPage(object $object, ?object $menuTag, object $modulePage)
    {
        if ($object->hasHero()) {
            return $object;
        } else {
            if ($menuTag) {
                return $menuTag;
            } else {
                return $modulePage;
            }
        }
    }

    /**
     * Get related objects from other entities
     *
     * @return array|null
     */
    public function getFrontRelated($entity, int $id)
    {

        if ($entity->hasRelated()) {

            $relatedItems = ObjectRelated::where('entity_type', $entity->getEntityModelClass())
                ->where('entity_id', $id)
                ->first();

            $related = [];

            if ($relatedItems) {
                // Related Pages
                $relatedPages = $relatedItems->related_page_objects ?? [];
                foreach ($relatedPages as $rel) {

                    $item = new stdClass;
                    $object_id = $rel['page_object_id'];

                    // get related object
                    $object = Page::find($object_id);
                    if ($object) {
                        $item->title = $object->title;
                        $item->route = 'content.pages.show';
                        $item->params = [
                            'id' => $object->id,
                        ];
                        // the page's menu url, where content.pages.show would redirect to;
                        // route and params stay, so themes can still tell a page by its route
                        $menuUrl = $this->routeResolver->getPageMenuUrl($object);
                        $item->url = $menuUrl !== null ? url($menuUrl) : null;
                        $item->target = '_self';
                        $related[] = $item;
                    }

                }

                // Related Entity Objects
                $relatedEntityObjects = $relatedItems->related_entity_objects ?? [];

                foreach ($relatedEntityObjects as $rel) {

                    $item = new stdClass;

                    $object_id = $rel['object_id'];
                    $resource_slug = $rel['resource_slug'];

                    // get related object
                    $entity = Entity::where('resource_slug', $resource_slug)->first();
                    if ($entity) {
                        $modelClass = $entity->model_class;
                        $object = $modelClass::find($object_id);
                        if ($object) {

                            $item->title = $object->title;
                            $item->route = $this->routeResolver->getFrontSeoRoute($resource_slug, 'index').'.show';
                            $item->params = [
                                'slug' => $object->slug,
                            ];
                            $item->url = null;
                            $item->target = '_self';

                            // If the related object is a document, we need to get the document URL
                            if ($resource_slug == 'docs') {
                                $filename = $object->files?->entity_files[0]['doc_filename'] ?? null;
                                if (empty($filename)) {
                                    // a document without a file has nothing to link to
                                    continue;
                                }
                                $filepath = Storage::disk($entity->media_disk_files)->url($filename);
                                $item->route = null;
                                $item->params = null;
                                $item->url = $filepath;
                                $item->target = '_blank';
                            }

                            $related[] = $item;
                        }
                    }

                }

                // Related Entities
                $relatedEntities = $relatedItems->related_entities ?? [];
                foreach ($relatedEntities as $rel) {

                    $item = new stdClass;

                    $object_id = $rel['module_page_menu_id'];

                    // get related object
                    $object = MenuItem::find($object_id);
                    if ($object) {
                        $item->title = $object->title;
                        $item->route = $object->routename;
                        $item->params = null;
                        $item->url = null;
                        $item->target = '_self';

                        $related[] = $item;
                    }

                }

                // Related URLs (external links), after the internal items
                $relatedUrls = $relatedItems->related_urls ?? [];
                foreach ($relatedUrls as $rel) {

                    // only web links: rows can also be written outside the admin (imports),
                    // and a javascript: or data: url must never reach an href
                    $url = trim((string) ($rel['url'] ?? ''));
                    if (! in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
                        continue;
                    }

                    $item = new stdClass;
                    $item->title = trim((string) ($rel['title'] ?? '')) ?: $url;
                    $item->route = null;
                    $item->params = null;
                    $item->url = $url;
                    $item->target = '_blank';

                    $related[] = $item;

                }
            }

            // an item whose route does not exist (an unpublished menu item) cannot be linked
            return array_values(array_filter($related, fn (object $item): bool => $item->url !== null || ($item->route !== null && Route::has($item->route))));

        } else {
            return null;
        }

    }

    /**
     * Get the Lara Entity Class by key
     *
     * @return mixed|null
     */
    private function getFrontResourceBySlug(string $resourceSlug)
    {

        $lara = $this->getFrontLaraClass($resourceSlug);

        if ($lara) {
            $entity = new $lara;
        } else {
            $entity = null;
        }

        return $entity;

    }

    /**
     * Translate entity key to a full Lara Entity class name
     *
     * @return string
     */
    private function getFrontLaraClass(string $resourceSlug)
    {

        $laraClass = '\Lara\Common\Entities\\'.ucfirst($resourceSlug).'Entity';

        if (! class_exists($laraClass)) {

            $laraClass = '\Eve\Lara\\'.ucfirst($resourceSlug).'Entity';

            if (! class_exists($laraClass)) {

                $laraClass = null;

            }

        }

        return $laraClass;

    }

    /**
     * Get Page Block for Email
     *
     * @return mixed
     */
    public function getEmailPageContent(string $language, string $resourceSlug)
    {

        $slug = $resourceSlug.'-email-'.$language;

        $object = Page::langIs($language)
            ->where('cgroup', 'email')
            ->where('slug', $slug)->first();

        if (empty($object)) {

            $title = ucfirst($resourceSlug).' Email Title';

            // get default backend user
            $user = User::where('name', 'admin')->first();

            $object = $this->createNewModulePage($language, $title, 'email', $slug);

        }

        return $object;

    }

    /**
     * Create a specific module page
     *
     * @return mixed
     */
    private function createNewModulePage(string $language, string $title, string $cgroup, string $slug)
    {

        $superAdminId = User::role('superadmin')->value('id');

        $entity = Entity::where('resource_slug', 'pages')->first();
        $lara = $this->getFrontResourceBySlug($entity->resource_slug);
        $pageEntity = new $lara;

        $data = [
            'title' => $title,
            'menuroute' => '',
        ];

        $data = array_merge($data, ['user_id' => $superAdminId]);
        $data = array_merge($data, ['language' => $language]);
        $data = array_merge($data, ['slug' => $slug, 'slug_lock' => 1]);

        if ($pageEntity->hasBody()) {
            $data = array_merge($data, ['body' => '']);
        }
        if ($pageEntity->hasLead()) {
            $data = array_merge($data, ['lead' => '']);
        }
        if ($pageEntity->hasGroups()) {
            $data = array_merge($data, ['cgroup' => $cgroup]);
        }
        if ($pageEntity->hasStatus()) {
            $data = array_merge($data, ['publish' => 1, 'publish_from' => Carbon::now()]);
        }

        $newModulePage = Page::create($data);

        return $newModulePage;
    }

    /**
     * Find special Module Page by their Slug
     *
     * Most content entities, other that Pages, are often displayed as lists,
     * either with or without a master/detail structure.
     * Well known examples are blogs, team pages, events, etc.
     *
     * When a specific index method (!Page) is attached to a frontend menu item,
     * we automatically attach a special kind of page (called a 'module page') to this menu item.
     * A 'module page' is technically a Page object with a group value of 'module'.
     *
     * This so-called 'module page' can be seen as a 'container' in which the list is displayed.
     * Think of it as a Wordpress page, with a shortcode to a special plugin in it.
     *
     * This module page gives us the following advantages:
     * - we can add a custom intro (title, text, images, hooks) to the list
     * - we can assign custom layout to the module page
     * - we can add seo to the module page
     *
     * Because module page are fetched by their unique slugs ('team-index-module-[lang]'),
     * the slugs are always locked, and cannot be modified by webmasters.
     *
     * @return mixed
     */
    public function getModulePageBySlug(string $language, object $entity, string $method)
    {

        $modulePageSlug = $entity->getResourceSlug().'-'.$method.'-module-'.$language;
        $modulePage = Page::langIs($language)->where('cgroup', 'module')->where('slug', $modulePageSlug)->first();
        if (empty($modulePage)) {
            $modulePageTitle = ucfirst($entity->getResourceSlug()).' '.ucfirst($method).' Module Page';

            return $this->createNewModulePage($language, $modulePageTitle, 'module', $modulePageSlug);
        } else {
            return $modulePage;
        }
    }

    /**
     * Get SEO values for a specific object
     *
     * Fallback: default values
     *
     * @return stdClass
     */
    public function getSeo(object $object, ?object $fallback = null)
    {

        $data = new stdClass;

        $config = config('filarank');
        $data->config = $config;

        $fallbackTitle = $object && method_exists($object, 'getSeoTitleFallback')
            ? $object->getSeoTitleFallback()
            : null;

        $data->title = $object->seo->title ?? $fallbackTitle ?? $config['site']['name'];
        $data->fullTitle = $data->title === $config['site']['name']
            ? $data->title
            : $data->title.$config['site']['title_separator'].$config['site']['name'];

        $data->description = $object->seo->description ?? $config['site']['description'];
        $data->url = $object->seo->canonical_url ?? url()->current();

        if ($object->hasFeatured()) {
            $data->image = glideUrl($object->featured()->path, 1200, 630);
        } else {
            $data->image = $object->seo->og_image ?? $config['site']['og_image'];
        }

        $data->robots = array_filter([
            ($object->seo->noindex ?? false) ? 'noindex' : null,
            ($object->seo->nofollow ?? false) ? 'nofollow' : null,
        ]);

        $data->jsonLd = $config['render']['json_ld']
            ? JsonLd::for($object, $object->seo, $data->title, $data->description, $data->url, $data->image)
            : null;

        return $data;

    }

    /**
     * Get all the default SEO values
     *
     * The default SEO values are set on the home page. A language without a
     * home page falls back to the filarank config values.
     *
     * @return stdClass
     */
    public function getDefaultSeo(string $language)
    {

        $object = $this->getHomePageObject($language);
        $seo = $object?->seo;

        $data = new stdClass;

        $config = config('filarank');
        $data->config = $config;

        $data->title = $seo->title ?? $config['site']['name'];
        $data->fullTitle = $data->title === $config['site']['name']
            ? $data->title
            : $data->title.$config['site']['title_separator'].$config['site']['name'];

        $data->description = $seo->description ?? $config['site']['description'];
        $data->url = $seo->canonical_url ?? url()->current();

        if ($object?->hasFeatured()) {
            $data->image = glideUrl($object->featured()->path, 1200, 630);
        } else {
            $data->image = $seo->og_image ?? $config['site']['og_image'];
        }

        $data->robots = array_filter([
            ($seo->noindex ?? false) ? 'noindex' : null,
            ($seo->nofollow ?? false) ? 'nofollow' : null,
        ]);

        $data->jsonLd = $config['render']['json_ld']
            ? JsonLd::for($object, $seo, $data->title, $data->description, $data->url, $data->image)
            : null;

        return $data;

    }

    /**
     * Get the default SEO value for a specific key
     *
     * The default SEO values are set  on the home page
     *
     * @return string|null
     */
    private function getDefaultSeoByKey(string $language, string $key)
    {

        $object = $this->getHomePageObject($language);

        if ($object && isset($object->seo)) {
            $value = $object->seo->$key;
        } else {
            $value = null;
        }

        return $value;

    }

    /**
     * Get the HomePage
     *
     * If the Mainmenu is synced to the Pages,
     * get it from pages table directly (faster)
     *
     * If not, get the page ID from the menu table
     *
     * @return object|null
     */
    private function getHomePageObject(string $language)
    {

        $mainMenuID = $this->getFrontMainMnuId();

        if (! $mainMenuID) {
            return null;
        }

        // a language without any menu items has no root item, so there is
        // no home page to resolve
        $home = MenuItem::langIs($language)
            ->menuIs($mainMenuID)
            ->whereNull('parent_id')
            ->first();

        if (! $home || ! $home->object_id) {
            return null;
        }

        return Page::find($home->object_id);

    }

    /**
     * Check if the main menu exists
     * If not, create it
     *
     * @return int
     */
    private function getFrontMainMnuId()
    {

        $mainMenu = Menu::where('slug', 'main')->first();

        if (empty($mainMenu)) {

            // create main menu
            $newMainMenu = Menu::create([
                'title' => 'Main',
                'slug' => 'main',
            ]);

            return $newMainMenu->id;

        } else {

            return $mainMenu->id;
        }

    }

    public function getEntityListUrl($language, $entity, FrontActiveRoute $activeroute, $object, $menuTag, $ispreview): ?string
    {
        if ($ispreview) {
            return null;
        } else {
            if ($menuTag) {
                $node = MenuItem::where('language', $language)
                    ->where('entity_id', $entity->getEntityId())
                    ->where('tag_id', $menuTag->id)
                    ->first();
                if ($node) {
                    $url = url($language.'/'.$node->route);
                } else {
                    $url = $this->getDefaultEntityListUrl($language, $entity, $activeroute);
                }
            } else {
                $url = $this->getDefaultEntityListUrl($language, $entity, $activeroute);
            }

            return $url;
        }
    }

    private function getDefaultEntityListUrl($language, $entity, FrontActiveRoute $activeroute): string
    {
        $node = MenuItem::where('language', $language)
            ->where('entity_id', $entity->getEntityId())
            ->whereNull('tag_id')
            ->first();

        if ($node) {
            return url($language.'/'.$node->route);
        }

        $listRoute = $this->routeResolver->getEntityListRoute($entity, $activeroute);

        return $listRoute ? route($listRoute) : url($language);
    }

    public function isPreview($routename)
    {
        return Str::startsWith($routename, 'content.') || Str::startsWith($routename, 'contenttag.');
    }
}
