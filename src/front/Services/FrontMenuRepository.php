<?php

namespace Lara\Front\Services;

use Cache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Lara\Common\Models\Menu;
use Lara\Common\Models\MenuItem;
use Lara\Common\Models\Page;
use Lara\Common\Models\Tag;
use Lara\Common\Routes\FrontRouteContext;
use stdClass;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Menu lookups for front pages: the main menu, active trail, menu tags and entity routes.
 *
 * Extracted from the HasFrontMenu trait, which is now a delegating shim.
 */
final class FrontMenuRepository
{
    public function __construct(
        private readonly FrontRouteResolver $routeResolver,
        private readonly FrontTermRepository $termRepository,
    ) {}

    /**
     * Get the HomePage
     *
     * @return Page|null
     */
    public function getHomePage(string $language)
    {

        $mainMenuID = $this->getMainMenuId();
        if ($mainMenuID) {
            $homeMenuItem = MenuItem::langIs($language)
                ->menuIs($mainMenuID)
                ->whereNull('parent_id')
                ->where('is_home', 1)
                ->first();
            if ($homeMenuItem && $homeMenuItem->object_id) {
                return Page::find($homeMenuItem->object_id);
            } else {
                return null;
            }
        } else {
            return null;
        }

    }

    /**
     * Check if the main menu exists
     * If not, create it
     *
     * @return int
     */
    public function getMainMenuId()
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

    /**
     * Get the full path of the active menu item
     *
     * @param  bool  $getIdOnly
     * @return array
     */
    public function getActiveMenuArray($getIdOnly = false)
    {

        $base_url = URL::to('/');
        $slug = substr(URL::current(), strlen($base_url));
        $route = substr($slug, 4);
        $language = substr($slug, 1, 2);
        $routename = $this->getRouteFromSlug($slug);

        $activeMenuArray = [];

        if ($routename === null) {
            return $activeMenuArray;
        }

        // menu routes know their menu item, also when the same entity is in the menu twice
        $contextMenuItem = $this->getContextMenuItem($routename);

        if ($contextMenuItem) {

            $activeMenuArray[] = $getIdOnly ? $contextMenuItem->id : $contextMenuItem;

            return $this->getMenuParent($contextMenuItem, $activeMenuArray, $getIdOnly);

        }

        if ($routename == 'special.home.show') {

            // HOME PAGE
            $activeMenuItem = MenuItem::where('routename', $routename)->first();

            if ($activeMenuItem) {

                // add current menu item
                if ($getIdOnly) {
                    $activeMenuArray[] = $activeMenuItem->id;
                } else {
                    $activeMenuArray[] = $activeMenuItem;
                }

            }

        } else {

            $routeparts = explode('.', $routename);

            if (end($routeparts) == 'show') {

                // detail page, get parent
                $routepos = strrpos($route, '/');
                $route = substr($route, 0, $routepos);

                $rnamepos = strrpos($routename, '.');
                $routename = substr($routename, 0, $rnamepos);

            } else {

                // remove tags from routename
                $prefix = $routeparts[0];
                $resourceSlug = $routeparts[1];
                $method = end($routeparts);
                $routename = $prefix.'.'.$resourceSlug.'.'.$method;

            }

            // find by url
            $activeMenuItem = MenuItem::langIs($language)->where('route', $route)->first();

            if (! $activeMenuItem) {
                // find by routename
                $activeMenuItem = MenuItem::langIs($language)->where('routename', $routename)->first();
            }

            if ($activeMenuItem) {

                // add current menu item
                if ($getIdOnly) {
                    $activeMenuArray[] = $activeMenuItem->id;
                } else {
                    $activeMenuArray[] = $activeMenuItem;
                }

                // add parents
                $activeMenuArray = $this->getMenuParent($activeMenuItem, $activeMenuArray, $getIdOnly);

            }

        }

        return $activeMenuArray;

    }

    /**
     * Get the Laravel route name from the given url
     *
     * Null when no named route matches: the 404 page asks for the active menu of a URL
     * that may have no route at all (a published language without a home page).
     */
    private function getRouteFromSlug(string $slug): ?string
    {
        try {
            return app('router')->getRoutes()->match(app('request')->create($slug))->getName();
        } catch (HttpException) {
            return null;
        }
    }

    public function getMenuTag(string $language, object $entity, Request $request)
    {

        // NOTE: v10

        $tag = null;

        if ($entity->getCgroup() == 'entity') {
            $activeMenuItem = $this->getActiveMenuItem($language);
            if ($activeMenuItem) {
                $tag_id = $activeMenuItem->tag_id;
                if ($tag_id) {
                    $tag = Tag::find($tag_id);
                }
            }
        }

        return $tag;

    }

    public function getSingleMenuTag(string $language, object $entity, Request $request)
    {

        if ($entity->getCgroup() == 'entity') {

            $defaultTaxonomy = $this->termRepository->getFrontDefaultTaxonomy();
            $tax = $defaultTaxonomy->slug;

            if ($request->has($tax)) {

                $tagSlug = $request->get($tax);
                $tag = Tag::where('taxonomy_id', $defaultTaxonomy->id)->where('slug', $tagSlug)->first();
                if ($tag) {
                    return $tag;
                } else {
                    return null;
                }
            } else {
                return null;
            }

        } else {
            return null;
        }

    }

