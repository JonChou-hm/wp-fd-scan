<?php

namespace AC_SYNC\Includes\Classes\Differential\Schema;

if (!defined('ABSPATH'))
    exit; // Exit if accessed directly
use AC_SYNC\Includes\Classes\Differential\Schema\Action_Wear_Schema_Interface as SchemaInterface;

class Action_Wear_Quantity_Schema implements SchemaInterface
{
    const SCHEMA = [
        "sku",
        "available",
        "ultima_modifica",
        "total_arrivals",
        "supplier_1",
        "supplier_2",
    ];
    public function getSchema(): array
    {
        return self::SCHEMA;
    }
}
