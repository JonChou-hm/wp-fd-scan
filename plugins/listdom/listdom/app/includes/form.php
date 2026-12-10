<?php

class LSD_Form extends LSD_Base
{
    public static function label($args = [])
    {
        if (!count($args)) return '';

        $attributes = '';
        if (isset($args['attributes']) && is_array($args['attributes']) && count($args['attributes']))
        {
            foreach ($args['attributes'] as $key => $value) $attributes .= $key . '="' . esc_attr($value) . '" ';
        }

        $required = isset($args['required']) && $args['required'];

        $attributes = trim($attributes);
        $attributes = $attributes ? ' ' . $attributes : '';

        return '<label for="' . (isset($args['for']) ? esc_attr($args['for']) : '') . '" class="' . (isset($args['class']) ? esc_attr($args['class']) : '') . '"' . $attributes . '>' . esc_html($args['title'] ?? '') . ($required ? ' ' . LSD_Base::REQ_HTML : '') . '</label>';
    }

    public static function text($args = [])
    {
        if (!count($args)) return false;
        return self::input($args);
    }

    public static function search($args = [])
    {
        if (!count($args)) return false;
        return self::input($args, 'search');
    }

    public static function number($args = [])
    {
        if (!count($args)) return false;
        return self::input($args, 'number');
    }

    public static function url($args = [])
    {
        if (!count($args)) return false;
        return self::input($args, 'url');
    }

    public static function tel($args = [])
    {
        if (!count($args)) return false;
        return self::input($args, 'tel');
    }

    public static function email($args = [])
    {
        if (!count($args)) return false;
        return self::input($args, 'email');
    }

    public static function datepicker($args = [])
    {
        if (!count($args)) return false;
        return self::input($args, 'date');
    }

    public static function checkbox($args = [])
    {
        if (!count($args)) return false;
        return self::input($args, 'checkbox');
    }

    public static function separator($args = [])
    {
        if (!count($args)) return false;
        return '<div class="lsd-separator">' . (isset($args['label']) ? esc_html($args['label']) : '') . '</div>';
    }

    public static function input($args = [], $type = 'text')
    {
        if (!count($args)) return false;

        $class = isset($args['class']) ? (string) $args['class'] : '';
        if (in_array($type, ['date', 'time', 'datetime-local'], true) && strpos(' ' . $class . ' ', ' lsd-advanced-picker ') === false)
        {
            $class = trim($class . ' lsd-advanced-picker');
        }

        $attributes = '';
        if (isset($args['attributes']) && is_array($args['attributes']) && count($args['attributes']))
        {
            foreach ($args['attributes'] as $key => $value) $attributes .= $key . '="' . esc_attr($value) . '" ';
        }

        $required = isset($args['required']) && $args['required'];
        return '<input type="' . esc_attr($type) . '" name="' . (isset($args['name']) ? esc_attr($args['name']) : '') . '" id="' . (isset($args['id']) ? esc_attr($args['id']) : '') . '" class="' . esc_attr($class) . '" value="' . (isset($args['value']) ? esc_attr($args['value']) : '') . '" placeholder="' . (isset($args['placeholder']) ? esc_attr($args['placeholder']) : '') . '" ' . trim($attributes) . ' ' . ($required ? 'required' : '') . '>';
    }

    public static function select($args = [])
    {
        if (!count($args)) return false;

        $options = '';

        // Show Empty Option
        if (isset($args['show_empty']) and $args['show_empty'])
        {
            $options .= '<option value="" ' . ((isset($args['value']) and !is_array($args['value']) and $args['value'] == '') ? 'selected="selected"' : '') . '>' . ((isset($args['empty_label']) and trim($args['empty_label'])) ? esc_html($args['empty_label']) : '-----') . '</option>';
        }

        foreach ($args['options'] as $value => $label)
        {
            $option_label = $label;
            $option_attributes = '';
            $selected = false;

            if (is_array($label))
            {
                $option_label = $label['label'] ?? '';

                if (isset($label['attributes']) && is_array($label['attributes']) && count($label['attributes']))
                {
                    foreach ($label['attributes'] as $attribute_key => $attribute_value)
                    {
                        $option_attributes .= $attribute_key . '="' . esc_attr($attribute_value) . '" ';
                    }
                }
            }

            if (isset($args['value']))
            {
                if (is_array($args['value'])) $selected = in_array($value, $args['value']);
                else $selected = (string) $args['value'] === (string) $value;
            }

            $options .= '<option value="' . esc_attr($value) . '" ' . ($selected ? 'selected="selected"' : '') . ' ' . trim($option_attributes) . '>' . esc_html($option_label) . '</option>';
        }

        $attributes = '';
        if (isset($args['attributes']) and is_array($args['attributes']) and count($args['attributes']))
        {
            foreach ($args['attributes'] as $key => $value) $attributes .= $key . '="' . esc_attr($value) . '" ';
        }

        // Required
        $required = isset($args['required']) && $args['required'];

        return '<select name="' . (isset($args['name']) ? esc_attr($args['name']) : '') . '" id="' . (isset($args['id']) ? esc_attr($args['id']) : '') . '" class="' . (isset($args['class']) ? esc_attr($args['class']) : '') . '" ' . trim($attributes) . ' ' . ($required ? 'required' : '') . '>
            ' . $options . '
        </select>';
    }

    public static function checkboxes($args = [])
    {
        if (!count($args)) return false;

        $attributes = '';
        if (isset($args['attributes']) and is_array($args['attributes']) and count($args['attributes']))
        {
            foreach ($args['attributes'] as $key => $value) $attributes .= $key . '="' . esc_attr($value) . '" ';
        }

        // Required
        $required = isset($args['required']) && $args['required'];

        $checkboxes = '';
        foreach ($args['options'] as $value => $label)
        {
            if (is_array($label))
            {
                $label_html = isset($label['html']) && is_string($label['html']) && trim($label['html']) !== ''
                    ? wp_kses_post($label['html'])
                    : esc_html($label['label'] ?? '');
            }
            else $label_html = esc_html($label);

            $checkboxes .= '<li><label><input name="' . (isset($args['name']) ? esc_attr($args['name']) : '') . '" type="checkbox" value="' . esc_attr($value) . '" ' . ((isset($args['value']) and is_array($args['value']) and in_array($value, $args['value'])) ? 'checked="checked"' : '') . ' ' . trim($attributes) . ' ' . ($required ? 'required' : '') . '> ' . $label_html . '</label></li>';
        }

        return '<ul class="' . (isset($args['class']) ? esc_attr($args['class']) : '') . '">' . $checkboxes . '</ul>';
    }

    public static function switcher($args = [])
    {
        if (!count($args)) return false;

        $toggle = isset($args['toggle']);
        $toggle2 = isset($args['toggle2']);

        return '<label class="lsd-switch">
            <input type="hidden" name="' . esc_attr($args['name']) . '" value="0">
            <input type="checkbox" id="' . esc_attr($args['id']) . '" name="' . esc_attr($args['name']) . '" value="1" ' . ((isset($args['value']) and trim($args['value']) != '' and $args['value'] == 1) ? 'checked="checked"' : '') . '>
            <span class="lsd-slider ' . ($toggle ? 'lsd-toggle' : '') . '" ' . ($toggle ? 'data-for="' . esc_attr($args['toggle']) . '"' : '') . ' ' . ($toggle2 ? 'data-for2="' . esc_attr($args['toggle2']) . '"' : '') . '></span>
        </label>';
    }

    public static function textarea($args = [])
    {
        if (!count($args)) return '';

        $attributes = '';
        if (isset($args['attributes']) and is_array($args['attributes']) and count($args['attributes']))
        {
            foreach ($args['attributes'] as $key => $value) $attributes .= $key . '="' . esc_attr($value) . '" ';
        }

        $required = isset($args['required']) && $args['required'];
        $strip_slashes = !isset($args['strip_slashes']) || $args['strip_slashes'];
        $value = isset($args['value']) ? $args['value'] : '';
        if ($strip_slashes) $value = stripslashes($value);

        return '<textarea class="' . (isset($args['class']) ? esc_attr($args['class']) : '') .'" name="' . esc_attr($args['name']) . '" id="' . (isset($args['id']) ? esc_attr($args['id']) : '') . '" placeholder="' . (isset($args['placeholder']) ? esc_attr($args['placeholder']) : '') . '" rows="' . (isset($args['rows']) ? esc_attr($args['rows']) : '') . '" ' . trim($attributes) . ' ' . ($required ? 'required' : '') . '>' . esc_textarea($value) . '</textarea>';
    }

    public static function editor($args = [])
    {
        if (!count($args)) return false;

        $value = (isset($args['value']) ? stripslashes($args['value']) : '');
        $id = (isset($args['id']) ? esc_attr($args['id']) : '');

        $name = (isset($args['name']) ? esc_attr($args['name']) : '');
        $args['textarea_name'] = $name;

        $args['textarea_rows'] = (isset($args['rows']) ? (int) $args['rows'] : 10);

        ob_start();
        wp_editor($value, $id, $args);
        return ob_get_clean();
    }

    public static function iconpicker($args = [])
    {
        if (!count($args)) return false;

        // Include icon picker assets
        $assets = new LSD_Assets();
        $assets->iconpicker();

        $options = '';
        $fonts = LSD_Icons::get();

        foreach ($fonts as $font => $code) $options .= '<option value="' . esc_attr($font) . '" ' . ((isset($args['value']) and $args['value'] == $font) ? 'selected="selected"' : '') . '>' . esc_html($font) . '</option>';

        return '<select name="' . esc_attr($args['name']) . '" id="' . (isset($args['id']) ? esc_attr($args['id']) : '') . '" class="' . (isset($args['class']) ? esc_attr($args['class']) : 'lsd-iconpicker') . '">
            ' . $options . '
        </select>';
    }

