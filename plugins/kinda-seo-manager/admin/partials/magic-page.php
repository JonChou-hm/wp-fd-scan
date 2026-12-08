<?php
/**
 * Advanced Magic Integration & Page Optimizer Page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $wpdb;
$table_name = Kinda_SEO_Manager_Admin::get_table_name();
// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table_name is derived from $wpdb->prefix, not user input.
$results    = $wpdb->get_results( "SELECT * FROM $table_name ORDER BY created_at DESC" );

// Load options
$blog_ideas = get_option( 'kinda_seo_blog_ideas', array() );
$new_pages  = get_option( 'kinda_seo_new_pages', array() );
$config     = get_option( 'kinda_seo_config_settings', array() );
$api_token  = isset( $config['token'] ) ? esc_attr( $config['token'] ) : '';

$image_alt_pages         = array();
$other_suggestions_pages = array();

if ( is_array( $results ) ) {
	foreach ( $results as $row ) {
		$pd       = json_decode( $row->page_data, true );
		if ( ! is_array( $pd ) ) {
			$pd = array();
		}
		$headings = isset( $pd['headings'] ) ? $pd['headings'] : array();
		$alts     = isset( $pd['image_alt_tags'] ) ? $pd['image_alt_tags'] : '';
		$faqs     = isset( $pd['faqs'] ) ? $pd['faqs'] : array();
		$links    = isset( $pd['internal_linking'] ) ? $pd['internal_linking'] : array();
		$suggs    = isset( $pd['content_suggestions'] ) ? $pd['content_suggestions'] : '';

		$has_headings = ! empty( $headings['h1'] ) || ! empty( $headings['h2'] );
		$has_alts     = ! empty( $alts );
		$has_faqs     = ! empty( $faqs ) && is_array( $faqs ) && count( $faqs ) > 0;
		$has_links    = ! empty( $links ) && is_array( $links ) && count( $links ) > 0;
		$has_suggs    = ! empty( $suggs );

		// Separate Image Alt items
		$img_items    = Kinda_SEO_Manager_Admin::extract_image_alts( $row, $pd );
		$tips         = isset( $pd['tips'] ) ? $pd['tips'] : ( isset( $pd['image_optimization_tips'] ) ? $pd['image_optimization_tips'] : ( isset( $pd['image_alt_tags'] ) && is_string( $pd['image_alt_tags'] ) ? $pd['image_alt_tags'] : '' ) );
		$total_images = isset( $pd['total_images'] ) ? intval( $pd['total_images'] ) : count( $img_items );
		$missing_alt  = isset( $pd['missing_alt'] ) ? intval( $pd['missing_alt'] ) : count( array_filter( $img_items, function( $i ) { return ! empty( $i['is_missing'] ); } ) );

		if ( ! empty( $img_items ) || ! empty( $tips ) || $total_images > 0 ) {
			$image_alt_pages[] = array(
				'row_id'       => $row->id,
				'title'        => $row->title ? $row->title : parse_url( $row->url, PHP_URL_PATH ),
				'url'          => $row->url,
				'is_applied'   => $row->is_applied,
				'total_images' => $total_images,
				'missing_alt'  => $missing_alt,
				'tips'         => $tips,
				'items'        => $img_items,
				'raw_alts'     => is_string( $alts ) ? $alts : wp_json_encode( $alts ),
			);
		}

		// Other suggestions
		if ( $has_headings || $has_faqs || $has_links || $has_suggs ) {
			$other_suggestions_pages[] = array(
				'id'           => $row->id,
				'title'        => $row->title ? $row->title : parse_url( $row->url, PHP_URL_PATH ),
				'url'          => $row->url,
				'is_applied'   => $row->is_applied,
				'headings'     => $headings,
				'faqs'         => $faqs,
				'links'        => $links,
				'suggs'        => $suggs,
				'has_headings' => $has_headings,
				'has_faqs'     => $has_faqs,
				'has_links'    => $has_links,
				'has_suggs'    => $has_suggs,
			);
		}
	}
}

$image_alts_count        = count( $image_alt_pages );
$other_suggestions_count = count( $other_suggestions_pages );
?>
<div class="wrap ks-page ks-magic kinda-seo-dashboard-wrap">

	<!-- Header Bar -->
	<div class="ks-header kinda-seo-header">
		<div>
			<h1 class="ks-header__title">
				<span class="dashicons dashicons-admin-links"></span>
				<?php esc_html_e( 'Kinda SEO Manager', 'kinda-seo-manager' ); ?>
			</h1>
			<p class="ks-header__sub"><?php esc_html_e( 'Optimize page metadata, image alt tags, headings, FAQs, internal linking, and content ideas live.', 'kinda-seo-manager' ); ?></p>
		</div>
		<div class="ks-row ks-row--8">
			<span class="ks-pill ks-pill--ok" style="padding: 6px 14px; font-size: 12px; font-weight: 600; gap: 6px;">
				<span class="dashicons dashicons-cloud-saved" style="font-size: 15px; width: 15px; height: 15px;"></span>
				<?php esc_html_e( 'Auto-Synced with SEO API', 'kinda-seo-manager' ); ?>
			</span>
		</div>
	</div>

	<?php
	// Dynamic Server Notice / Toast Message Data
	$ks_toast_message = '';
	$ks_toast_type    = 'info';

	if ( isset( $_GET['success'] ) ) {
		$success_action = sanitize_key( wp_unslash( $_GET['success'] ) );
		$ks_toast_type  = 'success';
		if ( 'meta_generated' === $success_action ) {
			$inserted = isset( $_GET['inserted'] ) ? intval( $_GET['inserted'] ) : 0;
			$updated  = isset( $_GET['updated'] ) ? intval( $_GET['updated'] ) : 0;
			$ks_toast_message = sprintf( esc_html__( 'Data synced successfully! Imported %d new records, updated %d records.', 'kinda-seo-manager' ), $inserted, $updated );
		} elseif ( 'meta_applied' === $success_action ) {
			$ks_toast_message = esc_html__( 'SEO tags and schemas applied successfully to the page!', 'kinda-seo-manager' );
		} elseif ( 'meta_removed' === $success_action ) {
			$ks_toast_message = esc_html__( 'SEO overrides rolled back successfully.', 'kinda-seo-manager' );
		} elseif ( 'post_created' === $success_action ) {
			$ks_toast_message = esc_html__( 'Content created successfully in WordPress!', 'kinda-seo-manager' );
		} elseif ( 'image_alt_updated' === $success_action ) {
			$ks_toast_message = esc_html__( 'Image ALT tag updated and saved successfully!', 'kinda-seo-manager' );
		}
	} elseif ( isset( $_GET['error'] ) ) {
		$error_code    = sanitize_key( wp_unslash( $_GET['error'] ) );
		$ks_toast_type = ( 'empty_data' === $error_code ) ? 'warning' : 'error';
		if ( 'token_missing' === $error_code ) {
			$ks_toast_message = esc_html__( 'Error: Please configure your API Access Token under Configuration first.', 'kinda-seo-manager' );
		} elseif ( 'empty_data' === $error_code ) {
			$ks_toast_message = esc_html__( 'No data returned from the API.', 'kinda-seo-manager' );
		} elseif ( 'post_not_found' === $error_code ) {
			$ks_toast_message = esc_html__( 'Error: Matching WordPress page or post not found for this URL slug.', 'kinda-seo-manager' );
		} elseif ( 'row_not_found' === $error_code ) {
			$ks_toast_message = esc_html__( 'Error: Record not found in database.', 'kinda-seo-manager' );
		} elseif ( 'creation_failed' === $error_code ) {
			$ks_toast_message = esc_html__( 'Error: Failed to create new content in WordPress.', 'kinda-seo-manager' );
		} elseif ( 'api_error' === $error_code ) {
			$msg = isset( $_GET['message'] ) ? sanitize_text_field( wp_unslash( $_GET['message'] ) ) : '';
			$ks_toast_message = sprintf( esc_html__( 'API Connection Error: %s', 'kinda-seo-manager' ), esc_html( $msg ) );
		}
	}
	?>

	<!-- Floating Toast Notification Container -->
	<div id="kinda-seo-toast-container" class="ks-toast-container" aria-live="polite" <?php if ( ! empty( $ks_toast_message ) ) : ?>data-init-msg="<?php echo esc_attr( $ks_toast_message ); ?>" data-init-type="<?php echo esc_attr( $ks_toast_type ); ?>"<?php endif; ?>></div>

	<!-- Navigation Tabs -->
	<div class="kinda-seo-tabs-nav">
		<button type="button" onclick="kindaSeoSwitchTab('optimizer-tab')" class="kinda-seo-tab-btn active">
			<span class="dashicons dashicons-admin-links"></span>
			<span><?php esc_html_e( 'Page-level Optimizer', 'kinda-seo-manager' ); ?></span>
			<?php if ( ! empty( $results ) ) : ?>
				<span class="ks-tab-badge"><?php echo count( $results ); ?></span>
			<?php endif; ?>
		</button>
		<button type="button" onclick="kindaSeoSwitchTab('blog-ideas-tab')" class="kinda-seo-tab-btn">
			<span class="dashicons dashicons-welcome-write-blog"></span>
			<span><?php esc_html_e( 'Blog Cluster Ideas', 'kinda-seo-manager' ); ?></span>
			<span class="ks-tab-badge"><?php echo count( $blog_ideas ); ?></span>
		</button>
		<button type="button" onclick="kindaSeoSwitchTab('new-pages-tab')" class="kinda-seo-tab-btn">
			<span class="dashicons dashicons-admin-page"></span>
			<span><?php esc_html_e( 'New Page Suggestions', 'kinda-seo-manager' ); ?></span>
			<span class="ks-tab-badge"><?php echo count( $new_pages ); ?></span>
		</button>
		<button type="button" onclick="kindaSeoSwitchTab('image-alts-tab')" class="kinda-seo-tab-btn">
			<span class="dashicons dashicons-format-image"></span>
			<span><?php esc_html_e( 'Image Alt Optimizer', 'kinda-seo-manager' ); ?></span>
			<span class="ks-tab-badge"><?php echo intval( $image_alts_count ); ?></span>
		</button>
		<button type="button" onclick="kindaSeoSwitchTab('suggestions-tab')" class="kinda-seo-tab-btn">
			<span class="dashicons dashicons-lightbulb"></span>
			<span><?php esc_html_e( 'Other Suggestions', 'kinda-seo-manager' ); ?></span>
			<span class="ks-tab-badge"><?php echo intval( $other_suggestions_count ); ?></span>
		</button>
	</div>

	<!-- Tab Panels -->
	<div class="kinda-seo-tab-panels">

		<!-- TAB 1: PAGE-LEVEL OPTIMIZER -->
		<div id="optimizer-tab" class="kinda-seo-tab-content active">
			<div class="ks-split">

				<!-- Left Column: Pages List -->
				<div class="ks-panel ks-panel--list">
					<h3 class="ks-panel__title"><?php esc_html_e( 'Optimize Pages', 'kinda-seo-manager' ); ?></h3>

					<input type="text" id="page-search" class="ks-input ks-search" onkeyup="filterPagesList()" placeholder="<?php esc_attr_e( 'Search pages...', 'kinda-seo-manager' ); ?>" />

					<div class="ks-list" id="pages-list-container">
						<?php if ( empty( $results ) ) : ?>
							<div class="ks-empty-box" style="margin: 20px 0; padding: 30px 15px;">
								<span class="dashicons dashicons-admin-links" style="font-size: 32px; width: 32px; height: 32px;"></span>
								<p style="font-size: 12px;"><?php esc_html_e( 'No page records found. Recommendations will automatically appear here when available.', 'kinda-seo-manager' ); ?></p>
							</div>
						<?php else : ?>
							<?php foreach ( $results as $index => $row ) : 
								$pd = json_decode( $row->page_data, true );
								if ( ! is_array( $pd ) ) {
									$pd = array();
								}
								$h1                  = isset( $pd['headings']['h1'] ) ? $pd['headings']['h1'] : '';
								$h2                  = isset( $pd['headings']['h2'] ) ? ( is_array( $pd['headings']['h2'] ) ? implode( ', ', $pd['headings']['h2'] ) : $pd['headings']['h2'] ) : '';
								$meta_keywords       = isset( $pd['meta_keywords'] ) ? $pd['meta_keywords'] : '';
								$robots              = isset( $pd['robots'] ) ? $pd['robots'] : '';
								$og_title            = isset( $pd['og_title'] ) ? $pd['og_title'] : '';
								$og_desc             = isset( $pd['og_description'] ) ? $pd['og_description'] : '';
								$og_image            = isset( $pd['og_image'] ) ? $pd['og_image'] : '';
								$og_url              = isset( $pd['og_url'] ) ? $pd['og_url'] : '';
								$og_type             = isset( $pd['og_type'] ) ? $pd['og_type'] : '';
								$og_site_name        = isset( $pd['og_site_name'] ) ? $pd['og_site_name'] : '';
								$tw_card             = isset( $pd['twitter_card'] ) ? $pd['twitter_card'] : '';
								$tw_title            = isset( $pd['twitter_title'] ) ? $pd['twitter_title'] : '';
								$tw_desc             = isset( $pd['twitter_description'] ) ? $pd['twitter_description'] : '';
								$tw_image            = isset( $pd['twitter_image'] ) ? $pd['twitter_image'] : '';
								$tw_url              = isset( $pd['twitter_url'] ) ? $pd['twitter_url'] : '';
								$author              = isset( $pd['author'] ) ? $pd['author'] : '';
								$publisher           = isset( $pd['publisher'] ) ? $pd['publisher'] : '';
								$language            = isset( $pd['language'] ) ? $pd['language'] : '';
								$alternate_languages = isset( $pd['alternate_languages'] ) && is_array( $pd['alternate_languages'] ) ? implode( ', ', $pd['alternate_languages'] ) : '';
								$schema_markup       = isset( $pd['schema_markup'] ) ? $pd['schema_markup'] : '';
								$image_alt_tags      = isset( $pd['image_alt_tags'] ) ? ( is_string( $pd['image_alt_tags'] ) ? $pd['image_alt_tags'] : wp_json_encode( $pd['image_alt_tags'] ) ) : '';
								$content_suggestions = isset( $pd['content_suggestions'] ) ? $pd['content_suggestions'] : '';
								$faqs_json           = isset( $pd['faqs'] ) ? wp_json_encode( $pd['faqs'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE ) : '[]';
								$links_json          = isset( $pd['internal_linking'] ) ? wp_json_encode( $pd['internal_linking'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE ) : '[]';
							?>
								<div class="page-list-item <?php echo $index === 0 ? 'selected' : ''; ?>" 
									 onclick="kindaSeoSelectPage(this)" 
									 data-id="<?php echo esc_attr( $row->id ); ?>"
									 data-applyurl="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=' . Kinda_SEO_Manager_Admin::MENU_SLUG . '-magic&action=apply_meta&id=' . $row->id ), 'kinda_seo_apply_meta_action' ) ); ?>"
									 data-url="<?php echo esc_url( $row->url ); ?>"
									 data-title="<?php echo esc_attr( $row->title ); ?>"
									 data-desc="<?php echo esc_attr( $row->description ); ?>"
									 data-h1="<?php echo esc_attr( $h1 ); ?>"
									 data-h2="<?php echo esc_attr( $h2 ); ?>"
									 data-keywords="<?php echo esc_attr( $meta_keywords ); ?>"
									 data-robots="<?php echo esc_attr( $robots ); ?>"
									 data-ogtitle="<?php echo esc_attr( $og_title ); ?>"
									 data-ogdesc="<?php echo esc_attr( $og_desc ); ?>"
									 data-ogimage="<?php echo esc_url( $og_image ); ?>"
									 data-ogurl="<?php echo esc_url( $og_url ); ?>"
									 data-ogtype="<?php echo esc_attr( $og_type ); ?>"
									 data-ogsitename="<?php echo esc_attr( $og_site_name ); ?>"
									 data-twcard="<?php echo esc_attr( $tw_card ); ?>"
									 data-twtitle="<?php echo esc_attr( $tw_title ); ?>"
									 data-twdesc="<?php echo esc_attr( $tw_desc ); ?>"
									 data-twimage="<?php echo esc_url( $tw_image ); ?>"
									 data-twurl="<?php echo esc_url( $tw_url ); ?>"
									 data-author="<?php echo esc_attr( $author ); ?>"
									 data-publisher="<?php echo esc_attr( $publisher ); ?>"
									 data-language="<?php echo esc_attr( $language ); ?>"
									 data-alternates="<?php echo esc_attr( $alternate_languages ); ?>"
									 data-schema="<?php echo esc_attr( $schema_markup ); ?>"
									 data-alt_tags="<?php echo esc_attr( $image_alt_tags ); ?>"
									 data-suggestions="<?php echo esc_attr( $content_suggestions ); ?>"
									 data-faqs='<?php echo esc_attr( $faqs_json ); ?>'
									 data-links='<?php echo esc_attr( $links_json ); ?>'
									 data-applied="<?php echo esc_attr( $row->is_applied ); ?>"
									 data-cancelurl="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=' . Kinda_SEO_Manager_Admin::MENU_SLUG . '-magic&action=rollback_meta&id=' . $row->id ), 'kinda_seo_rollback_meta_action' ) ); ?>">
								<div class="page-list-item__row">
									<span class="page-list-item__title">
										<?php echo esc_html( $row->title ? $row->title : parse_url( $row->url, PHP_URL_PATH ) ); ?>
									</span>
									<?php if ( '1' === $row->is_applied ) : ?>
										<span class="dashicons dashicons-yes-alt page-list-item__ok" title="<?php esc_attr_e( 'Applied', 'kinda-seo-manager' ); ?>"></span>
									<?php endif; ?>
								</div>
								<span class="page-list-item__path"><?php echo esc_html( parse_url( $row->url, PHP_URL_PATH ) ); ?></span>
							</div>
							<?php endforeach; ?>
						<?php endif; ?>
					</div>
					<div id="pages-pagination" class="ks-pagination ks-pagination--compact"></div>
				</div>

				<!-- Right Column: Workspace Details -->
				<div class="ks-panel ks-panel--detail">
					<?php if ( empty( $results ) ) : ?>
						<div class="ks-empty-box" style="margin: auto; max-width: 480px; padding: 40px 20px;">
							<span class="dashicons dashicons-rest-api"></span>
							<p><?php esc_html_e( 'No page data available. Recommendations will automatically appear here.', 'kinda-seo-manager' ); ?></p>
						</div>
					<?php else : 
						$first_row = ! empty( $results ) ? $results[0] : null;
						$f_pd = ( $first_row && ! empty( $first_row->page_data ) ) ? json_decode( $first_row->page_data, true ) : array();
						if ( ! is_array( $f_pd ) ) { $f_pd = array(); }
						$f_title      = ( $first_row && $first_row->title ) ? $first_row->title : ( $first_row ? parse_url( $first_row->url, PHP_URL_PATH ) : '' );
						$f_url        = $first_row ? $first_row->url : '';
						$f_desc       = $first_row ? $first_row->description : '';
						$f_h1         = isset( $f_pd['headings']['h1'] ) ? $f_pd['headings']['h1'] : '';
						$f_h2         = isset( $f_pd['headings']['h2'] ) ? ( is_array( $f_pd['headings']['h2'] ) ? implode( ', ', $f_pd['headings']['h2'] ) : $f_pd['headings']['h2'] ) : '';
						$f_kw         = isset( $f_pd['meta_keywords'] ) ? $f_pd['meta_keywords'] : '';
						$f_robots     = isset( $f_pd['robots'] ) ? $f_pd['robots'] : '';
						$f_og_title   = isset( $f_pd['og_title'] ) ? $f_pd['og_title'] : '';
						$f_og_desc    = isset( $f_pd['og_description'] ) ? $f_pd['og_description'] : '';
						$f_og_img     = isset( $f_pd['og_image'] ) ? $f_pd['og_image'] : '';
						$f_og_type    = isset( $f_pd['og_type'] ) ? $f_pd['og_type'] : '';
						$f_og_site    = isset( $f_pd['og_site_name'] ) ? $f_pd['og_site_name'] : '';
						$f_tw_card    = isset( $f_pd['twitter_card'] ) ? $f_pd['twitter_card'] : '';
						$f_tw_title   = isset( $f_pd['twitter_title'] ) ? $f_pd['twitter_title'] : '';
						$f_tw_desc    = isset( $f_pd['twitter_description'] ) ? $f_pd['twitter_description'] : '';
						$f_tw_img     = isset( $f_pd['twitter_image'] ) ? $f_pd['twitter_image'] : '';
						$f_lang       = isset( $f_pd['language'] ) ? $f_pd['language'] : '';
						$f_author     = isset( $f_pd['author'] ) ? $f_pd['author'] : '';
						$f_alternates = isset( $f_pd['alternate_languages'] ) && is_array( $f_pd['alternate_languages'] ) ? implode( ', ', $f_pd['alternate_languages'] ) : '';
						$f_schema     = isset( $f_pd['schema_markup'] ) ? $f_pd['schema_markup'] : '';
						$f_applied    = $first_row ? $first_row->is_applied : '0';
						$f_apply_url  = $first_row ? wp_nonce_url( admin_url( 'admin.php?page=' . Kinda_SEO_Manager_Admin::MENU_SLUG . '-magic&action=apply_meta&id=' . $first_row->id ), 'kinda_seo_apply_meta_action' ) : '#';
						$f_cancel_url = $first_row ? wp_nonce_url( admin_url( 'admin.php?page=' . Kinda_SEO_Manager_Admin::MENU_SLUG . '-magic&action=rollback_meta&id=' . $first_row->id ), 'kinda_seo_rollback_meta_action' ) : '#';
					?>
						<!-- Detail Header Bar -->
						<div class="ks-detail__bar">
							<div>
								<h4 id="detail-page-title" class="ks-detail__title"><?php echo esc_html( $f_title ? $f_title : __( 'Select page from list', 'kinda-seo-manager' ) ); ?></h4>
								<a id="detail-page-link" class="ks-detail__link" href="<?php echo esc_url( $f_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $f_url ); ?></a>
							</div>
							<div class="ks-detail__actions">
								<span id="detail-applied-badge" class="ks-applied" style="display: <?php echo $f_applied === '1' ? 'inline-flex' : 'none'; ?>;">
									<span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e( 'Applied', 'kinda-seo-manager' ); ?>
								</span>
								<a id="detail-apply-btn" href="<?php echo esc_url( $f_apply_url ); ?>" class="ks-btn ks-btn--primary ks-btn--sm" style="display: <?php echo $f_applied === '1' ? 'none' : 'inline-flex'; ?>;"><?php esc_html_e( 'Apply SEO Data', 'kinda-seo-manager' ); ?></a>
								<a id="detail-cancel-btn" href="<?php echo esc_url( $f_cancel_url ); ?>" class="ks-btn ks-btn--danger ks-btn--sm" style="display: <?php echo $f_applied === '1' ? 'inline-flex' : 'none'; ?>;"><?php esc_html_e( 'Cancel / Remove', 'kinda-seo-manager' ); ?></a>
							</div>
						</div>

						<!-- Detail Area -->
						<div class="ks-detail__body">
							<h3 class="ks-detail__heading"><?php esc_html_e( 'Meta Tags & Schema overrides', 'kinda-seo-manager' ); ?></h3>

							<table class="form-table kinda-seo-fields-table ks-fields">
								<tr>
									<th><?php esc_html_e( 'Title (ai_meta_title)', 'kinda-seo-manager' ); ?></th>
									<td><input type="text" id="field-title" class="large-text ks-input" value="<?php echo esc_attr( $f_title ); ?>" readonly /></td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'Meta Description', 'kinda-seo-manager' ); ?></th>
									<td><textarea id="field-desc" class="large-text ks-textarea" readonly rows="2"><?php echo esc_textarea( $f_desc ); ?></textarea></td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'Meta Keywords', 'kinda-seo-manager' ); ?></th>
									<td><input type="text" id="field-keywords" class="large-text ks-input" value="<?php echo esc_attr( $f_kw ); ?>" readonly /></td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'Canonical URL', 'kinda-seo-manager' ); ?></th>
									<td><input type="text" id="field-canonical" class="large-text ks-input" value="<?php echo esc_attr( $f_url ); ?>" readonly /></td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'Robots', 'kinda-seo-manager' ); ?></th>
									<td><input type="text" id="field-robots" class="large-text ks-input" value="<?php echo esc_attr( $f_robots ); ?>" readonly /></td>
								</tr>

								<!-- Social Details -->
								<tr>
									<td colspan="2" class="ks-fields__group">
										<div class="ks-fields__group-header">
											<span class="ks-group-title">
												<span class="ks-group-dot"></span>
												<?php esc_html_e( 'Open Graph (Facebook)', 'kinda-seo-manager' ); ?>
											</span>
										</div>
									</td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'og:title', 'kinda-seo-manager' ); ?></th>
									<td><input type="text" id="field-ogtitle" class="large-text ks-input" value="<?php echo esc_attr( $f_og_title ); ?>" readonly /></td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'og:description', 'kinda-seo-manager' ); ?></th>
									<td><textarea id="field-ogdesc" class="large-text ks-textarea" readonly rows="2"><?php echo esc_textarea( $f_og_desc ); ?></textarea></td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'og:image', 'kinda-seo-manager' ); ?></th>
									<td><input type="text" id="field-ogimage" class="large-text ks-input" value="<?php echo esc_attr( $f_og_img ); ?>" readonly /></td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'og:type / og:url', 'kinda-seo-manager' ); ?></th>
									<td class="ks-fields__pair">
										<input type="text" id="field-ogtype" class="ks-input ks-input--flex" value="<?php echo esc_attr( $f_og_type ); ?>" readonly />
										<input type="text" id="field-ogsitename" class="ks-input ks-input--flex" value="<?php echo esc_attr( $f_og_site ); ?>" readonly placeholder="<?php esc_attr_e( 'og:site_name', 'kinda-seo-manager' ); ?>" />
									</td>
								</tr>

								<!-- Twitter Details -->
								<tr>
									<td colspan="2" class="ks-fields__group">
										<div class="ks-fields__group-header">
											<span class="ks-group-title">
												<span class="ks-group-dot"></span>
												<?php esc_html_e( 'Twitter Card Data', 'kinda-seo-manager' ); ?>
											</span>
										</div>
									</td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'Card / Title', 'kinda-seo-manager' ); ?></th>
									<td class="ks-fields__pair">
										<input type="text" id="field-twcard" class="ks-input ks-input--w120" value="<?php echo esc_attr( $f_tw_card ); ?>" readonly />
										<input type="text" id="field-twtitle" class="ks-input ks-input--flex" value="<?php echo esc_attr( $f_tw_title ); ?>" readonly />
									</td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'twitter:description', 'kinda-seo-manager' ); ?></th>
									<td><textarea id="field-twdesc" class="large-text ks-textarea" readonly rows="2"><?php echo esc_textarea( $f_tw_desc ); ?></textarea></td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'twitter:image', 'kinda-seo-manager' ); ?></th>
									<td><input type="text" id="field-twimage" class="large-text ks-input" value="<?php echo esc_attr( $f_tw_img ); ?>" readonly /></td>
								</tr>

								<!-- Brand Identities -->
								<tr>
									<td colspan="2" class="ks-fields__group">
										<div class="ks-fields__group-header">
											<span class="ks-group-title">
												<span class="ks-group-dot"></span>
												<?php esc_html_e( 'Identities & Languages', 'kinda-seo-manager' ); ?>
											</span>
										</div>
									</td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'Language / Author', 'kinda-seo-manager' ); ?></th>
									<td class="ks-fields__pair">
										<input type="text" id="field-language" class="ks-input ks-input--flex" value="<?php echo esc_attr( $f_lang ); ?>" readonly placeholder="<?php esc_attr_e( 'language', 'kinda-seo-manager' ); ?>" />
										<input type="text" id="field-author" class="ks-input ks-input--flex" value="<?php echo esc_attr( $f_author ); ?>" readonly placeholder="<?php esc_attr_e( 'author', 'kinda-seo-manager' ); ?>" />
									</td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'Alternate Hreflangs', 'kinda-seo-manager' ); ?></th>
									<td><input type="text" id="field-alternates" class="large-text ks-input" value="<?php echo esc_attr( $f_alternates ); ?>" readonly placeholder="<?php esc_attr_e( 'Alternate languages mapping', 'kinda-seo-manager' ); ?>" /></td>
								</tr>

								<!-- Schema JSON -->
								<tr>
									<td colspan="2" class="ks-fields__group">
										<div class="ks-fields__group-header">
											<span class="ks-group-title">
												<span class="ks-group-dot"></span>
												<?php esc_html_e( 'Schema Markup (JSON-LD)', 'kinda-seo-manager' ); ?>
											</span>
											<button type="button" class="ks-btn-subtle ks-btn-subtle--sm" onclick="kindaSeoCopySchemaText(this)" title="<?php esc_attr_e( 'Copy formatted schema JSON-LD', 'kinda-seo-manager' ); ?>">
												<span class="dashicons dashicons-clipboard"></span>
												<span class="ks-copy-label"><?php esc_html_e( 'Copy Schema', 'kinda-seo-manager' ); ?></span>
											</button>
										</div>
									</td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'Structured Schema', 'kinda-seo-manager' ); ?></th>
									<td>
										<textarea id="field-schema" class="large-text ks-textarea ks-textarea--mono ks-textarea--schema" readonly rows="12" spellcheck="false" placeholder="<?php esc_attr_e( 'No Schema markup generated for this page.', 'kinda-seo-manager' ); ?>"><?php echo esc_textarea( $f_schema ); ?></textarea>
									</td>
								</tr>
							</table>
						</div>
					<?php endif; ?>
				</div>

			</div>
		</div>

		<!-- TAB 2: BLOG IDEAS -->
		<div id="blog-ideas-tab" class="kinda-seo-tab-content">
			<div class="ks-panel ks-panel--pad">
				<div class="ks-toolbar">
					<div>
						<h3 class="ks-panel__title ks-panel__title--lg"><?php esc_html_e( 'Blog Ideas (Pillar, Cluster, and Standalone)', 'kinda-seo-manager' ); ?></h3>
						<p class="ks-card__sub"><?php esc_html_e( 'Browse curated topic clusters, target keywords, and content outlines.', 'kinda-seo-manager' ); ?></p>
					</div>
					<div class="ks-toolbar__search">
						<input type="text" id="blog-ideas-search" class="ks-input" onkeyup="filterBlogIdeasList()" placeholder="<?php esc_attr_e( 'Search blog ideas by title, keyword, topic...', 'kinda-seo-manager' ); ?>" />
					</div>
				</div>

				<?php if ( empty( $blog_ideas ) ) : ?>
					<div class="ks-empty-box">
						<span class="dashicons dashicons-welcome-write-blog"></span>
						<p><?php esc_html_e( 'No blog ideas found from SEO API.', 'kinda-seo-manager' ); ?></p>
					</div>
				<?php else : ?>
					<div id="blog-ideas-container" class="ks-grid ks-grid--ideas">
						<?php foreach ( $blog_ideas as $index => $idea ) :
							$category    = isset( $idea['blog_category'] ) ? $idea['blog_category'] : 'standalone';
							$badge_class = in_array( $category, array( 'pillar', 'cluster' ), true ) ? $category : 'standalone';
							$idea_title  = isset( $idea['title'] ) ? $idea['title'] : '';
							$idea_desc   = isset( $idea['meta_description'] ) ? $idea['meta_description'] : '';
							$idea_kw     = isset( $idea['target_keyword'] ) ? $idea['target_keyword'] : '';
							$idea_topic  = isset( $idea['topic_type'] ) ? $idea['topic_type'] : '';
							$search_blob = strtolower( $idea_title . ' ' . $idea_desc . ' ' . $idea_kw . ' ' . $idea_topic . ' ' . $category );
						?>
							<div class="ks-item ks-item--col blog-idea-card" data-search="<?php echo esc_attr( $search_blob ); ?>">
								<div>
									<div class="ks-item__top">
										<div class="ks-row">
											<span class="ks-badge ks-badge--<?php echo esc_attr( $badge_class ); ?>">
												<?php echo esc_html( $category ); ?>
											</span>
											<?php if ( ! empty( $idea['blog_content'] ) ) : ?>
												<span class="ks-badge ks-badge--ok"><?php esc_html_e( 'Content Ready', 'kinda-seo-manager' ); ?></span>
											<?php else : ?>
												<span class="ks-badge ks-badge--neutral"><?php esc_html_e( 'Outline Only', 'kinda-seo-manager' ); ?></span>
											<?php endif; ?>
										</div>
										<span class="ks-topic"><?php echo esc_html( $idea_topic ); ?></span>
									</div>
									<h4 class="ks-item__title ks-item__title--mb"><?php echo esc_html( $idea_title ); ?></h4>
									<p class="ks-item__desc"><?php echo esc_html( $idea_desc ); ?></p>
								</div>
								<div class="ks-item__foot">
									<span><strong><?php esc_html_e( 'Keyword:', 'kinda-seo-manager' ); ?></strong> <?php echo esc_html( $idea_kw ); ?></span>
									<?php
									$idea_id     = isset( $idea['id'] ) ? intval( $idea['id'] ) : 0;
									$idea_slug   = isset( $idea['slug'] ) ? $idea['slug'] : '';
									$existing_wp = Kinda_SEO_Manager_Admin::get_existing_wp_post_for_item( 'blog', $idea_id, $idea_slug, $idea_title );
									if ( $existing_wp ) :
										$is_published = ( 'publish' === $existing_wp->post_status );
									?>
										<div class="ks-item__foot-actions" style="display: flex; align-items: center; gap: 8px;">
											<span class="<?php echo $is_published ? 'ks-pill ks-pill--ok' : 'ks-pill ks-pill--brand'; ?>">
												<span class="dashicons <?php echo $is_published ? 'dashicons-yes-alt' : 'dashicons-edit-page'; ?>"></span>
												<?php echo $is_published ? esc_html__( 'Published', 'kinda-seo-manager' ) : esc_html__( 'Draft in WP', 'kinda-seo-manager' ); ?>
											</span>
											<a href="<?php echo esc_url( get_edit_post_link( $existing_wp->ID, 'raw' ) ); ?>" class="ks-btn ks-btn--secondary ks-btn--xs">
												<span class="dashicons dashicons-edit"></span>
												<?php esc_html_e( 'Edit in WP', 'kinda-seo-manager' ); ?>
											</a>
										</div>
									<?php else : ?>
										<button type="button" onclick="openCreatePostModal('blog_idea', <?php echo intval( $index ); ?>)" class="ks-btn ks-btn--primary ks-btn--sm">
											<span class="dashicons dashicons-plus-alt2"></span>
											<span><?php esc_html_e( 'Create Post', 'kinda-seo-manager' ); ?></span>
										</button>
									<?php endif; ?>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
					<div id="blog-ideas-pagination" class="ks-pagination"></div>
				<?php endif; ?>
			</div>
		</div>

		<!-- TAB 3: NEW PAGES -->
		<div id="new-pages-tab" class="kinda-seo-tab-content">
			<div class="ks-panel ks-panel--pad">
				<div class="ks-toolbar">
					<div>
						<h3 class="ks-panel__title ks-panel__title--lg"><?php esc_html_e( 'Recommended New Pages', 'kinda-seo-manager' ); ?></h3>
						<p class="ks-card__sub"><?php esc_html_e( 'Discover high-opportunity new landing pages, product pages, and service silos.', 'kinda-seo-manager' ); ?></p>
					</div>
					<div class="ks-toolbar__search">
						<input type="text" id="new-pages-search" class="ks-input" onkeyup="filterNewPagesList()" placeholder="<?php esc_attr_e( 'Search suggested pages by title, URL, outline...', 'kinda-seo-manager' ); ?>" />
					</div>
				</div>

				<?php if ( empty( $new_pages ) ) : ?>
					<div class="ks-empty-box">
						<span class="dashicons dashicons-admin-page"></span>
						<p><?php esc_html_e( 'No recommended new pages found from SEO API.', 'kinda-seo-manager' ); ?></p>
					</div>
				<?php else : ?>
					<div id="new-pages-container" class="ks-np-stack">
						<?php foreach ( $new_pages as $index => $np ) :
							$np_title    = isset( $np['page_title'] ) ? $np['page_title'] : '';
							$np_url      = isset( $np['suggested_url'] ) ? $np['suggested_url'] : '';
							$np_priority = isset( $np['priority'] ) ? $np['priority'] : 'medium';
							$np_kw       = isset( $np['target_keyword'] ) ? $np['target_keyword'] : '';
							$np_type     = isset( $np['page_type'] ) ? $np['page_type'] : '';
							$np_reason   = isset( $np['reason'] ) ? $np['reason'] : '';
							$np_outline  = isset( $np['content_outline'] ) ? $np['content_outline'] : '';
							$search_blob = strtolower( $np_title . ' ' . $np_url . ' ' . $np_kw . ' ' . $np_type . ' ' . $np_reason . ' ' . ( is_array( $np_outline ) ? wp_json_encode( $np_outline ) : $np_outline ) );

							$p_lower = strtolower( $np_priority );
							$priority_cls = 'ks-np-priority--low';
							if ( 'high' === $p_lower || 'urgent' === $p_lower ) {
								$priority_cls = 'ks-np-priority--high';
							} elseif ( 'medium' === $p_lower ) {
								$priority_cls = 'ks-np-priority--medium';
							}

							$outline_items = array();
							if ( is_string( $np_outline ) ) {
								$decoded_outline = json_decode( $np_outline, true );
								if ( is_array( $decoded_outline ) ) {
									$outline_items = $decoded_outline;
								} else {
									$lines = preg_split( '/\r\n|\r|\n/', trim( $np_outline ) );
									foreach ( $lines as $l ) {
										$l = trim( $l );
										if ( ! empty( $l ) ) {
											$outline_items[] = ltrim( $l, '-*0123456789. ' );
										}
									}
								}
							} elseif ( is_array( $np_outline ) ) {
								$outline_items = $np_outline;
							}
						?>
							<div class="ks-np-card <?php echo esc_attr( 'ks-np-card--' . ( in_array( $p_lower, array( 'high', 'medium', 'low' ), true ) ? $p_lower : 'medium' ) ); ?> new-page-card" data-search="<?php echo esc_attr( $search_blob ); ?>">
								<!-- Card Header -->
								<div class="ks-np-card__top">
									<div>
										<div class="ks-np-card__badges">
											<span class="ks-np-priority <?php echo esc_attr( $priority_cls ); ?>">
												<span class="ks-group-dot" style="width: 6px; height: 6px; border-radius: 50%; background: currentColor;"></span>
												<?php printf( esc_html__( 'Priority: %s', 'kinda-seo-manager' ), esc_html( ucfirst( $np_priority ) ) ); ?>
											</span>
											<?php if ( ! empty( $np_type ) ) : ?>
												<span class="ks-np-type">
													<span class="dashicons dashicons-category" style="font-size: 13px; width: 13px; height: 13px; line-height: 13px; margin-right: 4px;"></span>
													<?php echo esc_html( ucfirst( $np_type ) ); ?>
												</span>
											<?php endif; ?>
										</div>
										<h4 class="ks-np-card__title"><?php echo esc_html( $np_title ); ?></h4>
										<?php if ( ! empty( $np_url ) ) : ?>
											<span class="ks-np-slug-pill">
												<span class="dashicons dashicons-admin-links"></span>
												<?php echo esc_html( $np_url ); ?>
											</span>
										<?php endif; ?>
									</div>
									<div>
										<?php
										$np_id       = isset( $np['id'] ) ? intval( $np['id'] ) : 0;
										$slug_part   = basename( parse_url( $np_url, PHP_URL_PATH ) );
										$existing_np = Kinda_SEO_Manager_Admin::get_existing_wp_post_for_item( 'new_page', $np_id, $slug_part, $np_title );
										if ( $existing_np ) :
											$is_published = ( 'publish' === $existing_np->post_status );
										?>
											<div style="display: flex; align-items: center; gap: 10px;">
												<span class="<?php echo $is_published ? 'ks-pill ks-pill--ok' : 'ks-pill ks-pill--brand'; ?>" style="padding: 5px 12px; font-size: 12px;">
													<span class="dashicons <?php echo $is_published ? 'dashicons-yes-alt' : 'dashicons-edit-page'; ?>" style="font-size: 14px; width: 14px; height: 14px;"></span>
													<?php echo $is_published ? esc_html__( 'Published in WP', 'kinda-seo-manager' ) : esc_html__( 'Draft in WP', 'kinda-seo-manager' ); ?>
												</span>
												<a href="<?php echo esc_url( get_edit_post_link( $existing_np->ID, 'raw' ) ); ?>" class="ks-btn ks-btn--secondary ks-btn--sm">
													<span class="dashicons dashicons-edit"></span>
													<span><?php esc_html_e( 'Edit in WP', 'kinda-seo-manager' ); ?></span>
												</a>
											</div>
										<?php else : ?>
											<button type="button" onclick="openCreatePostModal('new_page', <?php echo intval( $index ); ?>)" class="ks-btn ks-btn--primary ks-btn--sm ks-np-btn-create">
												<span class="dashicons dashicons-plus-alt2"></span>
												<span><?php esc_html_e( 'Create Page', 'kinda-seo-manager' ); ?></span>
											</button>
										<?php endif; ?>
									</div>
								</div>

								<!-- Card Body Grid -->
								<div class="ks-np-card__grid">
									<!-- Left Info Block -->
									<div class="ks-np-info-col">
										<?php if ( ! empty( $np_kw ) ) : ?>
											<div class="ks-np-info-block">
												<div class="ks-np-info-label">
													<span class="dashicons dashicons-tag"></span>
													<span><?php esc_html_e( 'Target Keyword', 'kinda-seo-manager' ); ?></span>
												</div>
												<span class="ks-np-kw-tag"><?php echo esc_html( $np_kw ); ?></span>
											</div>
										<?php endif; ?>

										<?php if ( ! empty( $np_reason ) ) : ?>
											<div class="ks-np-info-block">
												<div class="ks-np-info-label">
													<span class="dashicons dashicons-lightbulb"></span>
													<span><?php esc_html_e( 'Strategic Intent & Reason', 'kinda-seo-manager' ); ?></span>
												</div>
												<p class="ks-np-reason-text"><?php echo esc_html( $np_reason ); ?></p>
											</div>
										<?php endif; ?>
									</div>

									<!-- Right Blueprint Outline -->
									<div>
										<?php if ( ! empty( $outline_items ) ) : ?>
											<div class="ks-np-outline">
												<div class="ks-np-outline__head">
													<div class="ks-np-outline__head-left">
														<span class="dashicons dashicons-editor-ul"></span>
														<span><?php esc_html_e( 'Content Outline & Blueprint', 'kinda-seo-manager' ); ?></span>
													</div>
													<span class="ks-np-outline__count"><?php printf( esc_html__( '%d Topics', 'kinda-seo-manager' ), count( $outline_items ) ); ?></span>
												</div>
												<ul class="ks-np-outline__list">
													<?php foreach ( $outline_items as $o_idx => $o_item ) : ?>
														<li>
															<span class="ks-np-outline__num"><?php echo intval( $o_idx + 1 ); ?></span>
															<span class="ks-np-outline__text"><?php echo esc_html( $o_item ); ?></span>
														</li>
													<?php endforeach; ?>
												</ul>
											</div>
										<?php elseif ( ! empty( $np_outline ) ) : ?>
											<div class="ks-np-outline">
												<div class="ks-np-outline__head">
													<div class="ks-np-outline__head-left">
														<span class="dashicons dashicons-editor-ul"></span>
														<span><?php esc_html_e( 'Content Outline & Blueprint', 'kinda-seo-manager' ); ?></span>
													</div>
												</div>
												<p class="ks-np-reason-text" style="white-space: pre-line; max-height: 120px; overflow-y: auto;"><?php echo esc_html( $np_outline ); ?></p>
											</div>
										<?php endif; ?>
									</div>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
					<div id="new-pages-pagination" class="ks-pagination"></div>
				<?php endif; ?>
			</div>
		</div>

		<!-- TAB 4: IMAGE ALT OPTIMIZER -->
		<div id="image-alts-tab" class="kinda-seo-tab-content">
			<div class="ks-panel ks-panel--pad">
				<div class="ks-toolbar">
					<div>
						<h3 class="ks-panel__title ks-panel__title--lg"><?php esc_html_e( 'Image ALT Tag Recommendations', 'kinda-seo-manager' ); ?></h3>
						<p class="ks-card__sub"><?php esc_html_e( 'Review image URLs, edit recommended alt texts, and click Update to apply them directly to WordPress Media attachments and page content.', 'kinda-seo-manager' ); ?></p>
					</div>
					<div class="ks-toolbar__search">
						<input type="text" id="image-alt-search" class="ks-input" onkeyup="filterImageAltsList()" placeholder="<?php esc_attr_e( 'Search images, URLs, alt text...', 'kinda-seo-manager' ); ?>" />
					</div>
				</div>

				<?php if ( empty( $image_alt_pages ) ) : ?>
					<div class="ks-empty-box">
						<span class="dashicons dashicons-format-image"></span>
						<p><?php esc_html_e( 'No image alt recommendations found yet from SEO API.', 'kinda-seo-manager' ); ?></p>
					</div>
				<?php else : ?>
					<div id="image-alts-container" class="ks-alt-acc-list">
						<?php foreach ( $image_alt_pages as $p_idx => $iap ) :
							$has_missing = $iap['missing_alt'] > 0;
							$badge_class = $has_missing ? 'ks-alt-acc__badge--missing' : '';
						?>
							<div class="ks-alt-acc" data-search="<?php echo esc_attr( strtolower( $iap['title'] . ' ' . $iap['url'] . ' ' . $iap['tips'] . ' ' . $iap['raw_alts'] ) ); ?>">
								<!-- Accordion Header -->
								<div class="ks-alt-acc__header" onclick="kindaSeoToggleAltAcc(this)">
									<div class="ks-alt-acc__url-wrap">
										<a href="<?php echo esc_url( $iap['url'] ); ?>" target="_blank" rel="noopener noreferrer" class="ks-alt-acc__url" onclick="event.stopPropagation();">
											<?php echo esc_html( $iap['url'] ); ?>
										</a>
									</div>
									<div class="ks-alt-acc__right">
										<span class="ks-alt-acc__badge <?php echo esc_attr( $badge_class ); ?>">
											<?php echo intval( $iap['total_images'] ); ?> <?php echo intval( $iap['total_images'] ) === 1 ? esc_html__( 'image', 'kinda-seo-manager' ) : esc_html__( 'images', 'kinda-seo-manager' ); ?>
										</span>
										<span class="ks-alt-acc__arrow">▼</span>
									</div>
								</div>

								<!-- Accordion Body -->
								<div class="ks-alt-acc__body">
									<!-- Stat Grid -->
									<div class="ks-alt-stats-grid">
										<div class="ks-alt-stat-box">
											<div class="ks-alt-stat-box__label"><?php esc_html_e( 'TOTAL IMAGES', 'kinda-seo-manager' ); ?></div>
											<div class="ks-alt-stat-box__val"><?php echo intval( $iap['total_images'] ); ?></div>
										</div>
										<div class="ks-alt-stat-box <?php echo $has_missing ? 'ks-alt-stat-box--danger' : ''; ?>">
											<div class="ks-alt-stat-box__label"><?php esc_html_e( 'MISSING ALT', 'kinda-seo-manager' ); ?></div>
											<div class="ks-alt-stat-box__val"><?php echo intval( $iap['missing_alt'] ); ?></div>
										</div>
									</div>

									<!-- Tips Box -->
									<?php if ( ! empty( $iap['tips'] ) ) : ?>
										<div class="ks-alt-tips-box">
											<div class="ks-alt-tips-box__label"><?php esc_html_e( 'TIPS', 'kinda-seo-manager' ); ?></div>
											<p class="ks-alt-tips-box__text"><?php echo esc_html( $iap['tips'] ); ?></p>
										</div>
									<?php endif; ?>

									<!-- Images Table -->
									<?php if ( ! empty( $iap['items'] ) ) : ?>
										<div class="ks-alt-table-wrap">
											<table class="ks-alt-table">
												<thead>
													<tr>
														<th><?php esc_html_e( 'IMAGE SOURCE', 'kinda-seo-manager' ); ?></th>
														<th><?php esc_html_e( 'CURRENT ALT', 'kinda-seo-manager' ); ?></th>
														<th><?php esc_html_e( 'STATUS', 'kinda-seo-manager' ); ?></th>
														<th><?php esc_html_e( 'AI SUGGESTION', 'kinda-seo-manager' ); ?></th>
														<th style="text-align: right;"><?php esc_html_e( 'ACTION', 'kinda-seo-manager' ); ?></th>
													</tr>
												</thead>
												<tbody>
													<?php foreach ( $iap['items'] as $i_idx => $item ) :
														$img_url       = $item['image_url'];
														$ai_suggestion = ! empty( $item['ai_suggestion'] ) ? $item['ai_suggestion'] : $item['alt_text'];
														$current_alt   = isset( $item['current_alt'] ) ? trim( $item['current_alt'] ) : '';
														$is_missing    = ! empty( $item['is_missing'] );
														$uid           = 'img_' . $iap['row_id'] . '_' . $i_idx;
													?>
														<tr>
															<td>
																<div class="ks-alt-table__img-cell">
																	<?php if ( ! empty( $img_url ) && filter_var( $img_url, FILTER_VALIDATE_URL ) ) : ?>
																		<div class="ks-alt-table__thumb">
																			<img src="<?php echo esc_url( $img_url ); ?>" alt="" loading="lazy" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='flex';" />
																			<span class="ks-alt-table__fallback dashicons dashicons-format-image" style="display:none;"></span>
																		</div>
																		<div class="ks-alt-table__url-wrap">
																			<a href="<?php echo esc_url( $img_url ); ?>" target="_blank" rel="noopener noreferrer" class="ks-alt-table__src" title="<?php echo esc_attr( $img_url ); ?>">
																				<?php echo esc_html( $img_url ); ?>
																			</a>
																		</div>
																	<?php else : ?>
																		<div class="ks-alt-table__thumb ks-alt-table__thumb--empty">
																			<span class="ks-alt-table__fallback dashicons dashicons-format-image"></span>
																		</div>
																		<span class="ks-alt-table__src"><?php echo esc_html( $img_url ? $img_url : '—' ); ?></span>
																	<?php endif; ?>
																</div>
															</td>
															<td>
																<span id="current-alt-<?php echo esc_attr( $uid ); ?>" title="<?php echo esc_attr( $current_alt ); ?>">
																	<?php if ( ! empty( $current_alt ) ) : ?>
																		<?php echo esc_html( $current_alt ); ?>
																	<?php else : ?>
																		<span style="color: #94a3b8;">—</span>
																	<?php endif; ?>
																</span>
															</td>
															<td>
																<span id="status-badge-<?php echo esc_attr( $uid ); ?>">
																	<?php if ( $is_missing ) : ?>
																		<span class="ks-badge-missing"><?php esc_html_e( 'MISSING', 'kinda-seo-manager' ); ?></span>
																	<?php else : ?>
																		<span class="ks-badge-ok"><?php esc_html_e( 'OK', 'kinda-seo-manager' ); ?></span>
																	<?php endif; ?>
																</span>
															</td>
															<td>
																<?php if ( ! empty( $ai_suggestion ) ) : ?>
																	<span id="txt-<?php echo esc_attr( $uid ); ?>" title="<?php echo esc_attr( $ai_suggestion ); ?>"><?php echo esc_html( $ai_suggestion ); ?></span>
																<?php else : ?>
																	<span style="color: #94a3b8;">—</span>
																<?php endif; ?>
															</td>
															<td style="text-align: right; white-space: nowrap;">
																<?php if ( ! empty( $ai_suggestion ) ) : ?>
																	<button type="button" class="ks-btn ks-btn--primary ks-btn--xs" onclick="kindaSeoApplyImageAlt(this, <?php echo intval( $iap['row_id'] ); ?>, <?php echo esc_js( wp_json_encode( $iap['url'] ) ); ?>, <?php echo esc_js( wp_json_encode( $img_url ) ); ?>, <?php echo esc_js( wp_json_encode( $ai_suggestion ) ); ?>, '<?php echo esc_js( $uid ); ?>')" title="<?php esc_attr_e( 'Apply AI Alt Text', 'kinda-seo-manager' ); ?>" style="margin-right: 4px;">
																		<span class="dashicons dashicons-yes"></span>
																		<span class="ks-apply-label"><?php esc_html_e( 'Apply', 'kinda-seo-manager' ); ?></span>
																	</button>
																	<button type="button" class="ks-btn ks-btn--secondary ks-btn--xs" onclick="kindaSeoCopyText(this, <?php echo esc_js( wp_json_encode( $ai_suggestion ) ); ?>)" title="<?php esc_attr_e( 'Copy AI Alt Text', 'kinda-seo-manager' ); ?>">
																		<span class="dashicons dashicons-admin-page"></span>
																		<span class="ks-copy-label"><?php esc_html_e( 'Copy', 'kinda-seo-manager' ); ?></span>
																	</button>
																<?php endif; ?>
															</td>
														</tr>
													<?php endforeach; ?>
												</tbody>
											</table>
										</div>
									<?php else : ?>
										<div class="ks-empty-sub-card">
											<span class="dashicons dashicons-info" style="color: #64748b; margin-right: 6px;"></span>
											<span><?php esc_html_e( 'No individual image tags recorded for this page in the crawl. Follow the recommendation above when inserting new media.', 'kinda-seo-manager' ); ?></span>
										</div>
									<?php endif; ?>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
					<div id="image-alts-pagination" class="ks-pagination"></div>
				<?php endif; ?>
			</div>
		</div>

		<!-- TAB 5: OTHER SUGGESTIONS -->
		<div id="suggestions-tab" class="kinda-seo-tab-content">
			<div class="ks-panel ks-panel--pad">
				<div class="ks-toolbar">
					<div>
						<h3 class="ks-panel__title ks-panel__title--lg"><?php esc_html_e( 'Page SEO Recommendations (Headings, FAQs & Internal Links)', 'kinda-seo-manager' ); ?></h3>
						<p class="ks-card__sub"><?php esc_html_e( 'Review AI-generated heading structures, structured FAQs, internal linking, and content ideas. Use the 1-click Copy buttons to easily paste recommendations into your page builder or theme.', 'kinda-seo-manager' ); ?></p>
					</div>
					<div class="ks-toolbar__search">
						<input type="text" id="suggestions-search" class="ks-input" onkeyup="filterSuggestionsList()" placeholder="<?php esc_attr_e( 'Search suggestions by title, URL, keywords...', 'kinda-seo-manager' ); ?>" />
					</div>
				</div>

				<?php if ( empty( $other_suggestions_pages ) ) : ?>
					<div class="ks-empty-box">
						<span class="dashicons dashicons-lightbulb"></span>
						<p><?php esc_html_e( 'No recommendations found from SEO API.', 'kinda-seo-manager' ); ?></p>
					</div>
				<?php else : ?>
					<div id="suggestions-cards-container" class="ks-grid ks-grid--suggest">
						<?php foreach ( $other_suggestions_pages as $idx => $sp ) :
							$sp_h1     = ! empty( $sp['headings']['h1'] ) ? $sp['headings']['h1'] : '';
							$sp_h2_arr = ! empty( $sp['headings']['h2'] ) ? ( is_array( $sp['headings']['h2'] ) ? $sp['headings']['h2'] : array( $sp['headings']['h2'] ) ) : array();

							// Build clean text for copying
							$headings_copy_text = '';
							if ( ! empty( $sp_h1 ) ) {
								$headings_copy_text .= "H1: " . $sp_h1 . "\n";
							}
							if ( ! empty( $sp_h2_arr ) ) {
								$headings_copy_text .= "H2 Headings:\n- " . implode( "\n- ", $sp_h2_arr ) . "\n";
							}
							$headings_copy_text = trim( $headings_copy_text );

							$faqs_copy_text = '';
							if ( ! empty( $sp['faqs'] ) ) {
								foreach ( $sp['faqs'] as $f ) {
									$faqs_copy_text .= "Q: " . ( isset( $f['question'] ) ? $f['question'] : '' ) . "\nA: " . ( isset( $f['answer'] ) ? $f['answer'] : '' ) . "\n\n";
								}
								$faqs_copy_text = trim( $faqs_copy_text );
							}

							$links_copy_text = '';
							if ( ! empty( $sp['links'] ) ) {
								foreach ( $sp['links'] as $l ) {
									$links_copy_text .= "Anchor: \"" . ( isset( $l['anchor_text'] ) ? $l['anchor_text'] : '' ) . "\" -> Target: " . ( isset( $l['to_url'] ) ? $l['to_url'] : '' ) . ( ! empty( $l['reason'] ) ? " (" . $l['reason'] . ")" : "" ) . "\n";
								}
								$links_copy_text = trim( $links_copy_text );
							}

							$suggs_copy_text = trim( (string) $sp['suggs'] );

							// Combined copy text
							$all_copy_text = "=== SEO Recommendations for: " . $sp['title'] . " (" . $sp['url'] . ") ===\n\n";
							if ( $headings_copy_text ) {
								$all_copy_text .= "[HEADINGS]\n" . $headings_copy_text . "\n\n";
							}
							if ( $faqs_copy_text ) {
								$all_copy_text .= "[FAQs]\n" . $faqs_copy_text . "\n\n";
							}
							if ( $links_copy_text ) {
								$all_copy_text .= "[INTERNAL LINKS]\n" . $links_copy_text . "\n\n";
							}
							if ( $suggs_copy_text ) {
								$all_copy_text .= "[CONTENT SUGGESTIONS]\n" . $suggs_copy_text . "\n";
							}
							$all_copy_text = trim( $all_copy_text );

							$search_blob = strtolower( $sp['title'] . ' ' . $sp['url'] . ' ' . $headings_copy_text . ' ' . $faqs_copy_text . ' ' . $links_copy_text . ' ' . $suggs_copy_text );
						?>
							<div class="ks-item ks-item--tint ks-item--col suggestion-card" data-search="<?php echo esc_attr( $search_blob ); ?>">
								<div>
									<!-- Card Head -->
									<div class="ks-item__top ks-item__top--rule">
										<div class="suggestion-card__info">
											<h4 class="ks-item__title ks-item__title--trunc" title="<?php echo esc_attr( $sp['title'] ); ?>"><?php echo esc_html( $sp['title'] ); ?></h4>
											<a href="<?php echo esc_url( $sp['url'] ); ?>" target="_blank" rel="noopener noreferrer" class="ks-mono ks-mono--link suggestion-card__url">
												<?php echo esc_html( parse_url( $sp['url'], PHP_URL_PATH ) ); ?>
												<span class="dashicons dashicons-external"></span>
											</a>
										</div>
										<button type="button" class="ks-copy-btn ks-btn ks-btn--secondary ks-btn--xs" onclick="kindaSeoCopyText(this, <?php echo esc_js( wp_json_encode( $all_copy_text ) ); ?>)" title="<?php esc_attr_e( 'Copy all recommendations for this page', 'kinda-seo-manager' ); ?>">
											<span class="dashicons dashicons-admin-page"></span>
											<span class="ks-copy-label"><?php esc_html_e( 'Copy All', 'kinda-seo-manager' ); ?></span>
										</button>
									</div>

									<!-- Recommendations Accordion Group -->
									<div class="ks-accs ks-accs--modern">

										<!-- Headings Section -->
										<?php if ( $sp['has_headings'] ) : ?>
											<details class="ks-acc ks-acc--modern" open>
												<summary class="ks-acc__summary">
													<span class="ks-acc__title">
														<span class="dashicons dashicons-heading"></span>
														<strong><?php esc_html_e( 'Headings Structure', 'kinda-seo-manager' ); ?></strong>
													</span>
													<button type="button" class="ks-copy-btn ks-btn--icon" onclick="event.stopPropagation(); kindaSeoCopyText(this, <?php echo esc_js( wp_json_encode( $headings_copy_text ) ); ?>);" title="<?php esc_attr_e( 'Copy Headings', 'kinda-seo-manager' ); ?>">
														<span class="dashicons dashicons-admin-page"></span>
														<span class="ks-copy-label"><?php esc_html_e( 'Copy', 'kinda-seo-manager' ); ?></span>
													</button>
												</summary>
												<div class="ks-acc__body">
													<?php if ( ! empty( $sp_h1 ) ) : ?>
														<div class="ks-heading-box ks-heading-box--h1">
															<span class="ks-heading-badge">H1</span>
															<span class="ks-heading-text"><?php echo esc_html( $sp_h1 ); ?></span>
														</div>
													<?php endif; ?>
													<?php if ( ! empty( $sp_h2_arr ) ) : ?>
														<div class="ks-heading-box ks-heading-box--h2">
															<span class="ks-heading-badge">H2</span>
															<ul class="ks-heading-list">
																<?php foreach ( $sp_h2_arr as $h2_item ) : ?>
																	<li><?php echo esc_html( trim( $h2_item ) ); ?></li>
																<?php endforeach; ?>
															</ul>
														</div>
													<?php endif; ?>
												</div>
											</details>
										<?php endif; ?>

										<!-- FAQs Section -->
										<?php if ( $sp['has_faqs'] ) : ?>
											<details class="ks-acc ks-acc--modern">
												<summary class="ks-acc__summary">
													<span class="ks-acc__title">
														<span class="dashicons dashicons-editor-help"></span>
														<strong><?php esc_html_e( 'FAQs & Schema Q&A', 'kinda-seo-manager' ); ?></strong>
														<span class="ks-badge ks-badge--count"><?php echo count( $sp['faqs'] ); ?></span>
													</span>
													<button type="button" class="ks-copy-btn ks-btn--icon" onclick="event.stopPropagation(); kindaSeoCopyText(this, <?php echo esc_js( wp_json_encode( $faqs_copy_text ) ); ?>);" title="<?php esc_attr_e( 'Copy FAQs', 'kinda-seo-manager' ); ?>">
														<span class="dashicons dashicons-admin-page"></span>
														<span class="ks-copy-label"><?php esc_html_e( 'Copy', 'kinda-seo-manager' ); ?></span>
													</button>
												</summary>
												<div class="ks-acc__body">
													<?php foreach ( $sp['faqs'] as $faq ) : ?>
														<div class="ks-acc__entry ks-qa-box">
															<div class="ks-qa-q">
																<span class="ks-qa-pill">Q</span>
																<strong><?php echo esc_html( isset( $faq['question'] ) ? $faq['question'] : '' ); ?></strong>
															</div>
															<div class="ks-qa-a">
																<span class="ks-qa-pill ks-qa-pill--a">A</span>
																<p><?php echo esc_html( isset( $faq['answer'] ) ? $faq['answer'] : '' ); ?></p>
															</div>
														</div>
													<?php endforeach; ?>
												</div>
											</details>
										<?php endif; ?>

										<!-- Internal Linking Section -->
										<?php if ( $sp['has_links'] ) : ?>
											<details class="ks-acc ks-acc--modern">
												<summary class="ks-acc__summary">
													<span class="ks-acc__title">
														<span class="dashicons dashicons-admin-links"></span>
														<strong><?php esc_html_e( 'Internal Linking', 'kinda-seo-manager' ); ?></strong>
														<span class="ks-badge ks-badge--count"><?php echo count( $sp['links'] ); ?></span>
													</span>
													<button type="button" class="ks-copy-btn ks-btn--icon" onclick="event.stopPropagation(); kindaSeoCopyText(this, <?php echo esc_js( wp_json_encode( $links_copy_text ) ); ?>);" title="<?php esc_attr_e( 'Copy Internal Links', 'kinda-seo-manager' ); ?>">
														<span class="dashicons dashicons-admin-page"></span>
														<span class="ks-copy-label"><?php esc_html_e( 'Copy', 'kinda-seo-manager' ); ?></span>
													</button>
												</summary>
												<div class="ks-acc__body">
													<?php foreach ( $sp['links'] as $link ) : ?>
														<div class="ks-acc__entry ks-link-box">
															<div class="ks-link-row">
																<span class="ks-link-label"><?php esc_html_e( 'Anchor:', 'kinda-seo-manager' ); ?></span>
																<span class="ks-anchor-pill">"<?php echo esc_html( isset( $link['anchor_text'] ) ? $link['anchor_text'] : '' ); ?>"</span>
															</div>
															<div class="ks-link-row">
																<span class="ks-link-label"><?php esc_html_e( 'Target:', 'kinda-seo-manager' ); ?></span>
																<a href="<?php echo esc_url( isset( $link['to_url'] ) ? $link['to_url'] : '' ); ?>" target="_blank" rel="noopener noreferrer" class="ks-mono ks-mono--link">
																	<?php echo esc_html( isset( $link['to_url'] ) ? $link['to_url'] : '' ); ?>
																	<span class="dashicons dashicons-external"></span>
																</a>
															</div>
															<?php if ( ! empty( $link['reason'] ) ) : ?>
																<div class="ks-link-reason">
																	<small><?php echo esc_html( $link['reason'] ); ?></small>
																</div>
															<?php endif; ?>
														</div>
													<?php endforeach; ?>
												</div>
											</details>
										<?php endif; ?>

										<!-- Content Suggestions Section -->
										<?php if ( $sp['has_suggs'] ) : ?>
											<details class="ks-acc ks-acc--modern">
												<summary class="ks-acc__summary">
													<span class="ks-acc__title">
														<span class="dashicons dashicons-edit"></span>
														<strong><?php esc_html_e( 'Content Ideas & Outline', 'kinda-seo-manager' ); ?></strong>
													</span>
													<button type="button" class="ks-copy-btn ks-btn--icon" onclick="event.stopPropagation(); kindaSeoCopyText(this, <?php echo esc_js( wp_json_encode( $suggs_copy_text ) ); ?>);" title="<?php esc_attr_e( 'Copy Content Suggestions', 'kinda-seo-manager' ); ?>">
														<span class="dashicons dashicons-admin-page"></span>
														<span class="ks-copy-label"><?php esc_html_e( 'Copy', 'kinda-seo-manager' ); ?></span>
													</button>
												</summary>
												<div class="ks-acc__body ks-acc__body--pre">
													<?php echo esc_html( $sp['suggs'] ); ?>
												</div>
											</details>
										<?php endif; ?>

									</div>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
					<div id="suggestions-pagination" class="ks-pagination"></div>
				<?php endif; ?>
			</div>
		</div>

	</div>
</div>

<!-- Create Post Modal Overlay -->
<div id="create-post-modal" class="ks-page kinda-seo-modal-overlay">
	<div class="kinda-seo-modal-dialog">

		<!-- Modal Header -->
		<div class="kinda-seo-modal-header">
			<h3 id="modal-title-header"><?php esc_html_e( 'Create New Content', 'kinda-seo-manager' ); ?></h3>
			<button type="button" onclick="closeCreatePostModal()" class="kinda-seo-modal-close" aria-label="<?php esc_attr_e( 'Close', 'kinda-seo-manager' ); ?>">&times;</button>
		</div>

		<!-- Modal Form -->
		<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=' . Kinda_SEO_Manager_Admin::MENU_SLUG . '-magic&action=create_suggested_post' ) ); ?>" class="kinda-seo-modal-form ks-modal-form">
			<?php wp_nonce_field( 'kinda_seo_create_post_action', 'kinda_seo_create_post_nonce' ); ?>
			<input type="hidden" name="post_type" id="post-type-field" value="post" />
			<input type="hidden" name="item_id" id="post-item-id-field" value="" />
			<input type="hidden" name="item_type" id="post-item-type-field" value="blog" />

			<div class="ks-modal-grid">
				<div>
					<label class="ks-modal-label" for="post-title-field"><?php esc_html_e( 'Content Title', 'kinda-seo-manager' ); ?></label>
					<input type="text" name="post_title" id="post-title-field" class="ks-input" required />
				</div>
				<div>
					<label class="ks-modal-label" for="post-slug-field"><?php esc_html_e( 'URL Slug', 'kinda-seo-manager' ); ?></label>
					<input type="text" name="post_slug" id="post-slug-field" class="ks-input" required />
				</div>
			</div>

			<div>
				<label class="ks-modal-label" for="post-keyword-field"><?php esc_html_e( 'SEO Target Keyword', 'kinda-seo-manager' ); ?></label>
				<input type="text" name="seo_keyword" id="post-keyword-field" class="ks-input" readonly />
			</div>

			<div class="ks-modal-grid">
				<div>
					<label class="ks-modal-label" for="post-seo-title-field"><?php esc_html_e( 'SEO Title Override', 'kinda-seo-manager' ); ?></label>
					<input type="text" name="seo_title" id="post-seo-title-field" class="ks-input" />
				</div>
				<div>
					<label class="ks-modal-label" for="post-seo-desc-field"><?php esc_html_e( 'SEO Meta Description', 'kinda-seo-manager' ); ?></label>
					<textarea name="seo_desc" id="post-seo-desc-field" class="ks-textarea" rows="2"></textarea>
				</div>
			</div>

			<div class="ks-modal-note">
				<h5><?php esc_html_e( 'Suggested Content Outline / Focus:', 'kinda-seo-manager' ); ?></h5>
				<p id="post-outline-ref"></p>
			</div>

			<div>
				<div class="ks-modal-content-head" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
					<label class="ks-modal-label" for="post-content-field" style="margin: 0;"><?php esc_html_e( 'Write Content Body (HTML Supported)', 'kinda-seo-manager' ); ?></label>
					<a href="https://seokinda.com/" target="_blank" rel="noopener noreferrer" class="ks-modal-seokinda-link" style="font-size: 12px; color: #2f55d4; text-decoration: none; display: inline-flex; align-items: center; gap: 4px; font-weight: 600;">
						<span class="dashicons dashicons-external" style="font-size: 13px; width: 13px; height: 13px; line-height: 13px;"></span>
						<span><?php esc_html_e( 'Generate on SEOkinda.com', 'kinda-seo-manager' ); ?></span>
					</a>
				</div>

				<div id="post-content-empty-notice" class="ks-modal-empty-notice" style="display: none;">
					<span class="dashicons dashicons-info" style="color: #0ea5d0; font-size: 18px; width: 18px; height: 18px; flex-shrink: 0; margin-top: 1px;"></span>
					<div style="flex: 1;">
						<p style="margin: 0 0 3px; font-weight: 600; color: #1e3a8a; font-size: 12.5px;"><?php esc_html_e( 'No generated content found yet', 'kinda-seo-manager' ); ?></p>
						<p style="margin: 0; font-size: 12px; color: #3d4663; line-height: 1.45;">
							<?php esc_html_e( 'Add your own content or HTML below, or go to the', 'kinda-seo-manager' ); ?>
							<a href="https://seokinda.com/" target="_blank" rel="noopener noreferrer" style="color: #2f55d4; font-weight: 600; text-decoration: underline;"><?php esc_html_e( 'SEOkinda platform', 'kinda-seo-manager' ); ?></a>
							<?php esc_html_e( 'to generate complete AI content for this topic. Once generated, sync here to auto-populate.', 'kinda-seo-manager' ); ?>
						</p>
					</div>
				</div>

				<textarea name="post_content" id="post-content-field" class="ks-textarea" rows="8" placeholder="<?php esc_attr_e( 'Start writing your content here or paste HTML...', 'kinda-seo-manager' ); ?>"></textarea>
			</div>

			<div class="ks-modal-foot">
				<div class="ks-modal-foot__status-group">
					<label for="post-status-field" class="ks-modal-foot__label"><?php esc_html_e( 'Status:', 'kinda-seo-manager' ); ?></label>
					<select name="post_status" id="post-status-field" class="ks-modal-select">
						<option value="draft"><?php esc_html_e( 'Save as Draft', 'kinda-seo-manager' ); ?></option>
						<option value="publish"><?php esc_html_e( 'Publish Live', 'kinda-seo-manager' ); ?></option>
					</select>
				</div>
				<div class="ks-modal-foot__btns">
					<button type="button" onclick="closeCreatePostModal()" class="ks-btn ks-btn--ghost ks-btn--sm"><?php esc_html_e( 'Cancel', 'kinda-seo-manager' ); ?></button>
					<button type="submit" id="post-modal-submit-btn" class="ks-btn ks-btn--primary ks-btn--sm"><?php esc_html_e( 'Add Page', 'kinda-seo-manager' ); ?></button>
				</div>
			</div>
		</form>
	</div>
</div>
