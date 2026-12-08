<?php

namespace Resplease\Core\Model\Setting;

use Resplease\Core\Setting;

final class Update
{
    public $setting = Setting::class;

    public function run(array $values): bool
    {
        $newValues = $oldValues = [];
        foreach ($values as $k => $v) {
            $v0 = $this->setting->get($k);
            if ($v != $v0) {
                $newValues[$k] = $v;
                $oldValues[$k] = $v0;
            }
        }

        if ($newValues) {
            foreach ($newValues as $k => $v) {
                $this->setting->set($k, $v);
            }
        }

        return true;
    }
}
