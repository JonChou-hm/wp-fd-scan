<?php

namespace Resplease\Core\Database;

use Plainwork\Database\Database;

class EventTable
{
    public function __toString(): string
    {
        return '__event';
    }

    public string $id = 'id';
    public string $title = 'title';
    public string $stateId = 'state';
    public string $startDate = 'date_start';
    public string $endDate = 'date_end';
    public string $description = 'description';
    public string $withRsvp = 'rsvp';

    public function up1($db)
    {
        $cols = [
            $this->id => ['type' => 'INTEGER', 'null' => false, 'autoIncrement' => true, 'primaryKey' => true],
            $this->title => ['type' => 'VARCHAR(255)', 'null' => false, 'default' => ''],
            $this->stateId => ['type' => 'VARCHAR(16)', 'null' => false, 'default' => 'active'],
            $this->startDate => ['type' => 'DATE', 'null' => false],
            $this->endDate => ['type' => 'DATE', 'null' => false],
            $this->description => ['type' => 'TEXT', 'null' => false, 'default' => ''],
        ];
        $db->createTable($this, $cols);
    }

    public function down1($db)
    {
        $db->dropTable($this);
    }

    public function up2($db)
    {
        $db->addColumn($this, $this->withRsvp, ['type' => 'TINYINT', 'null' => false, 'default' => 0]);
    }

    public function down2($db)
    {
        $db->dropColumn($this, $this->withRsvp);
    }
}
