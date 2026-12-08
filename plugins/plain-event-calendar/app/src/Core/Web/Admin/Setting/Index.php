<?php

namespace Resplease\Core\Web\Admin\Setting;

use Plainwork\Http\Request;
use Plainwork\Ui\Html;

final class Index
{
    public function __invoke(Request $request)
    {
        $html = new Html();

        $ret = $html->main();
        $ret->title = $html->el('h1', '__Settings__');
        $ret->menu
            ->add($html->link('./general', [], '__General settings__'))
            ->add($html->link('./front', [], '__Publish on frontend__'))
            ->add($html->link('./rest', [], '__REST API__'))
            ->add($html->link('./about', [], '__About plugin__'))
            ;

        return $ret;
    }
}
