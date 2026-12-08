<?php
/**
 * Category Order Keeper module.
 *
 * @package N2hWpPlugins
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'ZOUINC_CATEGORY_ORDER_KEEPER_LOADED' ) ) {
	return;
}

define( 'ZOUINC_CATEGORY_ORDER_KEEPER_LOADED', true );

add_filter( 'wp_terms_checklist_args', 'zouinc_category_order_keeper_disable_checked_on_top', 10, 2 );
add_action( 'admin_enqueue_scripts', 'zouinc_category_order_keeper_enqueue_editor_assets' );

/**
 * Keep checked categories in their original place in the classic editor.
 *
 * @param array<string, mixed> $args    Terms checklist arguments.
 * @param int                 $post_id Post ID.
 * @return array<string, mixed>
 */
function zouinc_category_order_keeper_disable_checked_on_top( $args, $post_id ) {
	$taxonomy = isset( $args['taxonomy'] ) ? $args['taxonomy'] : 'category';

	if ( 'category' !== $taxonomy ) {
		return $args;
	}

	if ( $post_id && 'post' !== get_post_type( $post_id ) ) {
		return $args;
	}

	$args['checked_ontop'] = false;

	return $args;
}

/**
 * Enqueue editor assets for the block editor.
 *
 * @param string $hook_suffix Current admin page.
 */
function zouinc_category_order_keeper_enqueue_editor_assets( $hook_suffix ) {
	if ( 'post.php' !== $hook_suffix && 'post-new.php' !== $hook_suffix ) {
		return;
	}

	$screen = get_current_screen();

	if ( ! $screen || 'post' !== $screen->post_type || ! $screen->is_block_editor() ) {
		return;
	}

	$category_names = zouinc_category_order_keeper_get_ordered_category_names();

	if ( empty( $category_names ) ) {
		return;
	}

	wp_register_script(
		'zouinc-category-order-keeper-editor',
		false,
		array( 'wp-dom-ready' ),
		'1.0.0',
		true
	);
	wp_enqueue_script( 'zouinc-category-order-keeper-editor' );
	wp_add_inline_script(
		'zouinc-category-order-keeper-editor',
		'window.zouincCategoryOrderKeeperData = ' . wp_json_encode(
			array(
				'categoryNames' => $category_names,
			)
		) . ';',
		'before'
	);
	wp_add_inline_script( 'zouinc-category-order-keeper-editor', zouinc_category_order_keeper_get_editor_script() );
}

/**
 * Get category names in the default taxonomy order.
 *
 * The block editor's category checkboxes all share the same hardcoded
 * `value="1"` (see `@wordpress/components` CheckboxControl), so the
 * checkbox `value` cannot be used to identify which category a row
 * belongs to. The rendered label text (the category name) is the only
 * identifying signal available in the DOM, so it is used instead.
 *
 * @return array<string>
 */
function zouinc_category_order_keeper_get_ordered_category_names() {
	$terms = get_terms(
		array(
			'taxonomy'   => 'category',
			'hide_empty' => false,
			'orderby'    => 'name',
			'order'      => 'ASC',
		)
	);

	if ( is_wp_error( $terms ) || empty( $terms ) ) {
		return array();
	}

	return array_values(
		array_map(
			static function ( $term ) {
				return html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' );
			},
			$terms
		)
	);
}

/**
 * Get inline editor script.
 *
 * @return string
 */
function zouinc_category_order_keeper_get_editor_script() {
	return <<<'JS'
(function () {
	'use strict';

	const config = window.zouincCategoryOrderKeeperData || {};
	const categoryNames = Array.isArray(config.categoryNames) ? config.categoryNames : [];
	const categoryOrder = new Map(categoryNames.map((name, index) => [name, index]));

	function getPanelRoot() {
		return document.querySelector('.editor-post-taxonomies__hierarchical-terms-list');
	}

	function getObserverTarget() {
		return document.querySelector('.interface-interface-skeleton__sidebar') || document.body;
	}

	// Gutenberg's `CheckboxControl` hardcodes `value="1"` on every checkbox
	// regardless of which term it represents, so the checkbox `value`
	// cannot identify a row's category. The label text (the category name)
	// is used instead. `.closest(...) === row` guards against picking up a
	// nested subcategory's label when `row` itself has children.
	function getRowLabelText(row) {
		const label = Array.from(row.querySelectorAll('.components-checkbox-control__label'))
			.find((element) => element.closest('.editor-post-taxonomies__hierarchical-terms-choice') === row);

		return label ? label.textContent.trim() : '';
	}

	// Gutenberg re-renders this list from its own store, so the row nodes
	// must never be moved or have their attributes touched (breaks React's
	// reconciliation). Reordering is done purely visually via the CSS
	// `order` property on a flex container instead.
	function applyCategoryOrder(parent) {
		const rows = Array.from(parent.children)
			.filter((child) => child.classList && child.classList.contains('editor-post-taxonomies__hierarchical-terms-choice'));

		if (rows.length < 2) {
			return;
		}

		parent.style.display = 'flex';
		parent.style.flexDirection = 'column';

		rows.forEach((row) => {
			const name = getRowLabelText(row);
			const order = categoryOrder.has(name) ? categoryOrder.get(name) : rows.length;
			row.style.order = String(order);
		});
	}

	function keepCategoryOrder() {
		const panelRoot = getPanelRoot();

		if (!panelRoot) {
			return;
		}

		const parents = new Set();

		panelRoot.querySelectorAll('.editor-post-taxonomies__hierarchical-terms-choice').forEach((row) => {
			if (row.parentElement) {
				parents.add(row.parentElement);
			}
		});

		parents.forEach(applyCategoryOrder);
	}

	wp.domReady(function () {
		keepCategoryOrder();

		const observer = new MutationObserver(keepCategoryOrder);
		observer.observe(getObserverTarget(), {
			childList: true,
			subtree: true
		});
	});
}());
JS;
}
