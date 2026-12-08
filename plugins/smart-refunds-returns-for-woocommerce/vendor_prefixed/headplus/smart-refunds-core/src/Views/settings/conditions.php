<?php

namespace SrwVendor;

//phpcs:disable
/**
 * @template conditions.php
 *
 * @fs_premium_only
 */
/**
 * @var Core\Settings\ConditionSettingFactory $custom_fields
 */
use SrwVendor\Core\Helpers\Plugin;
$condition_types = $field['value']['condition_type'] ?? [];
$matchable_types = ['product_cats', 'products'];
?>
<tr valign="top">
	<th class="titledesc" scope="row">
		<?php 
$types_options = ['user_roles' => \esc_html__('User roles', 'smart-refunds-returns-for-woocommerce'), 'order_statuses' => \esc_html__('Order statuses', 'smart-refunds-returns-for-woocommerce'), 'product_cats' => \esc_html__('Product categories', 'smart-refunds-returns-for-woocommerce'), 'products' => \esc_html__('Products', 'smart-refunds-returns-for-woocommerce'), 'payment_methods' => \esc_html__('Payment methods', 'smart-refunds-returns-for-woocommerce')];
$operator_options = ['is' => \esc_html__('is', 'smart-refunds-returns-for-woocommerce'), 'is_not' => \esc_html__('is not', 'smart-refunds-returns-for-woocommerce')];
$match_options = ['any' => \esc_html__('ANY', 'smart-refunds-returns-for-woocommerce'), 'all' => \esc_html__('ALL', 'smart-refunds-returns-for-woocommerce')];
?>
		<?php 
\esc_html_e('Button visibility', 'smart-refunds-returns-for-woocommerce');
?>
	</th>
	<td>
		<table class="srw-refund-conditions widefat" style="width: 980px">
			<thead>
			<tr>
				<td colspan="3"></td>
				<td colspan="2" class="condition-actions">
					<?php 
\esc_html_e('Add rule &rarr;', 'smart-refunds-returns-for-woocommerce');
?>
					<a class="<?php 
echo Plugin::add_row_class();
?>" href="#"><span class="dashicons dashicons-insert"></span></span></a>
					<input type="hidden" name="wpsp_srw_refund_conditions_setting"/>
				</td>
			</tr>
			</thead>
			<tbody>
			<?php
$condition_key = 0;
if (!empty($condition_types)) {
        foreach ($condition_types as $condition_key => $condition_type) {
            $condition_operator = $field['value']['condition_operator'][$condition_key] ?? 'is';
            $condition_match = $field['value']['condition_match'][$condition_key] ?? (\in_array($condition_type, $matchable_types, \true) && 'is_not' === $condition_operator ? 'all' : 'any');
            $condition_value = $field['value']['condition_values'][$condition_key][$condition_type] ?? [];
            $show_match = \in_array($condition_type, $matchable_types, \true);
            ?>
						<tr data-index="<?php 
            echo $condition_key;
            ?>">
							<td class="label-col"><?php 
            \esc_html_e('Enable if', 'smart-refunds-returns-for-woocommerce');
            ?></td>
							<td class="match-col">
								<select class="condition-match-select" name="wpsp_srw_refund_conditions_setting[condition_match][<?php 
            echo \esc_attr($condition_key);
            ?>]" style="width: 90px !important; line-height: 2;<?php 
            echo $show_match ? '' : 'display:none;';
            ?>" <?php 
            \disabled($show_match, \false);
            ?>>
									<?php 
            foreach ($match_options as $match_key => $match_label) {
                ?>
										<option <?php 
                echo \selected($match_key, $condition_match);
                ?> value="<?php 
                echo \esc_attr($match_key);
                ?>"><?php 
                echo \esc_html($match_label);
                ?></option>
									<?php 
            }
            ?>
								</select>
								<span class="condition-match-placeholder" style="<?php 
            echo $show_match ? 'display:none;' : '';
            ?>"><?php 
            \esc_html_e('-', 'smart-refunds-returns-for-woocommerce');
            ?></span>
							</td>
							<td class="type-col">
								<select class="condition-type" name="wpsp_srw_refund_conditions_setting[condition_type][<?php 
            echo \esc_attr($condition_key);
            ?>]" style="width: 200px !important; line-height: 2;">
									<?php 
            foreach ($types_options as $type_key => $type_label) {
                ?>
										<option <?php 
                echo \selected($type_key, $condition_type);
                ?> value="<?php 
                echo \esc_attr($type_key);
                ?>"><?php 
                echo \esc_html($type_label);
                ?></option>
									<?php 
            }
            ?>
								</select>
							</td>
							<td class="condition-col">
								<select name="wpsp_srw_refund_conditions_setting[condition_operator][<?php 
            echo \esc_attr($condition_key);
            ?>]" style="width: 120px !important; line-height: 2;">
									<?php 
            foreach ($operator_options as $operator_key => $operator_label) {
                ?>
										<option <?php 
                echo \selected($operator_key, $condition_operator ?? '');
                ?>
											value="<?php 
                echo \esc_attr($operator_key);
                ?>"><?php 
                echo \esc_html($operator_label);
                ?></option>
									<?php 
            }
            ?>
								</select>
							</td>
							<td class="condition-type-select-wrapper">
								<?php 
            echo $custom_fields->get_field($condition_type, $condition_key, $condition_value);
            ?>
							</td>
							<td class="actions">
								<a class="remove_row" href="#"><span class="dashicons dashicons-remove"></span></a>
								<span class="and-row"><?php 
            \esc_html_e('and', 'smart-refunds-returns-for-woocommerce');
            ?></span>
							</td>
						</tr>
						<?php
        }
}
?>
			</tbody>
		</table>
	</td>
