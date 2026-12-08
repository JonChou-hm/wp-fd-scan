<?php

namespace Resplease\Core\Web\Admin\Event\Id\Delete;

use Plainwork\Http\Request;
use Plainwork\Http\Redirect;
use Plainwork\Ui\Html;
use Resplease\Core\Model\Event\Query;
use Resplease\Core\Model\Event\Delete as CommandDelete;

final class Index
{
    public $query = Query::class;
    public $commandDelete = CommandDelete::class;

    public function __invoke(Request $request)
    {
        $id = $request->queryParam('event', true);
        $m = $this->query->get($id);
        if (!$m) {
            return new Redirect('..');
        }

        $html = new Html();

        $form = $html->form();

        $values = $form->grab($request);
        if (!$values) {
            return $this->render($m, $form);
        }

        $errors = $this->commandDelete->errors($m->id);
        $form->addErrors($errors);
        if (!$form->isValid()) {
            return $this->render($m, $form);
        }

        $this->commandDelete->run($m->id);

        return (new Redirect('../..'));
    }

    private function render(object $m, $form)
    {
        $html = new Html();

        $ret = [];

        $ret[] = '__Are you sure?__';

        $v = $m->title;
        $v = $html->card($v);
        $ret[] = $html->dl('__Event__', $v);

        $ret = $html->blockList($ret);

        $btns = [];
        $btns[] = $html->link('..', [], $html->icon()->back(), '__Cancel__');
        $btns[] = $html->button('__Delete event__');
        $btns = $html->menu($btns);
        $btns = $html->dl(null, $btns);

        $ret = $html->blockList($ret, $btns)->largeSpacing();

        $ret = $form->setContent($ret);
        $ret = $html->main($ret);
        $ret->title = $html->el('h1', '__Delete event__');

        return $ret;
    }
}
