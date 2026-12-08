<?php

namespace Resplease\Core\Model\Rsvp;

use Plainwork\Database\Database;
use Resplease\Core\Model\Attendee\Update as CommandUpdateAttendee;
use Resplease\Core\Database\RsvpTable;

class Update
{
    public $db = Database::class;
    public $commandUpdateAttendee = CommandUpdateAttendee::class;

    public function blank(): object
    {
        return new class {
            public int $id;
            public string $attendeeTitle;
            public ?string $attendeeEmail = null;
            public ?string $attendeePhone = null;
            public string $stateId = 'pending';
        };
    }

    public function errors(object $cmd): array
    {
        $ret = [];

        if (!isset($cmd->id)) {
            $ret[] = '__ID required for update.__';
        }

        $allowedStates = ['pending', 'yes', 'no'];
        if (!in_array($cmd->stateId, $allowedStates)) {
            $ret[] = '__Wrong RSVP status.__';
        }

        $attendeeId = $this->getAttendeeId($cmd);
        if ($attendeeId) {
            $cmdUpdateAttendee = $this->commandUpdateAttendee->blank();
            $cmdUpdateAttendee->id = $attendeeId;
            $cmdUpdateAttendee->title = $cmd->attendeeTitle;
            $cmdUpdateAttendee->email = $cmd->attendeeEmail;
            $cmdUpdateAttendee->phone = $cmd->attendeePhone;
            $ret = array_merge($ret, $this->commandUpdateAttendee->errors($cmdUpdateAttendee));
        }

        return $ret;
    }

    public function run(object $cmd): void
    {
        $attendeeId = $this->getAttendeeId($cmd);
        if ($attendeeId) {
            $cmdUpdateAttendee = $this->commandUpdateAttendee->blank();
            $cmdUpdateAttendee->id = $attendeeId;
            $cmdUpdateAttendee->title = $cmd->attendeeTitle;
            $cmdUpdateAttendee->email = $cmd->attendeeEmail;
            $cmdUpdateAttendee->phone = $cmd->attendeePhone;

            $this->commandUpdateAttendee->run($cmdUpdateAttendee);
        }

        $t = new RsvpTable();
        $q = $this->db->q();

        $q->update($t);
        $q->whereInt($t->id, '=', $cmd->id);
        $q->valueString($t->stateId, $cmd->stateId);

        $q->execute();
    }

    private function getAttendeeId(object $cmd): ?int
    {
        $ret = null;

        $t = new RsvpTable();
        $q = $this->db->q();

        $q->select($t->attendeeId)->as('attendee_id');
        $q->from($t);
        $q->whereInt($t->id, '=', $cmd->id);
        $q->limit(1);
        $r = $q->fetchRow();
        if ($r) {
            $ret = (int) $r['attendee_id'];
        }

        return $ret;
    }
}