</tr>
<script type="text/template" id="products_select">
	<?php 
echo $custom_fields->get_products_select(['index' => '__index__']);
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
?>
</script>
<script type="text/template" id="product_cats_select">
	<?php 
echo $custom_fields->get_product_cats_select(['index' => '__index__']);
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
?>
</script>
<script type="text/template" id="order_statuses_select">
	<?php 
echo $custom_fields->get_order_statuses_select(['index' => '__index__']);
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
?>
</script>
<script type="text/template" id="user_roles_select">
	<?php 
echo $custom_fields->get_user_roles_select(['index' => '__index__']);
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
?>
</script>
<script type="text/template" id="payment_methods_select">
	<?php 
echo $custom_fields->get_payment_methods_select(['index' => '__index__']);
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
?>
</script>

<script type="text/template" id="condition_row">
	<tr data-index="__index__">
		<td class="label-col"><?php 
\esc_html_e('Enable if', 'smart-refunds-returns-for-woocommerce');
?></td>
		<td class="match-col">
			<select class="condition-match-select" name="wpsp_srw_refund_conditions_setting[condition_match][__index__]" style="width: 90px !important; line-height: 2;display:none;" disabled="disabled">
				<?php 
foreach ($match_options as $match_key => $match_label) {
    ?>
					<option <?php 
    echo \selected($match_key, 'any');
    ?> value="<?php 
    echo \esc_attr($match_key);
    ?>"><?php 
    echo \esc_html($match_label);
    ?></option>
				<?php 
}
?>
			</select>
			<span class="condition-match-placeholder">-</span>
		</td>
		<td class="type-col">
			<select class="condition-type" name="wpsp_srw_refund_conditions_setting[condition_type][__index__]" style="width: 200px !important; line-height: 2;">
				<?php 
foreach ($types_options as $type_key => $type_label) {
    ?>
					<option <?php 
    echo \selected($type_key, 'order_statuses');
    ?> value="<?php 
    echo \esc_attr($type_key);
    ?>"><?php 
    echo \esc_html($type_label);
    ?></option>
				<?php 
}
?>
			</select>
		</td>
		<td class="condition-col">
			<select name="wpsp_srw_refund_conditions_setting[condition_operator][__index__]" style="width: 120px !important; line-height: 2;">
				<?php 
foreach ($operator_options as $operator_key => $operator_label) {
    ?>
					<option <?php 
    echo \selected($operator_key, 'is');
    ?> value="<?php 
    echo \esc_attr($operator_key);
    ?>"><?php 
    echo \esc_html($operator_label);
    ?></option>
				<?php 
}
?>
			</select>
		</td>
		<td class="condition-type-select-wrapper">
			<?php 
echo $custom_fields->get_field('order_statuses', '__index__', ['wc-completed']);
?>
		</td>
		<td class="actions">
			<a class="remove_row" href="#"><span class="dashicons dashicons-remove"></span></a>
			<span class="and-row"><?php 
\esc_html_e('and', 'smart-refunds-returns-for-woocommerce');
?></span>
		</td>
	</tr>
</script>
<?php 
