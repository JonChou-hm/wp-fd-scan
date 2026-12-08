<?php

namespace Resplease\Core\Model\Attendee;

use Plainwork\Database\Database;
use Resplease\Core\Database\AttendeeTable;

final class Delete
{
    public $db = Database::class;

    public function errors(int $id): array
    {
        $ret = [];

        return $ret;
    }

    public function run(int $id): void
    {
        $t = new AttendeeTable();
        $q = $this->db->q();

        $q->deleteFrom($t);
        $q->whereInt($t->id, '=', $id);

        $q->execute();
    }
}
