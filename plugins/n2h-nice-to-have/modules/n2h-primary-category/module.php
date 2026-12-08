<?php
/**
 * Primary Category module.
 *
 * @package N2hWpPlugins
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'ZOUINC_PRIMARY_CATEGORY_LOADED' ) ) {
	return;
}

define( 'ZOUINC_PRIMARY_CATEGORY_LOADED', true );
define( 'ZOUINC_PRIMARY_CATEGORY_META_KEY', '_zouinc_primary_category_id' );

add_action( 'init', 'zouinc_primary_category_register_meta' );
add_action( 'admin_enqueue_scripts', 'zouinc_primary_category_enqueue_editor_assets' );
add_action( 'save_post_post', 'zouinc_primary_category_validate_saved_meta', 20 );
add_filter( 'bcn_pick_post_term', 'zouinc_primary_category_filter_breadcrumb_navxt_term', 10, 4 );
add_filter( 'post_link_category', 'zouinc_primary_category_filter_permalink_category', 10, 3 );

/**
 * Register the primary category post meta.
 */
function zouinc_primary_category_register_meta() {
	register_post_meta(
		'post',
		ZOUINC_PRIMARY_CATEGORY_META_KEY,
		array(
			'type'              => 'integer',
			'single'            => true,
			'default'           => 0,
			'show_in_rest'      => true,
			'sanitize_callback' => 'absint',
			'auth_callback'     => 'zouinc_primary_category_can_edit_meta',
		)
	);
}

/**
 * Check whether the current user can edit the primary category meta.
 *
 * @param bool   $allowed   Whether the user can edit the meta value.
 * @param string $meta_key  Meta key.
 * @param int    $object_id Post ID.
 * @param int    $user_id   User ID.
 * @param string $cap       Capability name.
 * @param array  $caps      Primitive capabilities.
 * @return bool
 */
function zouinc_primary_category_can_edit_meta( $allowed, $meta_key, $object_id, $user_id = 0, $cap = '', $caps = array() ) {
	unset( $allowed, $meta_key, $user_id, $cap, $caps );

	return current_user_can( 'edit_post', $object_id );
}

/**
 * Enqueue editor assets for the block editor.
 *
 * @param string $hook_suffix Current admin page.
 */
function zouinc_primary_category_enqueue_editor_assets( $hook_suffix ) {
	if ( 'post.php' !== $hook_suffix && 'post-new.php' !== $hook_suffix ) {
		return;
	}

	$screen = get_current_screen();

	if ( ! $screen || 'post' !== $screen->post_type || ! $screen->is_block_editor() ) {
		return;
	}

	$terms = zouinc_primary_category_get_category_data();

	if ( empty( $terms ) ) {
		return;
	}

	wp_register_script(
		'zouinc-primary-category-editor',
		false,
		array( 'wp-data', 'wp-dom-ready' ),
		'1.0.0',
		true
	);
	wp_enqueue_script( 'zouinc-primary-category-editor' );
	wp_add_inline_script(
		'zouinc-primary-category-editor',
		'window.zouincPrimaryCategoryData = ' . wp_json_encode(
			array(
				'metaKey' => ZOUINC_PRIMARY_CATEGORY_META_KEY,
				'terms'   => $terms,
			)
		) . ';',
		'before'
	);
	wp_add_inline_script( 'zouinc-primary-category-editor', zouinc_primary_category_get_editor_script() );

	wp_register_style( 'zouinc-primary-category-editor', false, array(), '1.0.0' );
	wp_enqueue_style( 'zouinc-primary-category-editor' );
	wp_add_inline_style( 'zouinc-primary-category-editor', zouinc_primary_category_get_editor_style() );
}

/**
 * Get category data for the editor.
 *
 * @return array<int, array<string, array<int>|int|string>>
 */
