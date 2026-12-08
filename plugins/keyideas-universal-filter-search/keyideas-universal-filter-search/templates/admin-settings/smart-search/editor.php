<?php
/**
 * Edit Search Form page: header card with metrics, settings tabs, and Back / Save actions.
 *
 * @package KeyideasUniversalFilterSearch
 *
 * @var array<string, mixed> $args {
 *     @type array<string, mixed>  $form       Search form row.
 *     @type array<string, mixed>  $config     Form settings with defaults filled in.
 *     @type array<string, mixed>  $options    Choices each setting offers in this build.
 *     @type string                $shortcode  Shortcode that renders this form.
 *     @type string                $list_url   Search forms list URL.
 *     @type string                $shop_url   Shop page URL, for the preview's results link.
 *     @type string                $search_url Home URL, for the WooCommerce search results link.
 *     @type string                $action_url admin-post.php URL (used when JavaScript is off).
 *     @type array<string, string> $notice     Notice after a save redirect (type, message), or empty.
 * }
 */

defined( 'ABSPATH' ) || exit;

$kufs_form      = $args['form'];
$kufs_config    = $args['config'];
$kufs_options   = $args['options'];
$kufs_is_active = 'active' === $kufs_form['status'];
$kufs_is_theme  = ! empty( $kufs_form['is_theme_replacement'] );

// One checkbox row in the plugin's toggle style.
$kufs_toggle = static function ( $name, $checked, $label, $help = '' ) {
	?>
	<div class="kufs-field kufs-field--full">
		<label class="kufs-toggle-row"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( $checked ); ?> /><span><?php echo esc_html( $label ); ?></span></label>
		<?php if ( '' !== $help ) : ?>
			<p class="description"><?php echo esc_html( $help ); ?></p>
		<?php endif; ?>
	</div>
	<?php
};

// One dropdown field.
$kufs_select = static function ( $name, $label, $choices, $current ) {
	?>
	<label class="kufs-field">
		<span><?php echo esc_html( $label ); ?></span>
		<select name="<?php echo esc_attr( $name ); ?>">
			<?php foreach ( $choices as $kufs_value => $kufs_choice ) : ?>
				<option value="<?php echo esc_attr( (string) $kufs_value ); ?>" <?php selected( (string) $current, (string) $kufs_value ); ?>><?php echo esc_html( $kufs_choice ); ?></option>
			<?php endforeach; ?>
		</select>
	</label>
	<?php
};

$kufs_tabs = array(
	'general' => __( 'General', 'keyideas-universal-filter-search' ),
	'search'      => __( 'Search and relevance', 'keyideas-universal-filter-search' ),
	'suggestions' => __( 'Suggestions', 'keyideas-universal-filter-search' ),
);
$kufs_tabs['display'] = __( 'Display', 'keyideas-universal-filter-search' );
$kufs_tabs['results'] = __( 'Results page', 'keyideas-universal-filter-search' );
?>
<div class="kufs-crumbs">
	<a class="kufs-crumbs__back" href="<?php echo esc_url( $args['list_url'] ); ?>" data-kufs-smart-search-nav><span aria-hidden="true">&larr;</span> <?php esc_html_e( 'Back', 'keyideas-universal-filter-search' ); ?></a>
	<nav class="kufs-crumbs__trail" aria-label="<?php esc_attr_e( 'Breadcrumb', 'keyideas-universal-filter-search' ); ?>">
		<a href="<?php echo esc_url( $args['list_url'] ); ?>" data-kufs-smart-search-nav><?php esc_html_e( 'Smart Search', 'keyideas-universal-filter-search' ); ?></a>
		<span aria-hidden="true">/</span>
		<a href="<?php echo esc_url( $args['list_url'] ); ?>" data-kufs-smart-search-nav><?php esc_html_e( 'Search forms', 'keyideas-universal-filter-search' ); ?></a>
		<span aria-hidden="true">/</span>
		<span aria-current="page"><?php echo esc_html( $kufs_form['name'] ); ?></span>
	</nav>
</div>
<div class="kufs-page-heading">
	<div>
		<h1><?php esc_html_e( 'Edit Search Form', 'keyideas-universal-filter-search' ); ?></h1>
		<p><?php esc_html_e( 'Change how this search box looks and works. Save to update it everywhere its shortcode is used.', 'keyideas-universal-filter-search' ); ?></p>
	</div>
