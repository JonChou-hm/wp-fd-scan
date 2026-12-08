<?php

namespace Resplease\Core\Web\Admin\Rest;

use Plainwork\Core\App;
use Plainwork\Http\Request;
use Plainwork\Http\Redirect;
use Plainwork\Ui\Html;
use Plainwork\Rest\Ui\Component\OpenApiInfoComponent;
use Resplease\Core\Setting;

final class Index
{
    public $app = App::class;
    public $setting = Setting::class;

    public function __invoke(Request $request)
    {
        $html = new Html();

        $on = $this->setting->get('api_on') ?? true;
        if (!$on) {
            $content = '__REST API is currently disabled. Please enable it in the configuration form.__';
        } else {
            $dir = dirname($this->app->getMainFile());
            $openApiFile = $dir . '/openapi.yaml';

            $url = 'plain-event-calendar/v2';
            $rootUri = get_rest_url(null, $url);

            $info = new OpenApiInfoComponent($openApiFile, $rootUri);
            $content = $info;
        }

        $ret = $content;
        $ret = $html->main($ret);

        $ret->title = $html->el('h1', '__Rest API__');
        $ret->titleMenu->add($html->link('./conf', [], $html->icon()->dots(), '__Configure__'));

        return $ret;
    }
}
