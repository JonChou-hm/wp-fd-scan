<?php

/**
 * @fs_premium_only
 */

namespace SrwVendor\Core\FormRenderer;

/**
 * Builds the field types that only the Pro build ships.
 *
 * This whole file is removed from the Free build, together with UploadField and
 * HTMLField, so the extra types are absent rather than present-but-refused.
 * FieldRenderer instantiates it in place of FieldFactory when the premium code
 * is available; anything it does not recognise falls through to the parent.
 */
class ProFieldFactory extends FieldFactory
{
    /**
     * @param string $type Field type.
     * @param array  $data Values: [ 'name' => '', 'value' => '', 'options' => '', 'label' => '' ]
     *
     * @return string
     */
    public function get_field(string $type, array $data): string
    {
        $data = wp_parse_args($data, ['name' => '', 'value' => '', 'options' => '', 'label' => '', 'enable' => 0, 'required' => 0]);
        switch ($type) {
            case 'multiselect':
                return $this->get_multiselect_field($data);
            case 'upload':
                return $this->get_upload_field($data);
            case 'html':
                return $this->get_html_field($data);
            default:
                return parent::get_field($type, $data);
        }
    }
    /**
     * @param array $data
     *
     * @return string
     */
    private function get_multiselect_field(array $data): string
    {
        $field = (new \SrwVendor\Forms\Field\SelectField())->set_label($data['label'])->set_options($this->prepare_options($data['options']))->set_name($data['name'])->add_class('multiselect');
        $field = $this->set_attributes($field, $data);
        $field->set_multiple();
        return $this->render_field($field, $data);
    }
    /**
     * @param array $data
     *
     * @return string
     */
    private function get_upload_field(array $data): string
    {
        $field = (new UploadField())->set_label($data['label'])->set_name($data['name']);
        $field = $this->set_attributes($field, $data);
        return $this->render_field($field, $data);
    }
    /**
     * @param array $data
     *
     * @return string
     */
    private function get_html_field(array $data): string
    {
        $field = (new HTMLField())->set_name('')->set_description($data['html']);
        return $this->render_field($field, $data);
    }
}