</div>

<form method="post" action="<?php echo esc_url( $args['action_url'] ); ?>" class="kufs-search-form-editor" data-kufs-search-form-editor>
	<?php wp_nonce_field( 'kufs_save_search_form' ); ?>
	<input type="hidden" name="action" value="kufs_save_search_form" />
	<input type="hidden" name="form_id" value="<?php echo esc_attr( (string) $kufs_form['id'] ); ?>" />

	<div
		class="kufs-ajax-notice<?php echo empty( $args['notice'] ) ? ' is-hidden' : ''; ?><?php echo ! empty( $args['notice'] ) && 'error' === $args['notice']['type'] ? ' is-error' : ''; ?>"
		data-kufs-ajax-notice
		role="status"
		aria-live="polite"
	><?php echo ! empty( $args['notice'] ) ? esc_html( $args['notice']['message'] ) : ''; ?></div>

	<div class="kufs-overview-card">
		<div class="kufs-overview-card__header">
			<div>
				<h2 class="kufs-card-title" data-kufs-search-form-title><?php echo esc_html( $kufs_form['name'] ); ?></h2>
				<p class="kufs-card-description"><?php esc_html_e( 'Paste this shortcode where you want this search box.', 'keyideas-universal-filter-search' ); ?></p>
			</div>
		</div>

		<div class="kufs-metric-grid kufs-metric-grid--4">
			<div class="kufs-metric kufs-metric--shortcode">
				<span class="dashicons dashicons-shortcode" aria-hidden="true"></span>
				<span class="kufs-shortcode">
					<code><?php echo esc_html( $args['shortcode'] ); ?></code>
					<button type="button" class="kufs-shortcode__copy" data-kufs-copy="<?php echo esc_attr( $args['shortcode'] ); ?>"><?php esc_html_e( 'Copy', 'keyideas-universal-filter-search' ); ?></button>
				</span>
				<small><?php esc_html_e( 'Shortcode', 'keyideas-universal-filter-search' ); ?></small>
			</div>
			<div class="kufs-metric">
				<span class="dashicons dashicons-visibility" aria-hidden="true"></span>
				<strong data-kufs-search-form-metric="status"><?php echo $kufs_is_active ? esc_html__( 'Active', 'keyideas-universal-filter-search' ) : esc_html__( 'Inactive', 'keyideas-universal-filter-search' ); ?></strong>
				<small><?php esc_html_e( 'Status', 'keyideas-universal-filter-search' ); ?></small>
			</div>
			<div class="kufs-metric">
				<span class="dashicons dashicons-admin-appearance" aria-hidden="true"></span>
				<strong data-kufs-search-form-metric="theme"><?php echo $kufs_is_theme ? esc_html__( 'Replaces it', 'keyideas-universal-filter-search' ) : esc_html__( 'Not used', 'keyideas-universal-filter-search' ); ?></strong>
				<small><?php esc_html_e( 'Theme search box', 'keyideas-universal-filter-search' ); ?></small>
			</div>
			<div class="kufs-metric">
				<span class="dashicons dashicons-clock" aria-hidden="true"></span>
				<strong data-kufs-search-form-metric="updated"><?php echo esc_html( $kufs_form['updated_at'] ); ?></strong>
				<small><?php esc_html_e( 'Last saved', 'keyideas-universal-filter-search' ); ?></small>
			</div>
		</div>
	</div>

	<div class="kufs-search-form-editor__layout">
	<div class="kufs-editor-tabset">
		<nav class="kufs-editor-tabs" aria-label="<?php esc_attr_e( 'Search form editor sections', 'keyideas-universal-filter-search' ); ?>">
			<?php foreach ( $kufs_tabs as $kufs_tab_key => $kufs_tab_label ) : ?>
				<button type="button" class="<?php echo 'general' === $kufs_tab_key ? 'is-active' : ''; ?>" data-kufs-search-editor-tab="<?php echo esc_attr( $kufs_tab_key ); ?>" aria-pressed="<?php echo 'general' === $kufs_tab_key ? 'true' : 'false'; ?>"><?php echo esc_html( $kufs_tab_label ); ?></button>
			<?php endforeach; ?>
		</nav>

		<div class="kufs-editor-tab-panel is-active" data-kufs-search-editor-panel="general">
			<div class="kufs-summary-panel kufs-filter-set-meta">
				<h3 class="kufs-settings-subheading"><?php esc_html_e( 'General', 'keyideas-universal-filter-search' ); ?></h3>
				<div class="kufs-filter-set-grid">
					<label class="kufs-field">
						<span><?php esc_html_e( 'Search form name', 'keyideas-universal-filter-search' ); ?></span>
						<input type="text" name="form_name" value="<?php echo esc_attr( $kufs_form['name'] ); ?>" maxlength="190" required data-kufs-search-form-name-input />
					</label>
					<label class="kufs-field">
						<span><?php esc_html_e( 'Status', 'keyideas-universal-filter-search' ); ?></span>
						<select name="form_status">
							<option value="active" <?php selected( $kufs_is_active ); ?>><?php esc_html_e( 'Active', 'keyideas-universal-filter-search' ); ?></option>
							<option value="inactive" <?php selected( ! $kufs_is_active ); ?>><?php esc_html_e( 'Inactive', 'keyideas-universal-filter-search' ); ?></option>
						</select>
					</label>
					<label class="kufs-field">
						<span><?php esc_html_e( 'Placeholder text', 'keyideas-universal-filter-search' ); ?></span>
						<input type="text" name="placeholder" value="<?php echo esc_attr( $kufs_config['placeholder'] ); ?>" maxlength="120" />
					</label>
					<label class="kufs-field">
						<span><?php esc_html_e( 'Minimum characters', 'keyideas-universal-filter-search' ); ?></span>
						<input type="number" name="min_chars" value="<?php echo esc_attr( (string) $kufs_config['minChars'] ); ?>" min="1" max="10" step="1" />
					</label>
					<label class="kufs-field">
						<span><?php esc_html_e( 'Typing delay (ms)', 'keyideas-universal-filter-search' ); ?></span>
						<input type="number" name="typing_delay" value="<?php echo esc_attr( (string) $kufs_config['typingDelay'] ); ?>" min="100" max="1500" step="50" />
					</label>
				</div>
				<p class="description"><?php esc_html_e( 'Search starts once the shopper has typed the minimum characters and paused for the typing delay.', 'keyideas-universal-filter-search' ); ?></p>
				<?php $kufs_toggle( 'is_theme_replacement', $kufs_is_theme, __( 'Use this form to replace the theme search box', 'keyideas-universal-filter-search' ), __( 'Only one search form can replace the theme search box, so saving this turns it off on other forms.', 'keyideas-universal-filter-search' ) ); ?>
				<?php $kufs_toggle( 'hide_out_of_stock', ! empty( $kufs_config['hideOutOfStock'] ), __( 'Hide out-of-stock products in search results', 'keyideas-universal-filter-search' ) ); ?>
			</div>
		</div>

		<div class="kufs-editor-tab-panel" data-kufs-search-editor-panel="search">
			<div class="kufs-summary-panel kufs-filter-set-meta">
				<h3 class="kufs-settings-subheading"><?php esc_html_e( 'Search in', 'keyideas-universal-filter-search' ); ?></h3>
				<div class="kufs-search-form-editor__checks">
					<?php foreach ( $kufs_options['searchIn'] as $kufs_field_key => $kufs_field_label ) : ?>
						<?php $kufs_field_locked = in_array( $kufs_field_key, (array) $kufs_options['searchInLocked'], true ); ?>
						<label class="kufs-toggle-row<?php echo $kufs_field_locked ? ' is-locked' : ''; ?>"<?php echo $kufs_field_locked ? ' title="' . esc_attr__( 'Available in Pro', 'keyideas-universal-filter-search' ) . '"' : ''; ?>>
							<input type="checkbox" name="search_in[]" value="<?php echo esc_attr( $kufs_field_key ); ?>" <?php checked( ! $kufs_field_locked && in_array( $kufs_field_key, (array) $kufs_config['searchIn'], true ) ); ?> <?php disabled( $kufs_field_locked ); ?> />
							<span><?php echo esc_html( $kufs_field_label ); ?></span>
							<?php if ( $kufs_field_locked ) : ?>
								<span class="kufs-badge kufs-badge--info"><?php esc_html_e( 'Pro', 'keyideas-universal-filter-search' ); ?></span>
							<?php endif; ?>
						</label>
					<?php endforeach; ?>
				</div>
				<div class="kufs-filter-set-grid">
					<?php $kufs_select( 'match_mode', __( 'Match mode', 'keyideas-universal-filter-search' ), $kufs_options['matchMode'], $kufs_config['matchMode'] ); ?>
					<?php $kufs_select( 'default_sort', __( 'Default sort of results', 'keyideas-universal-filter-search' ), $kufs_options['defaultSort'], $kufs_config['defaultSort'] ); ?>
				</div>
				<?php $kufs_toggle( 'partial_words', ! empty( $kufs_config['partialWords'] ), __( 'Match partial words', 'keyideas-universal-filter-search' ), __( '"shir" also finds "shirt".', 'keyideas-universal-filter-search' ) ); ?>
			</div>
			<?php
