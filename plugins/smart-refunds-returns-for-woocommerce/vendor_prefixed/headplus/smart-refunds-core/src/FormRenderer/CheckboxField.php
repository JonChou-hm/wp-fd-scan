<?php

namespace SrwVendor\Core\FormRenderer;

use SrwVendor\Forms\Field;
use SrwVendor\Forms\Field\InputTextField;
/**
 * Fixed checkbox field.
 *
 * @package Core\FormRenderer
 */
class CheckboxField extends InputTextField
{
    /** @param string[] $options */
    public function set_options(array $options): Field
    {
        $this->meta['possible_values'] = $options;
        return $this;
    }
    /**
     * @return string
     */
    public function get_template_name(): string
    {
        return 'checkbox-input';
    }
}
