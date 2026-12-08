<?php

namespace Resplease\Core\Model\Rsvp;

use Plainwork\Database\Database;
use Resplease\Core\Database\RsvpTable;
use Resplease\Core\Model\Attendee\Delete as CommandDeleteAttendee;

final class Delete
{
    public $db = Database::class;
    public $commandDeleteAttendee = CommandDeleteAttendee::class;

    public function errors(int $id): array
    {
        $ret = [];

        return $ret;
    }

    public function run(int $id): void
    {
        $t = new RsvpTable();
        $q = $this->db->q();

        $q->select($t->attendeeId)->as('attendee_id');
        $q->from($t);
        $q->whereInt($t->id, '=', $id);
        $q->limit(1);
        $r = $q->fetchRow();
        if ($r) {
            $attendeeId = (int) $r['attendee_id'];
            $this->commandDeleteAttendee->run($attendeeId);
        }

        $t = new RsvpTable();
        $q = $this->db->q();

        $q->deleteFrom($t);
        $q->whereInt($t->id, '=', $id);

        $q->execute();
    }
}
