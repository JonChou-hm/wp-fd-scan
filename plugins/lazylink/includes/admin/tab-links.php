<?php
/**
 * LazyLink – Links tab: add/edit form, actions, filterable/sortable listing table.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// This file queries LazyLink's own custom tables directly via $wpdb — there is
// no WordPress object-cache equivalent for arbitrary custom tables the way
// there is for posts/options, and the table name itself is always the fixed,
// internally-built `{$wpdb->prefix}lazylink_links` (never external input).
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

function lazylink_handle_link_actions() {
	if ( empty( $_POST['lazylink_action'] ) ) {
		return '';
	}

	$action = sanitize_key( $_POST['lazylink_action'] );

	if ( 'add_link' === $action || 'edit_link' === $action ) {
		if ( ! check_admin_referer( 'lazylink_save_link' ) ) {
			wp_die( 'Security check failed.' );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized.' );
		}

		$name            = sanitize_text_field( wp_unslash( $_POST['lazylink_name'] ?? '' ) );
		$slug            = sanitize_title( wp_unslash( $_POST['lazylink_slug'] ?? '' ) );
		$destination_url = esc_url_raw( wp_unslash( $_POST['lazylink_destination_url'] ?? '' ) );
		$category        = sanitize_text_field( wp_unslash( $_POST['lazylink_category'] ?? '' ) );
		$link_type       = lazylink_get_category_link_type( $category );

		if ( empty( $name ) || empty( $slug ) || empty( $destination_url ) ) {
			return 'Please fill in all required fields.';
		}

		global $wpdb;
		$links_table = $wpdb->prefix . 'lazylink_links';

		if ( 'add_link' === $action ) {
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$links_table} WHERE slug = %s", $slug ) );
			if ( $exists ) {
				return 'That slug is already in use.';
			}

			$inserted = $wpdb->insert(
				$links_table,
				array(
					'name'            => $name,
					'slug'            => $slug,
					'destination_url' => $destination_url,
					'category'        => $category,
					'link_type'       => $link_type,
					'created_at'      => current_time( 'mysql' ),
				),
				array( '%s', '%s', '%s', '%s', '%s', '%s' )
			);
			if ( ! $inserted ) {
				return 'That slug is already in use.';
			}
			return 'Link added successfully.';
		} else {
			$link_id = isset( $_POST['lazylink_link_id'] ) ? absint( wp_unslash( $_POST['lazylink_link_id'] ) ) : 0;
			if ( $link_id < 1 ) {
				return 'Invalid link ID.';
			}

			$exists = $wpdb->get_var(
				$wpdb->prepare( "SELECT id FROM {$links_table} WHERE slug = %s AND id != %d", $slug, $link_id )
			);
			if ( $exists ) {
				return 'That slug is already in use.';
			}

			$updated = $wpdb->update(
				$links_table,
				array(
					'name'            => $name,
					'slug'            => $slug,
					'destination_url' => $destination_url,
					'category'        => $category,
					'link_type'       => $link_type,
				),
				array( 'id' => $link_id ),
				array( '%s', '%s', '%s', '%s', '%s' ),
				array( '%d' )
			);
			if ( false === $updated ) {
				return 'That slug is already in use.';
			}
			return 'Link updated successfully.';
		}
	}

	if ( 'delete_link' === $action ) {
		if ( ! check_admin_referer( 'lazylink_delete_link' ) ) {
			wp_die( 'Security check failed.' );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized.' );
		}

		$link_id = isset( $_POST['lazylink_link_id'] ) ? absint( wp_unslash( $_POST['lazylink_link_id'] ) ) : 0;
		if ( $link_id < 1 ) {
			return 'Invalid link ID.';
		}

		global $wpdb;
		$wpdb->delete( $wpdb->prefix . 'lazylink_links', array( 'id' => $link_id ), array( '%d' ) );
		$wpdb->delete( $wpdb->prefix . 'lazylink_clicks', array( 'link_id' => $link_id ), array( '%d' ) );
		$wpdb->delete( $wpdb->prefix . 'lazylink_clicks_daily', array( 'link_id' => $link_id ), array( '%d' ) );
		return 'Link deleted.';
	}

	return '';
}

function lazylink_render_links_tab() {
	global $wpdb;
	$links_table = $wpdb->prefix . 'lazylink_links';

	$state  = lazylink_get_list_state( 'created_at', 'DESC' );
	$result = lazylink_query_links(
		array(
			'search'   => $state['search'],
			'category' => $state['category'],
			'orderby'  => $state['orderby'],
			'order'    => $state['order'],
			'paged'    => $state['paged'],
		)
	);
	$links     = $result['items'];
	$base_args = lazylink_list_base_args( 'links', $state );
	$filtered  = '' !== $state['search'] || '' !== $state['category'];

	$available_categories = $wpdb->get_col( "SELECT DISTINCT category FROM {$links_table} WHERE category != '' ORDER BY category ASC" );

	$edit_link = null;
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only lookup to pre-fill the edit form below; no state change.
	if ( isset( $_GET['action'], $_GET['link_id'] ) && 'edit' === sanitize_key( wp_unslash( $_GET['action'] ) ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only lookup to pre-fill the edit form below; no state change.
		$edit_id   = absint( wp_unslash( $_GET['link_id'] ) );
		$edit_link = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$links_table} WHERE id = %d", $edit_id ) );
	}

	$prefix     = lazylink_get_prefix();
	$categories = lazylink_get_categories();
	?>

	<div class="lazylink-card">
		<h2 class="lazylink-card__title"><?php echo $edit_link ? 'Edit link' : 'Add a new link'; ?></h2>

		<form method="post">
			<?php wp_nonce_field( 'lazylink_save_link' ); ?>
			<input type="hidden" name="lazylink_action" value="<?php echo $edit_link ? 'edit_link' : 'add_link'; ?>">
			<?php if ( $edit_link ) : ?>
				<input type="hidden" name="lazylink_link_id" value="<?php echo (int) $edit_link->id; ?>">
			<?php endif; ?>

			<div class="lazylink-field-grid">
				<div class="lazylink-field">
					<label for="lazylink_name">Name <span class="lazylink-required">*</span></label>
					<input type="text" id="lazylink_name" name="lazylink_name" class="regular-text"
					       value="<?php echo $edit_link ? esc_attr( $edit_link->name ) : ''; ?>" required>
				</div>

				<div class="lazylink-field">
					<label for="lazylink_slug">Slug <span class="lazylink-required">*</span></label>
					<div class="lazylink-slug-input">
						<span class="lazylink-slug-input__prefix">/<?php echo esc_html( $prefix ); ?>/</span>
						<input type="text" id="lazylink_slug" name="lazylink_slug"
						       value="<?php echo $edit_link ? esc_attr( $edit_link->slug ) : ''; ?>" required>
						<span class="lazylink-slug-input__suffix">/</span>
					</div>
					<?php if ( $edit_link ) : ?>
						<div class="lazylink-cloaked-url lazylink-cloaked-url--form">
							<label>Cloaked URL</label>
							<code class="lazylink-cloaked-url__value"><?php echo esc_html( lazylink_get_link_url( $edit_link ) ); ?></code>
							<button type="button" class="button button-small lazylink-copy-btn" data-copy-text="<?php echo esc_attr( lazylink_get_link_url( $edit_link ) ); ?>">Copy</button>
						</div>
					<?php endif; ?>
				</div>

				<div class="lazylink-field lazylink-field--wide">
					<label for="lazylink_destination_url">Destination URL <span class="lazylink-required">*</span></label>
					<input type="url" id="lazylink_destination_url" name="lazylink_destination_url" class="regular-text"
					       value="<?php echo $edit_link ? esc_attr( $edit_link->destination_url ) : ''; ?>" required>
				</div>

				<div class="lazylink-field">
					<label for="lazylink_category">Category</label>
					<?php if ( empty( $categories ) ) : ?>
						<input type="hidden" name="lazylink_category" value="">
						<p class="description">
							No categories yet — <a href="<?php echo esc_url( admin_url( 'admin.php?page=lazylink&tab=categories' ) ); ?>">create one</a>
							to set the link type automatically, or leave this uncategorized (defaults to Cloaked).
						</p>
					<?php else : ?>
						<select id="lazylink_category" name="lazylink_category">
							<option value="">— none —</option>
							<?php foreach ( $categories as $cat ) : ?>
								<option value="<?php echo esc_attr( $cat->name ); ?>" <?php selected( $edit_link ? $edit_link->category : '', $cat->name ); ?>>
									<?php echo esc_html( $cat->name ); ?> (<?php echo 'direct' === $cat->link_type ? 'Direct' : 'Cloaked'; ?>)
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description">
							Sets the link type automatically. Manage categories on the <a href="<?php echo esc_url( admin_url( 'admin.php?page=lazylink&tab=categories' ) ); ?>">Categories</a> tab.
						</p>
					<?php endif; ?>
				</div>
			</div>

			<p class="lazylink-card__actions">
				<button type="submit" class="button button-primary">
					<?php echo $edit_link ? 'Update Link' : 'Add Link'; ?>
				</button>
				<?php if ( $edit_link ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=lazylink&tab=links' ) ); ?>" class="button">Cancel</a>
				<?php endif; ?>
			</p>
		</form>
	</div>

	<div class="lazylink-section-head">
		<h2>All Links</h2>
		<span class="lazylink-count"><?php echo esc_html( number_format_i18n( $result['total'] ) ); ?> link<?php echo 1 === $result['total'] ? '' : 's'; ?><?php echo $filtered ? ' found' : ''; ?></span>
	</div>

	<form method="get" class="lazylink-toolbar">
		<input type="hidden" name="page" value="lazylink">
		<input type="hidden" name="tab" value="links">

		<label class="lazylink-toolbar__field">
			<span>Category</span>
			<select name="cat" onchange="this.form.submit()">
				<option value="">All categories</option>
				<?php foreach ( $available_categories as $cat_name ) : ?>
					<option value="<?php echo esc_attr( $cat_name ); ?>" <?php selected( $state['category'], $cat_name ); ?>>
						<?php echo esc_html( $cat_name ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</label>

		<input type="hidden" name="orderby" value="<?php echo esc_attr( $state['orderby'] ); ?>">
		<input type="hidden" name="order" value="<?php echo esc_attr( $state['order'] ); ?>">

		<?php lazylink_render_search_field( $state, 'Search name, slug, URL…' ); ?>

		<?php if ( $filtered || 'created_at' !== $state['orderby'] || 'DESC' !== $state['order'] ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=lazylink&tab=links' ) ); ?>" class="lazylink-toolbar__clear">Clear filters</a>
		<?php endif; ?>
	</form>

	<?php if ( empty( $links ) ) : ?>
		<p><?php echo $filtered ? 'No links match your search/filter.' : 'No links yet. Add your first link above.'; ?></p>
	<?php else : ?>
		<table class="wp-list-table widefat fixed striped lazylink-links-table">
			<colgroup>
				<col style="width:34%">
				<col style="width:32%">
				<col style="width:8%">
				<col style="width:8%">
				<col style="width:8%">
				<col style="width:10%">
			</colgroup>
			<thead>
				<tr>
					<?php
					lazylink_sortable_th( 'Link', 'name', $state, $base_args );
					lazylink_sortable_th( 'Destination URL', 'destination_url', $state, $base_args );
					lazylink_sortable_th( '7d', 'last7', $state, $base_args, 'lazylink-col-num' );
					lazylink_sortable_th( '30d', 'last30', $state, $base_args, 'lazylink-col-num' );
					lazylink_sortable_th( 'Total', 'total', $state, $base_args, 'lazylink-col-num' );
					?>
					<th>Actions</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $links as $link ) :
					$edit_url = admin_url( 'admin.php?page=lazylink&tab=links&action=edit&link_id=' . $link->id );
					?>
				<tr>
					<td>
						<strong><?php echo esc_html( $link->name ); ?></strong>
						<span class="lazylink-pill lazylink-pill--<?php echo 'direct' === $link->link_type ? 'direct' : 'cloaked'; ?>">
							<?php echo 'direct' === $link->link_type ? 'Direct' : 'Cloaked'; ?>
						</span>
						<br>
						<code><?php echo esc_html( $link->slug ); ?></code>
						<?php if ( $link->category ) : ?>
							<span class="lazylink-cell-category">&middot; <?php echo esc_html( $link->category ); ?></span>
						<?php endif; ?>
						<div class="lazylink-cloaked-url">
							<code class="lazylink-cloaked-url__value"><?php echo esc_html( lazylink_get_link_url( $link ) ); ?></code>
							<button type="button" class="button button-small lazylink-copy-btn" data-copy-text="<?php echo esc_attr( lazylink_get_link_url( $link ) ); ?>">Copy</button>
						</div>
					</td>
					<td class="lazylink-truncate">
						<a href="<?php echo esc_url( $link->destination_url ); ?>" target="_blank" rel="noopener">
							<?php echo esc_html( $link->destination_url ); ?>
						</a>
					</td>
					<td class="lazylink-col-num"><?php echo (int) $link->last7; ?></td>
					<td class="lazylink-col-num"><?php echo (int) $link->last30; ?></td>
					<td class="lazylink-col-num"><?php echo (int) $link->total_clicks; ?></td>
					<td class="lazylink-actions">
						<a href="<?php echo esc_url( $edit_url ); ?>" class="button button-small">Edit</a>
						<form method="post" class="lazylink-inline-form" onsubmit="return confirm('Delete this link and all its click data?');">
							<?php wp_nonce_field( 'lazylink_delete_link' ); ?>
							<input type="hidden" name="lazylink_action" value="delete_link">
							<input type="hidden" name="lazylink_link_id" value="<?php echo (int) $link->id; ?>">
							<button type="submit" class="button button-small lazylink-btn-danger">Delete</button>
						</form>
					</td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php lazylink_render_pagination( $result, $base_args ); ?>
	<?php endif; ?>
	<?php
}
