<?php

namespace Resplease\Core\Model\Event;

use Plainwork\Database\Database;
use Plainwork\DateTime\TimeFactory;
use Resplease\Core\Database\EventTable;

final class Query
{
    public $db = Database::class;
    public $timeFactory = TimeFactory::class;

    public function criteria(): object
    {
        return new class() {
            public ?int $id = null;
            public int $limit = 10;
            public int $offset = 0;
        };
    }

    private function blank(): object
    {
        return new class {
            public int $id;
            public string $title;
            public string $description;
            public \DateTimeInterface $startDate;
            public \DateTimeInterface $endDate;
            public string $stateId = 'active';
            public bool $withRsvp;
        };
    }

    public function find(object $c): array
    {
        $ret = [];

        $t = new EventTable();

        $q = $this->db->q();
        $q = $this->applyCriteria($q, $c);

        $q->select([$t, $t->id])->as('id');
        $q->select([$t, $t->title])->as('title');
        $q->select([$t, $t->description])->as('description');
        $q->select([$t, $t->startDate])->as('start_date');
        $q->select([$t, $t->endDate])->as('end_date');
        $q->select([$t, $t->stateId])->as('state_id');
        $q->select([$t, $t->withRsvp])->as('with_rsvp');

        $q->from($t);

        $q->orderDesc([$t, $t->startDate]);

        $q->limit($c->limit);
        $q->offset($c->offset);

        $res = $q->execute();
        if (!$res) {
            return $ret;
        }

        foreach ($res as $r) {
            $m = $this->blank();

            $id = (int) $r['id'];

            $m->id = $id;
            $m->title = $r['title'];
            $m->description = $r['description'];
            $m->startDate = $this->timeFactory->fromUtcString($r['start_date']);
            $m->endDate = $this->timeFactory->fromUtcString($r['end_date']);
            $m->stateId = $r['state_id'];
            $m->withRsvp = $r['with_rsvp'] ? true : false;

            $ret[$m->id] = $m;
        }

        return $ret;
    }

    public function get(int $id): ?object
    {
        $c = $this->criteria();
        $c->id = $id;

        $res = $this->find($c);
        $ret = $res ? current($res) : null;

        return $ret;
    }

    private function applyCriteria($q, object $c)
    {
        $t = new EventTable();

        if (null !== $c->id) {
            $q->whereInt([$t, $t->id], '=', $c->id);
            $c->limit = 1;
            $c->offset = 0;
        }

        return $q;
    }
}
