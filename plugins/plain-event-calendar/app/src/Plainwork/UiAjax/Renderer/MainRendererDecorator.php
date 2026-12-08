<?php

namespace Plainwork\UiAjax\Renderer;

use Plainwork\Http\Href;
use Plainwork\Http\Request;
use Plainwork\Ui\Component\Main;
use Plainwork\Ui\Component\HtmlElement;

final class MainRendererDecorator
{
    public $href = Href::class;
    private $layoutParamName = 'layout-';

    public function __invoke(Main $el, Request $request, callable $next)
    {
        $requestedLayoutId = $request->queryParam($this->layoutParamName) ?? '';
        if (strlen($requestedLayoutId)) {
            return ($next)($el, $request);
        }

        // if ($request->getAttribute('layoutId')) {
            // return ($next)($el, $request);
        // }

        $el->withJs('assets/plainwork/uiajax/ajax.js');
        $ret = ($next)($el, $request);

        $pathParam = $this->href->getParamPrefix() . $this->href->getPathParam();
        $layoutParam = $this->href->getParamPrefix() . 'layout-';

        $ret = (new HtmlElement('div', $ret))
            ->withAttr('class', 'pw-ajax-container')
            ->withAttr('data-pw-path-param-name', $pathParam)
            ->withAttr('data-pw-layout-param-name', $layoutParam)
            ;

        return $ret;
    }
}
