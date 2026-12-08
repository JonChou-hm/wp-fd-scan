<?php

namespace Resplease\Core\Web\Admin\Event\Id\Rsvp\Id;

use Plainwork\Http\Request;
use Plainwork\Http\Redirect;
use Plainwork\Ui\Html;
use Resplease\Core\Model\Event\Query as QueryEvent;
use Resplease\Core\Model\Rsvp\Update as Command;
use Resplease\Core\Model\Rsvp\Query as QueryRsvp;
use Resplease\Core\Web\RsvpPresenter;

class Index
{
    public $queryEvent = QueryEvent::class;
    public $queryRsvp = QueryRsvp::class;
    public $command = Command::class;
    public $rsvpPresenter = RsvpPresenter::class;

    public function breadcrumbTitle(Request $request)
    {
        return '__Add attendee__';
    }

    public function __invoke(Request $request)
    {
        $id = $request->queryParam('rsvp', true);
        $m = $this->queryRsvp->get($id);
        if (!$m) {
            return new Redirect('../..');
        }

        $html = new Html();

        $form = $html->form();

        $v = $m->attendeeTitle;
        $form->add($html->textInput('title')->setRequired()->setValue($v));

        $v = $m->attendeeEmail;
        $form->add($html->textInput('email')->setValue($v));

        $v = $m->attendeePhone;
        $form->add($html->textInput('phone')->setValue($v));

        $options = ['pending', 'yes', 'no'];
        $options = array_combine($options, array_map(fn($e) => $this->rsvpPresenter->state($e), $options));

        $v = $m->stateId;
        $form->add($html->radioSetInput('state')->setOptions($options)->setValue($v));

        $values = $form->grab($request);
        if (!$values) {
            return $this->render($form);
        }

        $cmd = $this->command->blank();

        $cmd->id = $id;
        $cmd->attendeeTitle = $values['title'];
        $cmd->attendeeEmail = $values['email'];
        $cmd->attendeePhone = $values['phone'];
        $cmd->stateId = $values['state'];

        $errors = $this->command->errors($cmd);
        $form->addErrors($errors);

        if (!$form->isValid()) {
            return $this->render($form);
        }

        $this->command->run($cmd);

        return new Redirect('../..');
        // return $this->renderResult($id);
    }

    // private function renderResult(int $id)
    // {
        // $html = new Html();

        // $ret = [];

        // $v = '__Attendee registered.__';
        // $v = $html->card($v);
        // $ret[] = $v;

        // $ret = $html->blockList($ret);
        // $ret = $html->main($ret);

        // $ret->title = $html->el('h1', '__Action result__');
        // $ret->bottomMenu
            // ->add($html->link('../..', [], '__View event__'))
            // ->add($html->link('.', [], $html->icon()->plus(), '__Add another attendee__'))
            // ->add($html->link('../../..', [], '__View all events__'))
            // ;

        // return $ret;
    // }

    private function render($form)
    {
        $html = new Html();

        $ret = [];

        $ret[] = $html->dl('__Attendee name__' . ' *', $form->input('title'));
        $ret[] = $html->dl('__Phone__', $form->input('phone'));
        $ret[] = $html->dl('__Email__', $form->input('email'));
        $ret[] = $html->dl('__RSVP__', $form->input('state'));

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
        $ret->title = $html->el('h1', '__Edit attendee details__');

        $ret->bottomMenu->add($html->link('./delete', [], $html->icon()->delete(), '__Delete attendee__'), 90);

        return $ret;
    }
}
