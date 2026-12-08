<?php

namespace Resplease\Core\Web\Admin\Uninstall;

use Plainwork\Core\App;
use Plainwork\Database\Migrator;
use Plainwork\Http\Request;
use Plainwork\Http\Redirect;
use Plainwork\Ui\Html;

class Index
{
    public $app = App::class;
    public $migrator = Migrator::class;

    public function __invoke(Request $request)
    {
        $html = new Html();

        $form = $html->form();
        $ret = $html->blockList();

        $ret->add($html->button('__Click to uninstall__'));

        $values = $form->grab($request);
        if ($values && $form->isValid()) {
            $this->migrator->down();

            return new Redirect('');
        }

        $ret = ['__This operation can not be undone.__', $ret];
        $ret = $html->blockList($ret);

        $form->setContent($ret);
        $ret = $form;

        $ret = $html->main($ret);
        $ret->title = $html->el('h1', '__Uninstall__');

        return $ret;
    }
}
