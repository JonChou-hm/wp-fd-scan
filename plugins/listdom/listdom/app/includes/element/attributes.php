<?php

class LSD_Element_Attributes extends LSD_Element
{
    public $key = 'attributes';
    public $label;

    public function __construct()
    {
        parent::__construct();

        $this->label = esc_html(lsd_t_label(LSD_Base::TAX_ATTRIBUTE, 'plural'));
    }

    /**
     * Return the requested element output.
     *
     * @param mixed $post_id
     * @param mixed $show_icons
     * @param mixed $show_attribute_title
     * @param mixed $show_separator
     * @param mixed $layout
     * @param mixed $hide_empty
     * @param mixed $fields
     */
    public function get($post_id = null, $show_icons = 0, $show_attribute_title = 1, $show_separator = 0, $layout = 'column', $hide_empty = true, $fields = null)
    {
        // Resolve listing context and selected fields.
        if (is_null($post_id))
        {
            global $post;
            $post_id = $post->ID;
        }

        $layout = in_array($layout, ['column', 'row', 'table'], true) ? $layout : 'column';
        $field_rows = null;
        if (is_array($fields))
        {
            $field_rows = [];
            foreach ($fields as $field)
            {
                if (is_array($field) && isset($field['field_id']) && is_scalar($field['field_id'])) $field_rows[] = $field;
            }
        }
        if ($hide_empty && !$this->has_renderable_rows((int) $post_id, $field_rows)) return '';

        // Render the element template with normalized options.
        ob_start();
        include lsd_template('elements/attributes.php');

        return $this->content(
            ob_get_clean(),
            $this,
            [
                'post_id' => $post_id,
                'show_icons' => $show_icons,
                'show_attribute_title' => $show_attribute_title,
                'show_separator' => $show_separator,
                'layout' => $layout,
                'hide_empty' => $hide_empty,
                'fields' => $field_rows,
            ]
        );
    }

    /**
     * Check whether any attribute row can be displayed.
     *
     * @param int $post_id
     * @param ?array $field_rows
     * @return bool
     */
    private function has_renderable_rows(int $post_id, ?array $field_rows = null): bool
    {
        $post_attributes = get_post_meta($post_id, 'lsd_attributes', true);
        if (!is_array($post_attributes) || !count($post_attributes)) return false;

        // Restrict the check to selected attribute terms.
        $selected = [];
        if ($field_rows !== null)
            foreach ($field_rows as $field) $selected[(string) $field['field_id']] = true;

        $terms = LSD_Main::get_attributes();
        $listing_scope = LSD_Taxonomies_Attribute::context([
            'post_id' => $post_id,
        ]);

        // Find the first applicable term with a displayable value.
        foreach ($terms as $term)
        {
            if ($field_rows !== null && !isset($selected[(string) $term->term_id])
                && !isset($selected[$term->slug])) continue;
            if (!LSD_Taxonomies_Attribute::applies((int) $term->term_id, $listing_scope)) continue;

            $att = new LSD_Entity_Attribute($term->term_id);
            if ($att->type === 'separator') continue;

            $key = $term->slug;
            $value_exists = isset($post_attributes[$key])
                && !((is_string($post_attributes[$key]) && trim($post_attributes[$key]) === '') || (is_array($post_attributes[$key]) && count(array_filter($post_attributes[$key])) === 0));

            if (!$value_exists) continue;

            $raw_value = $post_attributes[$key];
            if (in_array($att->type, ['checkbox', 'dropdown'], true))
            {
                $items = $this->get_attribute_items($att->type, $raw_value);
                if (count($items)) return true;

                continue;
            }

            $value = $att->render($raw_value);
            if (trim((string) $value) !== '') return true;
        }

        return false;
    }

    private function get_attribute_items(string $type, $raw_value): array
    {
        if ($type === 'checkbox')
        {
            $items = is_array($raw_value) ? $raw_value : array_map('trim', explode(',', (string) $raw_value));
        }
        else
        {
            $items = is_array($raw_value) ? $raw_value : [(string) $raw_value];
        }

        return array_values(array_filter($items, static function ($item)
        {
            return trim((string) $item) !== '';
        }));
    }

