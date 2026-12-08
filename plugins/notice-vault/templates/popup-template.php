<?php
/**
 * Notice Popup Template
 *
 * @package Notice_Vault
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Set by Notice_Popup::render_popup() before this file is included.
$notice_vault_popup_style = isset( $notice_vault_popup_style ) ? (string) $notice_vault_popup_style : 'slide-right';
?>

<div id="notice-vault-popup-overlay" class="notice-vault-popup-overlay" style="display: none;" role="presentation">
	<div id="notice-vault-popup" class="notice-vault-popup notice-vault-popup-<?php echo esc_attr( $notice_vault_popup_style ); ?>" role="dialog" aria-modal="true" aria-labelledby="notice-vault-popup-title" tabindex="-1">

		<!-- Header -->
		<div class="notice-vault-popup-header">
			<h2 class="notice-vault-popup-title" id="notice-vault-popup-title">
				<img class="notice-vault-popup-logo"
					src="<?php echo esc_url( NOTICE_VAULT_PLUGIN_URL . 'assets/img/notice-vault-icon.png' ); ?>"
					alt=""
					width="22"
					height="22" />
				<?php esc_html_e( 'Notices', 'notice-vault' ); ?>
				<span class="notice-vault-notice-count-badge" aria-live="polite" aria-atomic="true">0</span>
			</h2>
			<div class="notice-vault-header-actions">
				<a href="<?php echo esc_url( menu_page_url( \Notice_Vault\Admin\Settings_Page::PAGE_SLUG, false ) ); ?>"
					class="notice-vault-icon-btn notice-vault-settings-link-btn"
					aria-label="<?php esc_attr_e( 'Open settings', 'notice-vault' ); ?>"
					title="<?php esc_attr_e( 'Open settings', 'notice-vault' ); ?>">
					<span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>
				</a>
				<button type="button" class="notice-vault-icon-btn notice-vault-close-popup"
					aria-label="<?php esc_attr_e( 'Close', 'notice-vault' ); ?>"
					title="<?php esc_attr_e( 'Close', 'notice-vault' ); ?>">
					<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
				</button>
			</div>
		</div>

		<!-- Toolbar -->
		<div class="notice-vault-popup-toolbar">

			<!-- State tabs -->
			<div class="notice-vault-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Filter by read state', 'notice-vault' ); ?>">
				<button type="button" class="notice-vault-tab is-active" role="tab" aria-selected="true" data-state="unread"><?php esc_html_e( 'Unread', 'notice-vault' ); ?></button>
				<button type="button" class="notice-vault-tab" role="tab" aria-selected="false" data-state="all"><?php esc_html_e( 'All', 'notice-vault' ); ?></button>
			</div>

			<!-- Type filter chips + bulk actions -->
			<div class="notice-vault-chips" role="radiogroup" aria-label="<?php esc_attr_e( 'Filter by type', 'notice-vault' ); ?>">
				<button type="button" class="notice-vault-chip is-active" role="radio" aria-checked="true" data-value="all"><?php esc_html_e( 'All types', 'notice-vault' ); ?></button>
				<?php
				foreach ( \Notice_Vault\Notices\Notice_Classifier::get_types() as $notice_vault_type_key => $notice_vault_type_label ) {
					printf(
						'<button type="button" class="notice-vault-chip" role="radio" aria-checked="false" data-value="%1$s"><span class="notice-vault-chip__dot" aria-hidden="true"></span>%2$s</button>',
						esc_attr( $notice_vault_type_key ),
						esc_html( $notice_vault_type_label )
					);
				}
				?>
			</div>

			<div class="notice-vault-bulk">
				<button type="button" class="notice-vault-btn" id="notice-vault-mark-all-read">
					<?php esc_html_e( 'Mark all read', 'notice-vault' ); ?>
				</button>
				<button type="button" class="notice-vault-btn" id="notice-vault-clear-all">
					<?php esc_html_e( 'Clear all', 'notice-vault' ); ?>
				</button>
			</div>

			<!-- Legacy controls kept hidden so popup.js logic stays intact -->
			<select id="notice-vault-filter-type" class="screen-reader-text" tabindex="-1" aria-hidden="true">
				<option value="all">All</option>
				<?php foreach ( \Notice_Vault\Notices\Notice_Classifier::get_types() as $notice_vault_legacy_type_key => $notice_vault_legacy_type_label ) : ?>
					<option value="<?php echo esc_attr( $notice_vault_legacy_type_key ); ?>"><?php echo esc_html( $notice_vault_legacy_type_label ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text">
				<input type="checkbox" id="notice-vault-show-read" tabindex="-1" />
				<?php esc_html_e( 'Show read', 'notice-vault' ); ?>
			</label>
		</div>

		<!-- Content -->
		<div class="notice-vault-popup-content">
			<div class="notice-vault-loading" style="display: none;" aria-live="polite">
				<div class="notice-vault-skeleton">
					<div class="notice-vault-skeleton__line is-short"></div>
					<div class="notice-vault-skeleton__line is-long"></div>
					<div class="notice-vault-skeleton__line is-medium"></div>
				</div>
				<div class="notice-vault-skeleton">
					<div class="notice-vault-skeleton__line is-short"></div>
					<div class="notice-vault-skeleton__line is-medium"></div>
				</div>
				<div class="notice-vault-skeleton">
					<div class="notice-vault-skeleton__line is-short"></div>
					<div class="notice-vault-skeleton__line is-long"></div>
				</div>
			</div>

			<div class="notice-vault-notices-list" id="notice-vault-notices-list">
				<!-- Notices will be loaded here via AJAX -->
			</div>

			<div class="notice-vault-load-more-wrap" id="notice-vault-load-more-wrap" style="display: none;">
				<button type="button"
					class="notice-vault-btn notice-vault-load-more"
					id="notice-vault-load-more">
					<?php esc_html_e( 'Load more', 'notice-vault' ); ?>
				</button>
			</div>

			<div class="notice-vault-empty-state" style="display: none;">
				<svg class="notice-vault-empty-state__art" viewBox="0 0 80 80" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
					<rect x="14" y="20" width="52" height="44" rx="6" stroke="currentColor" stroke-width="2.5"/>
					<rect x="22" y="28" width="36" height="28" rx="3" fill="currentColor" opacity="0.08"/>
					<circle cx="40" cy="42" r="8" stroke="currentColor" stroke-width="2.5" fill="none"/>
					<circle cx="40" cy="42" r="3" fill="currentColor"/>
					<path d="M28 20 V14 a12 12 0 0 1 24 0 V20" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/>
				</svg>
				<h3 class="notice-vault-empty-state__title"><?php esc_html_e( 'All caught up', 'notice-vault' ); ?></h3>
				<p class="notice-vault-empty-state__body"><?php esc_html_e( 'New admin notices will appear here as they fire.', 'notice-vault' ); ?></p>
			</div>
		</div>

		<!-- Toast Container -->
		<div id="notice-vault-toast-container" class="notice-vault-toast-container" aria-live="polite" aria-atomic="true"></div>

		<!-- Confirm Modal -->
		<div class="notice-vault-confirm-modal" id="notice-vault-confirm-modal" style="display: none;" role="alertdialog" aria-modal="true" aria-labelledby="notice-vault-confirm-title" aria-describedby="notice-vault-confirm-message">
			<div class="notice-vault-confirm-content">
				<div class="notice-vault-confirm-icon" aria-hidden="true">
					<span class="dashicons dashicons-warning"></span>
				</div>
				<h3 id="notice-vault-confirm-title"><?php esc_html_e( 'Clear all notices?', 'notice-vault' ); ?></h3>
				<p id="notice-vault-confirm-message"><?php esc_html_e( 'This will permanently remove every captured notice from this vault. This action cannot be undone.', 'notice-vault' ); ?></p>
				<div class="notice-vault-confirm-actions">
					<button type="button" class="notice-vault-btn"
						id="notice-vault-confirm-cancel"><?php esc_html_e( 'Cancel', 'notice-vault' ); ?></button>
					<button type="button" class="notice-vault-btn notice-vault-btn-danger"
						id="notice-vault-confirm-yes"><?php esc_html_e( 'Clear all', 'notice-vault' ); ?></button>
				</div>
			</div>
		</div>

	</div>
</div>
