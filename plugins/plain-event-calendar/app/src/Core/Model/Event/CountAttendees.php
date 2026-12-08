<?php

namespace Resplease\Core\Model\Event;

use Plainwork\Database\Database;
use Plainwork\Database\Query;
use Resplease\Core\Database\RsvpTable;

class CountAttendees
{
    public $db = Database::class;

    public function count(array $eventIds): array
    {
        $ret = [];

        if (!$eventIds) {
            return $ret;
        }

        $tRsvp = new RsvpTable();

        $q = $this->db->q();

        $q->selectCount($tRsvp->attendeeId)->as('count');
        $q->select($tRsvp->eventId)->as('event_id');
        $q->select($tRsvp->stateId)->as('state_id');
        $q->from($tRsvp);
        $q->whereInt($tRsvp->eventId, '=', $eventIds);
        $q->groupBy($tRsvp->eventId);
        $q->groupBy($tRsvp->stateId);

        $res = $q->execute();

        foreach ($res as $r) {
            $ret[$r['event_id']][$r['state_id']] = $r['count'];
        }

        return $ret;
    }
}