    /**
     * Get the active Menu Item object, based on the current url
     *
     * @return mixed
     */
    private function getActiveMenuItem(string $language)
    {
        // NOTE: v10

        $base_url = URL::to('/');
        $slug = substr(URL::current(), strlen($base_url));
        $routename = $this->routeResolver->getRouteFromUrl($slug);
        $url = substr($slug, 4);

        $contextMenuItem = $this->getContextMenuItem($routename);

        if ($contextMenuItem) {
            return $contextMenuItem;
        }

        if ($routename == 'special.home.show') {

            $activeMenuItem = MenuItem::langIs($language)->where('routename', $routename)->first();

        } else {

            // Get parent routename
            $routename = $this->getParentRoutename($routename);

            // Get parent url
            $url = $this->getParentUrl($routename, $url);

            // Find by URL
            $activeMenuItem = MenuItem::langIs($language)->where('route', $url)->first();

            if (empty($activeMenuItem)) {
                // Find by routename
                $activeMenuItem = MenuItem::langIs($language)->where('routename', $routename)->first();
            }

        }

        return $activeMenuItem;

    }

    /**
     * The menu item a menu route belongs to, from the route's context.
     */
    private function getContextMenuItem(?string $routename): ?MenuItem
    {
        $menuItemId = FrontRouteContext::forRouteName($routename)?->menuItemId;

        return $menuItemId ? MenuItem::find($menuItemId) : null;
    }

    /**
     * @return string
     */
    private function getParentRoutename($routename)
    {
        // NOTE: v10

        $routeparts = explode('.', $routename);
        if (end($routeparts) == 'show') {
            $rnamepos = strrpos($routename, '.');
            $routename = substr($routename, 0, $rnamepos);
        } else {
            // remove tags from routename
            $prefix = $routeparts[0];
            $resourceSlug = $routeparts[1];
            $method = end($routeparts);
            $routename = $prefix.'.'.$resourceSlug.'.'.$method;
        }

        return $routename;
    }

    /**
     * @return string
     */
    private function getParentUrl($routename, $url)
    {
        // NOTE: v10

        $routeparts = explode('.', $routename);

        if (end($routeparts) == 'show') {
            $urlpos = strrpos($url, '/');
            $url = substr($url, 0, $urlpos);
        }

        return $url;
    }

    /**
     * Get the parent Menu item object (recursive)
     *
     * @return mixed
     */
    private function getMenuParent(object $menuitem, array $menuarray, bool $getIdOnly = false)
    {

        if (! empty($menuitem->parent_id)) {

            $parent = MenuItem::where('id', $menuitem->parent_id)->first();

            if (! empty($parent)) {

                if ($getIdOnly) {
                    $menuarray[] = $parent->id;
                } else {
                    $menuarray[] = $parent;
                }

                // recursive
                if (! empty($parent->parent_id)) {
                    $menuarray = $this->getMenuParent($parent, $menuarray, $getIdOnly);
                }

            }

        }

        return $menuarray;

    }

    /**
     * Get all the routes from the main menu,
     * and pass these routes to all the views,
     * so we can access the routes from blade views.
     *
     * Examples for a read-more button (blade):
     * {{ route($data->eroutes->page->about) }}
     * {{ route($data->eroutes->entity->blog) }}
     */
    public function getMenuEntityRoutes(string $language): mixed
    {

        // the cached routes are language specific, so the key must be too
        $cache_key = 'front_menu_entity_routes_'.$language;

        return Cache::rememberForever($cache_key, function () use ($language) {

            $mainMenuID = $this->getMainMenuId();

            $menuRoutes = new stdClass;

            // entities
            $entitymenu = MenuItem::langIs($language)
                ->menuIs($mainMenuID)
                ->where('is_home', 0)
                ->get();

            $menuRoutes->entity = [];
            $menuRoutes->page = [];
            $menuRoutes->form = [];

            foreach ($entitymenu as $item) {

                if ($item->type->value == 'page') {
                    $menuRoutes->page[$item->slug] = $item->routename;
                }
                // a menu item whose entity is gone has no route to offer
                $resourceSlug = $item->entity?->resource_slug;

                if ($item->type->value == 'entity' && $resourceSlug) {
                    $menuRoutes->entity[$resourceSlug] = $item->routename;
                }
                if ($item->type->value == 'form' && $resourceSlug) {
                    $menuRoutes->form[$resourceSlug] = $item->routename;
                }
            }

            return $menuRoutes;

        });

    }

    public function getPageChildren($language)
    {

        $collection = collect();

        $activeMenu = $this->getActiveMenuArray(true);

        if ($activeMenu) {

            $activeMenuId = $activeMenu[0];
            $menu = Menu::where('slug', 'main')->first();

            if ($menu) {

                $activeMenuObject = MenuItem::langIs($language)
                    ->menuIs($menu->id)
                    ->where('id', $activeMenuId)
                    ->first();

                if ($activeMenuObject) {

                    $depth = $activeMenuObject->depth + 1;

                    // use the $language parameter, as the query nine lines above
                    // already does; the sole caller passes $this->language, so
                    // this was the same value read two different ways
                    $submenu = MenuItem::scoped(['menu_id' => $menu->id, 'language' => $language])
                        ->defaultOrder()
                        ->withDepth()
                        ->having('depth', '=', $depth)
                        ->where('publish', 1)
                        ->descendantsOf($activeMenuObject->id)
                        ->toArray();

                    foreach ($submenu as $menuitem) {
                        if ($menuitem['type'] == 'page') {
                            $pageid = $menuitem['object_id'];
                            $page = Page::find($pageid);
                            if ($page) {
                                // add page to collection
                                $collection->push($page);

                            }
                        }
                    }
                }
            }

            return $collection;

        } else {
            return null;
        }

    }
}