    public static function colorpalette($args)
    {
        if (!count($args)) return false;
        $palette = LSD_Base::get_colors();

        $output = '<div class="lsd-color-palette" data-for="' . (isset($args['for']) ? esc_attr($args['for']) : '') . '">';
        foreach ($palette as $color)
        {
            $output .= '<div class="lsd-color-box ' . ((isset($args['value']) and $args['value'] == $color) ? 'lsd-color-box-active' : '') . '" data-color="' . esc_attr($color) . '" style="background-color: ' . esc_attr($color) . '"></div>';
        }

        $output .= '</div>';
        return $output;
    }

    public static function colorpicker($args)
    {
        if (!count($args)) return false;

        $transparency = isset($args['transparency']) && $args['transparency'];
        $value = $args['value'] ?? '';

        return '<div class="lsd-colorpicker-wrapper">
            <input type="text" name="' . esc_attr($args['name']) . '" id="' . (isset($args['id']) ? esc_attr($args['id']) : '') . '" class="' . (isset($args['class']) ? esc_attr($args['class']) : 'lsd-colorpicker') . '" value="' . $value . '" data-default-color="' . (isset($args['default']) ? esc_attr($args['default']) : '') . '">
            ' . ($transparency ? '<label><input type="checkbox" ' . (trim($value) === '' ? 'checked' : '') . ' class="lsd-colorpicker-transparent">' . esc_html__('Transparent', 'listdom') . '</label>' : '') . '
        </div>';
    }

    public static function image_placeholder_data(string $size = 'medium'): array
    {
        static $cache = [];
        if (isset($cache[$size])) return $cache[$size];

        $self = new self();
        $src = $self->lsd_asset_url('img/image-placeholder.svg');

        $data = [
            'id' => 0,
            'src' => $src,
        ];

        $cache[$size] = apply_filters('lsd_image_placeholder_data', $data, $size, 0);
        return $cache[$size];
    }

    public static function imagepicker($args)
    {
        if (!count($args)) return false;

        $multiple = isset($args['multiple']) && $args['multiple'];
        $type = isset($args['type']) && $args['type'] === 'file' ? 'file' : 'image';
        $use_file_input = $multiple || $type === 'file' || (isset($args['file']) && $args['file']);

        if ($use_file_input)
        {
            $is_file = $type === 'file';
            $empty_text = $args['empty_text'] ?? ($multiple ? ($is_file ? esc_html__('No files selected', 'listdom') : esc_html__('No images selected', 'listdom')) : ($is_file ? esc_html__('No file selected', 'listdom') : esc_html__('No image selected', 'listdom')));
            $select_text = $args['select_text'] ?? ($multiple ? ($is_file ? esc_html__('Upload/Select files', 'listdom') : esc_html__('Upload/Select images', 'listdom')) : ($is_file ? esc_html__('Upload/Select file', 'listdom') : esc_html__('Upload/Select image', 'listdom')));
            $add_text = $args['add_text'] ?? ($is_file ? esc_html__('Add files', 'listdom') : esc_html__('Add images', 'listdom'));
            $remove_text = $args['remove_text'] ?? ($multiple ? ($is_file ? esc_html__('Remove files', 'listdom') : esc_html__('Remove images', 'listdom')) : ($is_file ? esc_html__('Remove file', 'listdom') : esc_html__('Remove image', 'listdom')));

            $attributes = '';
            $has_multiple_attribute = false;
            if (isset($args['attributes']) && is_array($args['attributes']))
            {
                foreach ($args['attributes'] as $key => $value)
                {
                    if ($key === 'multiple') $has_multiple_attribute = true;
                    $attributes .= ' ' . esc_attr($key) . '="' . esc_attr($value) . '"';
                }
            }

            if ($multiple && !$has_multiple_attribute) $attributes .= ' multiple="multiple"';

            $class = isset($args['class']) ? esc_attr($args['class']) : '';
            $field_id = isset($args['id']) ? (string) $args['id'] : '';
            if (trim($field_id) === '') $field_id = uniqid('lsd_imagepicker_');

            $id = esc_attr($field_id);
            $name = $args['name'] ?? '';
            $required = isset($args['required']) && $args['required'];

            $placeholder = self::image_placeholder_data('large');
            $placeholder_src = $placeholder['src'] ?? '';

            $input_class = 'lsd-imagepicker-file-input lsd-util-hide' . ($class ? ' ' . $class : '');
            $button_class = isset($args['button_class']) ? ' ' . esc_attr($args['button_class']) : '';

            $output  = '<div class="lsd-imagepicker-wrapper' . ($multiple ? ' lsd-imagepicker-multiple' : '') . '">';
            $output .= '<div id="' . $id . '_img" class="lsd-image-placeholder lsd-imagepicker-image-placeholder lsd-mb-2" data-placeholder="' . esc_attr($placeholder_src) . '">';
            $output .= '<div class="lsd-image-placeholder-inner">';
            $output .= '<div class="lsd-image-placeholder-preview lsd-imagepicker-multiple-preview lsd-util-hide">';
            $output .= '<ul class="lsd-imagepicker-multiple-list lsd-flex lsd-flex-row lsd-m-0 lsd-p-0"></ul>';
            $output .= '</div>';
            $output .= '<div class="lsd-image-placeholder-empty">';
            $output .= '<p class="lsd-image-placeholder-text">' . esc_html($empty_text) . '</p>';
            $output .= '<button type="button" class="lsd-choose-file lsd-select-image-files-button lsd-w-auto lsd-neutral-button lsd-light-button' . $button_class . '" data-for="#' . $id . '">' . esc_html($select_text) . '</button>';
            $output .= '</div>';
            $output .= '</div>';
            $output .= '</div>';
            $output .= '<input type="file" name="' . esc_attr($name) . '" id="' . $id . '" class="' . $input_class . '"' . $attributes . ($required ? ' required' : '') . '>';
            if ($multiple)
            {
                $output .= '<button type="button" class="lsd-choose-file lsd-add-images-button lsd-w-auto lsd-neutral-button lsd-light-button lsd-util-hide' . $button_class . '" data-for="#' . $id . '">' . esc_html($add_text) . '</button>';
            }
            $output .= '<button type="button" class="lsd-choose-file lsd-remove-images-button lsd-w-auto lsd-text-button lsd-util-hide' . $button_class . '" data-for="#' . $id . '">' . esc_html($remove_text) . '</button>';
            $output .= '</div>';

            return $output;
        }

        $image_id = isset($args['value']) ? (int) $args['value'] : 0;
        $image_html = $image_id ? wp_get_attachment_image($image_id, ['400', '266'], false, ['class' => 'lsd-image-placeholder-preview-image']) : '';
        $has_image = trim($image_html) !== '';

        $placeholder = self::image_placeholder_data('large');
        $placeholder_src = $placeholder['src'] ?? '';

        $attributes = '';
        if (isset($args['attributes']) && is_array($args['attributes']))
        {
            foreach ($args['attributes'] as $key => $value)
            {
                $attributes .= ' ' . esc_attr($key) . '="' . esc_attr($value) . '"';
            }
        }

        $required = isset($args['required']) && $args['required'];

        $class = isset($args['class']) ? ' ' . esc_attr($args['class']) : '';
        $field_id = isset($args['id']) ? (string) $args['id'] : '';
        if (trim($field_id) === '') $field_id = uniqid('lsd_imagepicker_');

        $id = esc_attr($field_id);
        $button_id = $id ? $id . '_button' : uniqid('lsd_imagepicker_button_');

        $output  = '<div class="lsd-imagepicker-wrapper' . ((isset($args['upload_action'], $args['upload_nonce']) && trim((string) $args['upload_action']) !== '' && trim((string) $args['upload_nonce']) !== '') ? ' lsd-imagepicker-has-upload' : '') . '">';
        $output .= '<div id="' . $id . '_img" class="lsd-image-placeholder lsd-imagepicker-image-placeholder lsd-mb-2' . ($has_image ? ' lsd-image-placeholder-has-image' : '') . '" data-placeholder="' . esc_attr($placeholder_src) . '">';
        $output .= '<div class="lsd-image-placeholder-inner">';
        $output .= '<div class="lsd-image-placeholder-preview' . ($has_image ? '' : ' lsd-util-hide') . '">' . ($has_image ? $image_html : '') . '</div>';
        $output .= '<div class="lsd-image-placeholder-empty' . ($has_image ? ' lsd-util-hide' : '') . '">';
        $output .= '<p class="lsd-image-placeholder-text">' . esc_html__('No image selected', 'listdom') . '</p>';
        $output .= '<button type="button" class="lsd-choose-file lsd-select-image-button lsd-w-auto lsd-neutral-button lsd-light-button' . ($has_image ? ' lsd-util-hide' : '') . $class . '" id="' . esc_attr($button_id) . '" data-for="#' . $id . '">' . esc_html__('Upload/Select image', 'listdom') . '</button>';
        $output .= '</div>';
        $output .= '</div>';
        $output .= '</div>';
        $output .= '<input type="hidden" name="' . esc_attr($args['name']) . '" id="' . $id . '" value="' . esc_attr($image_id) . '"' . $attributes . ($required ? ' required' : '') . '>';
        if (isset($args['upload_action'], $args['upload_nonce']) && trim((string) $args['upload_action']) !== '' && trim((string) $args['upload_nonce']) !== '')
        {
            $output .= '<input type="file" class="lsd-imagepicker-upload-input lsd-util-hide" accept="image/jpeg,image/png,image/webp" data-target="#' . $id . '" data-action="' . esc_attr(sanitize_key((string) $args['upload_action'])) . '" data-nonce="' . esc_attr((string) $args['upload_nonce']) . '"';
            if (isset($args['upload_message']) && trim((string) $args['upload_message']) !== '') $output .= ' data-message="' . esc_attr((string) $args['upload_message']) . '"';
            $output .= '>';
        }
        $output .= '<button type="button" class="lsd-choose-file lsd-remove-image-button lsd-w-auto lsd-text-button' . ($has_image ? '' : ' lsd-util-hide') . $class . '" data-for="#' . $id . '">' . esc_html__('Remove image', 'listdom') . '</button>';
        $output .= '</div>';

        return $output;
    }