?>
		</div>

		<div class="kufs-editor-tab-panel" data-kufs-search-editor-panel="suggestions">
			<div class="kufs-summary-panel kufs-filter-set-meta">
				<h3 class="kufs-settings-subheading"><?php esc_html_e( 'Recent searches', 'keyideas-universal-filter-search' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Shown when the shopper clicks the empty search box. Saved only in the shopper\'s own browser.', 'keyideas-universal-filter-search' ); ?></p>
				<?php $kufs_toggle( 'show_recent', ! empty( $kufs_config['showRecent'] ), __( 'Show the shopper\'s recent searches', 'keyideas-universal-filter-search' ) ); ?>
				<div class="kufs-filter-set-grid">
					<label class="kufs-field">
						<span><?php esc_html_e( 'Recent searches to show', 'keyideas-universal-filter-search' ); ?></span>
						<input type="number" name="recent_limit" value="<?php echo esc_attr( (string) $kufs_config['recentLimit'] ); ?>" min="1" max="10" step="1" />
					</label>
				</div>
			</div>
			<?php
?>
		</div>

		<?php
?>

		<div class="kufs-editor-tab-panel" data-kufs-search-editor-panel="display">
			<div class="kufs-summary-panel kufs-filter-set-meta">
				<h3 class="kufs-settings-subheading"><?php esc_html_e( 'Search box', 'keyideas-universal-filter-search' ); ?></h3>
				<div class="kufs-filter-set-grid">
					<?php $kufs_select( 'layout', __( 'Layout', 'keyideas-universal-filter-search' ), $kufs_options['layout'], $kufs_config['layout'] ); ?>
					<label class="kufs-field">
						<span><?php esc_html_e( 'Products in the dropdown', 'keyideas-universal-filter-search' ); ?></span>
						<input type="number" name="max_results" value="<?php echo esc_attr( (string) $kufs_config['maxResults'] ); ?>" min="1" max="<?php echo esc_attr( (string) $kufs_options['maxResultsLimit'] ); ?>" step="1" />
					</label>
				</div>
			</div>
			<div class="kufs-summary-panel kufs-filter-set-meta">
				<h3 class="kufs-settings-subheading"><?php esc_html_e( 'Show in the dropdown', 'keyideas-universal-filter-search' ); ?></h3>
				<div class="kufs-search-form-editor__checks">
					<label class="kufs-toggle-row"><input type="checkbox" name="show_image" value="1" <?php checked( ! empty( $kufs_config['showImage'] ) ); ?> /><span><?php esc_html_e( 'Product image', 'keyideas-universal-filter-search' ); ?></span></label>
					<label class="kufs-toggle-row"><input type="checkbox" name="show_price" value="1" <?php checked( ! empty( $kufs_config['showPrice'] ) ); ?> /><span><?php esc_html_e( 'Price', 'keyideas-universal-filter-search' ); ?></span></label>
					<?php
