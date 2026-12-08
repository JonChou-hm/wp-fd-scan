<?php

namespace Resplease\Core\Web\Admin\Event\Id\Edit;

use Plainwork\Http\Request;
use Plainwork\Http\Redirect;
use Plainwork\Ui\Html;
use Resplease\Core\Model\Event\Query;
use Resplease\Core\Model\Event\Update;

class Index
{
    public $query = Query::class;
    public $command = Update::class;

    public function __invoke(Request $request)
    {
        $id = $request->queryParam('event', true);
        $m = $this->query->get($id);
        if (!$m) {
            return new Redirect('../..');
        }

        $html = new Html();

        $form = $html->form();

        $v = $m->title;
        $form->add($html->textInput('title')->setRequired()->setValue($v));

        $v = $m->startDate;
        $form->add($html->dateInput('d1')->setRequired()->setValue($v));

        $v = $m->endDate;
        $form->add($html->dateInput('d2')->setRequired()->setValue($v));

        $v = $m->description;
        $form->add($html->textareaInput('description')->setValue($v));

        $v = $m->withRsvp;
        $form->add($html->checkboxInput('with_rsvp')->setLabel('__With RSVP__')->setOn($v));

        $values = $form->grab($request);
        if (!$values) {
            return $this->render($form);
        }

        $cmd = $this->command->blank();

        $cmd->id = $id;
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

        $this->command->run($cmd);

        return $this->renderResult();
    }

    private function renderResult()
    {
        $html = new Html();

        $ret = [];

        $v = '__Event updated.__';
        $v = $html->card($v);
        $ret[] = $v;

        $ret = $html->blockList($ret);
        $ret = $html->main($ret);

        $ret->title = $html->el('h1', '__Action result__');
        $ret->bottomMenu
            ->add($html->link('..', [], '__View event__'))
            ->add($html->link('../..', [], '__View all events__'))
            ->add($html->link('../../create', [], $html->icon()->plus(), '__Add a new event__'))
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
        $btns[] = $html->button('__Save changes__');
        $btns = $html->menu($btns);
        $btns = $html->dl(null, $btns);
        $ret = $html->blockList($ret, $btns)->largeSpacing();

        $ret = $form->setContent($ret);

        $ret = $html->main($ret);
        $ret->title = $html->el('h1', '__Edit event__');

        return $ret;
    }
}
