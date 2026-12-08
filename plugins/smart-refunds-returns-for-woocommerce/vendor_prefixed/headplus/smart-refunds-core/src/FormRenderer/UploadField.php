<?php

/**
 * @fs_premium_only
 */

namespace SrwVendor\Core\FormRenderer;

use SrwVendor\Forms\Field\InputTextField;
/**
 * Upload field.
 *
 * @package Core\FormRenderer
 */
class UploadField extends InputTextField
{
    public function get_type(): string
    {
        return 'file';
    }
    /**
     * @return string
     */
    public function get_template_name(): string
    {
        return 'upload-input';
    }
    public function get_files_limit(): int
    {
        return $this->is_attribute_set('data-files-limit') ? (int) $this->get_attribute('data-files-limit') : 1;
    }
}