?>
					<label class="kufs-toggle-row"><input type="checkbox" name="highlight" value="1" <?php checked( ! empty( $kufs_config['highlight'] ) ); ?> /><span><?php esc_html_e( 'Highlight matched words', 'keyideas-universal-filter-search' ); ?></span></label>
					<label class="kufs-toggle-row"><input type="checkbox" name="view_all" value="1" <?php checked( ! empty( $kufs_config['viewAll'] ) ); ?> /><span><?php esc_html_e( '"View all results" link', 'keyideas-universal-filter-search' ); ?></span></label>
				</div>
			</div>
		</div>

		<div class="kufs-editor-tab-panel" data-kufs-search-editor-panel="results">
			<div class="kufs-summary-panel kufs-filter-set-meta">
				<h3 class="kufs-settings-subheading"><?php esc_html_e( 'Results page', 'keyideas-universal-filter-search' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Where the shopper goes after pressing Enter or "View all results".', 'keyideas-universal-filter-search' ); ?></p>
				<div class="kufs-filter-set-grid">
					<?php $kufs_select( 'results_target', __( 'Open results on', 'keyideas-universal-filter-search' ), $kufs_options['resultsTarget'], $kufs_config['resultsTarget'] ); ?>
					<label class="kufs-field">
						<span><?php esc_html_e( 'Results heading', 'keyideas-universal-filter-search' ); ?></span>
						<input type="text" name="results_heading" value="<?php echo esc_attr( $kufs_config['resultsHeading'] ); ?>" maxlength="190" />
					</label>
					<label class="kufs-field">
						<span><?php esc_html_e( 'No-results message', 'keyideas-universal-filter-search' ); ?></span>
						<input type="text" name="no_results_message" value="<?php echo esc_attr( $kufs_config['noResultsMessage'] ); ?>" maxlength="190" />
					</label>
					<?php
?>
				</div>
				<p class="description"><?php esc_html_e( '{term} is replaced with what the shopper searched for.', 'keyideas-universal-filter-search' ); ?></p>
			</div>
		</div>
	</div>

	<aside class="kufs-overview-card kufs-search-preview" data-kufs-search-preview data-shop-url="<?php echo esc_url( $args['shop_url'] ); ?>" data-search-url="<?php echo esc_url( $args['search_url'] ); ?>">
		<div class="kufs-overview-card__header">
			<div>
				<h2 class="kufs-card-title"><?php esc_html_e( 'Live preview', 'keyideas-universal-filter-search' ); ?></h2>
				<p class="kufs-card-description"><?php esc_html_e( 'Type in the search bar to try it. Sample products, updated as you change settings.', 'keyideas-universal-filter-search' ); ?></p>
			</div>
			<div class="kufs-search-preview__devices" role="group" aria-label="<?php esc_attr_e( 'Preview size', 'keyideas-universal-filter-search' ); ?>">
				<button type="button" class="is-active" aria-pressed="true" aria-label="<?php esc_attr_e( 'Desktop preview', 'keyideas-universal-filter-search' ); ?>" title="<?php esc_attr_e( 'Desktop', 'keyideas-universal-filter-search' ); ?>" data-kufs-preview-device="desktop">
					<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="4" width="18" height="12" rx="1.5" /><path d="M8 20h8M12 16v4" /></svg>
				</button>
				<button type="button" aria-pressed="false" aria-label="<?php esc_attr_e( 'Mobile preview', 'keyideas-universal-filter-search' ); ?>" title="<?php esc_attr_e( 'Mobile', 'keyideas-universal-filter-search' ); ?>" data-kufs-preview-device="mobile">
					<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="7" y="2.5" width="10" height="19" rx="2" /><path d="M11 18.5h2" /></svg>
				</button>
			</div>
		</div>
		<div class="kufs-search-preview__stage" data-kufs-preview-stage>
			<div class="kufs-search-preview__frame" data-kufs-preview-frame aria-live="polite"></div>
		</div>
		<div class="kufs-search-preview__url">
			<span><?php esc_html_e( 'Enter or "View all" opens', 'keyideas-universal-filter-search' ); ?></span>
			<code data-kufs-preview-url></code>
		</div>
	</aside>
	</div>

	<div class="kufs-filter-sets-form-actions">
		<a class="kufs-btn-secondary" href="<?php echo esc_url( $args['list_url'] ); ?>" data-kufs-smart-search-nav><?php esc_html_e( 'Back to search forms', 'keyideas-universal-filter-search' ); ?></a>
		<button type="submit" class="kufs-btn-primary"><?php esc_html_e( 'Save search form', 'keyideas-universal-filter-search' ); ?></button>
	</div>
</form>
