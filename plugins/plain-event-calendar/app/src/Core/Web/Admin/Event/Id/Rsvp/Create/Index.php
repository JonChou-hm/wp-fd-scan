<?php

namespace Resplease\Core\Web\Admin\Event\Id\Rsvp\Create;

use Plainwork\Http\Request;
use Plainwork\Http\Redirect;
use Plainwork\Ui\Html;
use Resplease\Core\Model\Event\Query as QueryEvent;
use Resplease\Core\Model\Rsvp\Create as CommandCreateRsvp;
use Resplease\Core\Web\RsvpPresenter;

class Index
{
    public $queryEvent = QueryEvent::class;
    public $command = CommandCreateRsvp::class;
    public $rsvpPresenter = RsvpPresenter::class;

    public function breadcrumbTitle(Request $request)
    {
        return '__Add attendee__';
    }

    public function __invoke(Request $request)
    {
        $eventId = $request->queryParam('event', true);
        $event = $this->queryEvent->get($eventId);
        if (!$event) {
            return new Redirect('../..');
        }

        $html = new Html();

        $form = $html->form();

        $form->add($html->textInput('title')->setRequired());
        $form->add($html->textInput('email'));
        $form->add($html->textInput('phone'));

        $options = ['pending', 'yes', 'no'];
        $options = array_combine($options, array_map(fn($e) => $this->rsvpPresenter->state($e), $options));

        $v = current(array_keys($options));
        $form->add($html->radioSetInput('state')->setOptions($options)->setValue($v));

        $values = $form->grab($request);
        if (!$values) {
            return $this->render($form);
        }

        $cmd = $this->command->blank();

        $cmd->eventId = $eventId;
        $cmd->attendeeTitle = $values['title'];
        $cmd->attendeeEmail = $values['email'];
        $cmd->attendeePhone = $values['phone'];
        $cmd->stateId = $values['state'];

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

        $v = '__Attendee registered.__';
        $v = $html->card($v);
        $ret[] = $v;

        $ret = $html->blockList($ret);
        $ret = $html->main($ret);

        $ret->title = $html->el('h1', '__Action result__');
        $ret->bottomMenu
            ->add($html->link('../..', [], '__View event__'))
            ->add($html->link('.', [], $html->icon()->plus(), '__Add another attendee__'))
            ->add($html->link('../../..', [], '__View all events__'))
            ;

        return $ret;
    }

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
        $btns[] = $html->button('__Add attendee__');
        $btns = $html->menu($btns);
        $btns = $html->dl(null, $btns);
        $ret = $html->blockList($ret, $btns)->largeSpacing();

        $ret = $form->setContent($ret);

        $ret = $html->main($ret);
        $ret->title = $html->el('h1', '__Add attendee__');

        return $ret;
    }
}
