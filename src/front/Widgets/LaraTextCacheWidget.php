<?php

namespace Lara\Front\Widgets;

use Arrilot\Widgets\AbstractWidget;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\View\View;
use Lara\Common\Models\LaraWidget;
use Lara\Front\Http\Concerns\HasFrontend;
use Lara\Front\Http\Concerns\HasFrontMenu;
use Lara\Front\Services\WidgetCache;
use LaravelLocalization;

class LaraTextCacheWidget extends AbstractWidget
{
    use HasFrontend;
    use HasFrontMenu;

    protected $config = [
        'widget_id' => null,
        'grid' => null,
    ];

    public $cacheTime = false;

    public function __construct(array $config = [])
    {
        $this->cacheTime = config('lara-front.widget_cache_time');
        parent::__construct($config);
    }

    public function cacheKey(array $params = [])
    {
        return WidgetCache::prefix().'textWidget.'.$this->config['widget_id'].'.'.LaravelLocalization::getCurrentLocale();
    }

    /**
     * @return Application|Factory|View|string
     */
    public function run()
    {
        $language = LaravelLocalization::getCurrentLocale();

        // an unpublished (or deleted) widget renders nothing
        $larawidget = LaraWidget::where('publish', 1)->find($this->config['widget_id']);

        if (! $larawidget) {
            return '';
        }

        $eroutes = $this->getMenuEntityRoutes($language);

        if ($larawidget->template) {
            $templateFileName = $larawidget->type.'_'.$larawidget->template;
        } else {
            $templateFileName = $larawidget->type.'_default';
        }

        $widgetview = '_widgets.lara.text.'.$templateFileName;

        if (view()->exists($widgetview)) {

            return view($widgetview, [
                'config' => $this->config,
                'grid' => $this->config['grid'],
                'eroutes' => $eroutes,
                'larawidget' => $larawidget,
            ]);

        } else {
            $errorView = (config('app.env') == 'production') ? 'not_found_prod' : 'not_found';

            return view('_widgets._error.'.$errorView, [
                'widgetview' => $widgetview,
            ]);
        }

    }
}