    public static function filepicker($args)
    {
        if (!count($args)) return false;

        $file_value = isset($args['value']) ? trim((string) $args['value']) : '';
        $url = '';
        if ($file_value !== '')
        {
            if (is_numeric($file_value))
            {
                $url = (string) wp_get_attachment_url((int) $file_value);
            }
            else if (filter_var($file_value, FILTER_VALIDATE_URL))
            {
                $url = esc_url_raw($file_value);
            }
        }

        $file_name = '';
        if ($url !== '')
        {
            $path = wp_parse_url($url, PHP_URL_PATH);
            if (is_string($path) && trim($path) !== '') $file_name = wp_basename($path);
        }
        if ($file_name === '') $file_name = $url;

        $has_file = trim($url) !== '';

        $field_id = isset($args['id']) ? (string) $args['id'] : '';
        if (trim($field_id) === '') $field_id = uniqid('lsd_filepicker_');
        $id = esc_attr($field_id);

        $class = isset($args['class']) ? ' ' . esc_attr($args['class']) : '';
        $required = isset($args['required']) && $args['required'];
        $placeholder = self::image_placeholder_data('large');
        $placeholder_src = $placeholder['src'] ?? '';

        $output  = '<div class="lsd-filepicker-wrapper lsd-imagepicker-wrapper">';
        $output .= '<div id="' . $id . '_img" class="lsd-image-placeholder lsd-imagepicker-image-placeholder lsd-mb-2' . ($has_file ? ' lsd-image-placeholder-has-image' : '') . '" data-placeholder="' . esc_attr($placeholder_src) . '">';
        $output .= '<div class="lsd-image-placeholder-inner">';
        $output .= '<div class="lsd-image-placeholder-preview' . ($has_file ? '' : ' lsd-util-hide') . '">';
        $output .= '<div id="' . $id . '_file" class="lsd-filepicker-preview">';
        $output .= $has_file ? '<a href="' . esc_url($url) . '" target="_blank" rel="noopener">' . esc_html($file_name) . '</a>' : '';
        $output .= '</div>';
        $output .= '</div>';
        $output .= '<div class="lsd-image-placeholder-empty' . ($has_file ? ' lsd-util-hide' : '') . '">';
        $output .= '<p class="lsd-image-placeholder-text">' . esc_html__('No file selected', 'listdom') . '</p>';
        $output .= '<button type="button" class="lsd-choose-file lsd-select-file-button lsd-w-auto lsd-neutral-button lsd-light-button' . ($has_file ? ' lsd-util-hide' : '') . $class . '" id="' . $id . '_button" data-for="#' . $id . '">' . esc_html__('Upload/Select file', 'listdom') . '</button>';
        $output .= '</div>';
        $output .= '</div>';
        $output .= '</div>';
        $output .= '<input type="hidden" name="' . esc_attr($args['name']) . '" id="' . $id . '" value="' . esc_attr($file_value) . '"' . ($required ? ' required' : '') . '>';
        $output .= '<button type="button" class="lsd-choose-file lsd-remove-file-button lsd-w-auto lsd-text-button' . ($has_file ? '' : ' lsd-util-hide') . $class . '" data-for="#' . $id . '">' . esc_html__('Remove file', 'listdom') . '</button>';
        $output .= '</div>';

        return $output;
    }

    public static function mapstyle($args)
    {
        if (!count($args)) return false;

        $options = '';
        $styles = LSD_Base::get_map_styles();

        foreach ($styles as $code => $label) $options .= '<option value="' . esc_attr($code) . '" ' . ((isset($args['value']) and $args['value'] == $code) ? 'selected="selected"' : '') . '>' . esc_html($label) . '</option>';

        return '<select name="' . esc_attr($args['name']) . '" id="' . (isset($args['id']) ? esc_attr($args['id']) : '') . '" class="' . (isset($args['class']) ? esc_attr($args['class']) : 'lsd-mapstyle') . '">
            ' . $options . '
        </select>';
    }

    public static function fontpicker($args)
    {
        if (!count($args)) return false;

        $options = '';
        $fonts = LSD_Base::get_fonts();

        // Inherit
        if (isset($args['show_inherit']) && $args['show_inherit'])
        {
            $options .= '<option value="inherit" ' . ((isset($args['value']) && $args['value'] === 'inherit') ? 'selected="selected"' : '') . '>' . esc_html__('Inherit', 'listdom') . '</option>';
        }

        foreach ($fonts as $code => $font) $options .= '<option value="' . esc_attr($code) . '" ' . ((isset($args['value']) and $args['value'] == $code) ? 'selected="selected"' : '') . '>' . esc_html($font['label']) . '</option>';

        return '<select name="' . esc_attr($args['name']) . '" id="' . (isset($args['id']) ? esc_attr($args['id']) : '') . '" class="' . (isset($args['class']) ? esc_attr($args['class']) : 'lsd-font-picker') . '">
            ' . $options . '
        </select>';
    }

    public static function shortcodes($args)
    {
        if (!count($args)) return false;

        $options = '';
        $query = ['post_type' => LSD_Base::PTYPE_SHORTCODE, 'posts_per_page' => '-1'];

        // Show Only Archive Skins
        if (isset($args['only_archive_skins']) and $args['only_archive_skins'])
        {
            $query['meta_query'] = [
                [
                    'key' => 'lsd_skin',
                    'value' => LSD_Skins::get_listable_skins(),
                    'compare' => 'IN',
                ],
            ];
        }

        // Show Custom Skins
        if (!empty($args['skins']) && is_array($args['skins']))
        {
            $query['meta_query'] = [
                [
                    'key'     => 'lsd_skin',
                    'value'   => $args['skins'],
                    'compare' => 'IN',
                ],
            ];
        }

        $shortcodes = get_posts($query);

        // Show Empty Option
        if (isset($args['show_empty']) and $args['show_empty'])
        {
            $options .= '<option value="" ' . ((isset($args['value']) and esc_attr($args['value']) == '') ? 'selected="selected"' : '') . '>' . ((isset($args['empty_label']) and trim($args['empty_label'])) ? esc_html($args['empty_label']) : '-----') . '</option>';
        }

        foreach ($shortcodes as $shortcode) $options .= '<option value="' . esc_attr($shortcode->ID) . '" ' . ((isset($args['value']) and $args['value'] == $shortcode->ID) ? 'selected="selected"' : '') . '>' . esc_html($shortcode->post_title) . '</option>';

        return '<select name="' . esc_attr($args['name']) . '" id="' . (isset($args['id']) ? esc_attr($args['id']) : '') . '" class="' . (isset($args['class']) ? esc_attr($args['class']) : 'lsd-shortcode') . '">
            ' . $options . '
        </select>';
    }

    public static function listings($args)
    {
        if (!count($args)) return false;

        $options = '';
        $q = ['post_type' => LSD_Base::PTYPE_LISTING, 'posts_per_page' => '-1'];

        // Only Posts with Featured Image
        if (isset($args['has_post_thumbnail']) && $args['has_post_thumbnail'])
        {
            $q['meta_query'] = [[
                'key' => '_thumbnail_id',
                'compare' => 'EXISTS',
            ]];
        }

        // Get Listings
        $listings = get_posts($q);

        // Show Empty Option
        if (isset($args['show_empty']) and $args['show_empty'])
        {
            $options .= '<option value="" ' . ((isset($args['value']) and $args['value'] == '') ? 'selected="selected"' : '') . '>' . ((isset($args['empty_label']) and trim($args['empty_label'])) ? esc_html($args['empty_label']) : '-----') . '</option>';
        }

        foreach ($listings as $listing) $options .= '<option value="' . esc_attr($listing->ID) . '" ' . ((isset($args['value']) and $args['value'] == $listing->ID) ? 'selected="selected"' : '') . '>' . esc_html($listing->post_title) . '</option>';

        return '<select name="' . esc_attr($args['name']) . '" id="' . (isset($args['id']) ? esc_attr($args['id']) : '') . '" class="' . (isset($args['class']) ? esc_attr($args['class']) : 'lsd-listing') . '">
            ' . $options . '
        </select>';
    }

    public static function providers($args = [])
    {
        // Get Available Map Providers
        $args['options'] = LSD_Map_Provider::get_providers();

        // Add Disabled Option
        if (isset($args['disabled']) and $args['disabled'])
        {
            $args['options'] = ['0' => esc_html__('Disabled', 'listdom')] + $args['options'];
        }

        // Dropdown Field
        return self::select($args);
    }

    public static function taxonomy($taxonomy, $args = [])
    {
        // Get Terms
        $terms = get_terms([
            'taxonomy' => $taxonomy,
            'orderby' => $args['orderby'] ?? 'name',
            'order' => $args['order'] ?? 'ASC',
            'hide_empty' => $args['hide_empty'] ?? false,
        ]);

        $options = [];
        foreach ($terms as $term) $options[$term->term_id] = $term->name;

        // Options
        $args['options'] = $options;

        // Dropdown Field
        return self::select($args);
    }

    public static function hidden($args = [])
    {
        if (!count($args)) return false;
        return self::input($args, 'hidden');
    }

    public static function pages($args = [])
    {
        if (!count($args)) return false;

        // Get WordPress Pages
        $pages = get_pages();

        $options = [];
        foreach ($pages as $page) $options[$page->ID] = $page->post_title;

        $args['options'] = $options;

        // Dropdown Field
        return self::select($args);
    }

    public static function wc($args = [])
    {
        if (!count($args)) return false;

        // Get Products
        $products = wc_get_products([
            'posts_per_page' => -1,
            'orderby' => 'title',
            'order' => 'ASC',
        ]);

        $options = [];
        foreach ($products as $product) $options[$product->get_id()] = $product->get_title();

        $args['options'] = $options;

        $checkbox = isset($args['checkboxes']) && $args['checkboxes'];

        // Dropdown Field
        return $checkbox ? self::checkboxes($args) : self::select($args);
    }

