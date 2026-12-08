<?php

namespace Resplease\Core\Model\Attendee;

use Plainwork\Database\Database;
use Resplease\Core\Database\AttendeeTable;

class Create
{
    public $db = Database::class;

    public function blank(): object
    {
        return new class {
            public string $title;
            public ?string $email = null;
            public ?string $phone = null;
        };
    }

    public function errors(object $cmd): array
    {
        $ret = [];

        return $ret;
    }

    public function run(object $cmd): int
    {
        $t = new AttendeeTable();
        $q = $this->db->q();

        $q->insertInto($t);
        $q->valueString($t->title, $cmd->title);
        if (null !== $cmd->email) {
            $q->valueString($t->email, $cmd->email);
        }
        if (null !== $cmd->phone) {
            $q->valueString($t->phone, $cmd->phone);
        }

        $id = $q->execute();

        return $id;
    }
}
