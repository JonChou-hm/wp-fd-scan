<?php

namespace Resplease\Core\Model\Event;

use Plainwork\Database\Database;
use Resplease\Core\Database\EventTable;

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
        $t = new EventTable();
        $q = $this->db->q();

        $q->deleteFrom($t);
        $q->whereInt($t->id, '=', $id);

        $q->execute();
    }
}
