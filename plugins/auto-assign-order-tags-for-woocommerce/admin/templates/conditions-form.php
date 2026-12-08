<?php
/**
 * Template for tag conditions form
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 * @var array $condition_types The available condition types
 */

defined('ABSPATH') || exit;
?>

<div class="pisol-aaot-conditions-container">
    <p class="description">
        <?php esc_html_e('Add condition groups to automatically assign this tag to orders that match these criteria.', 'auto-assign-order-tags-for-woocommerce'); ?>
    </p>
    
    <div id="pisol-aaot-groups-list">
        <?php 
        if (!empty($conditions)) :
            $first_group = true;
            foreach ($conditions as $group_id => $group) : 
                $match_type = isset($group['match_type']) ? $group['match_type'] : 'all';
                $group_logic = isset($group['logic']) ? $group['logic'] : 'AND';
                $group_conditions = isset($group['conditions']) ? $group['conditions'] : array();
                ?>
                
                <?php if (!$first_group) : ?>
                <div class="pisol-aaot-group-logic-divider">
                    <select name="pisol_aaot_conditions[<?php echo esc_attr($group_id); ?>][logic]" class="pisol-aaot-group-logic">
                        <option value="AND" <?php selected($group_logic, 'AND'); ?>><?php esc_html_e('AND', 'auto-assign-order-tags-for-woocommerce'); ?></option>
                        <option value="OR" <?php selected($group_logic, 'OR'); ?>><?php esc_html_e('OR', 'auto-assign-order-tags-for-woocommerce'); ?></option>
                    </select>
                </div>
                <?php endif; ?>
                
                <div class="pisol-aaot-group" data-group-id="<?php echo esc_attr($group_id); ?>">
                    <div class="pisol-aaot-group-header">
                        <div class="pisol-aaot-group-title">
                            <?php esc_html_e('Condition Group', 'auto-assign-order-tags-for-woocommerce'); ?>
                        </div>
                        <div class="pisol-aaot-group-match-type">
                            <select name="pisol_aaot_conditions[<?php echo esc_attr($group_id); ?>][match_type]" class="pisol-aaot-match-type">
                                <option value="all" <?php selected($match_type, 'all'); ?>><?php esc_html_e('All conditions match', 'auto-assign-order-tags-for-woocommerce'); ?></option>
                                <option value="any" <?php selected($match_type, 'any'); ?>><?php esc_html_e('Any condition matches', 'auto-assign-order-tags-for-woocommerce'); ?></option>
                            </select>
                        </div>
                        <div class="pisol-aaot-group-actions">
                            <button type="button" class="button pisol-aaot-add-condition-to-group"><?php esc_html_e('Add Condition', 'auto-assign-order-tags-for-woocommerce'); ?></button>
                            <button type="button" class="button pisol-aaot-remove-group"><?php esc_html_e('Remove Group', 'auto-assign-order-tags-for-woocommerce'); ?></button>
                        </div>
                    </div>
                    
                    <div class="pisol-aaot-group-content">
                        <div class="pisol-aaot-conditions-list">
                            <?php 
                            if (!empty($group_conditions)) :
                                foreach ($group_conditions as $condition_id => $condition) : 
                                    $type = isset($condition['type']) ? $condition['type'] : '';
                                    $operator = isset($condition['operator']) ? $condition['operator'] : '';
                                    $value = isset($condition['value']) ? $condition['value'] : '';
                                    ?>
                                    
                                    <div class="pisol-aaot-condition" data-condition-id="<?php echo esc_attr($condition_id); ?>">
                                        <div class="pisol-aaot-condition-content">
                                            <select name="pisol_aaot_conditions[<?php echo esc_attr($group_id); ?>][conditions][<?php echo esc_attr($condition_id); ?>][type]" class="pisol-aaot-condition-type">
                                                <option value=""><?php esc_html_e('Select Condition', 'auto-assign-order-tags-for-woocommerce'); ?></option>
                                                <?php foreach ($condition_types as $group_name => $group_conditions) : 
                                                    if (is_array($group_conditions)) : ?>
                                                        <optgroup label="<?php echo esc_attr($group_name); ?>">
                                                            <?php foreach ($group_conditions as $condition_key => $condition_label) : ?>
                                                                <option value="<?php echo esc_attr($condition_key); ?>" <?php selected($type, $condition_key); ?> <?php echo esc_attr(strpos(strtolower($condition_label), '&#128274;') !== false ? 'disabled' : ''); ?>><?php echo esc_html($condition_label); ?></option>
                                                            <?php endforeach; ?>
                                                        </optgroup>
                                                    <?php else : ?>
                                                        <option value="<?php echo esc_attr($group_name); ?>" <?php selected($type, $group_name); ?> <?php echo esc_attr(strpos(strtolower($group_conditions), '&#128274;') !== false ? 'disabled' : ''); ?>><?php echo esc_html($group_conditions); ?></option>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </select>
                                            
                                            <div class="pisol-aaot-condition-data" 
                                                data-condition-type="<?php echo esc_attr($type); ?>"
                                                data-condition-operator="<?php echo esc_attr($operator); ?>"
                                                data-condition-value="<?php echo is_array($value) ? esc_attr(wp_json_encode($value)) : esc_attr($value); ?>">
                                            </div>
                                            
                                            <div class="pisol-aaot-condition-details" style="<?php echo empty($type) ? 'display:none;' : ''; ?>">
                                                <div class="pisol-aaot-operator-container">
                                                    <?php if (!empty($type)) : ?>
                                                        <?php 
                                                        $operators = apply_filters("pisol_aaot_{$type}_operators", array());
                                                        if (!empty($operators)) : 
                                                        ?>
                                                        <select name="pisol_aaot_conditions[<?php echo esc_attr($group_id); ?>][conditions][<?php echo esc_attr($condition_id); ?>][operator]" class="pisol-aaot-operator">
                                                            <?php foreach ($operators as $op_key => $op_label) : ?>
                                                                <option value="<?php echo esc_attr($op_key); ?>" <?php selected($operator, $op_key); ?>><?php echo esc_html($op_label); ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                </div>
                                                
                                                <div class="pisol-aaot-value-container">
                                                    <?php if (!empty($type)) : ?>
                                                        <?php 
                                                        // Apply filter to get value field HTML for this condition type
                                                        $value_field = apply_filters("pisol_aaot_{$type}_value_field", '', $group_id . '_' . $condition_id, '', $value);
                                                        
                                                        // Escape the HTML content using wp_kses with the allowed HTML from the Order_Tags class
                                                        echo wp_kses($value_field, self::get_allowed_html());
                                                        ?>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            
                                            <button type="button" class="button pisol-aaot-remove-condition"><?php esc_html_e('Remove', 'auto-assign-order-tags-for-woocommerce'); ?></button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php $first_group = false; ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    
    <div class="pisol-aaot-actions">
        <button type="button" class="button button-primary pisol-aaot-add-group"><?php esc_html_e('Add Condition Group', 'auto-assign-order-tags-for-woocommerce'); ?></button>
    </div>
    
    <!-- Templates for JavaScript -->
    <script type="text/template" id="tmpl-pisol-aaot-group">
        <div class="pisol-aaot-group" data-group-id="{{ data.groupId }}">
            <div class="pisol-aaot-group-header">
                <div class="pisol-aaot-group-title">
                    <?php esc_html_e('Condition Group', 'auto-assign-order-tags-for-woocommerce'); ?>
                </div>
                <div class="pisol-aaot-group-match-type">
                    <select name="pisol_aaot_conditions[{{ data.groupId }}][match_type]" class="pisol-aaot-match-type">
                        <option value="all"><?php esc_html_e('All conditions match', 'auto-assign-order-tags-for-woocommerce'); ?></option>
                        <option value="any"><?php esc_html_e('Any condition matches', 'auto-assign-order-tags-for-woocommerce'); ?></option>
                    </select>
                </div>
                <div class="pisol-aaot-group-actions">
                    <button type="button" class="button pisol-aaot-add-condition-to-group"><?php esc_html_e('Add Condition', 'auto-assign-order-tags-for-woocommerce'); ?></button>
                    <button type="button" class="button pisol-aaot-remove-group"><?php esc_html_e('Remove Group', 'auto-assign-order-tags-for-woocommerce'); ?></button>
                </div>
            </div>
            <div class="pisol-aaot-group-content">
                <div class="pisol-aaot-conditions-list"></div>
            </div>
        </div>
    </script>
    
    <script type="text/template" id="tmpl-pisol-aaot-group-logic-divider">
        <div class="pisol-aaot-group-logic-divider">
            <select name="pisol_aaot_conditions[{{ data.groupId }}][logic]" class="pisol-aaot-group-logic">
                <option value="AND"><?php esc_html_e('AND', 'auto-assign-order-tags-for-woocommerce'); ?></option>
                <option value="OR"><?php esc_html_e('OR', 'auto-assign-order-tags-for-woocommerce'); ?></option>
            </select>
        </div>
    </script>
    
    <script type="text/template" id="tmpl-pisol-aaot-condition">
        <div class="pisol-aaot-condition" data-condition-id="{{ data.conditionId }}">
            <div class="pisol-aaot-condition-content">
                <select name="pisol_aaot_conditions[{{ data.groupId }}][conditions][{{ data.conditionId }}][type]" class="pisol-aaot-condition-type">
                    <option value=""><?php esc_html_e('Select Condition', 'auto-assign-order-tags-for-woocommerce'); ?></option>
                    <?php foreach ($condition_types as $group_name => $group_conditions) : 
                        if (is_array($group_conditions)) : ?>
                            <optgroup label="<?php echo esc_attr($group_name); ?>">
                                <?php foreach ($group_conditions as $condition_key => $condition_label) : ?>
                                    <option value="<?php echo esc_attr($condition_key); ?>" <?php echo esc_attr(strpos(strtolower($condition_label), '&#128274;') !== false ? 'disabled' : ''); ?>><?php echo esc_html($condition_label); ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php else : ?>
                            <option value="<?php echo esc_attr($group_name); ?>"><?php echo esc_html($group_conditions); ?></option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
                
                <div class="pisol-aaot-condition-details" style="display:none;">
                    <div class="pisol-aaot-operator-container"></div>
                    <div class="pisol-aaot-value-container"></div>
                </div>
                
                <button type="button" class="button pisol-aaot-remove-condition"><?php esc_html_e('Remove', 'auto-assign-order-tags-for-woocommerce'); ?></button>
            </div>
        </div>
    </script>
    
    <!-- We'll keep this template but not use it anymore -->
    <script type="text/template" id="tmpl-pisol-aaot-logic-divider">
        <div class="pisol-aaot-logic-divider">
            <select name="pisol_aaot_conditions[{{ data.groupId }}][conditions][{{ data.conditionId }}][logic]" class="pisol-aaot-logic">
                <option value="AND"><?php esc_html_e('AND', 'auto-assign-order-tags-for-woocommerce'); ?></option>
                <option value="OR"><?php esc_html_e('OR', 'auto-assign-order-tags-for-woocommerce'); ?></option>
            </select>
        </div>
    </script>
</div>