    public static function searches($args)
    {
        if (!count($args)) return false;

        $options = '';
        $form_style = isset($args['form_style']) ? sanitize_key((string) $args['form_style']) : '';

        $query = ['post_type' => LSD_Base::PTYPE_SEARCH, 'posts_per_page' => '-1'];
        $searches = get_posts($query);

        // Show Empty Option
        if (isset($args['show_empty']) and $args['show_empty'])
        {
            $options .= '<option value="" ' . ((isset($args['value']) and esc_attr($args['value']) == '') ? 'selected="selected"' : '') . '>' . ((isset($args['empty_label']) and trim($args['empty_label'])) ? esc_html($args['empty_label']) : '-----') . '</option>';
        }

        foreach ($searches as $search)
        {
            if ($form_style)
            {
                $form = get_post_meta($search->ID, 'lsd_form', true);
                $style = is_array($form) && isset($form['style']) ? sanitize_key((string) $form['style']) : 'default';

                if ($style !== $form_style) continue;
            }

            $options .= '<option value="' . esc_attr($search->ID) . '" ' . ((isset($args['value']) and $args['value'] == $search->ID) ? 'selected="selected"' : '') . '>' . esc_html($search->post_title) . '</option>';
        }

        return '<select name="' . esc_attr($args['name']) . '" id="' . (isset($args['id']) ? esc_attr($args['id']) : '') . '" class="' . (isset($args['class']) ? esc_attr($args['class']) : 'lsd-search') . '">
            ' . $options . '
        </select>';
    }

    public static function file($args = [])
    {
        if (!count($args)) return false;
        return LSD_Form::input($args, 'file');
    }

    public static function currency($args)
    {
        if (!count($args)) return false;

        $options = '';
        $currencies = LSD_Base::get_currencies();

        // Show Empty Option
        if (isset($args['show_empty']) && $args['show_empty'])
        {
            $options .= '<option value="" ' . ((isset($args['value']) and esc_attr($args['value']) == '') ? 'selected="selected"' : '') . '>' . ((isset($args['empty_label']) and trim($args['empty_label'])) ? esc_html($args['empty_label']) : '-----') . '</option>';
        }

        // Database
        $db = new LSD_db();

        $hide_empty = (isset($args['hide_empty']) and $args['hide_empty']);
        foreach ($currencies as $symbol => $currency)
        {
            if ($hide_empty and !$db->select("SELECT COUNT(`meta_id`) FROM `#__postmeta` WHERE `meta_key`='lsd_currency' AND `meta_value`='" . $currency . "'", 'loadResult')) continue;

            $options .= '<option value="' . esc_attr($currency) . '" ' . ((isset($args['value']) and $args['value'] == $currency) ? 'selected="selected"' : '') . '>' . esc_html($symbol) . '</option>';
        }

        return '<select name="' . esc_attr($args['name']) . '" id="' . (isset($args['id']) ? esc_attr($args['id']) : '') . '" class="' . (isset($args['class']) ? esc_attr($args['class']) : 'lsd-currency') . '">
            ' . $options . '
        </select>';
    }

    public static function packages($args)
    {
        if (!count($args)) return false;
        if (!class_exists(\LSDPACSUB\Base::class)) return false;

        $options = '';
        $query = ['post_type' => \LSDPACSUB\Base::PTYPE_PACKAGE, 'posts_per_page' => '-1'];
        $packages = get_posts($query);

        // Show Empty Option
        if (isset($args['show_empty']) && $args['show_empty'])
        {
            $options .= '<option value="" ' . ((isset($args['value']) && esc_attr($args['value']) == '') ? 'selected="selected"' : '') . '>' . ((isset($args['empty_label']) && trim($args['empty_label'])) ? $args['empty_label'] : '-----') . '</option>';
        }

        foreach ($packages as $package)
        {
            if (!empty($args['listings_only']) && (new \LSDPACSUB\Package($package))->portal_only()) continue;
            $options .= '<option value="' . esc_attr($package->ID) . '" ' . ((isset($args['value']) && $args['value'] == $package->ID) ? 'selected="selected"' : '') . '>' . esc_html($package->post_title) . '</option>';
        }

        return '<select name="' . esc_attr($args['name']) . '" id="' . (isset($args['id']) ? esc_attr($args['id']) : '') . '" class="' . (isset($args['class']) ? esc_attr($args['class']) : 'lsd-package') . '">
            ' . $options . '
        </select>';
    }

    public static function users($args)
    {
        if (!count($args)) return false;

        $args['echo'] = 0;

        return wp_dropdown_users($args);
    }

    public static function rate($args)
    {
        if (!count($args)) return false;

        $stars = ((isset($args['stars']) and is_numeric($args['stars'])) ? $args['stars'] : 5);
        $value = ((isset($args['value']) and is_numeric($args['value'])) ? $args['value'] : 1);
        $focus = max(1, min((int) $stars, (int) floor((float) $value)));

        $output = '<div class="lsd-rate">';

        $output .= '<div class="lsd-rate-stars" role="radiogroup" aria-label="' . esc_attr__('Rating', 'listdom') . '">';
        for ($i = 1; $i <= $stars; $i++)
        {
            $selected = $value == $i;
            $label = sprintf(esc_html__('%1$d out of %2$d stars', 'listdom'), $i, $stars);
            $output .= '<a href="#" role="radio" aria-label="' . esc_attr($label) . '" aria-checked="' . ($selected ? 'true' : 'false') . '" tabindex="' . ($i === $focus ? '0' : '-1') . '" data-rating-value="' . esc_attr($i) . '" data-rating-text="' . esc_attr($i) . '" class="' . ($value >= $i ? 'lsd-rate-selected' : '') . '"><i aria-hidden="true" class="lsd-fe-icon ' . ($value >= $i ? 'fas fa-star' : 'far fa-star') . '"></i></a>';
        }
        $output .= '</div>';

        $output .= '<input type="hidden" name="' . esc_attr($args['name']) . '" value="' . esc_attr($value) . '" id="' . (isset($args['id']) ? esc_attr($args['id']) : '') . '" class="lsd-rate-input ' . (isset($args['class']) ? esc_attr($args['class']) : '') . '">';
        $output .= '</div>';

        return $output;
    }

    public static function autosuggest($args)
    {
        if (!count($args)) return false;

        $placeholder = isset($args['placeholder']) && trim($args['placeholder']) ? $args['placeholder'] : '';
        $name = isset($args['name']) && trim($args['name']) ? $args['name'] : 'lsd[team]';
        $id = isset($args['id']) && trim($args['id']) ? $args['id'] : 'lsd_autosuggest_append';
        $input_id = isset($args['input_id']) && trim($args['input_id']) ? $args['input_id'] : '';
        $suggestions = isset($args['suggestions']) && trim($args['suggestions']) ? $args['suggestions'] : 'lsd_autosuggest_suggestions';
        $min = isset($args['min-characters']) && is_numeric($args['min-characters']) ? (int) $args['min-characters'] : 3;
        $max_items = isset($args['max_items']) && is_numeric($args['max_items']) && $args['max_items'] > 0 ? (int) $args['max_items'] : null;
        $nonce = wp_create_nonce('lsd_autosuggest');

        $source = isset($args['source']) && trim($args['source']) ? $args['source'] : '';
        $is_searchable_source = $source && substr($source, -11) === '-searchable';
        $post_type = $is_searchable_source ? substr($source, 0, -11) : $source;
        $toggle = isset($args['toggle']) && trim($args['toggle']) ? $args['toggle'] : '';
        $values = isset($args['values']) && is_array($args['values']) ? $args['values'] : [];

        $description = isset($args['description']) && trim($args['description']) ? $args['description'] : '';
        $description_class = isset($args['description_class']) && trim($args['description_class']) ? $args['description_class'] : '';

        $current = '';
        foreach ($values as $value)
        {
            if ($source === 'users')
            {
                $user = get_user_by('id', $value);
                $current .= '<span class="lsd-tooltip lsd-autosuggest-items-' . $user->ID . '" data-lsd-tooltip="' . esc_attr__('Click twice to delete', 'listdom') . '">' . $user->user_email . ' <i class="lsd-icon far fa-trash-alt" data-value="' . esc_attr($user->ID) . '" data-confirm="0"></i><input type="hidden" name="' . $name . '[]" value="' . $user->ID . '"></span>';
            }
            else if (in_array($source, get_taxonomies()))
            {
                $term = get_term($value);
                $current .= '<span class="lsd-tooltip lsd-autosuggest-items-' . esc_attr($term->term_id) . '" data-lsd-tooltip="' . esc_attr__('Click twice to delete', 'listdom') . '">' . esc_html($term->name) . ' <i class="lsd-icon far fa-trash-alt" data-value="' . esc_attr($term->term_id) . '" data-confirm="0"></i><input type="hidden" name="' . $name . '[]" value="' . esc_attr($term->term_id) . '"></span>';
            }
            else
            {
                $post = get_post($value);
                if (!$post instanceof WP_Post) continue;

                if ($post_type && $post->post_type !== $post_type) continue;

                $current .= '<span class="lsd-tooltip lsd-autosuggest-items-' . $post->ID . '" data-lsd-tooltip="' . esc_attr__('Click twice to delete', 'listdom') . '">' . esc_html($post->post_title) . ' <i class="lsd-icon far fa-trash-alt" data-value="' . esc_attr($post->ID) . '" data-confirm="0"></i><input type="hidden" name="' . $name . '[]" value="' . $post->ID . '"></span>';
            }
        }

        // Start Wrapper
        $output = '<div class="lsd-autosuggest-wrapper" data-toggle="' . esc_attr($toggle) . '">';

        // Input
        $output .= '<input type="text" id="' . esc_attr($input_id) . '" class="lsd-autosuggest lsd-admin-input" data-source="' . esc_attr($source) . '" data-name="' . esc_attr($name) . '" data-append="#' . esc_attr($id) . '" data-suggestions="#' . esc_attr($suggestions) . '" data-min-characters="' . esc_attr($min) . '" data-max-items="' . esc_attr($max_items) . '" data-nonce="' . esc_attr($nonce) . '" placeholder="' . esc_attr($placeholder) . '" autocomplete="off">';

        // Suggestions Placeholder
        $output .= '<div class="lsd-autosuggest-suggestions" id="' . esc_attr($suggestions) . '"></div>';

        // Current Items
        $output .= '<div class="lsd-autosuggest-current" id="' . esc_attr($id) . '">' . $current . '</div>';

        // Show Help
        if (trim($description)) $output .= '<p class="lsd-admin-description-tiny lsd-mb-0 lsd-mt-2 '.$description_class.'">' . esc_html($description) . '</p>';

        // Close Wrapper
        $output .= '</div>';

        return $output;
    }