function zouinc_primary_category_get_category_data() {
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
 * Return the selected primary category term.
 *
 * @param int $post_id Post ID. Defaults to current post.
 * @return WP_Term|false
 */
function zouinc_primary_category_get_term( $post_id = 0 ) {
	$post_id = $post_id ? absint( $post_id ) : get_the_ID();

	if ( ! $post_id ) {
		return false;
	}

	$primary_category_id = absint( get_post_meta( $post_id, ZOUINC_PRIMARY_CATEGORY_META_KEY, true ) );

	if ( ! $primary_category_id ) {
		return false;
	}

	$category_ids = wp_get_post_categories(
		$post_id,
		array(
			'fields' => 'ids',
		)
	);

	if ( ! in_array( $primary_category_id, array_map( 'absint', $category_ids ), true ) ) {
		return false;
	}

	$term = get_term( $primary_category_id, 'category' );

	if ( is_wp_error( $term ) || ! ( $term instanceof WP_Term ) ) {
		return false;
	}

	return $term;
}

/**
 * Validate saved primary category meta.
 *
 * @param int $post_id Post ID.
 */
function zouinc_primary_category_validate_saved_meta( $post_id ) {
	if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
		return;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	if ( ! zouinc_primary_category_get_term( $post_id ) ) {
		delete_post_meta( $post_id, ZOUINC_PRIMARY_CATEGORY_META_KEY );
	}
}

/**
 * Use the selected primary category in Breadcrumb NavXT.
 *
 * @param WP_Term|bool $term      Default term selected by Breadcrumb NavXT.
 * @param int          $post_id   Post ID.
 * @param string       $post_type Post type.
 * @param string       $taxonomy  Taxonomy name.
 * @return WP_Term|bool
 */
function zouinc_primary_category_filter_breadcrumb_navxt_term( $term, $post_id, $post_type, $taxonomy ) {
	if ( 'post' !== $post_type || 'category' !== $taxonomy ) {
		return $term;
	}

	$primary_category = zouinc_primary_category_get_term( $post_id );

	return $primary_category ? $primary_category : $term;
}

/**
 * Use the selected primary category when building the %category% permalink.
 *
 * WordPress core prepends the returned term's ancestors via get_category_parents(),
 * so returning the primary term yields a permalink that includes every ancestor
 * category up to the primary one.
 *
 * @param WP_Term   $category Category chosen by WordPress (lowest term_id by default).
 * @param WP_Term[] $cats     All categories assigned to the post.
 * @param WP_Post   $post     Post object.
 * @return WP_Term
 */
function zouinc_primary_category_filter_permalink_category( $category, $cats, $post ) {
	unset( $cats );

	if ( ! ( $post instanceof WP_Post ) || 'post' !== $post->post_type ) {
		return $category;
	}

	$primary_category = zouinc_primary_category_get_term( $post->ID );

	return $primary_category ? $primary_category : $category;
}

/**
 * Get inline editor script.
 *
 * @return string
 */
function zouinc_primary_category_get_editor_script() {
	return <<<'JS'
(function () {
	'use strict';

	const config = window.zouincPrimaryCategoryData || {};
	const terms = Array.isArray(config.terms) ? config.terms : [];
	const metaKey = config.metaKey || '_zouinc_primary_category_id';
	const termMap = new Map(terms.map((term) => [Number(term.id), term]));
	let previousState = '';
	let isRendering = false;

	// Gutenberg's `CheckboxControl` hardcodes `value="1"` on every checkbox
	// regardless of which term it represents, so the checkbox `value` cannot
	// identify a row's category. Each term's root-to-node name path (built
	// from its server-supplied `ancestors` list) is used instead, matched
	// against the equivalent path walked up the DOM, so that categories with
	// the same name in different branches are not confused with each other.
	function getTermNamePath(term) {
		const ancestorIds = Array.isArray(term.ancestors) ? term.ancestors.slice().reverse() : [];
		const pathIds = ancestorIds.concat([Number(term.id)]);
		return pathIds.map((id) => {
			const pathTerm = termMap.get(Number(id));
			return pathTerm ? pathTerm.name : '';
		}).join(' > ');
	}

	const namePathToId = new Map(terms.map((term) => [getTermNamePath(term), Number(term.id)]));

	function getPanelRoot() {
		return document.querySelector('.editor-post-taxonomies__hierarchical-terms-list');
	}

	// `.closest(...) === row` guards against picking up a nested subcategory's
	// label or checkbox when `row` itself has children.
	function getRowLabelText(row) {
		const label = Array.from(row.querySelectorAll('.components-checkbox-control__label'))
			.find((element) => element.closest('.editor-post-taxonomies__hierarchical-terms-choice') === row);

		return label ? label.textContent.trim() : '';
	}

	function getRowCheckboxInput(row) {
		return Array.from(row.querySelectorAll('input[type="checkbox"]'))
			.find((element) => element.closest('.editor-post-taxonomies__hierarchical-terms-choice') === row) || null;
	}

	function getRowNamePath(row) {
		const names = [];
		let current = row;

		while (current) {
			names.unshift(getRowLabelText(current));
			current = current.parentElement ? current.parentElement.closest('.editor-post-taxonomies__hierarchical-terms-choice') : null;
		}

		return names.join(' > ');
	}

	function getRowCategoryId(row) {
		const categoryId = namePathToId.get(getRowNamePath(row));
		return categoryId === undefined ? null : categoryId;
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

	function getPrimaryCategoryId() {
		const meta = getEditorSelect().getEditedPostAttribute('meta') || {};
		return Number(meta[metaKey] || 0);
	}

	function setPrimaryCategoryId(categoryId) {
		const meta = getEditorSelect().getEditedPostAttribute('meta') || {};
		getEditorDispatch().editPost({
			meta: {
				...meta,
				[metaKey]: Number(categoryId) || 0
			}
		});
	}

	function render() {
		if (isRendering) {
			return;
		}

		const selectedCategoryIds = getSelectedCategoryIds();
		const primaryCategoryId = getPrimaryCategoryId();
		const state = JSON.stringify([selectedCategoryIds, primaryCategoryId]);

		if (state === previousState && hasRenderedControls(selectedCategoryIds)) {
			return;
		}

		previousState = state;

		if (primaryCategoryId && !selectedCategoryIds.includes(primaryCategoryId)) {
			setPrimaryCategoryId(0);
			return;
		}

		isRendering = true;
		removeInlineControls();

		const panelRoot = getPanelRoot();

		if (panelRoot) {
			panelRoot.querySelectorAll('.editor-post-taxonomies__hierarchical-terms-choice').forEach((row) => {
				const categoryId = getRowCategoryId(row);

				if (categoryId === null || !selectedCategoryIds.includes(categoryId)) {
					return;
				}

				const input = getRowCheckboxInput(row);

				if (!input) {
					return;
				}

				addInlineControl(input, categoryId, primaryCategoryId);
			});
		}

		isRendering = false;
	}

	function removeInlineControls() {
		document.querySelectorAll('.n2h-primary-category-inline').forEach((control) => control.remove());
		document.querySelectorAll('.n2h-primary-category-row').forEach((row) => row.classList.remove('n2h-primary-category-row'));
	}

	function hasRenderedControls(selectedCategoryIds) {
		if (!selectedCategoryIds.length) {
			return !document.querySelector('.n2h-primary-category-inline');
		}

		return document.querySelectorAll('.n2h-primary-category-inline').length === selectedCategoryIds.length;
	}

	function addInlineControl(input, categoryId, primaryCategoryId) {
		const row = input.closest('.components-checkbox-control') || input.closest('label') || input.parentElement;

		if (!row) {
			return;
		}

		row.classList.add('n2h-primary-category-row');

		if (primaryCategoryId === categoryId) {
			const current = document.createElement('span');
			current.className = 'n2h-primary-category-inline n2h-primary-category-inline--current';
			current.textContent = 'Primary';
			row.appendChild(current);
			return;
		}

		const button = document.createElement('button');
		button.type = 'button';
		button.className = 'n2h-primary-category-inline n2h-primary-category-inline--button';
		button.textContent = 'Primary';
		button.addEventListener('click', function (event) {
			event.preventDefault();
			event.stopPropagation();
			setPrimaryCategoryId(categoryId);
		});
		row.appendChild(button);
	}

	wp.domReady(function () {
		render();
		wp.data.subscribe(render);

		const observer = new MutationObserver(render);
		observer.observe(document.body, {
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
function zouinc_primary_category_get_editor_style() {
	return <<<'CSS'
.n2h-primary-category-row {
	align-items: center;
	display: flex;
	gap: 6px;
	width: 100%;
}

.n2h-primary-category-inline {
	font-size: 12px;
	line-height: 1.4;
	margin-left: auto;
	opacity: 0;
	white-space: nowrap;
}

.n2h-primary-category-row:hover .n2h-primary-category-inline,
.n2h-primary-category-inline--current {
	opacity: 1;
}

.n2h-primary-category-inline--current {
	color: #1d2327;
	font-weight: 600;
}

.n2h-primary-category-inline--button {
	background: transparent;
	border: 0;
	color: #2271b1;
	cursor: pointer;
	padding: 0;
	text-decoration: underline;
}

.n2h-primary-category-inline--button:hover,
.n2h-primary-category-inline--button:focus {
	color: #135e96;
}
CSS;
}
