<?php

namespace Resplease\Core\Web\Front\Event;

use Plainwork\Http\Request;
use Plainwork\Ui\Html;
use Plainwork\DateTime\DateTimeFormatter;
use Resplease\Core\Model\Event\Query;

class Index
{
    public $query = Query::class;
    public $dtf = DateTimeFormatter::class;

    public function __invoke(Request $request)
    {
        $html = new Html();

        $today = (new \DateTimeImmutable())->setTime(0, 0);

        // $c = $this->finder->criteria();
        // $c = $c->where('endDate', '>=', $today)->orderAsc('startDate');
        $c = $this->query->criteria();

        $ms = $this->query->find($c);
        $ret = $ms ? $this->render($ms) : $this->renderNone();
        $ret = $html->main($ret);

        return $ret;
    }

    public function render(array $ms)
    {
        $html = new Html();

        $ret = $html->blockList()->largeSpacing();

        foreach ($ms as $m) {
            $content = $html->blockList()->smallSpacing();

            $dateView = $this->dtf->formatDateRange($m->startDate, $m->endDate);
            $dateView = '<p>' . esc_html($dateView) . '</p>';
            $content->add($dateView);

            $descriptionView = $m->description;
            if (strlen($descriptionView)) {
                $content->add($descriptionView);
            }

            $title = $m->title;
            $title = esc_html($title);

            $ret_ = $html->blockList()
                ->smallSpacing()
                ->add($html->el('h3', $title))
                ->add($content)
                ;

            $ret->add($ret_);
        }

        return $ret;
    }

    public function renderNone()
    {
        $ret = '__No upcoming events.__';

        return $ret;
    }
}
