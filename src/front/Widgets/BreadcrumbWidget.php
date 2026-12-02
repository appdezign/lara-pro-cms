<?php

namespace Lara\Front\Widgets;

use Arrilot\Widgets\AbstractWidget;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\View\View;
use Lara\Common\Models\MenuItem;
use Lara\Front\Http\Concerns\HasFrontMenu;
use Lara\Front\Http\Concerns\HasFrontRoutes;
use Lara\Front\Services\WidgetCache;
use LaravelLocalization;

class BreadcrumbWidget extends AbstractWidget
{
    use HasFrontMenu;
    use HasFrontRoutes;

    protected $config = [
        'lang' => 'nl',
        'grid' => null,
    ];

    public $cacheTime = false;

    public function cacheKey(array $params = [])
    {
        return WidgetCache::prefix().'breadcrumbWidget.'.LaravelLocalization::getCurrentLocale();
    }

    /**
     * @return Application|Factory|View
     */
    public function run()
    {

        $language = LaravelLocalization::getCurrentLocale();

        $activemenu = $this->getActiveMenuArray(true);

        $breadcrumb = [];

        foreach ($activemenu as $activeitem) {

            $menuitem = MenuItem::find($activeitem);

            $menuroute = url($this->config['lang'].'/'.$menuitem->route);

            $breadcrumb[$menuitem->id]['title'] = $menuitem->title;
            $breadcrumb[$menuitem->id]['route'] = $menuroute;

        }

        $breadcrumb = array_reverse($breadcrumb);

        $eroutes = $this->getMenuEntityRoutes($language);

        $widgetview = '_widgets.menu.breadcrumb';

        if (view()->exists($widgetview)) {

            return view($widgetview, [
                'config' => $this->config,
                'grid' => $this->config['grid'],
                'eroutes' => $eroutes,
                'breadcrumb' => $breadcrumb,
            ]);

        } else {
            $errorView = (config('app.env') == 'production') ? 'not_found_prod' : 'not_found';

            return view('_widgets._error.'.$errorView, [
                'widgetview' => $widgetview,
            ]);
        }

    }
}
