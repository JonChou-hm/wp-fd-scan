<?php
if (!defined('ABSPATH')) {
    exit;
}

class Pasts_Express_Admin_Html
{
    public static function buildPriceType($params = array())
    {
        $field_id = $params['field_id'] ?? '';
        $field_title = $params['title'] ?? __('Price type', 'pasts-expresspasts');
        $field_name = $params['field_name'] ?? '';
        $field_value = $params['field_value'] ?? '';
        $add_select_options = $params['add_select_options'] ?? array();

        $select_options = array(
            'simple' => __('Simple', 'pasts-expresspasts'),
            'weight' => __('By cart weight', 'pasts-expresspasts'),
            'amount' => __('By cart amount', 'pasts-expresspasts'),
        );
        $select_options = array_merge($select_options, $add_select_options);

        ob_start();
        ?>
        <div class="prices-type">
            <label for="<?php echo esc_attr($field_id); ?>"><?php echo esc_html($field_title); ?>:</label>
            <select id="<?php echo esc_attr($field_id); ?>" class="select price_type" name="<?php echo esc_attr($field_name); ?>">
                <?php foreach ($select_options as $opt_key => $opt_title) : ?>
                    <option value="<?php echo esc_attr($opt_key); ?>" <?php echo selected((string)$field_value, (string)$opt_key, false); ?>><?php echo esc_html($opt_title); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php
        $html = ob_get_contents();
        ob_end_clean();

        return $html;
    }

    public static function buildPricesTable($params = array())
    {
        $type = $params['type'] ?? '';
        $title = $params['title'] ?? __('Prices', 'pasts-expresspasts');
        $field_id = $params['field_id'] ?? '';
        $field_name = $params['field_name'] ?? '';
        $col_1_title = $params['c1_title'] ?? '';
        $col_2_title = $params['c2_title'] ?? __('Price', 'pasts-expresspasts');
        $col_3_title = $params['c3_title'] ?? '';
        $col_1_step = $params['c1_step'] ?? 0.01;
        $col_2_step = $params['c2_step'] ?? 0.01;
        $col_1_decimal = strlen(substr(strrchr((float)$col_1_step, "."), 1));
        $col_2_decimal = strlen(substr(strrchr((float)$col_2_step, "."), 1));
        $col_1_text = $params['c1_text'] ?? array();
        $allow_add = $params['allow_add'] ?? true;
        $values = (isset($params['values']) && is_object($params['values'])) ? $params['values'] : array();
        $description = $params['desc'] ?? '';

        $row_actions = array();
        if ($allow_add) {
            $row_actions[] = 'remove';
        }

        $prev_value = 0;
        $allowed_row_from_html = array(
            'br' => array(),
            'small' => array(),
        );

        ob_start();
        ?>
        <div class="prices-table table-<?php echo esc_attr($type); ?>">
            <label><?php echo esc_html($title); ?>:</label>
            <table data-id="<?php echo esc_attr($field_id); ?>" data-name="<?php echo esc_attr($field_name); ?>"
                   data-step1="<?php echo esc_attr((string)$col_1_step); ?>" data-step2="<?php echo esc_attr((string)$col_2_step); ?>">
                <tr class="row-title">
                    <th class="column-value"><?php echo esc_html($col_1_title); ?></th>
                    <th class="column-price"><?php echo esc_html($col_2_title); ?></th>
                    <?php if (!empty($row_actions)) : ?>
                        <th class="column-actions"><?php echo esc_html($col_3_title); ?></th>
                    <?php endif; ?>
                </tr>
                <?php $i = 1; ?>
                <?php foreach ($values as $value) : ?>
                    <tr class="row-values">
                        <td class="column-value">
                            <?php if (!empty($col_1_text)) : ?>
                                <input class="input-text regular-input" type="hidden"
                                       name="<?php echo esc_attr($field_name . '[' . $i . '][value]'); ?>"
                                       id="<?php echo esc_attr($field_id . '_value_' . $i); ?>"
                                       <?php if (isset($value->value)) : ?>value="<?php echo esc_attr((string)$value->value); ?>"<?php endif; ?>>
                                <span class="row-from"><?php echo wp_kses((string)($col_1_text[$value->value] ?? ''), $allowed_row_from_html); ?></span>
                            <?php else : ?>
                                <?php $from_value = ($prev_value == 0) ? number_format((float)$prev_value, $col_1_decimal, '.', '') : number_format((float)$prev_value + (float)$params['c1_step'], $col_1_decimal, '.', ''); ?>
                                <span class="row-from"><span class="value-from"
                                                             data-step="<?php echo esc_attr((string)$col_1_step); ?>"><?php echo esc_html($from_value); ?></span> - </span>
                                <input class="input-text regular-input" type="number"
                                       name="<?php echo esc_attr($field_name . '[' . $i . '][value]'); ?>"
                                       id="<?php echo esc_attr($field_id . '_value_' . $i); ?>"
                                       <?php if (isset($value->value)) : ?>value="<?php echo esc_attr((string)$value->value); ?>"<?php endif; ?>
                                       step="<?php echo esc_attr((string)$col_1_step); ?>" min="0" placeholder="...">
                            <?php endif; ?>
                        </td>
                        <td class="column-price">
                            <input class="input-text regular-input" type="number"
                                   name="<?php echo esc_attr($field_name . '[' . $i . '][price]'); ?>"
                                   id="<?php echo esc_attr($field_id . '_price_' . $i); ?>" value="<?php echo esc_attr((string)($value->price ?? '')); ?>"
                                   step="<?php echo esc_attr((string)$col_2_step); ?>" min="0">
                        </td>
                        <?php if (!empty($row_actions)) : ?>
                            <td class="column-actions">
                                <?php if (in_array('remove', $row_actions, true)) : ?>
                                    <div class="pasts-express-fake-btn" data-action="remove_prices_table_row">X</div>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                    </tr>
                    <?php
                    $prev_value = $value->value;
                    $i++;
                    ?>
                <?php endforeach; ?>
                <tr class="row-footer">
                    <?php if ($allow_add) : ?>
                        <td class="column-add" colspan="3">
                            <div class="pasts-express-fake-btn"
                                 data-action="add_prices_table_row"><?php echo esc_html__('Add row', 'pasts-expresspasts'); ?></div>
                        </td>
                    <?php endif; ?>
                </tr>
            </table>
            <?php if (!empty($description)) : ?>
                <p class="description"><?php echo wp_kses_post($description); ?></p>
            <?php endif; ?>
        </div>
        <?php
        $html = ob_get_contents();
        ob_end_clean();

        return $html;
    }

