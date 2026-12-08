<?php

namespace Resplease\Core\Web\Admin\Event\Id;

use Plainwork\Http\Request;
use Plainwork\Http\Redirect;
use Plainwork\DateTime\DateTimeFormatter;
use Plainwork\Ui\Html;
use Resplease\Core\Model\Event\Query;
use Resplease\Core\Model\Rsvp\Query as QueryRsvp;
use Resplease\Core\Web\RsvpPresenter;

class Index
{
    public $dtf = DateTimeFormatter::class;
    public $query = Query::class;
    public $queryRsvp = QueryRsvp::class;
    public $rsvpPresenter = RsvpPresenter::class;
    // public $rsvpFinder = RsvpFinder::class;

    public function breadcrumbTitle(Request $request)
    {
        $id = $request->queryParam('event');
        $m = $this->query->get($id);

        return $this->title($m);
    }

    public function title(object $m)
    {
        $ret = [];
        $ret[] = $this->dtf->formatDateRange($m->startDate, $m->endDate);
        $ret[] = esc_html($m->title);

        $ret = join(' &middot; ', $ret);

        return $ret;
    }

    public function __invoke(Request $request)
    {
        $html = new Html();

        $id = $request->queryParam('event');
        $m = $this->query->get($id);

        return $this->render($m);

    // attendees
        $withRsvp = $m->withRsvp;
        $retAttendees = $retSummary = null;
        if ($withRsvp) {
            $head = $html->el('h2', '__Attendees__');

            $ret = null;
            $c = $this->rsvpFinder->criteria()->where('eventId', '=', $m->id);
            $rsvps = $this->rsvpFinder->find($c);
            if ($rsvps) {
                $ret = $html->table();
                $ret->withHeadCell('head', 'attendee')->setContent('__Attendee__');
                $ret->withHeadCell('head', 'state')->setContent('__RSVP__')->setWidth(3);
                foreach ($rsvps as $rsvp) {
                    $id = $rsvp->id;

                    $v = [];
                    $v[] = $html->link('./rsvp/' . $id, [], $rsvp->attendeeTitle);
                    if (strlen($rsvp->attendeePhone)) {
                        $v[] = $rsvp->attendeePhone;
                    }
                    if (strlen($rsvp->attendeeEmail)) {
                        $v[] = $rsvp->attendeeEmail;
                    }
                    $v = (count($v) > 1) ? $html->inlineList($v) : current($v);

                    $ret->withCell($id, 'attendee')->setContent($v);

                    $v = $rsvp->state;
                    $v = new RsvpState($v);
                    $ret->withCell($id, 'state')->setContent($v);
                }
            }

            $menu = $html->menu()
                ->add($html->link('./rsvp/create', [], $html->icon()->plus(), '__New attendee__'))
                ;
            $retAttendees = $html->blockList($ret, $menu);

        // summary
            $options = [Rsvp::STATE_YES, Rsvp::STATE_PENDING, Rsvp::STATE_NO];
            $options = array_combine($options, array_map(fn($e) => new RsvpState($e), $options));
            $countByOption = [];
            foreach ($rsvps as $rsvp) {
                $countByOption[$rsvp->state] ??= 0;
                $countByOption[$rsvp->state] += 1;
            }

            if ($countByOption) {
                $ret = $html->inlineList();
                foreach (array_keys($options) as $k) {
                    if (!isset($countByOption[$k])) {
                        continue;
                    }
                    $v = new RsvpState($k, $countByOption[$k]);
                    $ret->add($v);
                }
                $retSummary = $ret;
            }
        }

    // head
        $head = $html->el('h1', $this->title($request));
        $head = $html->inlineList($head, $retSummary);

        $ret = $html->blockList($head, $retAttendees, $retDetail)->largeSpacing();

        $ret = $html->main($ret);

        return $ret;
    }

    private function render(object $m)
    {
        $html = new Html();

        $ret = [];

    // detail
        $head = $html->el('h2', '__Event details__');
        $retDetail = $html->dl()->asTable()
            ->add('__Event name__', $m->title)
            ->add('__Date__', $this->dtf->formatDateRange($m->startDate, $m->endDate));
        ;

        $ret[] = $retDetail;

        $retRsvp = $this->renderRsvp($m);
        if ($retRsvp) {
            $ret[] = $retRsvp;
        }

        $ret = $html->blockList($ret)->largeSpacing();

        $ret = $html->main($ret);

        $title = $this->title($m);
        $ret->title = $html->el('h1', $title);

        if ($m->withRsvp) {
            $ret->bottomMenu->add($html->link('./rsvp/create', [], $html->icon()->plus(), '__New attendee__'));
        }

        $ret->menu->add($html->link('./edit', [], '__Edit event details__'));
        $ret->menu->add($html->link('./delete', [], $html->icon()->delete(), '__Delete event__'), 90);

        return $ret;
    }

    private function renderRsvp(object $m)
    {
        if (!$m->withRsvp) {
            return;
        }

        $c = $this->queryRsvp->criteria();
        $c->eventId = $m->id;
        $rsvps = $this->queryRsvp->find($c);
        if (!$rsvps) {
            return;
        }

        $html = new Html();

        $ret = $html->table();
        $ret->withHeadCell('head', 'attendee')->setContent('__Attendee__');
        $ret->withHeadCell('head', 'state')->setContent('__RSVP__')->setWidth(3);

        foreach ($rsvps as $rsvp) {
            $id = $rsvp->id;

            $v = [];
            $v[] = $rsvp->attendeeTitle;
            if (strlen($rsvp->attendeePhone)) {
                $v[] = $rsvp->attendeePhone;
            }
            if (strlen($rsvp->attendeeEmail)) {
                $v[] = $rsvp->attendeeEmail;
            }

            $v = join(' &middot; ', $v);
            $v = $html->link('./rsvp/' . $id, [], $v);

            $ret->withCell($id, 'attendee')->setContent($v)->withAttr('class', 'pw-primary-cell');

            $v = $rsvp->stateId;
            $v = $this->rsvpPresenter->state($v);
            $ret->withCell($id, 'state')->setContent($v);
        }

        $ret->setCaption('__Attendees__');

        return $ret;
    }
}
