<?php

namespace EasyContent\WordPress\Db\Models;

use EasyContent\WordPress\Db\BaseModel;

/**
 * @property integer $id
 * @property string $color
 * @property string $name
 * @property integer $is_core
 */
class WorkflowStage extends BaseModel
{
    public static function getFieldNames()
    {
        return ['id', 'color', 'name', 'is_core'];
    }
}
