<?php

namespace Lara\Front\Http\Controllers\Special;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use Lara\Admin\Enums\CustomFieldType;
use Lara\Common\Entities\EntityRegistry;
use Lara\Common\Models\Entity;
use Lara\Common\Models\Menu;
use Lara\Common\Models\MenuItem;
use Lara\Front\Http\Concerns\HasFrontend;
use Lara\Front\Http\Concerns\HasFrontEntity;
use Lara\Front\Http\Concerns\HasFrontList;
use Lara\Front\Http\Concerns\HasFrontMenu;
use Lara\Front\Http\Concerns\HasFrontObject;
use Lara\Front\Http\Concerns\HasFrontRoutes;
use Lara\Front\Http\Concerns\HasFrontView;
use Lara\Front\Http\Concerns\HasTheme;
use LaravelLocalization;
use stdClass;

class SearchController extends Controller
{
    use HasFrontend;
    use HasFrontEntity;
    use HasFrontList;
    use HasFrontMenu;
    use HasFrontObject;
    use HasFrontRoutes;
    use HasFrontView;
    use HasTheme;

    protected ?string $routename = null;

    protected ?object $entity = null;

    protected ?string $language = null;

    protected ?object $data = null;

    protected ?object $globalwidgets = null;

    protected ?object $globalsettings = null;

    public function __construct()
    {

        // get language
        $this->language = LaravelLocalization::getCurrentLocale();

        // create an empty Laravel object to hold all the data (see: https://goo.gl/ufmFHe)
        $this->data = new stdClass;

        // only when handling a matched HTTP request: there is no route to read
        // in console, queue or test-bootstrap contexts
        if (Route::current() !== null) {

            // get route name
            $this->routename = Route::current()->getName();

            // get entity
            $this->entity = $this->getFrontEntity($this->routename);

            // get active route
            $this->activeroute = $this->getLaraActiveRoute($this->routename);

            // get default seo
            $this->data->seo = $this->getDefaultSeo($this->language);

            // get default layout
            $this->data->layout = $this->getDefaultThemeLayout();
            $this->data->grid = $this->getGrid($this->data->layout);

            // get global widgets
            $this->globalwidgets = $this->getGlobalWidgets($this->language);

            // get global settings
            $this->globalsettings = $this->getGlobalSettings();

            // share data with all views, see: https://goo.gl/Aqxquw
            $this->middleware(function ($request, $next) {
                view()->share('entity', $this->entity);
                view()->share('activeroute', $this->activeroute);
                view()->share('language', $this->language);
                view()->share('globalwidgets', $this->globalwidgets);
                view()->share('globalsettings', $this->globalsettings);
                view()->share('firstpageload', $this->getFirstPageLoad());

                return $next($request);
            });

        }

    }

    /**
     * @return Application|Factory|View
     */
    public function form()
    {

        // get language versions
        $this->data->langversions = $this->getFrontLanguageVersions($this->language, $this->entity);

        $viewfile = '_search.form';

        return view($viewfile, [
            'data' => $this->data,
        ]);

    }

    /**
     * @return Application|Factory|View
     */
    public function result(Request $request)
    {

        $this->data->params = $this->getFrontParams($this->entity, $this->activeroute, $request);
        if ($this->data->params instanceof RedirectResponse) {
            return $this->data->params;
        }

        $this->data->results = new stdClass;

        $this->data->singleEntity = null;

        if ($request->has('keywords')) {

            $mainMenuID = $this->getMainMenuId();

            $entities = MenuItem::distinct('entity_id')
                ->langIs($this->language)
                ->menuIs($mainMenuID)
                ->where('type', 'page')
                ->orWhere('type', 'entity')
                ->where('publish', 1)
                ->pluck('entity_id');

            foreach ($entities as $entity_id) {

                $entity = Entity::find($entity_id);
                $resource_slug = $entity->resource_slug;

                $laraEntity = $this->getResourceBySlug($resource_slug);

                $collection = $entity->model_class::langIs($this->language);

                // filter by search keywords
                $this->data->keywords = $request->get('keywords');
                $keywords = $this->cleanupFrontSearchString($this->data->keywords);

                // only the pages a menu links (as v8): not the error pages, nor the pages of
                // modules and mails
                if ($resource_slug == 'pages') {
                    $collection = $collection->whereNotNull('menuroute');
                }

                $collection = $collection->where(fn (Builder $q) => $this->whereKeywords($q, $resource_slug, (bool) $entity->col_has_lead, (bool) $entity->col_has_body, $keywords));

                if ($laraEntity->hasStatus()) {
                    $collection = $collection->where('publish', 1);
                }

                if ($resource_slug != 'pages') {
                    if ($laraEntity->getPrimarySortField()) {
                        $collection = $collection->orderBy($laraEntity->getPrimarySortField(), $laraEntity->getPrimarySortOrder());
                    }
                    if ($laraEntity->getSecondarySortField()) {
                        $collection = $collection->orderBy($laraEntity->getSecondarySortField(), $laraEntity->getSecondarySortOrder());
                    }
                }

                $objects = $collection->get();

                // get menu urls
                foreach ($objects as $object) {
                    $this->setSearchUrl($object, $resource_slug);
                }

                $objects = $objects->filter(fn (object $object): bool => $this->hasSearchLink($object, $resource_slug))->values();

                $this->data->results->$resource_slug = new stdClass;
                $this->data->results->$resource_slug->entity = $laraEntity;
                $this->data->results->$resource_slug->objects = $objects;

            }

        } else {

            $this->data->keywords = null;
            $this->data->results = [];

        }

        // get language versions
        $this->data->langversions = $this->getFrontLanguageVersions($this->language, $this->entity);

        $viewfile = '_search.result';

        return view($viewfile, [
            'data' => $this->data,
        ]);

    }