    public static function buildSwitcher($params = array())
    {
        $label = $params['label'] ?? '';
        $title = $params['title'] ?? '';
        $id = $params['id'] ?? '';
        $name = $params['name'] ?? '';
        $class = $params['class'] ?? '';
        $checked = $params['checked'] ?? false;
        $value = $params['value'] ?? 1;

        $field_checked = ($checked) ? 'checked' : '';

        ob_start();
        ?>
        <?php if (!empty($label)) : ?>
        <label for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label>
    <?php endif; ?>
        <div class="switcher" title="<?php echo esc_attr($title); ?>">
            <label class="switch">
                <input type="checkbox" class="<?php echo esc_attr($class); ?>" id="<?php echo esc_attr($id); ?>"
                       name="<?php echo esc_attr($name); ?>" <?php echo esc_attr($field_checked); ?> value="<?php echo esc_attr((string)$value); ?>">
                <span class="slider round"></span>
            </label>
        </div>
        <?php
        $html = ob_get_contents();
        ob_end_clean();

        return $html;
    }

    public static function buildSimpleField($params = array())
    {
        $label = $params['label'] ?? '';
        $id = $params['id'] ?? '';
        $type = $params['type'] ?? 'text';
        $name = $params['name'] ?? '';
        $value = $params['value'] ?? '';
        $placeholder = $params['placeholder'] ?? '';
        $step = $params['step'] ?? 1;
        $min = $params['min'] ?? '';
        $max = $params['max'] ?? '';
        $class = $params['class'] ?? 'input-text regular-input';

        $html = '';
        if (!empty($label)) {
            $html .= '<label for="' . esc_attr($id) . '">' . esc_html($label) . '</label> ';
        }
        $html .= '<input class="' . esc_attr($class) . '" type="' . esc_attr($type) . '" name="' . esc_attr($name) . '" id="' . esc_attr($id) . '" value="' . esc_attr((string)$value) . '"';
        if ($type === 'number') {
            $html .= ' step="' . esc_attr((string)$step) . '" min="' . esc_attr((string)$min) . '" max="' . esc_attr((string)$max) . '"';
        }
        if (!empty($placeholder)) {
            $html .= ' placeholder="' . esc_attr($placeholder) . '"';
        }
        $html .= '>';

        return $html;
    }

