<?php

namespace Resplease\Core\Database;

use Plainwork\Database\Database;

class SettingTable
{
    public function __toString(): string
    {
        return '__setting';
    }

    public string $name = 'setting_name';
    public string $value = 'setting_value';

    public function up1($db)
    {
        $cols = [
            $this->name => ['type' => 'VARCHAR(255)', 'null' => false, 'primaryKey' => true],
            $this->value => ['type' => 'TEXT', 'null' => false, 'default' => ''],
        ];
        $db->createTable($this, $cols);
    }

    public function down1($db)
    {
        $db->dropTable($this);
    }
}
