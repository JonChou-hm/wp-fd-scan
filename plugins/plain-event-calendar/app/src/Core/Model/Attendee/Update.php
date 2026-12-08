<?php

namespace Resplease\Core\Model\Attendee;

use Plainwork\Database\Database;
use Resplease\Core\Database\AttendeeTable;

final class Update
{
    public $db = Database::class;

    public function blank(): object
    {
        return new class {
            public int $id;
            public string $title;
            public ?string $email = null;
            public ?string $phone = null;
        };
    }

    public function errors(object $cmd): array
    {
        $ret = [];

        if (!isset($cmd->id)) {
            $ret[] = '__ID required for update.__';
        }

        if (!isset($cmd->title)) {
            $ret[] = '__Attendee name must not be blank.__';
        } else {
            $cmd->title = trim($cmd->title);
            if (!strlen($cmd->title)) {
                $ret[] = '__Attendee name must not be blank.__';
            }
        }

        return $ret;
    }

    public function run(object $cmd): void
    {
        $t = new AttendeeTable();
        $q = $this->db->q();

        $q->update($t);
        $q->whereInt($t->id, '=', $cmd->id);

        $q->valueString($t->title, $cmd->title);
        if (null !== $cmd->email) {
            $q->valueString($t->email, $cmd->email);
        } else {
            $q->valueNull($t->email);
        }
        if (null !== $cmd->phone) {
            $q->valueString($t->phone, $cmd->phone);
        } else {
            $q->valueNull($t->phone);
        }


        $q->execute();
    }
}
