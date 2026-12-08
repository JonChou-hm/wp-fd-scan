<?php

namespace Resplease\Core\Database;

use Plainwork\Database\Database;

class RsvpTable
{
    public function __toString(): string
    {
        return '__rsvp';
    }

    public string $id = 'id';
    public string $eventId = 'event_id';
    public string $attendeeId = 'attendee_id';
    public string $stateId = 'state';

    public function up1($db)
    {
        $cols = [
            $this->id => ['type' => 'INTEGER', 'null' => false, 'autoIncrement' => true, 'primaryKey' => true],
            $this->eventId => ['type' => 'INTEGER', 'null' => false],
            $this->attendeeId => ['type' => 'INTEGER', 'null' => false],
            $this->stateId => ['type' => 'VARCHAR(16)', 'null' => false],
        ];
        $db->createTable($this, $cols);
    }

    public function down1($db)
    {
        $db->dropTable($this);
    }
}
