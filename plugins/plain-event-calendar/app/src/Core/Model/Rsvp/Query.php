<?php

namespace Resplease\Core\Model\Rsvp;

use Plainwork\Database\Database;
use Plainwork\DateTime\TimeFactory;
use Resplease\Core\Database\RsvpTable;
use Resplease\Core\Database\AttendeeTable;

final class Query
{
    public $db = Database::class;

    public function criteria(): object
    {
        return new class() {
            public ?int $id = null;
            public ?int $eventId = null;
            public int $limit = 0;
            public int $offset = 0;
        };
    }

    private function blank(): object
    {
        return new class {
            public int $id;
            public string $attendeeTitle;
            public ?string $attendeeEmail;
            public ?string $attendeePhone;
            public string $stateId;
        };
    }

    public function find(object $c): array
    {
        $ret = [];

        $t = new RsvpTable();
        $tAttendee = new AttendeeTable();

        $q = $this->db->q();
        $q = $this->applyCriteria($q, $c);

        $q->select([$t, $t->id])->as('id');
        $q->select([$t, $t->stateId])->as('state_id');

        $q->from($t);

        $q->join($tAttendee)->on([$tAttendee, $tAttendee->id], '=', [$t, $t->attendeeId]);

        $q->select([$tAttendee, $tAttendee->title])->as('attendee_title');
        $q->select([$tAttendee, $tAttendee->phone])->as('attendee_phone');
        $q->select([$tAttendee, $tAttendee->email])->as('attendee_email');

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
            $m->attendeeTitle = $r['attendee_title'];
            $m->attendeePhone = $r['attendee_phone'];
            $m->attendeeEmail = $r['attendee_email'];
            $m->stateId = $r['state_id'];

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
        $t = new RsvpTable();

        if (null !== $c->id) {
            $q->whereInt([$t, $t->id], '=', $c->id);
            $c->limit = 1;
            $c->offset = 0;
        }

        if (null !== $c->eventId) {
            $q->whereInt([$t, $t->eventId], '=', $c->eventId);
        }

        return $q;
    }
}
