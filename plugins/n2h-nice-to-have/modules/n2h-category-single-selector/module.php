<?php
/**
 * Category Single Selector module.
 *
 * @package N2hWpPlugins
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'ZOUINC_CATEGORY_SINGLE_SELECTOR_LOADED' ) ) {
	return;
}

define( 'ZOUINC_CATEGORY_SINGLE_SELECTOR_LOADED', true );

add_action( 'admin_enqueue_scripts', 'zouinc_category_single_selector_enqueue_editor_assets' );

/**
 * Enqueue editor assets for the block editor.
 *
 * @param string $hook_suffix Current admin page.
 */
function zouinc_category_single_selector_enqueue_editor_assets( $hook_suffix ) {
	if ( 'post.php' !== $hook_suffix && 'post-new.php' !== $hook_suffix ) {
		return;
	}

	$screen = get_current_screen();

	if ( ! $screen || 'post' !== $screen->post_type || ! $screen->is_block_editor() ) {
		return;
	}

	$category_ids = zouinc_category_single_selector_get_category_ids();

	if ( empty( $category_ids ) ) {
		return;
	}

	wp_register_script(
		'zouinc-category-single-selector-editor',
		false,
		array( 'wp-data', 'wp-dom-ready' ),
		'1.0.0',
		true
	);
	wp_enqueue_script( 'zouinc-category-single-selector-editor' );
	wp_add_inline_script(
		'zouinc-category-single-selector-editor',
		'window.zouincCategorySingleSelectorData = ' . wp_json_encode(
			array(
				'categoryIds' => $category_ids,
			)
		) . ';',
		'before'
	);
	wp_add_inline_script( 'zouinc-category-single-selector-editor', zouinc_category_single_selector_get_editor_script() );

	wp_register_style( 'zouinc-category-single-selector-editor', false, array(), '1.0.0' );
	wp_enqueue_style( 'zouinc-category-single-selector-editor' );
	wp_add_inline_style( 'zouinc-category-single-selector-editor', zouinc_category_single_selector_get_editor_style() );
}

/**
 * Get category IDs for the editor.
 *
 * @return array<int>
 */
function zouinc_category_single_selector_get_category_ids() {
	$terms = get_terms(
		array(
			'taxonomy'   => 'category',
			'hide_empty' => false,
			'fields'     => 'ids',
		)
	);

	if ( is_wp_error( $terms ) || empty( $terms ) ) {
		return array();
	}

	return array_values( array_map( 'absint', $terms ) );
}

/**
 * Get inline editor script.
 *
 * @return string
 */
function zouinc_category_single_selector_get_editor_script() {
	return <<<'JS'
(function () {
	'use strict';

	const config = window.zouincCategorySingleSelectorData || {};
	const categoryIds = new Set((Array.isArray(config.categoryIds) ? config.categoryIds : []).map(String));
	let previousCategoryIds = [];

	function getEditorSelect() {
		return wp.data.select('core/editor');
	}

	function getEditorDispatch() {
		return wp.data.dispatch('core/editor');
	}

	function getSelectedCategoryIds() {
		const categories = getEditorSelect().getEditedPostAttribute('categories') || [];
		return categories.map(Number).filter((id) => categoryIds.has(String(id)));
	}

	function pickCategoryToKeep(currentIds, priorIds) {
		const priorSet = new Set(priorIds);
		const addedId = currentIds.find((id) => !priorSet.has(id));

		return addedId !== undefined ? addedId : currentIds[0];
	}

	function syncSingleCategory() {
		const currentIds = getSelectedCategoryIds();

		if (currentIds.length > 1) {
			const keepId = pickCategoryToKeep(currentIds, previousCategoryIds);
			previousCategoryIds = [keepId];
			getEditorDispatch().editPost({ categories: [keepId] });
			return;
		}

		previousCategoryIds = currentIds;
	}

	wp.domReady(function () {
		syncSingleCategory();
		wp.data.subscribe(syncSingleCategory);
	});
}());
JS;
}

/**
 * Get inline editor styles.
 *
 * @return string
 */
function zouinc_category_single_selector_get_editor_style() {
	return <<<'CSS'
.editor-post-taxonomies__hierarchical-terms-list input[type="checkbox"] {
	appearance: none !important;
	-webkit-appearance: none !important;
	-moz-appearance: none !important;
	box-sizing: border-box !important;
	width: 16px !important;
	height: 16px !important;
	min-width: 16px !important;
	margin: 0 8px 0 0 !important;
	padding: 0 !important;
	border: 1.5px solid #949494 !important;
	border-radius: 50% !important;
	vertical-align: middle !important;
	background-color: #fff !important;
	background-repeat: no-repeat !important;
	background-position: center !important;
	box-shadow: none !important;
	outline: none !important;
}

.editor-post-taxonomies__hierarchical-terms-list input[type="checkbox"]:checked {
	border-color: var(--wp-admin-theme-color, #3858e9) !important;
	background-image: radial-gradient(circle, var(--wp-admin-theme-color, #3858e9) 45%, transparent 50%) !important;
}

.editor-post-taxonomies__hierarchical-terms-list .components-checkbox-control__checked {
	display: none;
}
CSS;
}