    protected function general_settings(array $data): string
    {
        return '<div class="lsd-elements-section">
            <div class="lsd-elements-subsection">
                <h4 class="lsd-m-0">' . esc_html__('Layout', 'listdom') . '</h4>
                <div class="lsd-elements-fields">
                    <div>
                        <label class="lsd-fields-label-tiny" for="lsd_elements_' . esc_attr($this->key) . '_layout">' . esc_html__('Layout', 'listdom') . '</label>
                        <select class="lsd-admin-input" name="lsd[elements][' . esc_attr($this->key) . '][layout]" id="lsd_elements_' . esc_attr($this->key) . '_layout">
                            <option value="column" ' . ((isset($data['layout']) ? $data['layout'] : 'column') === 'column' ? 'selected="selected"' : '') . '>' . esc_html__('Default', 'listdom') . '</option>
                            <option value="row" ' . ((isset($data['layout']) ? $data['layout'] : '') === 'row' ? 'selected="selected"' : '') . '>' . esc_html__('Inline', 'listdom') . '</option>
                            <option value="table" ' . ((isset($data['layout']) ? $data['layout'] : '') === 'table' ? 'selected="selected"' : '') . '>' . esc_html__('Table', 'listdom') . '</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="lsd-elements-subsection">
                <h4 class="lsd-m-0">' . esc_html__('Field Display', 'listdom') . '</h4>
                <div class="lsd-elements-fields">
                    <div>
                        <label class="lsd-fields-label-tiny" for="lsd_elements_' . esc_attr($this->key) . '_show_attribute_title">' . esc_html__('Show Custom Field Title', 'listdom') . '</label>
                        <select class="lsd-admin-input" name="lsd[elements][' . esc_attr($this->key) . '][show_attribute_title]" id="lsd_elements_' . esc_attr($this->key) . '_show_attribute_title">
                            <option value="1" ' . (isset($data['show_attribute_title']) && $data['show_attribute_title'] == 1 ? 'selected="selected"' : '') . '>' . esc_html__('Yes', 'listdom') . '</option>
                            <option value="0" ' . (isset($data['show_attribute_title']) && $data['show_attribute_title'] == 0 ? 'selected="selected"' : '') . '>' . esc_html__('No', 'listdom') . '</option>
                        </select>
                    </div>
                    <div>
                        <label class="lsd-fields-label-tiny" for="lsd_elements_' . esc_attr($this->key) . '_show_icons">' . esc_html__('Show Icons', 'listdom') . '</label>
                        <select class="lsd-admin-input" name="lsd[elements][' . esc_attr($this->key) . '][show_icons]" id="lsd_elements_' . esc_attr($this->key) . '_show_icons">
                            <option value="0" ' . (isset($data['show_icons']) && $data['show_icons'] == 0 ? 'selected="selected"' : '') . '>' . esc_html__('No', 'listdom') . '</option>
                            <option value="1" ' . (isset($data['show_icons']) && $data['show_icons'] == 1 ? 'selected="selected"' : '') . '>' . esc_html__('Yes', 'listdom') . '</option>
                        </select>
                    </div>
                    <div>
                        <label class="lsd-fields-label-tiny" for="lsd_elements_' . esc_attr($this->key) . '_show_separator">' . esc_html__('Show Separator', 'listdom') . '</label>
                        <select class="lsd-admin-input" name="lsd[elements][' . esc_attr($this->key) . '][show_separator]" id="lsd_elements_' . esc_attr($this->key) . '_show_separator">
                            <option value="0" ' . (isset($data['show_separator']) && $data['show_separator'] == 0 ? 'selected="selected"' : '') . '>' . esc_html__('No', 'listdom') . '</option>
                            <option value="1" ' . (isset($data['show_separator']) && $data['show_separator'] == 1 ? 'selected="selected"' : '') . '>' . esc_html__('Yes', 'listdom') . '</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>';
    }
}
