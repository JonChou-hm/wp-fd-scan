<?php

namespace Resplease\Core\Web\Admin\Setting\About;

use Plainwork\Core\App;
use Plainwork\Http\Request;
use Plainwork\Ui\Html;

final class Index
{
    public $app = App::class;

    public function __invoke(Request $request)
    {
        $html = new Html();

        $ret = $html->dl()->asTable()
            ->add('__Plugin name__', $this->app->getName())
            ->add('__Version__', $this->app->getVersion())
            ;

        $ret = $html->main($ret);

        $ret->title = $html->el('h1', '__About__');
        $ret->bottomMenu->add($html->link('admin/uninstall', [], $html->icon()->delete(), '__Uninstall__'));

        return $ret;
    }
}
