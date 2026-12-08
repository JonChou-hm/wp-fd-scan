<?php

namespace Resplease\Core\Web;

use Plainwork\Http\Request;
use Plainwork\Http\Router;
use Plainwork\Http\RequestFactory;
use Plainwork\Ui\Component\Main;
use Plainwork\Ui\Component\Menu;
use Plainwork\Ui\Component\Link;
use Plainwork\Ui\Renderer\MenuRenderer;
use Plainwork\Ui\Html;
use Plainwork\Ui\Ui;
use Plainwork\DateTime\TimeFactory;
use Plainwork\DateTime\DateTimeFormatter;

final class MainRenderer
{
    public $requestFactory = RequestFactory::class;
    public $router = Router::class;
    public $menuRenderer = MenuRenderer::class;
    public $timeFactory = TimeFactory::class;
    public $dtf = DateTimeFormatter::class;
    public $ui = Ui::class;

    public function __invoke(Main $el, Request $request, callable $next)
    {
        $ret = $this->render($el, $request);
        $el->setContent($ret);

        return $next($el, $request);
    }

    private function render(Main $el, Request $request)
    {
        $isPrintView = ('print' === $request->queryParam('layout-')) ? true : false;

        // $path = $request->getRequestedPath();
// echo $request->getRequestedPath() . ' VS ' . $request->getPath() . '<br>';
        // $requestedPath = $request->getRequestedPath();
        // $realPath = $request->getRealPath();
        $path = $request->getPath();

    // all path stack starting from absolute root
        $pathArray = strlen($path) ? explode('/', $path) : [];
        $pathStack = [];
        for ($i = 0; $i <= count($pathArray); $i++) {
            $path_ = join('/', array_slice($pathArray, 0, $i));
            $pathStack[] = $path_;
        }

        $html = new Html();

    // menus
        list($route, $routeArgs) = $this->router->parsePath($path);

        $mainMenu = $this->router->find($route, 'mainMenu'); 
        $titleMenu = $this->router->find($route, 'titleMenu');
        $menu = $this->router->find($route, 'menu');
        $bottomMenu = $this->router->find($route, 'bottomMenu');

        foreach ($mainMenu as $e) {
            $el->mainMenu->add($html->link(...$e));
        }
        foreach ($titleMenu as $e) {
            $el->titleMenu->add($html->link(...$e));
        }
        foreach ($menu as $e) {
            if (is_array($e) && count($e) > 2) {
                $e = $html->link(...$e);
            }
            // if (is_callable($e)){
                // echo 'CALLABLE';
                // _print_r($routeArgs);
                // _print_r($request);
                // _print_r($e);
                // exit;
            // }
            $el->menu->add($e);
        }
        foreach ($bottomMenu as $e) {
            $el->bottomMenu->add($html->link(...$e));
        }

        $ret = [];

        $title = $el->title;
        if (!$isPrintView) {
            $mainMenuView = $this->renderMainMenu($el->mainMenu, $request);

            $breadcrumbs = [];
            foreach ($pathStack as $path_) {
                if (!strlen($path_)) {
                    continue;
                }
                if ($path_ === $path) {
                    break;
                }

                $label = $this->getBreadcrumbTitle($path_);
                if (null === $label) {
                    continue;
                }

                $label = $this->ui->render($label, $request);
                if (null === $label) {
                    continue;
                }

                $link = $html->link($path_, [], $label);
                $breadcrumbs[] = $link;
            }

            if ($el->titleMenu->hasItems()) {
                $title = $html->inlineList($title, $el->titleMenu);
            }

            if ($breadcrumbs) {
                $breadcrumbsView = $html->breadcrumbs($breadcrumbs);
                $mainMenuView = $html->blockList($mainMenuView, $breadcrumbsView);
            }

            $ret[] = $mainMenuView;
        } else {
            $ret[] = $nowView;
        }

        $ret[] = $title;

        if (!$isPrintView) {
            $ret[] = $el->menu;
        }

        $ret[] = $el->content;

        if (!$isPrintView) {
            if ($el->afterContentMenu->hasItems()) {
                $ret[] = $el->afterContentMenu;
            }

            if ($el->bottomMenu->hasItems()) {
                $ret[] = $el->bottomMenu;
            }
        }

        $ret = $html->blockList($ret)->largeSpacing();

        return $ret;
    }

    private function renderMainMenu(Menu $el, Request $request)
    {
        $html = new Html();

        $ret = '';

        $items = $el->getItems();
        $items = array_filter($items, fn($e) => $this->menuRenderer->isItemAllowed($e, $request));
        if (!$items) {
            return $ret;
        }

        $currentPath = $request->getPath();
        $currentPathArray = strlen($currentPath) ? explode('/', $currentPath) : [];

        $ret = $html->tabMenu();

        foreach ($items as $i => $item) {
            $isOn = false;
            if ($item instanceof Link) {
                $request_ = $this->requestFactory->to($request, $item->getPath());
                $path_ = $request_->getPath();
                $pathArray_ = strlen($path_) ? explode('/', $path_) : [];

                $len = min(count($pathArray_), count($currentPathArray));
                $isOn = true;
                for ($i_ = 0; $i_ < $len; $i_++) {
                    if ($pathArray_[$i_] !== $currentPathArray[$i_]) {
                        $isOn = false;
                        break;
                    }
                }
            }

            $ret->add($i, $item);
            if ($isOn) {
                $ret->setCurrent($i);
            }
        }

        return $ret;
    }

    private function getBreadcrumbTitle(string $path)
    {
        list($route,) = $this->router->parsePath($path);
        if (null === $route) {
            return;
        }

        $ret = $this->router->find($route, 'breadcrumb');
        $ret = $ret ? current($ret) : null;

        return $ret;
    }
}
