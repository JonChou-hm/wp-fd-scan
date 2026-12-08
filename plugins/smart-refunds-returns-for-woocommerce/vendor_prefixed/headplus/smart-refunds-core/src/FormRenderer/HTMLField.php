<?php

/**
 * @fs_premium_only
 */

namespace SrwVendor\Core\FormRenderer;

use SrwVendor\Forms\Field\InputTextField;
/**
 * HTML field.
 *
 * @package Core\FormRenderer
 */
class HTMLField extends InputTextField
{
    public function get_type(): string
    {
        return 'html';
    }
    /**
     * @return string
     */
    public function get_template_name(): string
    {
        return 'html-input';
    }
}