    public static function timepicker($args, $method = null)
    {
        if (!count($args)) return false;

        // Time Picker Method
        if (is_null($method))
        {
            $settings = LSD_Options::settings();
            $method = isset($settings['timepicker_format']) ? (int) $settings['timepicker_format'] : 24;
        }

        // Current Value
        $value = $args['value'] ?? [];
        $hour = $value['hour'] ?? 8;
        $minute = $value['minute'] ?? 0;

        $output = '<div class="lsd-row lsd-timepicker">';

        // Hour
        $output .= '<div class="lsd-col-6"><select class="lsd-admin-input" name="' . esc_attr($args['name']) . '[hour]" title="' . esc_attr__('Hour', 'listdom') . '">';

        for ($h = 0; $h <= 23; $h++)
        {
            $label = sprintf("%02d", $h);
            if ($method === 12)
            {
                if ($h === 0) $label = sprintf(
                    /* translators: %d: Hour formatted for 12-hour clock. */
                    esc_html__("%1\$d AM", 'listdom'),
                    12
                );
                else if ($h >= 1 && $h <= 11) $label = sprintf(
                    /* translators: %d: Hour formatted for 12-hour clock. */
                    esc_html__("%1\$d AM", 'listdom'),
                    $h
                );
                else if ($h === 12) $label = sprintf(
                    /* translators: %d: Hour formatted for 12-hour clock. */
                    esc_html__("%1\$d PM", 'listdom'),
                    12
                );
                else if ($h >= 13) $label = sprintf(
                    /* translators: %d: Hour formatted for 12-hour clock. */
                    esc_html__("%1\$d PM", 'listdom'),
                    ($h - 12)
                );
            }

            $output .= '<option value="' . esc_attr($h) . '" ' . ($hour == $h ? 'selected="selected"' : '') . '>' . $label . '</option>';
        }

        $output .= '</select></div>';

        // Minute
        $output .= '<div class="lsd-col-6"><select class="lsd-admin-input" name="' . esc_attr($args['name']) . '[minute]" title="' . esc_attr__('Minute', 'listdom') . '">';

        for ($m = 0; $m <= 11; $m++)
        {
            $label = sprintf("%02d", ($m * 5));
            $output .= '<option value="' . esc_attr(($m * 5)) . '" ' . ($minute == ($m * 5) ? 'selected="selected"' : '') . '>' . $label . '</option>';
        }

        $output .= '</select></div>';

        // Close Wrapper
        $output .= '</div>';

        return $output;
    }

    public static function uploader($args)
    {
        if (!count($args)) return false;
        if (!current_user_can('upload_files')) return false;

        $name = $args['name'] ?? '';
        if (!trim($name)) return false;

        $value = isset($args['value']) ? trim($args['value'], ', ') : '';
        $values = explode(', ', $value);

        $preview_html = '';
        foreach ($values as $attach_id)
        {
            if (!trim($attach_id)) continue;

            $attachment = wp_get_attachment_url($attach_id);
            $preview_html .= '<a href="' . esc_url($attachment) . '" target="_blank">' . $attachment . '</a><br>';
        }

        $unique = $args['unique'] ?? LSD_id::code();
        $multiple = isset($args['multiple']) && $args['multiple'];
        $preview = isset($args['preview']) && $args['preview'];

        return '<div class="lsd-uploader" id="lsd_uploader_' . esc_attr($unique) . '_wrapper">
            <div class="lsd-form-row">
                <div class="lsd-col-12">
                    <input type="file" id="lsd_uploader_' . esc_attr($unique) . '" ' . ($multiple ? 'multiple' : '') . ' data-key="' . esc_attr($unique) . '" data-nonce="' . esc_attr(wp_create_nonce('lsd_uploader_' . $unique)) . '">
                    <div id="lsd_uploader_' . esc_attr($unique) . '_message"></div>
                </div>
            </div>
            <div class="lsd-form-row">
                <div class="lsd-col-12">
                    <input type="hidden" class="lsd-uploader-value" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '">
                    ' . ($preview ? '<div class="lsd-uploader-preview">' . (trim($preview_html) ? $preview_html : '') . '</div>' : '') . '
                </div>
            </div>
        </div>';
    }

    public static function apis($args = [])
    {
        if (!count($args)) return false;

        // Get API Token
        $APIs = LSD_Options::api();

        $options = [];
        foreach ($APIs['tokens'] as $token) $options[$token['key']] = $token['name'];

        $args['options'] = $options;

        // Dropdown Field
        return self::select($args);
    }

    public static function franchise($args)
    {
        if (!count($args)) return false;

        return '<select name="' . esc_attr($args['name']) . '" id="' . (isset($args['id']) ? esc_attr($args['id']) : '') . '" class="' . (isset($args['class']) ? esc_attr($args['class']) : 'lsd-franchise-dropdown') . '">
            <option value="0" ' . ((isset($args['value']) and $args['value'] == '') ? 'selected="selected"' : '') . '>' . ((isset($args['empty_label']) and trim($args['empty_label'])) ? esc_html($args['empty_label']) : '-----') . '</option>
            ' . self::franchiseOptions($args) . '
        </select>';
    }

    protected static function franchiseOptions($args, $parent = 0, $prefix = ''): string
    {
        $tax_query = [];
        if (isset($args['category']) and trim($args['category']))
        {
            $tax_query[] = [
                'taxonomy' => LSD_Base::TAX_CATEGORY,
                'terms' => (int) $args['category'],
            ];
        }

        // Get Listings
        $listings = get_posts([
            'post_type' => LSD_Base::PTYPE_LISTING,
            'posts_per_page' => -1,
            'exclude' => $args['exclude'] ?? [],
            'meta_query' => [[
                'key' => 'lsd_parent',
                'value' => $parent,
            ]],
            'tax_query' => $tax_query,
        ]);

        $options = '';
        foreach ($listings as $listing)
        {
            $options .= '<option value="' . esc_attr($listing->ID) . '" ' . ((isset($args['value']) and $args['value'] == $listing->ID) ? 'selected="selected"' : '') . '>' . esc_html((trim($prefix) ? $prefix . ' ' : '')) . esc_html($listing->post_title) . '</option>';

            // Children
            if ((new LSD_Entity_Listing($listing))->has_child()) $options .= self::franchiseOptions($args, $listing->ID, $prefix . '-');
        }

        return $options;
    }

    public static function skins($args = [])
    {
        // Get Available Skins
        $skin = new LSD_Skins();
        $args['options'] = $skin->get_skins();

        // Dropdown Field
        return self::select($args);
    }

    public static function ai_providers($args = [])
    {
        // Get Available AI Providers
        $args['options'] = LSD_AI_Models::get_models();

        // Dropdown Field
        return self::select($args);
    }

    public static function ai_profiles($args = [])
    {
        // AI Options
        $ai = LSD_Options::ai();

        // AI Profiles
        $profiles = [];

        if (isset($ai['profiles']) && is_array($ai['profiles']))
        {
            foreach ($ai['profiles'] as $profile)
            {
                $profiles[$profile['id']] = $profile['name'] ?? 'N/A';
            }
        }

        // AI Profiles
        $args['options'] = $profiles;

        if (!count($profiles))
        {
            $args['show_empty'] = true;
            $args['empty_label'] = esc_html__('No AI profiles available', 'listdom');
            $args['attributes'] = ['disabled' => 'disabled'];
        }

        // Dropdown Field
        return self::select($args);
    }

    /**
     * Check whether all values in a multi-side control match.
     *
     * @param array $values
     * @return bool
     */
    private static function are_multi_values_linked(array $values): bool
    {
        $normalized = array_map(static function ($value): string
        {
            return is_scalar($value) ? trim((string) $value) : '';
        }, $values);

        return count(array_unique($normalized, SORT_STRING)) <= 1;
    }

    /**
     * Render the shared chain toggle for multi-value controls.
     *
     * @param string $id Toggle ID.
     * @param bool $linked Whether the current values match.
     * @return string Chain button markup.
     */
    public static function chain_button(string $id, bool $linked = true): string
    {
        $id_attr = esc_attr($id);
        $state = $linked ? 'linked' : 'unlinked';
        $icon = $linked ? 'fa-link' : 'fa-link-slash';
        $class = 'lsd-chain-toggle' . ($linked ? ' is-linked' : '');

        return sprintf(
            '<button type="button" class="%s" data-lsd-chain-toggle="%s" data-lsd-chain-state="%s" aria-pressed="%s" aria-label="%s">%s</button>',
            esc_attr($class),
            $id_attr,
            esc_attr($state),
            $linked ? 'true' : 'false',
            esc_attr__('Toggle linked values', 'listdom'),
            '<i class="fa ' . esc_attr($icon) . '"></i>'
        );
    }

