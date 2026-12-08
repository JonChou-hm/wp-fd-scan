<?php

namespace Resplease\Core;

use Plainwork\Database\Database;
use Resplease\Core\Database\SettingTable as Table;

class Setting
{
    public $db = Database::class;
    private ?array $original = null;

    public function get(string $name): ?string
    {
        $this->load();

        return $this->original[$name] ?? null;
    }

    public function set(string $name, string $value)
    {
        $this->load();

        if (array_key_exists($name, $this->original)) {
            if ($value === $this->original[$name]) {
                return;
            }
        }

        $t = new Table();

        $q = $this->db->q();
        if (array_key_exists($name, $this->original)) {
            $q->update($t);
            $q->whereString($t->name, '=', $name);
            $q->valueString($t->value, $value);
        } else {
            $q->insertInto($t);
            $q->valueString($t->name, $name);
            $q->valueString($t->value, $value);
        }
        $q->execute();
    }

    private function load()
    {
        if (null !== $this->original) {
            return;
        }

        $this->original = [];

        $t = new Table();
        $q = $this->db->q();

        $q->select($t->name)->as('name');
        $q->select($t->value)->as('value');
        $q->from($t);

        try {
            $res = $q->execute();
            foreach ($res as $row) {
                $this->original[$row['name']] = $row['value'];
            }
        } catch (\Exception $e) {
        }
    }
}
