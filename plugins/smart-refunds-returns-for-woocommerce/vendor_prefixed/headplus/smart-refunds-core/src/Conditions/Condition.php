<?php
/**
 * @fs_premium_only
 */

namespace SrwVendor\Core\Conditions;

interface Condition
{
    /**
     * @return bool
     */
    public function should_show(): bool;
}