    /**
     * Shared renderer for iconset controls.
     *
     * @param array $args
     * @param array $options
     * @return string
     */
    protected static function iconset(array $args, array $options): string
    {
        if (!count($args) || !count($options)) return '';

        $id     = sanitize_key($args['id'] ?? 'lsd_iconset');
        $name   = $args['name'] ?? $id;
        $value  = $args['value'] ?? ($args['default'] ?? '');
        $label  = isset($args['label']) ? (string) $args['label'] : '';
        $wrapper  = isset($args['wrapper']) ? ' ' . esc_attr($args['wrapper']) : '';
        $class  = isset($args['class']) ? ' ' . esc_attr($args['class']) : '';

        if ($value === '' && isset($args['default'])) $value = $args['default'];
        $value = (string) $value;

        $buttons = '';
        foreach ($options as $option_value => $icon_class)
        {
            $option_icon = is_array($icon_class) ? (string) ($icon_class['icon'] ?? '') : (string) $icon_class;
            $option_label = is_array($icon_class)
                ? (string) ($icon_class['label'] ?? '')
                : '';

            if ($option_label === '') $option_label = ucwords(str_replace(['-', '_'], ' ', (string) $option_value));

            $is_active = $value !== '' && $value === (string) $option_value;
            $buttons  .= sprintf(
                '<button type="button" class="lsd-iconset-btn lsd-tooltip lsd-tooltip-top%s" data-value="%s" aria-pressed="%s" aria-label="%s" data-lsd-tooltip="%s"><i class="wui-icon %s"></i></button>',
                $is_active ? ' is-active' : '',
                esc_attr($option_value),
                $is_active ? 'true' : 'false',
                esc_attr($option_label),
                esc_attr($option_label),
                esc_attr($option_icon)
            );
        }

        // Fallback to the first option when no value exists
        if ($value === '' && count($options))
        {
            $first_key = array_keys($options)[0];
            $value = (string) $first_key;
        }

        $input_id = $id . '_value';

        return sprintf(
            '<div class="lsd-control lsd-control--iconset%s" data-lsd-iconset="%s">'
                . '%s'
                . '<div class="lsd-iconset-buttons">%s</div>'
                . '<input type="hidden" class="%s" id="%s" name="%s" value="%s">'
            . '</div>',
            $wrapper,
            esc_attr($id),
            $label !== '' ? '<label for="' . esc_attr($input_id) . '">' . esc_html($label) . '</label>' : '',
            $buttons,
            $class,
            esc_attr($input_id),
            esc_attr($name),
            esc_attr($value)
        );
    }

    /**
     * Iconset: flex direction
     *
     * @param array $args
     * @return string
     */
    public static function iconset_direction(array $args): string
    {
        $args['wrapper'] = ($args['wrapper'] ?? '') . ' lsd-iconset--direction';

        $options = [
            'row' => ['icon' => 'wui-icon--right-arrow', 'label' => __('Row', 'listdom'),],
            'row-reverse' => ['icon' => 'wui-icon--move-left', 'label' => __('Row Reverse', 'listdom'),],
            'column' => ['icon' => 'wui-icon--move-down', 'label' => __('Column', 'listdom'),],
            'column-reverse' => ['icon' => 'wui-icon--move-up', 'label' => __('Column Reverse', 'listdom'),],
        ];

        return self::iconset($args, $options);
    }

    /**
     * Iconset: justify-content
     *
     * @param array $args
     * @return string
     */
    public static function iconset_justify(array $args): string
    {
        $args['wrapper'] = ($args['wrapper'] ?? '') . ' lsd-iconset--justify';

        $options = [
            'flex-start' => ['icon' => 'wui-icon--justify-flex-start', 'label' => __('Start', 'listdom'),],
            'center' => ['icon' => 'wui-icon--justify-center', 'label' => __('Center', 'listdom'),],
            'flex-end' => ['icon' => 'wui-icon--justify-flex-end', 'label' => __('End', 'listdom'),],
            'space-between' => ['icon' => 'wui-icon--justify-space-between', 'label' => __('Space Between', 'listdom'),],
            'space-around' => ['icon' => 'wui-icon--justify-space-around', 'label' => __('Space Around', 'listdom'),],
            'space-evenly' => ['icon' => 'wui-icon--justify-space-evenly', 'label' => __('Space Evenly', 'listdom'),],
        ];

        return self::iconset($args, $options);
    }

    /**
     * Iconset: align-items
     *
     * @param array $args
     * @return string
     */
    public static function iconset_align(array $args): string
    {
        $args['wrapper'] = ($args['wrapper'] ?? '') . ' lsd-iconset--align';

        $options = [
            'stretch' => ['icon' => 'wui-icon--align-stretch', 'label' => __('Stretch', 'listdom'),],
            'flex-start' => ['icon' => 'wui-icon--align-flex-start', 'label' => __('Start', 'listdom'),],
            'center' => ['icon' => 'wui-icon--align-center', 'label' => __('Center', 'listdom'),],
            'flex-end' => ['icon' => 'wui-icon--align-flex-end', 'label' => __('End', 'listdom'),],
        ];

        return self::iconset($args, $options);
    }

    /**
     * Iconset: flex-wrap
     *
     * @param array $args
     * @return string
     */
    public static function iconset_wrap(array $args): string
    {
        $args['wrapper'] = ($args['wrapper'] ?? '') . ' lsd-iconset--wrap';

        $options = [
            'nowrap' => ['icon' => 'wui-icon--nowrap', 'label' => __('No Wrap', 'listdom'),],
            'wrap' => ['icon' => 'wui-icon--wrap', 'label' => __('Wrap', 'listdom'),],
            'wrap-reverse' => ['icon' => 'wui-icon--wrap-reverse', 'label' => __('Wrap Reverse', 'listdom'),],
        ];

        return self::iconset($args, $options);
    }

    /**
     * Multi-number control with chain toggle (row/column gap).
     *
     * @param array $args
     * @return string
     */
    public static function gap(array $args): string
    {
        if (!count($args)) return '';

        // Prepare linked row and column values.
        $id   = sanitize_key($args['id'] ?? 'lsd_multi_number_chain');
        $name = $args['name'] ?? $id;
        $labels = isset($args['labels']) && is_array($args['labels']) ? $args['labels'] : [];

        if (isset($args['value']) && is_array($args['value'])) $value = $args['value'];
        elseif (isset($args['value'])) $value = ['row' => $args['value'], 'column' => $args['value']];
        else $value = [];
        $default = $args['default'] ?? null;

        $row_default = is_array($default) ? ($default['row'] ?? ($default['column'] ?? 0)) : $default;
        $column_default = is_array($default) ? ($default['column'] ?? ($default['row'] ?? 0)) : $default;

        $row_value = $value['row'] ?? $row_default ?? 0;
        $column_value = $value['column'] ?? $column_default ?? $row_value;

        $min = isset($args['min']) ? (float) $args['min'] : 0;
        $max = isset($args['max']) ? (float) $args['max'] : null;
        $step = isset($args['step']) ? (float) $args['step'] : 1;

        $row_label = $labels['row'] ?? esc_html__('Row', 'listdom');
        $column_label = $labels['column'] ?? esc_html__('Column', 'listdom');

        $input_attrs = ' min="' . esc_attr($min) . '" step="' . esc_attr($step) . '"';
        if ($max !== null) $input_attrs .= ' max="' . esc_attr($max) . '"';

        $row_id = $id . '_row';
        $column_id = $id . '_column';

        $is_linked = self::are_multi_values_linked([$row_value, $column_value]);

        // Render both inputs with their chain toggle.
        return sprintf(
            '<div class="lsd-gap-wrapper" data-lsd-gap-wrapper="%s">
                <div class="lsd-multi-field-group" data-lsd-multi-field>
                    <div class="lsd-gap-wrapper__inputs">
                        <div class="lsd-gap-wrapper__item lsd-gap-wrapper-row">
                            <label class="lsd-fields-label-tiny" for="%s">%s</label>
                            <input type="number" id="%s" class="lsd-admin-input" name="%s[row]" value="%s"%s>
                        </div>
                        <div class="lsd-gap-wrapper__item lsd-gap-wrapper-column">
                            <label class="lsd-fields-label-tiny" for="%s">%s</label>
                            <input type="number" id="%s" class="lsd-admin-input" name="%s[column]" value="%s"%s>
                        </div>
                        <div class="lsd-gap-wrapper__item lsd-gap-wrapper__button">%s</div>
                    </div>
                </div>
            </div>',
            esc_attr($id),
            esc_attr($row_id),
            esc_html($row_label),
            esc_attr($row_id),
            esc_attr($name),
            esc_attr($row_value),
            $input_attrs,
            esc_attr($column_id),
            esc_html($column_label),
            esc_attr($column_id),
            esc_attr($name),
            esc_attr($column_value),
            $input_attrs,
            self::chain_button($id . '_chain', $is_linked)
        );
    }

    /**
     * Render linked corner inputs with their existing saved keys.
     *
     * @param array $args Field name, ID, and saved values.
     * @param array $corners Saved keys mapped to corner labels.
     * @param mixed $fallback Legacy uniform radius for unset corners.
     * @param string $wrapper Form wrapper classes.
     * @return string Four editable corner values and a chain toggle.
     */
    private static function radius_fields(array $args, array $corners, $fallback = '', string $wrapper = 'lsd-border-radius-wrapper lsd-flex-2'): string
    {
        // Build the four saved corner inputs.
        $id = $args['id'] ?? 'lsd_corner_radius';
        $name = $args['name'] ?? 'corner_radius';
        $value = is_array($args['value'] ?? null) ? $args['value'] : [];
        $values = [];
        $fields = '';
        $marks = ['TL', 'TR', 'BR', 'BL'];
        $index = 0;

        foreach ($corners as $key => $label)
        {
            $field_id = $id . '_' . $key;
            $values[$key] = isset($value[$key]) && $value[$key] !== '' ? $value[$key] : $fallback;
            $fields .= '<div class="lsd-border-radius-' . esc_attr(str_replace('_', '-', $key)) . '">'
                . self::label(['class' => 'lsd-fields-label-tiny', 'title' => $marks[$index++],
                    'for' => $field_id, 'attributes' => ['title' => $label]])
                . self::text(['class' => 'lsd-admin-input', 'id' => $field_id,
                    'name' => $name . '[' . $key . ']', 'value' => $values[$key],
                    'attributes' => ['aria-label' => $label]])
                . '</div>';
        }

        return '<div class="' . esc_attr($wrapper) . '">'
            . '<div class="lsd-multi-field-group" data-lsd-multi-field>'
            . '<div class="lsd-fields">' . $fields . '</div>'
            . self::chain_button($id . '_radius', self::are_multi_values_linked($values))
            . '</div></div>';
    }