    public static function buildCheckbox($params = array())
    {
        $label = $params['label'] ?? '';
        $label_position = $params['label_position'] ?? 'after'; //left, right, before, after
        $id = $params['id'] ?? '';
        $class = $params['class'] ?? '';
        $name = $params['name'] ?? '';
        $checked = $params['checked'] ?? false;
        $value = $params['value'] ?? 1;

        $html = '';
        if (!empty($label)) {
            switch ($label_position) {
                case 'left':
                    $html .= '<label for="' . esc_attr($id) . '">' . esc_html($label) . '</label>';
                    break;
                case 'before':
                    $html .= '<label>' . esc_html($label);
                    break;
                case 'after':
                    $html .= '<label>';
                    break;
            }
        }
        $html .= '<input type="checkbox" class="' . esc_attr($class) . '" id="' . esc_attr($id) . '" name="' . esc_attr($name) . '" value="' . esc_attr((string)$value) . '"';
        if ($checked) {
            $html .= ' checked';
        }
        $html .= '>';
        if (!empty($label)) {
            switch ($label_position) {
                case 'right':
                    $html .= '<label for="' . esc_attr($id) . '">' . esc_html($label) . '</label>';
                    break;
                case 'before':
                    $html .= '</label>';
                    break;
                case 'after':
                    $html .= esc_html($label) . '</label>';
                    break;
            }
        }

        return $html;
    }

    public static function buildSelectField($params = array())
    {
        $label = $params['label'] ?? '';
        $id = $params['id'] ?? '';
        $class = $params['class'] ?? '';
        $name = $params['name'] ?? '';
        $options = $params['options'] ?? array();
        $default = $params['default'] ?? '';
        $default_title = $params['default_title'] ?? '-';
        $default_value = $params['default_value'] ?? '';
        $current = (!empty($params['selected'])) ? $params['selected'] : $default;

        $html = '';
        if (!empty($label)) {
            $html .= '<label for="' . esc_attr($id) . '">' . esc_html($label) . '</label> ';
        }
        $html .= '<select id="' . esc_attr($id) . '" name="' . esc_attr($name) . '" class="select ' . esc_attr($class) . '">';
        $html .= '<option value="' . esc_attr((string)$default_value) . '" ' . selected((string)$current, (string)$default_value, false) . '>' . esc_html($default_title) . '</option>';
        foreach ($options as $option) {
            $value = $option['value'] ?? '';
            $title = $option['title'] ?? '';
            $html .= '<option value="' . esc_attr((string)$value) . '" ' . selected((string)$current, (string)$value, false) . '>' . esc_html((string)$title) . '</option>';
        }
        $html .= '</select>';

        return $html;
    }

    public static function buildTextareaField($params = array())
    {
        $label = $params['label'] ?? '';
        $id = $params['id'] ?? '';
        $name = $params['name'] ?? '';
        $value = $params['value'] ?? '';
        $class = $params['class'] ?? '';

        $html = '';
        if (!empty($label)) {
            $html .= '<label for="' . esc_attr($id) . '">' . esc_html($label) . '</label> ';
        }
        $html .= '<textarea class="' . esc_attr($class) . '" name="' . esc_attr($name) . '" id="' . esc_attr($id) . '">' . esc_textarea((string)$value) . '</textarea>';

        return $html;
    }
}

