<?php

namespace Resplease\Core\Web\Admin\Event;

use Plainwork\Http\Request;
use Plainwork\Http\Redirect;
use Plainwork\Ui\Html;
use Plainwork\DateTime\DateTimeFormatter;
use Resplease\Core\Model\Event\Query;
use Resplease\Core\Model\Event\CountAttendees as QueryCountAttendees;
use Resplease\Core\Web\RsvpPresenter;

class Index
{
    public $dtf = DateTimeFormatter::class;
    public $query = Query::class;
    public $queryCountAttendees = QueryCountAttendees::class;
    public $rsvpPresenter = RsvpPresenter::class;

    public function __invoke(Request $request)
    {
        $html = new Html();

        // $c = $this->finder->criteria()->orderDesc('startDate');
        $c = $this->query->criteria();

        $ms = $this->query->find($c);
        if ($ms) {
            $ret = $this->render($ms);
        } else {
            return new Redirect('./create');
        }

        $ret = $html->main($ret);

        $ret->title = $html->el('h1', '__Events__');
        $ret->titleMenu->add($html->link('./create', [], $html->icon()->plus(), '__Add new__'));

        return $ret;
    }

    private function render(array $ms)
    {
        $html = new Html();

        $table = $html->table();

        $table->withHeadCell('head', 'date')->setContent('__When__')->setWidth(4);
        $table->withHeadCell('head', 'title')->setContent('__Event__');
        $table->withHeadCell('head', 'rsvp')->setContent('__Attendees__')->setWidth(2)->setAlignCenter();

    // count attendees
        $countAttendees = $this->queryCountAttendees->count(array_keys($ms));

        foreach ($ms as $m) {
            $id = $m->id;

            $v = $m->title;
            // $v = $m->getTitle();
            // $v = esc_html($v);
            $v = $html->link('./' . $id, [], $v);
            $table->withCell($id, 'title')->setContent($v);
            

            $v = $this->dtf->formatDateRange($m->startDate, $m->endDate);
            $v = esc_html($v);
            $v = $html->link('./' . $id, [], $v);
            $table->withCell($id, 'date')->setContent($v)->withAttr('class', 'pw-primary-cell');

            $v = null;
            $counts = $countAttendees[$id] ?? [];
            foreach ($counts as $state => $count) {
                if (!$count) {
                    continue;
                }
                if (null === $v) {
                    $v = $html->inlineList();
                }
                $v_ = $this->rsvpPresenter->state($state, $count);
                $v->add($v_);
            }
            if (null === $v) {
                $v = 0;
            }

            // $v = 0;
            // $v = $countAttendees[$id] ?? 0;
            // $v = $html->link('./' . $id . '/rsvp', [], $v);
            $table->withCell($id, 'rsvp')->setContent($v)->setAlignCenter();
        }

        return $table;
    }

    private function renderNone()
    {
        $ret = '__No results__';

        return $ret;
    }
}
