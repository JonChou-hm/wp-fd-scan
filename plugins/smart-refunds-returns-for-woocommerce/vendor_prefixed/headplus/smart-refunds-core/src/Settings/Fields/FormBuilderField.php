<?php

namespace SrwVendor\Core\Settings\Fields;

use SrwVendor\Forms\Field\NoValueField;
class FormBuilderField extends NoValueField
{
    public function should_override_form_template(): bool
    {
        return \true;
    }
    /**
     * @return string
     */
    public function get_template_name(): string
    {
        return 'form-builder';
    }
}
