<?php

namespace Resplease\Core\Web\Admin\Event\Create;

use Plainwork\Http\Request;
use Plainwork\Http\Redirect;
use Plainwork\Ui\Html;
use Resplease\Core\Model\Event\Create;

class Index
{
    public $command = Create::class;

    public function breadcrumbTitle(Request $request)
    {
        return '__New event__';
    }

    public function title(Request $request)
    {
        return '__New event__';
    }

    public function __invoke(Request $request)
    {
        $html = new Html();

        $form = $html->form();

        $form->add($html->textInput('title')->setRequired());
        $form->add($html->dateInput('d1')->setRequired());
        $form->add($html->dateInput('d2')->setRequired());
        $form->add($html->textareaInput('description'));
        $form->add($html->checkboxInput('with_rsvp')->setLabel('__With RSVP__')->setOn(true));

        $values = $form->grab($request);
        if (!$values) {
            return $this->render($form);
        }

        $cmd = $this->command->blank();

        $cmd->title = $values['title'];
        $cmd->description = $values['description'];
        $cmd->d1 = $values['d1'];
        $cmd->d2 = $values['d2'];
        $cmd->withRsvp = $values['with_rsvp'] ? true : false;

        $errors = $this->command->errors($cmd);
        $form->addErrors($errors);

        if (!$form->isValid()) {
            return $this->render($form);
        }

        $id = $this->command->run($cmd);

        return $this->renderResult($id);
    }

    private function renderResult(int $id)
    {
        $html = new Html();

        $ret = [];

        $v = '__Event created.__';
        $v = $html->card($v);
        $ret[] = $v;

        $ret = $html->blockList($ret);
        $ret = $html->main($ret);

        $ret->title = $html->el('h1', '__Action result__');
        $ret->bottomMenu
            ->add($html->link('../' . $id, [], '__View event__'))
            ->add($html->link('..', [], '__View all events__'))
            ->add($html->link('.', [], $html->icon()->plus(), '__Add another event__'))
            ;

        return $ret;
    }

    private function render($form)
    {
        $html = new Html();

        $ret = [];
        $ret[] = $html->dl('__Event name__' . ' *', $form->input('title'));
        $ret[] = $html->dl('__Start date__' . ' *', $form->input('d1'));
        $ret[] = $html->dl('__End date__' . ' *', $form->input('d2'));
        $ret[] = $html->dl('__Event description__', $form->input('description'));
        $ret[] = $html->dl(null, $form->input('with_rsvp'));

        $errors = $form->getErrors();
        if ($errors) {
            $ret[] = $html->dl('__Error__', $html->formErrors($errors));
        }

        $ret = $html->blockList($ret);

        $btns = [];
        $btns[] = $html->button('__Create event__');
        $btns = $html->menu($btns);
        $btns = $html->dl(null, $btns);
        $ret = $html->blockList($ret, $btns)->largeSpacing();

        $ret = $form->setContent($ret);

        $ret = $html->main($ret);
        $ret->title = $html->el('h1', '__New event__');

        return $ret;
    }
}
