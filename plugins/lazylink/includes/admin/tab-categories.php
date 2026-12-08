<?php
/**
 * LazyLink – Categories tab: define categories and their default link type
 * (redirect/direct), so adding a new link only requires picking a category.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// This file queries LazyLink's own custom tables directly via $wpdb — there is
// no WordPress object-cache equivalent for arbitrary custom tables the way
// there is for posts/options, and the table name itself is always the fixed,
// internally-built `{$wpdb->prefix}lazylink_categories` (never external input).
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

function lazylink_handle_category_actions() {
	if ( empty( $_POST['lazylink_action'] ) ) {
		return '';
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Unauthorized.' );
	}

	$action = sanitize_key( $_POST['lazylink_action'] );

	if ( 'add_category' === $action || 'edit_category' === $action ) {
		if ( ! check_admin_referer( 'lazylink_save_category' ) ) {
			wp_die( 'Security check failed.' );
		}

		$name      = sanitize_text_field( wp_unslash( $_POST['lazylink_cat_name'] ?? '' ) );
		$link_type = ( 'direct' === sanitize_key( wp_unslash( $_POST['lazylink_cat_link_type'] ?? '' ) ) ) ? 'direct' : 'redirect';

		if ( '' === $name ) {
			return 'Category name is required.';
		}

		global $wpdb;

		if ( 'add_category' === $action ) {
			if ( ! lazylink_create_category( $name, $link_type ) ) {
				return 'That category already exists.';
			}
			return 'Category added.';
		}

		$cat_id = isset( $_POST['lazylink_cat_id'] ) ? absint( wp_unslash( $_POST['lazylink_cat_id'] ) ) : 0;
		if ( $cat_id < 1 ) {
			return 'Invalid category.';
		}
		$wpdb->update(
			$wpdb->prefix . 'lazylink_categories',
			array( 'name' => $name, 'link_type' => $link_type ),
			array( 'id' => $cat_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		return 'Category updated.';
	}

	if ( 'delete_category' === $action ) {
		if ( ! check_admin_referer( 'lazylink_delete_category' ) ) {
			wp_die( 'Security check failed.' );
		}
		$cat_id = isset( $_POST['lazylink_cat_id'] ) ? absint( wp_unslash( $_POST['lazylink_cat_id'] ) ) : 0;
		if ( $cat_id < 1 ) {
			return 'Invalid category.';
		}
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . 'lazylink_categories', array( 'id' => $cat_id ), array( '%d' ) );
		return 'Category deleted. Existing links keep their category text but no longer have a matching default.';
	}

	if ( 'apply_category_type' === $action ) {
		if ( ! check_admin_referer( 'lazylink_apply_category_type' ) ) {
			wp_die( 'Security check failed.' );
		}
		$cat_id  = isset( $_POST['lazylink_cat_id'] ) ? absint( wp_unslash( $_POST['lazylink_cat_id'] ) ) : 0;
		$updated = lazylink_apply_category_type_to_links( $cat_id );
		return sprintf( '%d link(s) updated to match this category\'s type.', $updated );
	}

	if ( 'import_categories' === $action ) {
		if ( ! check_admin_referer( 'lazylink_import_categories' ) ) {
			wp_die( 'Security check failed.' );
		}
		$result = lazylink_import_categories_from_links();
		if ( 0 === $result['created'] ) {
			return 'No new categories found — every category name already exists.';
		}
		if ( $result['direct'] > 0 ) {
			return sprintf(
				'%d category(ies) created: %d that looked like Amazon defaulted to Direct, the rest to Cloaked — adjust as needed.',
				$result['created'],
				$result['direct']
			);
		}
		return sprintf( '%d category(ies) created from existing links (defaulted to Cloaked — adjust as needed).', $result['created'] );
	}

	return '';
}

function lazylink_render_categories_tab() {
	$categories = lazylink_get_categories();

	$edit_cat = null;
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only lookup to pre-fill the edit form below; no state change.
	if ( isset( $_GET['action'], $_GET['cat_id'] ) && 'edit' === sanitize_key( wp_unslash( $_GET['action'] ) ) ) {
		global $wpdb;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only lookup to pre-fill the edit form below; no state change.
		$edit_cat = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}lazylink_categories WHERE id = %d", absint( wp_unslash( $_GET['cat_id'] ) ) ) );
	}
	?>
	<h2 style="margin-top:0;"><?php echo $edit_cat ? 'Edit Category' : 'Add New Category'; ?></h2>

	<form method="post" style="max-width:640px;">
		<?php wp_nonce_field( 'lazylink_save_category' ); ?>
		<input type="hidden" name="lazylink_action" value="<?php echo $edit_cat ? 'edit_category' : 'add_category'; ?>">
		<?php if ( $edit_cat ) : ?>
			<input type="hidden" name="lazylink_cat_id" value="<?php echo (int) $edit_cat->id; ?>">
		<?php endif; ?>

		<table class="form-table" style="max-width:600px;">
			<tr>
				<th scope="row"><label for="lazylink_cat_name">Name <span style="color:red">*</span></label></th>
				<td><input type="text" id="lazylink_cat_name" name="lazylink_cat_name" class="regular-text"
				           value="<?php echo $edit_cat ? esc_attr( $edit_cat->name ) : ''; ?>" required></td>
			</tr>
			<tr>
				<th scope="row">Default Link Type</th>
				<td>
					<label>
						<input type="radio" name="lazylink_cat_link_type" value="redirect"
							<?php checked( ! $edit_cat || 'direct' !== $edit_cat->link_type ); ?>>
						Cloaked (tracked via <code>/<?php echo esc_html( lazylink_get_prefix() ); ?>/</code>)
					</label><br>
					<label>
						<input type="radio" name="lazylink_cat_link_type" value="direct"
							<?php checked( $edit_cat && 'direct' === $edit_cat->link_type ); ?>>
						Direct (uncloaked — e.g. Amazon)
					</label>
					<p class="description">New links in this category get this type automatically.</p>
				</td>
			</tr>
		</table>

		<p class="submit">
			<button type="submit" class="button button-primary"><?php echo $edit_cat ? 'Update Category' : 'Add Category'; ?></button>
			<?php if ( $edit_cat ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=lazylink&tab=categories' ) ); ?>" class="button" style="margin-left:8px;">Cancel</a>
			<?php endif; ?>
		</p>
	</form>

	<hr>
	<h2>All Categories</h2>

	<?php if ( empty( $categories ) ) : ?>
		<p>No categories yet.</p>
	<?php else : ?>
		<p class="description">
			Changing a category's type only affects links created after the change — use "Apply to existing links" on a
			row to push that type onto every link already using that category.
		</p>
		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr><th>Name</th><th>Default Type</th><th>Actions</th></tr>
			</thead>
			<tbody>
				<?php foreach ( $categories as $cat ) :
					$edit_url = admin_url( 'admin.php?page=lazylink&tab=categories&action=edit&cat_id=' . $cat->id );
					?>
					<tr>
						<td><?php echo esc_html( $cat->name ); ?></td>
						<td><?php echo 'direct' === $cat->link_type ? 'Direct' : 'Cloaked'; ?></td>
						<td>
							<a href="<?php echo esc_url( $edit_url ); ?>" class="button button-small">Edit</a>
							<form method="post" style="display:inline;" onsubmit="return confirm('Set every existing link in this category to match its type?');">
								<?php wp_nonce_field( 'lazylink_apply_category_type' ); ?>
								<input type="hidden" name="lazylink_action" value="apply_category_type">
								<input type="hidden" name="lazylink_cat_id" value="<?php echo (int) $cat->id; ?>">
								<button type="submit" class="button button-small">Apply to existing links</button>
							</form>
							<form method="post" style="display:inline;" onsubmit="return confirm('Delete this category?');">
								<?php wp_nonce_field( 'lazylink_delete_category' ); ?>
								<input type="hidden" name="lazylink_action" value="delete_category">
								<input type="hidden" name="lazylink_cat_id" value="<?php echo (int) $cat->id; ?>">
								<button type="submit" class="button button-small" style="color:#a00;">Delete</button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<hr>
	<h3>Import from existing links</h3>
	<p>
		Creates a category for every distinct category name already used on your links, so you don't have to retype them.
		Names that look like Amazon default to Direct (Amazon's program terms require an uncloaked URL); everything else
		defaults to Cloaked.
	</p>
	<form method="post">
		<?php wp_nonce_field( 'lazylink_import_categories' ); ?>
		<input type="hidden" name="lazylink_action" value="import_categories">
		<button type="submit" class="button">Import categories from existing links</button>
	</form>
	<?php
}
