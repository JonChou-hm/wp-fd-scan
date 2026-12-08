<?php
/**
 * Category Parent Lock module.
 *
 * @package N2hWpPlugins
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'ZOUINC_CATEGORY_PARENT_LOCK_LOADED' ) ) {
	return;
}

define( 'ZOUINC_CATEGORY_PARENT_LOCK_LOADED', true );

add_action( 'admin_enqueue_scripts', 'zouinc_category_parent_lock_enqueue_editor_assets' );
add_action( 'save_post_post', 'zouinc_category_parent_lock_clean_saved_categories', 20 );

/**
 * Enqueue editor assets for the block editor.
 *
 * @param string $hook_suffix Current admin page.
 */
function zouinc_category_parent_lock_enqueue_editor_assets( $hook_suffix ) {
	if ( 'post.php' !== $hook_suffix && 'post-new.php' !== $hook_suffix ) {
		return;
	}

	$screen = get_current_screen();

	if ( ! $screen || 'post' !== $screen->post_type || ! $screen->is_block_editor() ) {
		return;
	}

	$terms = zouinc_category_parent_lock_get_category_data();

	if ( empty( $terms ) ) {
		return;
	}

	wp_register_script(
		'zouinc-category-parent-lock-editor',
		false,
		array( 'wp-data', 'wp-dom-ready' ),
		'1.0.0',
		true
	);
	wp_enqueue_script( 'zouinc-category-parent-lock-editor' );
	wp_add_inline_script(
		'zouinc-category-parent-lock-editor',
		'window.zouincCategoryParentLockData = ' . wp_json_encode(
			array(
				'primaryCategoryMetaKey' => defined( 'ZOUINC_PRIMARY_CATEGORY_META_KEY' ) ? ZOUINC_PRIMARY_CATEGORY_META_KEY : '_zouinc_primary_category_id',
				'terms'                  => $terms,
			)
		) . ';',
		'before'
	);
	wp_add_inline_script( 'zouinc-category-parent-lock-editor', zouinc_category_parent_lock_get_editor_script() );

	wp_register_style( 'zouinc-category-parent-lock-editor', false, array(), '1.0.0' );
	wp_enqueue_style( 'zouinc-category-parent-lock-editor' );
	wp_add_inline_style( 'zouinc-category-parent-lock-editor', zouinc_category_parent_lock_get_editor_style() );
}

/**
 * Get category data for the editor.
 *
 * @return array<int, array<string, array<int>|int|string>>
 */
function zouinc_category_parent_lock_get_category_data() {
	$terms = get_terms(
		array(
			'taxonomy'   => 'category',
			'hide_empty' => false,
		)
	);

	if ( is_wp_error( $terms ) || empty( $terms ) ) {
		return array();
	}

	return array_map(
		static function ( $term ) {
			return array(
				'id'        => (int) $term->term_id,
				'name'      => $term->name,
				'parent'    => (int) $term->parent,
				'ancestors' => array_map( 'absint', get_ancestors( $term->term_id, 'category', 'taxonomy' ) ),
			);
		},
		$terms
	);
}

/**
 * Clean saved categories so parents and descendants are not saved together.
 *
 * @param int $post_id Post ID.
 */
