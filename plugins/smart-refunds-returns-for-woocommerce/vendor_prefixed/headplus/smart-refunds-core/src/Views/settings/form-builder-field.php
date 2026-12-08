<?php

namespace SrwVendor;

//phpcs:disable
/**
 * @template form-builder-fields.php
 */
$field_name = $field_name ?? '';
$label = $label ?? '';
$html = $html ?? '';
$type = $type ?? '';
$description = $description ?? '';
$name = $name ?? '';
$enable = $enable ?? '';
$required = $required ?? '';
$minlength = $minlength ?? '';
$maxlength = $maxlength ?? '';
$placeholder = $placeholder ?? '';
$css = $css ?? '';
$files_limit = $files_limit ?? 1;
?>
<div class="srw-fb-field fb-field-wrapper">
	<div class="srw-fb-header">
		<div class="sortable icon"></div>
		<div class="label"><?php 
echo \esc_html(\wp_strip_all_tags($label));
?></div>
		<div class="type"><?php 
echo \esc_html($type);
?></div>
		<div class="remove srw-fb-remove-field icon"></div>
		<div class="collapse icon"></div>
	</div>
	<div class="srw-fb-body">
		<?php 
if ($type === 'html') {
    ?>
			<div class="srw-fb-body-tab general-tab">
				<p>
					<label>
						<span><?php 
    \esc_html_e('Label', 'smart-refunds-returns-for-woocommerce');
    ?></span>
						<input type="text" class="srw-fb-field-label regular-text" value="<?php 
    echo \sanitize_text_field(\strip_tags($label));
    ?>" name="<?php 
    echo \esc_attr($field_name);
    ?>[label]"/>
					</label>
				</p>
				<p>
					<label>
						<span><?php 
    \esc_html_e('HTML', 'smart-refunds-returns-for-woocommerce');
    ?></span>
						<textarea class="regular-text" style="width: 100%; min-height: 300px;" name="<?php 
    echo \esc_attr($field_name);
    ?>[html]"><?php 
    echo $html;
    ?></textarea>
					</label>
					<input type="hidden" value="<?php 
    echo \sanitize_text_field($type);
    ?>" name="<?php 
    echo \esc_attr($field_name);
    ?>[type]"/>
				</p>
				<p>
					<label>
						<input <?php 
    \checked((int) $enable, 1);
    ?> type="checkbox" value="1" name="<?php 
    echo \esc_attr(\esc_attr($field_name));
    ?>[enable]"/> <?php 
    \esc_html_e('Enable', 'smart-refunds-returns-for-woocommerce');
    ?>
					</label>
				</p>
			</div>
		<?php 
} else {
    ?>
			<ul class="srw-fb-body-menu">
				<li><span data-tab="general"><?php 
    \esc_html_e('General', 'smart-refunds-returns-for-woocommerce');
    ?></span></li>
				<li><span data-tab="advanced"><?php 
    \esc_html_e('Advanced', 'smart-refunds-returns-for-woocommerce');
    ?></span></li>
				<li><span data-tab="appearance"><?php 
    \esc_html_e('Appearance', 'smart-refunds-returns-for-woocommerce');
    ?></span></li>
			</ul>
			<div class="srw-fb-body-tab general-tab">
				<p>
					<label>
						<span><?php 
    \esc_html_e('Label', 'smart-refunds-returns-for-woocommerce');
    ?></span>
						<input type="text" class="srw-fb-field-label regular-text" value="<?php 
    echo \sanitize_text_field($label);
    ?>" name="<?php 
    echo \esc_attr($field_name);
    ?>[label]"/>
					</label>
				</p>
				<p>
					<label>
						<span><?php 
    \esc_html_e('Name', 'smart-refunds-returns-for-woocommerce');
    ?></span>
						<input type="text" disabled="disabled" value="<?php 
    echo \sanitize_text_field($name);
    ?>" class="regular-text" name="<?php 
    echo \esc_attr($field_name);
    ?>[name]"/>
						<input type="hidden" value="<?php 
    echo \sanitize_text_field($type);
    ?>" name="<?php 
    echo \esc_attr($field_name);
    ?>[type]"/>
					</label>
				</p>
				<p>
					<label>
						<input <?php 
    \checked((int) $enable, 1);
    ?> type="checkbox" value="1" name="<?php 
    echo \esc_attr($field_name);
    ?>[enable]"/> <?php 
    \esc_html_e('Enable', 'smart-refunds-returns-for-woocommerce');
    ?>
					</label>
				</p>
				<p>
					<label>
						<input <?php 
    \checked((int) $required, 1);
    ?> type="checkbox" value="1" name="<?php 
    echo \esc_attr($field_name);
    ?>[required]"/> <?php 
    \esc_html_e('Required', 'smart-refunds-returns-for-woocommerce');
    ?>
					</label>
				</p>
				<?php 
    if ($type === 'multiselect' || $type === 'select' || $type === 'radio' || $type === 'checkbox') {
        ?>
					<div class="tab-wrapper tab_options">
						<div><label><?php 
        \esc_html_e('Options', 'smart-refunds-returns-for-woocommerce');
        ?></label></div>
						<div class="option-wrapper">
							<?php 
        if (empty($options)) {
            $options[] = '';
        }
        ?>
							<?php 
        foreach ($options as $option) {
            ?>
								<p class="option-field">
									<label class="option-label">
										<?php 
            \esc_html_e('Value', 'smart-refunds-returns-for-woocommerce');
            ?>
										<input class="option-value" type="text" name="<?php 
            echo \esc_attr($field_name);
            ?>[options][]" value="<?php 
            echo \esc_attr($option);
            ?>" size="16"/>
										<a class="add_row" href="#" data-name="<?php 
            echo \esc_attr($name);
            ?>"><span class="dashicons dashicons-insert"></span></a>
										<a class="remove_row" href="#"><span class="dashicons dashicons-remove"></span></a>
									</label>
								</p>
							<?php 
        }
        ?>
						</div>
					</div>
				<?php 
    }
    ?>
			</div><!-- end general-tab -->
			<div class="srw-fb-body-tab advanced-tab">
				<p>
					<label>
						<span><?php 
    \esc_html_e('Description', 'smart-refunds-returns-for-woocommerce');
    ?></span>
						<textarea class="srw-fb-field-description regular-text" name="<?php 
    echo \esc_attr($field_name);
    ?>[description]"><?php 
    echo \sanitize_textarea_field($description);
    ?></textarea>
					</label>
				</p>
				<?php 
    if ($type === 'text' || $type === 'textarea') {
        ?>
				<p>
					<label>
						<span><?php 
        \esc_html_e('Min length', 'smart-refunds-returns-for-woocommerce');
        ?></span>
						<input type="number" min="0" class="srw-fb-field-minlength regular-text" value="<?php 
        echo \sanitize_text_field($minlength);
        ?>" name="<?php 
        echo \esc_attr($field_name);
        ?>[minlength]"/>
					</label>
				</p>
				<p>
					<label>
						<span><?php 
        \esc_html_e('Max length', 'smart-refunds-returns-for-woocommerce');
        ?></span>
						<input type="number" min="0" class="srw-fb-field-maxlength regular-text" value="<?php 
        echo \sanitize_text_field($maxlength);
        ?>" name="<?php 
        echo \esc_attr($field_name);
        ?>[maxlength]"/>
					</label>
				</p>
				<?php 
    }
    ?>
				<?php 
    if ($type === 'upload') {
        ?>
					<p>
						<label>
							<span><?php 
        \esc_html_e('Files Limit', 'smart-refunds-returns-for-woocommerce');
        ?></span>
							<input min="1" max="99" value="<?php 
        echo \esc_attr($files_limit);
        ?>" type="number" class="regular-text" name="<?php 
        echo \esc_attr($field_name);
        ?>[files_limit]" />
						</label>
					</p>
				<?php 
    }
    ?>
			</div><!-- end advanced-tab -->
			<div class="srw-fb-body-tab appearance-tab">
				<p>
					<label>
						<span><?php 
    \esc_html_e('Placeholder', 'smart-refunds-returns-for-woocommerce');
    ?></span>
						<input type="text" class="srw-fb-field-placeholder regular-text" value="<?php 
    echo \sanitize_text_field($placeholder);
    ?>" name="<?php 
    echo \esc_attr($field_name);
    ?>[placeholder]"/>
					</label>
				</p>
				<p>
					<label>
						<span><?php 
    \esc_html_e('CSS class', 'smart-refunds-returns-for-woocommerce');
    ?></span>
						<input type="text" class="srw-fb-field-css regular-text" value="<?php 
    echo \sanitize_text_field($css);
    ?>" name="<?php 
    echo \esc_attr($field_name);
    ?>[css]"/>
					</label>
				</p>
			</div><!-- end appearance-tab -->
		<?php 
}
?>
	</div><!-- end srw-fb-body -->

</div><!-- end srw-fb-field -->
<?php 
