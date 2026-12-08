<?php
/**
 * Smart Search page shell: heading, tab navigation and the current tab's panel.
 *
 * @package KeyideasUniversalFilterSearch
 *
 * @var array<string, mixed> $args {
 *     @type array<string, array<string, string>> $tabs        Available tabs keyed by slug (label, title, description).
 *     @type string                               $current_tab Active tab slug.
 *     @type string                               $page_url    Smart Search admin URL without a tab.
 *     @type bool                                 $is_enabled  Whether Smart Search is switched on for the site.
 *     @type array<string, string>                $notice      Notice after a list action (type, message), or empty.
 *     @type array<int, array<string, mixed>>     $forms       Search form rows for the list (Search forms tab only).
 *     @type string                               $action_url  admin-post.php URL for list actions.
 *     @type array<string, mixed>                 $rules_view  Synonyms and rules tab arguments, when that tab is shown.
 *     @type bool                                 $is_pro      Guide tab only: whether every setting is available.
 *     @type array<string, mixed>                 $settings    Saved settings (Performance tab only).
 *     @type array<string, mixed>                 $index       Search index status for the Performance tab, or empty.
 * }
 */

defined( 'ABSPATH' ) || exit;

$kufs_current = $args['tabs'][ $args['current_tab'] ];
?>
<div class="kufs-page-heading">
	<div>
		<h1><?php esc_html_e( 'Smart Search', 'keyideas-universal-filter-search' ); ?></h1>
		<p><?php esc_html_e( 'Add live product search to your store. Each search form has its own shortcode and settings.', 'keyideas-universal-filter-search' ); ?></p>
	</div>
	<div class="kufs-smart-search-switch" data-kufs-smart-search-switch-wrap>
		<span class="kufs-smart-search-switch__title" id="kufs-smart-search-switch-title"><?php esc_html_e( 'Smart Search', 'keyideas-universal-filter-search' ); ?></span>
		<button
			type="button"
			class="kufs-status-switch<?php echo $args['is_enabled'] ? ' is-active' : ''; ?>"
			role="switch"
			aria-checked="<?php echo $args['is_enabled'] ? 'true' : 'false'; ?>"
			aria-labelledby="kufs-smart-search-switch-title"
			data-kufs-smart-search-switch
		>
			<span class="kufs-status-switch__track" aria-hidden="true"><span></span></span>
			<span class="kufs-status-switch__label" data-kufs-smart-search-switch-label><?php echo $args['is_enabled'] ? esc_html__( 'On', 'keyideas-universal-filter-search' ) : esc_html__( 'Off', 'keyideas-universal-filter-search' ); ?></span>
		</button>
	</div>
</div>

<div class="kufs-smart-search-off-notice<?php echo $args['is_enabled'] ? ' is-hidden' : ''; ?>" data-kufs-smart-search-off-notice>
	<?php esc_html_e( 'Smart Search is off. Search boxes are hidden on your site. Your search forms and settings are kept.', 'keyideas-universal-filter-search' ); ?>
</div>

<div
	class="kufs-ajax-notice<?php echo empty( $args['notice'] ) ? ' is-hidden' : ''; ?><?php echo ! empty( $args['notice'] ) && 'error' === $args['notice']['type'] ? ' is-error' : ''; ?>"
	data-kufs-ajax-notice
	role="status"
	aria-live="polite"
><?php echo ! empty( $args['notice'] ) ? esc_html( $args['notice']['message'] ) : ''; ?></div>

<div class="kufs-editor-tabset">
	<nav class="kufs-editor-tabs" aria-label="<?php esc_attr_e( 'Smart Search sections', 'keyideas-universal-filter-search' ); ?>">
		<?php foreach ( $args['tabs'] as $kufs_tab_slug => $kufs_tab ) : ?>
			<a
				href="<?php echo esc_url( add_query_arg( 'tab', $kufs_tab_slug, $args['page_url'] ) ); ?>"
				class="<?php echo $kufs_tab_slug === $args['current_tab'] ? 'is-active' : ''; ?>"
				<?php echo $kufs_tab_slug === $args['current_tab'] ? 'aria-current="page"' : ''; ?>
				data-kufs-smart-search-nav
			><?php echo esc_html( $kufs_tab['label'] ); ?></a>
		<?php endforeach; ?>
	</nav>

	<div class="kufs-editor-tab-panel is-active" data-kufs-smart-search-tab="<?php echo esc_attr( $args['current_tab'] ); ?>">
		<?php if ( 'forms' === $args['current_tab'] ) : ?>
			<?php kufs_render_admin_template( 'admin-settings/smart-search/forms-list', $args ); ?>
		<?php elseif ( 'performance' === $args['current_tab'] ) : ?>
			<?php kufs_render_admin_template( 'admin-settings/smart-search/performance', $args ); ?>
		<?php
?>
		<?php else : ?>
			<div class="kufs-empty-state">
				<span class="dashicons dashicons-search" aria-hidden="true"></span>
				<h3 class="kufs-card-title"><?php echo esc_html( $kufs_current['title'] ); ?></h3>
				<p class="kufs-card-description"><?php echo esc_html( $kufs_current['description'] ); ?></p>
			</div>
		<?php endif; ?>
	</div>
</div>