function zouinc_category_parent_lock_clean_saved_categories( $post_id ) {
	static $is_cleaning = false;

	if ( $is_cleaning || wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
		return;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$category_ids = wp_get_post_categories(
		$post_id,
		array(
			'fields' => 'ids',
		)
	);

	$category_ids = array_values( array_unique( array_map( 'absint', $category_ids ) ) );

	if ( empty( $category_ids ) ) {
		return;
	}

	$cleaned_category_ids = zouinc_category_parent_lock_remove_descendant_categories( $category_ids );
	$removed_category_ids = array_values( array_diff( $category_ids, $cleaned_category_ids ) );

	if ( empty( $removed_category_ids ) ) {
		return;
	}

	$primary_category_id = absint( get_post_meta( $post_id, '_zouinc_primary_category_id', true ) );

	if ( $primary_category_id && in_array( $primary_category_id, $removed_category_ids, true ) ) {
		delete_post_meta( $post_id, '_zouinc_primary_category_id' );
	}

	$is_cleaning = true;
	wp_set_post_categories( $post_id, $cleaned_category_ids, false );
	$is_cleaning = false;
}

/**
 * Remove selected descendant categories when their ancestor is also selected.
 *
 * @param array<int> $category_ids Category IDs.
 * @return array<int>
 */
function zouinc_category_parent_lock_remove_descendant_categories( $category_ids ) {
	$selected_ids = array_values( array_unique( array_map( 'absint', $category_ids ) ) );
	$selected_map = array_fill_keys( $selected_ids, true );

	return array_values(
		array_filter(
			$selected_ids,
			static function ( $category_id ) use ( $selected_map ) {
				$ancestor_ids = get_ancestors( $category_id, 'category', 'taxonomy' );

				foreach ( $ancestor_ids as $ancestor_id ) {
					if ( isset( $selected_map[ absint( $ancestor_id ) ] ) ) {
						return false;
					}
				}

				return true;
			}
		)
	);
}

/**
 * Get inline editor script.
 *
 * @return string
 */
function zouinc_category_parent_lock_get_editor_script() {
	return <<<'JS'
(function () {
	'use strict';

	const config = window.zouincCategoryParentLockData || {};
	const terms = Array.isArray(config.terms) ? config.terms : [];
	const primaryCategoryMetaKey = config.primaryCategoryMetaKey || '_zouinc_primary_category_id';
	const termMap = new Map(terms.map((term) => [Number(term.id), term]));

	// Gutenberg's `CheckboxControl` hardcodes `value="1"` on every checkbox
	// regardless of which term it represents, so the checkbox `value` cannot
	// identify a row's category. A root-to-node label path (built from each
	// term's ancestors) is used instead, since a plain name match would be
	// ambiguous if two categories share a name in different branches.
	function getNamePath(term) {
		const ancestorNames = term.ancestors
			.map((id) => termMap.get(Number(id)))
			.filter(Boolean)
			.reverse()
			.map((ancestorTerm) => ancestorTerm.name);
		return ancestorNames.concat([term.name]).join(' > ');
	}

	const namePathToId = new Map(terms.map((term) => [getNamePath(term), Number(term.id)]));
	let previousCategories = '';
	let isUpdating = false;

	function getPanelRoot() {
		return document.querySelector('.editor-post-taxonomies__hierarchical-terms-list');
	}

	function getObserverTarget() {
		return document.querySelector('.interface-interface-skeleton__sidebar') || document.body;
	}

	function getEditorSelect() {
		return wp.data.select('core/editor');
	}

	function getEditorDispatch() {
		return wp.data.dispatch('core/editor');
	}

	function getSelectedCategoryIds() {
		const categories = getEditorSelect().getEditedPostAttribute('categories') || [];
		return categories.map(Number).filter((id) => termMap.has(id));
	}

	function hasSelectedAncestor(categoryId, selectedSet) {
		const term = termMap.get(Number(categoryId));

		if (!term || !Array.isArray(term.ancestors)) {
			return false;
		}

		return term.ancestors.some((ancestorId) => selectedSet.has(Number(ancestorId)));
	}

	function getCleanedCategoryIds(categoryIds) {
		const selectedSet = new Set(categoryIds.map(Number));
		return categoryIds.filter((categoryId) => !hasSelectedAncestor(categoryId, selectedSet));
	}

	function clearPrimaryCategoryIfRemoved(removedCategoryIds) {
		if (!removedCategoryIds.length) {
			return;
		}

		const meta = getEditorSelect().getEditedPostAttribute('meta') || {};
		const primaryCategoryId = Number(meta[primaryCategoryMetaKey] || 0);

		if (!primaryCategoryId || !removedCategoryIds.includes(primaryCategoryId)) {
			return;
		}

		getEditorDispatch().editPost({
			meta: {
				...meta,
				[primaryCategoryMetaKey]: 0
			}
		});
	}

	function cleanSelectedCategories() {
		if (isUpdating) {
			return;
		}

		const selectedCategoryIds = getSelectedCategoryIds();
		const state = selectedCategoryIds.join(',');

		if (state === previousCategories) {
			return;
		}

		previousCategories = state;

		const cleanedCategoryIds = getCleanedCategoryIds(selectedCategoryIds);

		if (cleanedCategoryIds.length === selectedCategoryIds.length) {
			updateDisabledInputs(selectedCategoryIds);
			return;
		}

		const removedCategoryIds = selectedCategoryIds.filter((categoryId) => !cleanedCategoryIds.includes(categoryId));
		isUpdating = true;
		clearPrimaryCategoryIfRemoved(removedCategoryIds);
		getEditorDispatch().editPost({ categories: cleanedCategoryIds });
		isUpdating = false;
		updateDisabledInputs(cleanedCategoryIds);
	}

	function getRowLabelText(row) {
		const label = Array.from(row.querySelectorAll('.components-checkbox-control__label'))
			.find((element) => element.closest('.editor-post-taxonomies__hierarchical-terms-choice') === row);

		return label ? label.textContent.trim() : '';
	}

	function getRowNamePath(row) {
		const names = [getRowLabelText(row)];
		let ancestorRow = row.parentElement
			? row.parentElement.closest('.editor-post-taxonomies__hierarchical-terms-choice')
			: null;

		while (ancestorRow) {
			names.unshift(getRowLabelText(ancestorRow));
			ancestorRow = ancestorRow.parentElement
				? ancestorRow.parentElement.closest('.editor-post-taxonomies__hierarchical-terms-choice')
				: null;
		}

		return names.join(' > ');
	}

	function getRowCategoryId(row) {
		const path = getRowNamePath(row);
		return namePathToId.has(path) ? namePathToId.get(path) : null;
	}

	function updateDisabledInputs(selectedCategoryIds) {
		const panelRoot = getPanelRoot();

		if (!panelRoot) {
			return;
		}

		const selectedSet = new Set(selectedCategoryIds.map(Number));

		panelRoot.querySelectorAll('.editor-post-taxonomies__hierarchical-terms-choice').forEach((row) => {
			const categoryId = getRowCategoryId(row);

			if (categoryId === null) {
				return;
			}

			const input = Array.from(row.querySelectorAll('input[type="checkbox"]'))
				.find((element) => element.closest('.editor-post-taxonomies__hierarchical-terms-choice') === row);

			if (!input) {
				return;
			}

			const shouldDisable = hasSelectedAncestor(categoryId, selectedSet);
			input.disabled = shouldDisable;
			const label = input.closest('label') || input.parentElement;

			if (label) {
				label.classList.toggle('n2h-category-parent-lock-disabled', shouldDisable);
			}
		});
	}

	wp.domReady(function () {
		cleanSelectedCategories();
		wp.data.subscribe(cleanSelectedCategories);

		const observer = new MutationObserver(function () {
			updateDisabledInputs(getSelectedCategoryIds());
		});
		observer.observe(getObserverTarget(), {
			childList: true,
			subtree: true
		});
	});
}());
JS;
}

/**
 * Get inline editor styles.
 *
 * @return string
 */
function zouinc_category_parent_lock_get_editor_style() {
	return <<<'CSS'
.n2h-category-parent-lock-disabled {
	color: #757575;
	opacity: 0.65;
}
CSS;
}
