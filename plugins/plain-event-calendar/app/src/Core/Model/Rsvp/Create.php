<?php

namespace Resplease\Core\Model\Rsvp;

use Plainwork\Database\Database;
use Resplease\Core\Model\Attendee\Create as CommandCreateAttendee;
use Resplease\Core\Database\RsvpTable;

class Create
{
    public $db = Database::class;
    public $commandCreateAttendee = CommandCreateAttendee::class;

    public function blank(): object
    {
        return new class {
            public int $eventId;
            public string $attendeeTitle;
            public ?string $attendeeEmail = null;
            public ?string $attendeePhone = null;
            public string $stateId = 'pending';
        };
    }

    public function errors(object $cmd): array
    {
        $ret = [];

        $allowedStates = ['pending', 'yes', 'no'];
        if (!in_array($cmd->stateId, $allowedStates)) {
            $ret[] = '__Wrong RSVP status.__';
        }

        $cmdCreateAttendee = $this->commandCreateAttendee->blank();
        $cmdCreateAttendee->title = $cmd->attendeeTitle;
        $cmdCreateAttendee->email = $cmd->attendeeEmail;
        $cmdCreateAttendee->phone = $cmd->attendeePhone;
        $ret = array_merge($ret, $this->commandCreateAttendee->errors($cmdCreateAttendee));

        return $ret;
    }

    public function run(object $cmd): int
    {
    // register attendee
        $cmdCreateAttendee = $this->commandCreateAttendee->blank();
        $cmdCreateAttendee->title = $cmd->attendeeTitle;
        $cmdCreateAttendee->email = $cmd->attendeeEmail;
        $cmdCreateAttendee->phone = $cmd->attendeePhone;

        $attendeeId = $this->commandCreateAttendee->run($cmdCreateAttendee);

        $t = new RsvpTable();
        $q = $this->db->q();

        $q->insertInto($t);
        $q->valueInt($t->attendeeId, $attendeeId);
        $q->valueInt($t->eventId, $cmd->eventId);
        $q->valueString($t->stateId, $cmd->stateId);

        $id = $q->execute();

        return $id;
    }
}
