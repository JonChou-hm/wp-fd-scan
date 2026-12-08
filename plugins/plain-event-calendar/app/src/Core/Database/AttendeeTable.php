<?php

namespace Resplease\Core\Database;

use Plainwork\Database\Database;

class AttendeeTable
{
    public function __toString(): string
    {
        return '__attendee';
    }

    public string $id = 'id';
    public string $title = 'first_name';
    public string $email = 'email';
    public string $phone = 'phone';
    public string $description = 'description';

    public function up1($db)
    {
        $cols = [
            $this->id => ['type' => 'INTEGER', 'null' => false, 'autoIncrement' => true, 'primaryKey' => true],
            $this->title => ['type' => 'VARCHAR(255)', 'null' => false],
            $this->email => ['type' => 'VARCHAR(255)', 'null' => true],
            $this->phone => ['type' => 'VARCHAR(255)', 'null' => true],
            $this->description => ['type' => 'TEXT', 'null' => true],
        ];
        $db->createTable($this, $cols);
    }

    public function down1($db)
    {
        $db->dropTable($this);
    }
}
