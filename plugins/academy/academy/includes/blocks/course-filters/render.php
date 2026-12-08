<?php
/**
 * Course Filters block.
 *
 * @var array    $attributes Block attributes.
 * @var WP_Block $block      Block instance.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Academy\Blocks\CourseFilters as AcademyCourseFilters;

$academy_values = AcademyCourseFilters::current();
$academy_params = AcademyCourseFilters::PARAMS;

// On a category archive, start from that category.
$academy_current_term = AcademyCourseFilters::current_category();
if ( $academy_current_term && ! in_array( urldecode( $academy_current_term->slug ), $academy_values['category'], true ) ) {
	$academy_values['category'][] = urldecode( $academy_current_term->slug );
}

$academy_checkboxes = function ( $name, array $options, array $checked ) {
	$html = '<ul class="academy-course-filters__options">';
	foreach ( $options as $value => $option ) {
		$label    = is_array( $option ) ? $option['label'] : $option;
		$children = is_array( $option ) && ! empty( $option['children'] ) ? $option['children'] : [];
		$html    .= sprintf(
			'<li><label class="academy-course-filters__option"><input type="checkbox" name="%1$s[]" value="%2$s"%3$s /> <span>%4$s</span></label>',
			esc_attr( $name ),
			esc_attr( $value ),
			checked( in_array( (string) $value, $checked, true ), true, false ),
			esc_html( $label )
		);
		if ( $children ) {
			$html .= '<ul class="academy-course-filters__options academy-course-filters__options--children">';
			foreach ( $children as $child_value => $child_label ) {
				$html .= sprintf(
					'<li><label class="academy-course-filters__option"><input type="checkbox" name="%1$s[]" value="%2$s"%3$s /> <span>%4$s</span></label></li>',
					esc_attr( $name ),
					esc_attr( $child_value ),
					checked( in_array( (string) $child_value, $checked, true ), true, false ),
					esc_html( $child_label )
				);
			}
			$html .= '</ul>';
		}
		$html .= '</li>';
	}//end foreach

	return $html . '</ul>';
};

$academy_categories = [];
if ( ! empty( $attributes['showCategories'] ) && AcademyCourseFilters::is_enabled_in_archive_settings( 'category' ) ) {
	foreach ( (array) \Academy\Helper::get_all_courses_category_lists() as $academy_term ) {
		if ( ! is_object( $academy_term ) || empty( $academy_term->slug ) ) {
			continue;
		}
		$academy_children = [];
		foreach ( ! empty( $academy_term->children ) ? (array) $academy_term->children : [] as $academy_child ) {
			if ( is_object( $academy_child ) && ! empty( $academy_child->slug ) ) {
				$academy_children[ urldecode( $academy_child->slug ) ] = $academy_child->name;
			}
		}
		$academy_categories[ urldecode( $academy_term->slug ) ] = [
			'label'    => $academy_term->name,
			'children' => $academy_children,
		];
	}
}

// Compact dropdown: the closed control names what is selected.
$academy_category_dropdown = $academy_categories && AcademyCourseFilters::is_category_dropdown();
$academy_category_summary  = __( 'Select categories', 'academy' );
if ( $academy_category_dropdown && $academy_values['category'] ) {
	$academy_selected_names = [];
	foreach ( $academy_categories as $academy_slug => $academy_category ) {
		if ( in_array( (string) $academy_slug, $academy_values['category'], true ) ) {
			$academy_selected_names[] = $academy_category['label'];
		}
		foreach ( $academy_category['children'] as $academy_child_slug => $academy_child_label ) {
			if ( in_array( (string) $academy_child_slug, $academy_values['category'], true ) ) {
				$academy_selected_names[] = $academy_child_label;
			}
		}
	}
	if ( $academy_selected_names ) {
		$academy_category_summary = implode( ', ', $academy_selected_names );
	}
}

$academy_tags = [];
if ( ! empty( $attributes['showTags'] ) && AcademyCourseFilters::is_enabled_in_archive_settings( 'tags' ) ) {
	$academy_tag_terms = get_terms(
		[
			'taxonomy'   => 'academy_courses_tag',
			'hide_empty' => true,
		]
	);
	foreach ( is_wp_error( $academy_tag_terms ) ? [] : (array) $academy_tag_terms as $academy_tag_term ) {
		if ( is_object( $academy_tag_term ) && ! empty( $academy_tag_term->slug ) ) {
			$academy_tags[ urldecode( $academy_tag_term->slug ) ] = $academy_tag_term->name;
		}
	}
}

$academy_search_id = wp_unique_id( 'academy-course-search-' );
?>
<div <?php echo wp_kses_data( get_block_wrapper_attributes() ); ?>>
	<form class="academy-course-filters__form" method="get" action="<?php echo esc_url( AcademyCourseFilters::filter_action() ); ?>" data-academy-autosubmit="<?php echo ! empty( $attributes['autoApply'] ) ? '1' : '0'; ?>" aria-label="<?php esc_attr_e( 'Filter courses', 'academy' ); ?>">
		<?php echo \Academy\Helper::kses_rendered( AcademyCourseFilters::hidden_inputs( [ $academy_params['category'], $academy_params['tag'], $academy_params['level'], $academy_params['type'], $academy_params['search'] ] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with wp_kses() in kses_rendered(). ?>

		<?php if ( ! empty( $attributes['showSearch'] ) && AcademyCourseFilters::is_enabled_in_archive_settings( 'search' ) ) : ?>
			<div class="academy-course-filters__group">
				<label class="academy-course-filters__title" for="<?php echo esc_attr( $academy_search_id ); ?>"><?php esc_html_e( 'Search', 'academy' ); ?></label>
				<input class="academy-course-filters__search" type="search" id="<?php echo esc_attr( $academy_search_id ); ?>" name="<?php echo esc_attr( $academy_params['search'] ); ?>" value="<?php echo esc_attr( $academy_values['search'] ); ?>" placeholder="<?php esc_attr_e( 'Search courses…', 'academy' ); ?>" />
			</div>
		<?php endif; ?>

		<?php if ( $academy_categories ) : ?>
			<fieldset class="academy-course-filters__group">
				<legend class="academy-course-filters__title"><?php esc_html_e( 'Category', 'academy' ); ?></legend>
				<?php if ( $academy_category_dropdown ) : ?>
					<details class="academy-course-filters__dropdown">
						<summary class="academy-course-filters__dropdown-control"><?php echo esc_html( $academy_category_summary ); ?></summary>
						<div class="academy-course-filters__dropdown-panel">
							<?php echo \Academy\Helper::kses_rendered( $academy_checkboxes( $academy_params['category'], $academy_categories, $academy_values['category'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with wp_kses() in kses_rendered(). ?>
						</div>
					</details>
				<?php else : ?>
					<?php echo \Academy\Helper::kses_rendered( $academy_checkboxes( $academy_params['category'], $academy_categories, $academy_values['category'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with wp_kses() in kses_rendered(). ?>
				<?php endif; ?>
			</fieldset>
		<?php endif; ?>

		<?php if ( $academy_tags ) : ?>
			<fieldset class="academy-course-filters__group">
				<legend class="academy-course-filters__title"><?php esc_html_e( 'Tags', 'academy' ); ?></legend>
				<?php echo \Academy\Helper::kses_rendered( $academy_checkboxes( $academy_params['tag'], $academy_tags, $academy_values['tag'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with wp_kses() in kses_rendered(). ?>
			</fieldset>
		<?php endif; ?>

		<?php if ( ! empty( $attributes['showLevels'] ) && AcademyCourseFilters::is_enabled_in_archive_settings( 'levels' ) ) : ?>
			<fieldset class="academy-course-filters__group">
				<legend class="academy-course-filters__title"><?php esc_html_e( 'Level', 'academy' ); ?></legend>
				<?php echo \Academy\Helper::kses_rendered( $academy_checkboxes( $academy_params['level'], AcademyCourseFilters::levels(), $academy_values['level'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with wp_kses() in kses_rendered(). ?>
			</fieldset>
		<?php endif; ?>

		<?php if ( ! empty( $attributes['showTypes'] ) && AcademyCourseFilters::is_enabled_in_archive_settings( 'type' ) ) : ?>
			<fieldset class="academy-course-filters__group">
				<legend class="academy-course-filters__title"><?php esc_html_e( 'Price', 'academy' ); ?></legend>
				<?php echo \Academy\Helper::kses_rendered( $academy_checkboxes( $academy_params['type'], AcademyCourseFilters::types(), $academy_values['type'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with wp_kses() in kses_rendered(). ?>
			</fieldset>
		<?php endif; ?>

		<div class="academy-course-filters__actions">
			<button type="submit" class="wp-element-button academy-course-filters__submit"><?php esc_html_e( 'Apply filters', 'academy' ); ?></button>
			<?php if ( AcademyCourseFilters::has_filters( AcademyCourseFilters::current() ) ) : ?>
				<a class="academy-course-filters__clear" href="<?php echo esc_url( AcademyCourseFilters::clear_url() ); ?>"><?php esc_html_e( 'Clear filters', 'academy' ); ?></a>
			<?php endif; ?>
		</div>
	</form>
</div>