    /**
     * Render the Template Builder's four saved corner values.
     *
     * @param array $args Field name, shape, and saved values.
     * @return string Linked corner inputs.
     */
    public static function corner_radius(array $args): string
    {
        $shape = array_column($args['valueShape'] ?? [], null, 'id');
        $corners = [];
        foreach (['top', 'right', 'bottom', 'left'] as $side)
        {
            $label = $shape[$side]['label'] ?? ['text' => ucfirst($side)];
            $corners[$side] = LSD_Controls_Labels::text($label);
        }

        return self::radius_fields($args, $corners, '', 'lsd-corner-radius-wrapper lsd-border-radius-wrapper lsd-flex-2');
    }

    /**
     * Render legacy and canonical border values with one four-corner radius group.
     *
     * @param array $args Field name, shape, and saved values.
     * @return string Border inputs with saved keys preserved.
     */
    public static function border(array $args): string
    {
        $id = $args['id'] ?? 'lsd_border';
        $name = $args['name'] ?? 'border';
        $value = $args['value'] ?? [];
        if (!is_array($value)) $value = is_numeric($value) ? ['radius' => $value] : [];
        $shape = array_column($args['valueShape'] ?? [], null, 'id');

        // Canonical dimensions accept units; legacy border fields retain their number input.
        $dimension = static function (array $input) use ($shape): string
        {
            return $shape ? LSD_Form::text($input) : LSD_Form::number($input);
        };
        $args['value'] = $value;
        $corners = self::radius_fields($args, [
            'radius_top_left' => __('Top Left', 'listdom'),
            'radius_top_right' => __('Top Right', 'listdom'),
            'radius_bottom_right' => __('Bottom Right', 'listdom'),
            'radius_bottom_left' => __('Bottom Left', 'listdom'),
        ], $value['radius'] ?? 0);
        $hidden = !isset($value['style']) || in_array($value['style'], ['', 'none'], true) ? ' lsd-util-hide' : '';

        $is_linked = self::are_multi_values_linked([
            $value['top'] ?? 0,
            $value['right'] ?? 0,
            $value['bottom'] ?? 0,
            $value['left'] ?? 0,
        ]);

        return '<div class="lsd-border-wrapper">
            <div class="lsd-border-width-wrapper lsd-flex-2' . $hidden . '">
                <div class="lsd-multi-field-group" data-lsd-multi-field>
                    <div class="lsd-fields">
                        <div class="lsd-border-width-top">
                            '.LSD_Form::label([
                                'class' => 'lsd-fields-label-tiny',
                                'title' => esc_html__('Top', 'listdom'),
                                'for' => $id.'_top'
                            ]).'
                            '.$dimension([
                                'class' => 'lsd-admin-input',
                                'id' => $id.'_top',
                                'name' => $name.'[top]',
                                'placeholder' => esc_attr__('Top', 'listdom'),
                                'attributes' => [
                                    'min' => 0,
                                    'max' => 10,
                                    'increment' => 1
                                ],
                                'value' => $value['top'] ?? 0
                            ]).'
                        </div>
                        <div class="lsd-border-width-right">
                            '.LSD_Form::label([
                                'class' => 'lsd-fields-label-tiny',
                                'title' => esc_html__('Right', 'listdom'),
                                'for' => $id.'_right'
                            ]).'
                            '.$dimension([
                                'class' => 'lsd-admin-input',
                                'id' => $id.'_right',
                                'name' => $name.'[right]',
                                'placeholder' => esc_attr__('Right', 'listdom'),
                                'attributes' => [
                                    'min' => 0,
                                    'max' => 10,
                                    'increment' => 1
                                ],
                                'value' => $value['right'] ?? 0
                            ]).'
                        </div>
                        <div class="lsd-border-width-bottom">
                            '.LSD_Form::label([
                                'class' => 'lsd-fields-label-tiny',
                                'title' => esc_html__('Bottom', 'listdom'),
                                'for' => $id.'_bottom'
                            ]).'
                            '.$dimension([
                                'class' => 'lsd-admin-input',
                                'id' => $id.'_bottom',
                                'name' => $name.'[bottom]',
                                'placeholder' => esc_attr__('Bottom', 'listdom'),
                                'attributes' => [
                                    'min' => 0,
                                    'max' => 10,
                                    'increment' => 1
                                ],
                                'value' => $value['bottom'] ?? 0
                            ]).'
                        </div>
                        <div class="lsd-border-width-left">
                            '.LSD_Form::label([
                                'class' => 'lsd-fields-label-tiny',
                                'title' => esc_html__('Left', 'listdom'),
                                'for' => $id.'_left'
                            ]).'
                            '.$dimension([
                                'class' => 'lsd-admin-input',
                                'id' => $id.'_left',
                                'name' => $name.'[left]',
                                'placeholder' => esc_attr__('Left', 'listdom'),
                                'attributes' => [
                                    'min' => 0,
                                    'max' => 10,
                                    'increment' => 1
                                ],
                                'value' => $value['left'] ?? 0
                            ]).'
                        </div>
                    </div>
                    '.LSD_Form::chain_button($id.'_border', $is_linked).'
                </div>
            </div>
            <div class="lsd-border-style-wrapper lsd-flex-1">
                '.LSD_Form::label([
                    'class' => 'lsd-fields-label-tiny',
                    'title' => esc_html__('Style', 'listdom'),
                    'for' => $id.'_style'
                ]).'
                '.LSD_Form::select([
                    'class' => 'lsd-admin-input',
                    'id' => $id.'_style',
                    'name' => $name.'[style]',
                    'options' => $shape['style']['options'] ?? [
                        'none' => esc_html__('None', 'listdom'),
                        'solid' => esc_html__('Solid', 'listdom'),
                        'dashed' => esc_html__('Dashed', 'listdom'),
                        'dotted' => esc_html__('Dotted', 'listdom'),
                        'double' => esc_html__('Double', 'listdom'),
                    ],
                    'value' => $value['style'] ?? 'none'
                ]).'
            </div>
            <div class="lsd-border-color-wrapper' . $hidden . '">
                '.LSD_Form::label([
                'class' => 'lsd-fields-label-tiny',
                'title' => esc_html__('Color', 'listdom'),
                'for' => $id.'_color'
            ]).'
                '.LSD_Form::colorpicker([
                'id' => $id.'_color',
                'name' => $name.'[color]',
                'value' => $value['color'] ?? ''
            ]).'
            </div>
            ' . $corners . '
        </div>';
    }

    /**
     * Reuse the linked four-side inputs for border widths.
     *
     * @param array $args
     * @return string
     */
    public static function border_width(array $args): string
    {
        return self::padding($args);
    }

    public static function padding(array $args): string
    {
        // Prepare saved side values and linked state.
        $id = $args['id'] ?? 'lsd_padding';
        $name = $args['name'] ?? 'padding';
        $value = isset($args['value']) && is_array($args['value']) ? $args['value'] : [];

        $is_linked = self::are_multi_values_linked([
            $value['top'] ?? 0,
            $value['right'] ?? 0,
            $value['bottom'] ?? 0,
            $value['left'] ?? 0,
        ]);

        // Render the four side inputs.
        return '<div class="lsd-padding-wrapper">
            <div class="lsd-padding-width-wrapper lsd-flex-1">
                <div class="lsd-multi-field-group" data-lsd-multi-field>
                    <div class="lsd-fields">
                        <div class="lsd-padding-top">
                            '.LSD_Form::label([
                                'class' => 'lsd-fields-label-tiny',
                                'title' => esc_html__('Top', 'listdom'),
                                'for' => $id.'_top'
                            ]).'
                            '.LSD_Form::number([
                                'class' => 'lsd-admin-input',
                                'id' => $id.'_top',
                                'name' => $name.'[top]',
                                'placeholder' => esc_attr__('Top', 'listdom'),
                                'attributes' => [
                                    'min' => 0,
                                    'increment' => 1
                                ],
                                'value' => $value['top'] ?? 0
                            ]).'
                        </div>
                        <div class="lsd-padding-right">
                            '.LSD_Form::label([
                                'class' => 'lsd-fields-label-tiny',
                                'title' => esc_html__('Right', 'listdom'),
                                'for' => $id.'_right'
                            ]).'
                            '.LSD_Form::number([
                                'class' => 'lsd-admin-input',
                                'id' => $id.'_right',
                                'name' => $name.'[right]',
                                'placeholder' => esc_attr__('Right', 'listdom'),
                                'attributes' => [
                                    'min' => 0,
                                    'increment' => 1
                                ],
                                'value' => $value['right'] ?? 0
                            ]).'
                        </div>
                        <div class="lsd-padding-bottom">
                            '.LSD_Form::label([
                                'class' => 'lsd-fields-label-tiny',
                                'title' => esc_html__('Bottom', 'listdom'),
                                'for' => $id.'_bottom'
                            ]).'
                            '.LSD_Form::number([
                                'class' => 'lsd-admin-input',
                                'id' => $id.'_bottom',
                                'name' => $name.'[bottom]',
                                'placeholder' => esc_attr__('Bottom', 'listdom'),
                                'attributes' => [
                                    'min' => 0,
                                    'increment' => 1
                                ],
                                'value' => $value['bottom'] ?? 0
                            ]).'
                        </div>
                        <div class="lsd-padding-left">
                            '.LSD_Form::label([
                                'class' => 'lsd-fields-label-tiny',
                                'title' => esc_html__('Left', 'listdom'),
                                'for' => $id.'_left'
                            ]).'
                            '.LSD_Form::number([
                                'class' => 'lsd-admin-input',
                                'id' => $id.'_left',
                                'name' => $name.'[left]',
                                'placeholder' => esc_attr__('Left', 'listdom'),
                                'attributes' => [
                                    'min' => 0,
                                    'increment' => 1
                                ],
                                'value' => $value['left'] ?? 0
                            ]).'
                        </div>
                    </div>
                    '.LSD_Form::chain_button($id.'_padding', $is_linked).'
                </div>
            </div>
        </div>';
    }

    /**
     * Render linked margin inputs while retaining legacy text values.
     *
     * @param array $args
     * @return string
     */
    public static function margin(array $args): string
    {
        // Older CTA layouts used the fallback text input for this control.
        if (isset($args['value']) && is_string($args['value']) && $args['value'] !== '') return self::text($args);
        $id = $args['id'] ?? 'lsd_margin';
        $name = $args['name'] ?? 'margin';
        $value = isset($args['value']) && is_array($args['value']) ? $args['value'] : [];

        // Build one input per side using the existing linked-field layout.
        $labels = [
            'top' => esc_html__('Top', 'listdom'),
            'right' => esc_html__('Right', 'listdom'),
            'bottom' => esc_html__('Bottom', 'listdom'),
            'left' => esc_html__('Left', 'listdom'),
        ];

        $fields = '';
        foreach ($labels as $side => $label)
        {
            $field_id = $id . '_' . $side;
            $fields .= '<div class="lsd-padding-' . esc_attr($side) . '">'
                . self::label(['class' => 'lsd-fields-label-tiny', 'title' => $label, 'for' => $field_id])
                . self::number([
                    'class' => 'lsd-admin-input', 'id' => $field_id, 'name' => $name . '[' . $side . ']',
                    'placeholder' => $label, 'attributes' => ['step' => 1], 'value' => $value[$side] ?? 0,
                ]) . '</div>';
        }

        $linked = self::are_multi_values_linked([
            $value['top'] ?? 0, $value['right'] ?? 0, $value['bottom'] ?? 0, $value['left'] ?? 0,
        ]);

        return '<div class="lsd-padding-wrapper"><div class="lsd-padding-width-wrapper lsd-flex-1">'
            . '<div class="lsd-multi-field-group" data-lsd-multi-field><div class="lsd-fields">'
            . $fields . '</div>' . self::chain_button($id . '_margin', $linked) . '</div></div></div>';
    }

    public static function typography(array $args): string
    {
        // Prepare the supported font fields.
        $id = $args['id'] ?? 'lsd_typography';
        $name = $args['name'] ?? 'typography';
        $include = isset($args['include']) && is_array($args['include']) ? $args['include'] : [];
        $value = isset($args['value']) && is_array($args['value']) ? $args['value'] : [];

        // Build the family, weight, and alignment row.
        $row1 =
            (!$include || in_array('family', $include) ? '<div class="lsd-typography-family-wrapper lsd-flex-2">
                '.LSD_Form::label([
                    'class' => 'lsd-fields-label-tiny',
                    'title' => esc_html__('Font Family', 'listdom'),
                    'for' => $id.'_family'
                ]).'
                '.LSD_Form::fontpicker([
                    'class' => 'lsd-admin-input',
                    'id' => $id.'_family',
                    'name' => $name.'[family]',
                    'value' => $value['family'] ?? 'inherit',
                    'show_inherit' => true,
                ]).'
            </div>' : '' )
            . (!$include || in_array('weight', $include) ? '<div class="lsd-typography-weight-wrapper lsd-flex-2">
                '.LSD_Form::label([
                    'class' => 'lsd-fields-label-tiny',
                    'title' => esc_html__('Font Weight', 'listdom'),
                    'for' => $id.'_weight'
                ]).'
                '.LSD_Form::select([
                    'class' => 'lsd-admin-input',
                    'id' => $id.'_weight',
                    'name' => $name.'[weight]',
                    'options' => [
                        'inherit' => esc_html__('Inherit', 'listdom'),
                        '100' => esc_html__('100 (Thin)', 'listdom'),
                        '200' => esc_html__('200 (Extra Light)', 'listdom'),
                        '300' => esc_html__('300 (Light)', 'listdom'),
                        '400' => esc_html__('400 (Regular)', 'listdom'),
                        '500' => esc_html__('500 (Medium)', 'listdom'),
                        '600' => esc_html__('600 (Semi-Bold)', 'listdom'),
                        '700' => esc_html__('700 (Bold)', 'listdom'),
                        '800' => esc_html__('800 (Extra Bold)', 'listdom'),
                        '900' => esc_html__('900 (Black)', 'listdom'),
                    ],
                    'value' => $value['weight'] ?? 'inherit'
                ]).'
            </div>' : '' )
            . (!$include || in_array('align', $include) ? '<div class="lsd-typography-align-wrapper lsd-flex-1">
                '.LSD_Form::label([
                    'class' => 'lsd-fields-label-tiny',
                    'title' => esc_html__('Text Align', 'listdom'),
                    'for' => $id.'_align'
                ]).'
                '.LSD_Form::select([
                    'class' => 'lsd-admin-input',
                    'id' => $id.'_align',
                    'name' => $name.'[align]',
                    'options' => [
                        'inherit' => esc_html__('Inherit', 'listdom'),
                        'left' => esc_html__('Left', 'listdom'),
                        'right' => esc_html__('Right', 'listdom'),
                        'center' => esc_html__('Center', 'listdom'),
                        'justify' => esc_html__('Justify', 'listdom'),
                        'initial' => esc_html__('Initial', 'listdom'),
                    ],
                    'value' => $value['align'] ?? 'inherit'
                ]).'
            </div>' : '' );

        // Build size and line height inputs.
        $row2 =
            (!$include || in_array('size', $include) ? '<div class="lsd-typography-size-wrapper lsd-flex-1">'.
                LSD_Form::label([
                    'class' => 'lsd-fields-label-tiny',
                    'title' => esc_html__('Size', 'listdom'),
                    'for' => $id.'_size_value'
                ]).'
                '.LSD_Form::unit_number([
                    'class' => 'lsd-admin-input',
                    'id' => $id.'_size',
                    'name' => $name.'[size]',
                    'value' => $value['size'] ?? '',
                    'units' => $args['size_units'] ?? ['px', 'em', 'rem', '%'],
                ]).'
            </div>' : '' )
            . (!$include || in_array('line_height', $include) ? '<div class="lsd-typography-line-height-wrapper lsd-flex-1">'.
                LSD_Form::label([
                    'class' => 'lsd-fields-label-tiny',
                    'title' => esc_html__('Line Height', 'listdom'),
                    'for' => $id.'_line_height_value'
                ]).'
                '.LSD_Form::unit_number([
                    'class' => 'lsd-admin-input',
                    'id' => $id.'_line_height',
                    'name' => $name.'[line_height]',
                    'value' => $value['line_height'] ?? '',
                    'units' => $args['line_height_units'] ?? ['px', 'em', 'rem', '%'],
                ]).'
            </div>' : '' );

        // Add fields from the canonical value shape.
        $extras = '';
        foreach ($args['valueShape'] ?? [] as $field)
        {
            $key = $field['id'];
            if (in_array($key, ['family', 'weight', 'size', 'line_height'], true)) continue;
            $input = [
                'class' => 'lsd-admin-input', 'id' => $id . '_' . $key,
                'name' => $name . '[' . $key . ']', 'value' => $value[$key] ?? '',
            ];
            if ($field['type'] === 'choice') $input['options'] = $field['options'];
            $extras .= '<div class="lsd-typography-' . esc_attr($key) . '-wrapper lsd-flex-1">'
                . LSD_Form::label(['class' => 'lsd-fields-label-tiny', 'title' => $field['label']['text'], 'for' => $input['id']])
                . ($field['type'] === 'choice' ? LSD_Form::select($input) : LSD_Form::text($input))
                . '</div>';
        }

        return '<div class="lsd-typography-wrapper">'
            . ($row1 ? '<div class="lsd-typography-row">' . $row1 . '</div>' : '')
            . ($row2 ? '<div class="lsd-typography-row">' . $row2 . '</div>' : '')
            . ($extras ? '<div class="lsd-typography-row">' . $extras . '</div>' : '')
            . '</div>';
    }

    public static function unit_number(array $args)
    {
        if (!count($args)) return false;

        $value = $args['value'] ?? [];
        $number = is_array($value) ? ($value['value'] ?? '') : $value;
        $unit = is_array($value) && isset($value['unit']) && $value['unit'] ? $value['unit'] : ($args['unit'] ?? 'px');
        $units = $args['units'] ?? ['px', 'em', 'rem', '%'];

        $id = $args['id'] ?? 'lsd_unit_number';
        $name = $args['name'] ?? 'unit_number';

        $number_field = self::number([
            'class' => 'lsd-admin-input',
            'id' => $id . '_value',
            'name' => $name . '[value]',
            'value' => $number,
            'attributes' => array_merge(
                ['step' => 'any'],
                $args['attributes']['number'] ?? []
            ),
        ]);

        $unit_field = self::select([
            'class' => 'lsd-admin-input',
            'id' => $id . '_unit',
            'name' => $name . '[unit]',
            'options' => array_combine($units, $units),
            'value' => $unit,
        ]);

        return '<div class="lsd-unit-number-wrapper">'
            . '<div class="lsd-unit-number-value">' . $number_field . '</div>'
            . '<div class="lsd-unit-number-unit">' . $unit_field . '</div>'
            . '</div>';
    }

    public static function submit($args = []): string
    {
        return '<button type="submit" id="' . (isset($args['id']) ? esc_attr($args['id']) : '') . '" class="' . (isset($args['class']) ? esc_attr($args['class']) : 'button button-primary') . '">' . esc_html($args['label']) . '</button>';
    }

    public static function nonce($action, $name = '_wpnonce')
    {
        wp_nonce_field($action, $name);
    }
}
