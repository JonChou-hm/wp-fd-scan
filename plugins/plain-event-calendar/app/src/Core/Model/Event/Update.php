<?php

namespace Resplease\Core\Model\Event;

use Plainwork\Database\Database;
use Plainwork\DateTime\TimeFactory;
use Resplease\Core\Database\EventTable;

final class Update
{
    public $db = Database::class;
    public $timeFactory = TimeFactory::class;

    public function blank(): object
    {
        return new class {
            public int $id;
            public \DateTimeInterface $d1;
            public \DateTimeInterface $d2;
            public string $title;
            public string $description = '';
            public bool $withRsvp = false;
        };
    }

    public function errors(object $cmd): array
    {
        $ret = [];

        if (!isset($cmd->id)) {
            $ret[] = '__ID required for update.__';
        }

        if (!isset($cmd->title)) {
            $ret[] = '__Event name must not be blank.__';
        } else {
            $cmd->title = trim($cmd->title);
            if (!strlen($cmd->title)) {
                $ret[] = '__Event name must not be blank.__';
            }
        }

        if (!isset($cmd->d1)) {
            $ret[] = '__Start date must not be empty.__';
        }
        if (!isset($cmd->d2)) {
            $ret[] = '__End date must not be empty.__';
        }

        if (isset($cmd->d1) && isset($cmd->d2)) {
            if ($cmd->d2 < $cmd->d1) {
                $ret[] = '__The end date should be after the start date.__';
            }
        }

        return $ret;
    }

    public function run(object $cmd): void
    {
        $t = new EventTable();
        $q = $this->db->q();

        $q->update($t);
        $q->whereInt($t->id, '=', $cmd->id);

        $q->valueDateTime($t->startDate, $cmd->d1);
        $q->valueDateTime($t->endDate, $cmd->d2);
        $q->valueString($t->title, $cmd->title);
        $q->valueString($t->description, $cmd->description);
        $q->valueBool($t->withRsvp, $cmd->withRsvp);


        $q->execute();
    }
}
