<?php
/**
 * Calendar details metabox.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<table class="form-table" role="presentation">
	<tbody>
		<tr>
			<th colspan="2">
				<h3><?php esc_html_e( 'General settings', 'raul-rocha-calendar' ); ?></h3>
			</th>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_calendar_limit"><?php esc_html_e( 'Event limit', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<input type="number" min="1" step="1" id="_raul_rocha_calendar_calendar_limit" name="_raul_rocha_calendar_calendar_limit" value="<?php echo esc_attr( $raul_rocha_calendar_meta['_raul_rocha_calendar_calendar_limit'] ); ?>">
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Past events', 'raul-rocha-calendar' ); ?></th>
			<td>
				<label for="_raul_rocha_calendar_calendar_show_past">
					<input type="checkbox" id="_raul_rocha_calendar_calendar_show_past" name="_raul_rocha_calendar_calendar_show_past" value="1" <?php checked( '1', $raul_rocha_calendar_meta['_raul_rocha_calendar_calendar_show_past'] ); ?>>
					<?php esc_html_e( 'Show past events', 'raul-rocha-calendar' ); ?>
				</label>
			</td>
		</tr>
		<tr>
			<th colspan="2">
				<h3><?php esc_html_e( 'Layout', 'raul-rocha-calendar' ); ?></h3>
			</th>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_calendar_layout"><?php esc_html_e( 'Calendar layout', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<select id="_raul_rocha_calendar_calendar_layout" name="_raul_rocha_calendar_calendar_layout">
					<?php foreach ( $raul_rocha_calendar_layouts as $raul_rocha_calendar_layout_value => $raul_rocha_calendar_layout_label ) : ?>
						<option value="<?php echo esc_attr( $raul_rocha_calendar_layout_value ); ?>" <?php selected( $raul_rocha_calendar_meta['_raul_rocha_calendar_calendar_layout'], $raul_rocha_calendar_layout_value ); ?>>
							<?php echo esc_html( $raul_rocha_calendar_layout_label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_calendar_order"><?php esc_html_e( 'Event order', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<select id="_raul_rocha_calendar_calendar_order" name="_raul_rocha_calendar_calendar_order">
					<?php foreach ( $raul_rocha_calendar_orders as $raul_rocha_calendar_order_value => $raul_rocha_calendar_order_label ) : ?>
						<option value="<?php echo esc_attr( $raul_rocha_calendar_order_value ); ?>" <?php selected( $raul_rocha_calendar_meta['_raul_rocha_calendar_calendar_order'], $raul_rocha_calendar_order_value ); ?>>
							<?php echo esc_html( $raul_rocha_calendar_order_label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<tr>
			<th colspan="2">
				<h3><?php esc_html_e( 'Filters', 'raul-rocha-calendar' ); ?></h3>
			</th>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Filter controls', 'raul-rocha-calendar' ); ?></th>
			<td>
				<label for="_raul_rocha_calendar_calendar_show_filters">
					<input type="checkbox" id="_raul_rocha_calendar_calendar_show_filters" name="_raul_rocha_calendar_calendar_show_filters" value="1" <?php checked( '1', $raul_rocha_calendar_meta['_raul_rocha_calendar_calendar_show_filters'] ); ?>>
					<?php esc_html_e( 'Show basic filters', 'raul-rocha-calendar' ); ?>
				</label>
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_calendar_category_ids"><?php esc_html_e( 'Categories', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<select id="_raul_rocha_calendar_calendar_category_ids" name="_raul_rocha_calendar_calendar_category_ids[]" multiple size="6">
					<?php foreach ( $raul_rocha_calendar_categories as $raul_rocha_calendar_category ) : ?>
						<option value="<?php echo esc_attr( $raul_rocha_calendar_category->term_id ); ?>" <?php selected( in_array( $raul_rocha_calendar_category->term_id, $raul_rocha_calendar_meta['_raul_rocha_calendar_calendar_category_ids'], true ) ); ?>>
							<?php echo esc_html( $raul_rocha_calendar_category->name ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<p class="description"><?php esc_html_e( 'Leave empty to include all event categories.', 'raul-rocha-calendar' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_calendar_tag_ids"><?php esc_html_e( 'Tags', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<select id="_raul_rocha_calendar_calendar_tag_ids" name="_raul_rocha_calendar_calendar_tag_ids[]" multiple size="6">
					<?php foreach ( $raul_rocha_calendar_tags as $raul_rocha_calendar_tag ) : ?>
						<option value="<?php echo esc_attr( $raul_rocha_calendar_tag->term_id ); ?>" <?php selected( in_array( $raul_rocha_calendar_tag->term_id, $raul_rocha_calendar_meta['_raul_rocha_calendar_calendar_tag_ids'], true ) ); ?>>
							<?php echo esc_html( $raul_rocha_calendar_tag->name ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<p class="description"><?php esc_html_e( 'Leave empty to include all event tags.', 'raul-rocha-calendar' ); ?></p>
			</td>
		</tr>
		<tr>
			<th colspan="2">
				<h3><?php esc_html_e( 'Appearance', 'raul-rocha-calendar' ); ?></h3>
			</th>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_calendar_card_style"><?php esc_html_e( 'Card style', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<select id="_raul_rocha_calendar_calendar_card_style" name="_raul_rocha_calendar_calendar_card_style">
					<?php foreach ( $raul_rocha_calendar_card_styles as $raul_rocha_calendar_card_style_value => $raul_rocha_calendar_card_style_label ) : ?>
						<option value="<?php echo esc_attr( $raul_rocha_calendar_card_style_value ); ?>" <?php selected( $raul_rocha_calendar_meta['_raul_rocha_calendar_calendar_card_style'], $raul_rocha_calendar_card_style_value ); ?>>
							<?php echo esc_html( $raul_rocha_calendar_card_style_label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<tr>
			<th colspan="2">
				<h3><?php esc_html_e( 'Shortcode', 'raul-rocha-calendar' ); ?></h3>
			</th>
		</tr>
		<tr>
			<th scope="row">
				<label for="raul-rocha-calendar-shortcode"><?php esc_html_e( 'Calendar shortcode', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<input type="text" class="large-text code" id="raul-rocha-calendar-shortcode" value="<?php echo esc_attr( $raul_rocha_calendar_shortcode ); ?>" readonly>
				<p class="description"><?php esc_html_e( 'Save this calendar, then copy this shortcode into a WordPress page.', 'raul-rocha-calendar' ); ?></p>
			</td>
		</tr>
	</tbody>
</table>
