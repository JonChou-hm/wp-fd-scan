<?php

namespace EasyContent\WordPress\Db\Models;

use EasyContent\WordPress\Db\BaseModel;

/**
 * @property int $id
 * @property int $parent_category_id
 * @property string $name
 */
class Category extends BaseModel
{
    public static function getFieldNames()
    {
        return ['id', 'parent_category_id', 'name'];
    }
}