    public function resourceresult(Request $request, $resource)
    {

        $this->data->params = $this->getFrontParams($this->entity, $this->activeroute, $request);
        if ($this->data->params instanceof RedirectResponse) {
            return $this->data->params;
        }

        $this->data->results = new stdClass;

        $this->data->singleEntity = null;

        if ($request->has('keywords')) {

            // filter by search keywords
            $this->data->keywords = $request->get('keywords');
            $keywords = $this->cleanupFrontSearchString($this->data->keywords);

            $mainMenuID = $this->getMainMenuId();

            $singleEntity = Entity::where('resource_slug', $resource)->first();

            if ($singleEntity) {

                // check if entity is in the menu
                $menuEntity = MenuItem::distinct('entity_id')
                    ->langIs($this->language)
                    ->menuIs($mainMenuID)
                    ->where('type', 'entity')
                    ->where('entity_id', $singleEntity->id)
                    ->first();

                if ($menuEntity) {

                    $entity = Entity::find($menuEntity->entity_id);

                    $resource_slug = $entity->resource_slug;

                    $laraEntity = $this->getResourceBySlug($entity->resource_slug);

                    $this->data->singleEntity = $laraEntity;

                    $collection = $laraEntity->getEntityModelClass()::langIs($this->language);

                    $collection = $collection->where(fn (Builder $q) => $this->whereKeywords($q, $laraEntity->getResourceSlug(), (bool) $laraEntity->hasLead(), (bool) $laraEntity->hasBody(), $keywords));

                    if ($laraEntity->hasStatus()) {
                        $collection = $collection->where('publish', 1);
                    }

                    $objects = $collection->get();

                    // get menu urls
                    foreach ($objects as $object) {
                        $this->setSearchUrl($object, $resource_slug);
                    }

                    $objects = $objects->filter(fn (object $object): bool => $this->hasSearchLink($object, $resource_slug))->values();

                    $this->data->results->$resource_slug = new stdClass;
                    $this->data->results->$resource_slug->entity = $laraEntity;
                    $this->data->results->$resource_slug->objects = $objects;

                }

            } else {
                //
            }

        }

        // get language versions
        $this->data->langversions = $this->getFrontLanguageVersions($this->language, $this->entity);

        $viewfile = '_search.result';

        return view($viewfile, [
            'data' => $this->data,
        ]);

    }

    /**
     * The link of a search result. An entity object: its detail route (routename + slug). A page
     * has no detail route of its own: searchurl is its menu url (the themes use
     * `$result->searchurl ?? route($result->routename, ['slug' => $result->slug])`).
     */
    private function setSearchUrl(object $object, string $resourceSlug): void
    {
        if ($resourceSlug == 'pages') {
            // a page's own route is the preview route; visitors get its menu url
            $object->routename = 'content.pages.show';
            $menuUrl = $this->frontRouteResolver()->getPageMenuUrl($object);
            $object->searchurl = $menuUrl !== null ? url($menuUrl) : null;
        } else {
            $object->routename = $this->getFrontSeoRoute($resourceSlug, 'index', true);
        }
    }

    /**
     * Whether a visitor can follow the result: a page by its menu url (a page whose menu item has
     * no route, e.g. an unpublished one, cannot be opened), an entity object by its detail route.
     */
    private function hasSearchLink(object $object, string $resourceSlug): bool
    {
        if ($resourceSlug == 'pages') {
            return ($object->searchurl ?? null) !== null;
        }

        return Route::has($object->routename);
    }

    /**
     * Match any keyword in any search column of the entity: the columns set in
     * lara-front.entity_search_fields, otherwise title, lead, body and the text custom fields.
     *
     * @param  array<int, string>  $keywords
     */
    private function whereKeywords(Builder $query, string $resourceSlug, bool $hasLead, bool $hasBody, array $keywords): void
    {
        $columns = config('lara-front.entity_search_fields')[$resourceSlug] ?? null;

        if ($columns === null) {
            $textTypes = [
                CustomFieldType::String->value,
                CustomFieldType::Text->value,
                CustomFieldType::Textarea->value,
                CustomFieldType::RichEditor->value,
                CustomFieldType::RichEditorMin->value,
            ];

            $customFields = app(EntityRegistry::class)->find($resourceSlug)?->customFields() ?? collect();

            $columns = array_values(array_unique(array_merge(
                ['title'],
                $hasLead ? ['lead'] : [],
                $hasBody ? ['body'] : [],
                $customFields->whereIn('field_type', $textTypes)->pluck('field_name')->all(),
            )));
        }

        foreach ($keywords as $value) {
            foreach ($columns as $column) {
                $query->orWhere($column, 'like', "%{$value}%");
            }
        }
    }
}
