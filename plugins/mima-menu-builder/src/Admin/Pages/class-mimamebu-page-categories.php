<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Mimamebu_Page_Categories {

	private $wpdb;
	private $t_cats;

	/**
	 * Constructor.
	 *
	 * @phpcsSuppress WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
	 */
	public function __construct() {
		global $wpdb;
		$this->wpdb   = $wpdb;
		$this->t_cats = $wpdb->prefix . 'mimamebu_categories';
	}

	/**
	 * Render admin page.
	 *
	 * @phpcsSuppress WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
	 */
	public function render() {

		$langs        = $this->get_active_languages();
		$rtl_langs    = array( 'ar', 'fa', 'ur', 'he', 'ku', 'ps' );
		$default_lang = $langs[0] ?? 'en';

		// فقط برای نمایش فرم استفاده می‌شود، نیازی به nonce چک نیست.
		$edit_id  = isset( $_GET['edit_cat'] ) ? (int) $_GET['edit_cat'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$edit_row = $edit_id ? $this->get_category( $edit_id ) : array();

		$all_cats = $this->get_all_categories();
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline">Categories Management</h1>

			<div class="em-card-actions">
				<button type="button" id="em-add-category" class="em-btn em-btn-primary" style="font-weight:700;">
					+ Add New Category
				</button>
			</div>

			<!-- FORM BLOCK -->
			<div class="em-top-layout" id="catFormWrap" style="<?php echo $edit_id ? 'display:grid' : 'display:none'; ?>">

				<!-- LEFT CARD -->
				<div class="em-card big em-compact">
					<div class="em-card-title">General Details</div>

					<form method="post" id="category-form" class="em-form"
						action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
						data-default-lang="<?php echo esc_attr( $default_lang ); ?>">

						<?php wp_nonce_field( 'mimamebu_category_nonce', 'mimamebu_category_nonce' ); ?>
						<input type="hidden" name="action" value="mimamebu_save_category">
						<input type="hidden" name="cat_id" value="<?php echo esc_attr( $edit_id ); ?>">

						<div class="em-fieldgrid-2">
							<?php
							foreach ( $langs as $ln ) :
								$is_rtl = in_array( $ln, $rtl_langs, true );
								?>
								<div class="em-field">
									<label><?php echo esc_html( strtoupper( $ln ) ); ?> Name</label>
									<input type="text"
										name="cat_name_<?php echo esc_attr( $ln ); ?>"
										value="<?php echo esc_attr( $edit_row[ "name_{$ln}" ] ?? '' ); ?>"
										<?php echo $is_rtl ? 'dir="rtl"' : ''; ?>
										<?php echo ( $ln === $default_lang ) ? 'required' : ''; ?>>
								</div>

								<div class="em-field">
									<label><?php echo esc_html( strtoupper( $ln ) ); ?> Description</label>
									<textarea rows="3"
										name="cat_desc_<?php echo esc_attr( $ln ); ?>"
										<?php echo $is_rtl ? 'dir="rtl"' : ''; ?>><?php
											echo esc_textarea( $edit_row[ "desc_{$ln}" ] ?? '' );
										?></textarea>
								</div>
							<?php endforeach; ?>
						</div>

						<div class="em-actions-row">
							<button type="submit" class="em-btn em-btn-green" id="emSaveCat">Save Category</button>
							<button type="button" class="em-btn em-btn-ghost" id="emCancelCat">Cancel</button>
						</div>

					</form>
				</div>

				<!-- RIGHT CARD -->
				<div class="em-card big em-compact">
					<div class="em-card-title">Image & Options</div>

					<div class="em-io-grid">
						<div class="em-io-left">
							<div class="em-row em-row-inline">
								<label class="em-mini-label">Available</label>
								<label class="switch">
									<input type="checkbox"
										name="cat_available"
										form="category-form"
										<?php checked( ! empty( $edit_row['available'] ) || ! $edit_id ); ?>>
									<span class="slider"></span>
								</label>
							</div>

							<input type="hidden"
								name="cat_image"
								id="cat_image"
								form="category-form"
								value="<?php echo esc_attr( $edit_row['image'] ?? '' ); ?>">
						</div>

						<div class="em-io-preview">
							<div class="em-io-frame clickable" id="cat-io-frame" role="button" tabindex="0" aria-label="Select category image">
								<?php if ( ! empty( $edit_row['image'] ) ) : ?>
									<button type="button" class="em-img-remove" id="cat-remove-img" aria-label="Remove image">×</button>
									<img id="cat-big-preview" src="<?php echo esc_url( $edit_row['image'] ); ?>" alt="">
									<div class="em-io-overlay"></div>
									<div class="em-io-hover">Click to add or change</div>
								<?php else : ?>
									<div class="em-io-placeholder">No image</div>
									<div class="em-io-hover">Click to add or change</div>
								<?php endif; ?>
							</div>
						</div>

					</div>
				</div>

			</div>

			<!-- CATEGORY LIST -->
			<div class="em-card big em-compact" style="margin-top:12px;">
				<div class="em-card-title">Categories List</div>

				<table class="em-table" id="emCatsTable">
					<thead>
						<tr>
							<th></th>
							<th>ID</th>

							<?php foreach ( $langs as $ln ) : ?>
								<th><?php echo esc_html( strtoupper( $ln ) ); ?> Name</th>
							<?php endforeach; ?>

							<th>Image</th>
							<th>Avail</th>
							<th>Actions</th>
						</tr>
					</thead>

					<tbody id="sortable_categories">
					<?php if ( ! $all_cats ) : ?>
						<tr class="em-empty">
							<td colspan="<?php echo ( 5 + count( $langs ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">
								<span style="display:block;text-align:center;padding:22px;">No categories yet.</span>
							</td>
						</tr>

					<?php else : ?>
						<?php foreach ( $all_cats as $c ) : ?>
							<tr data-id="<?php echo (int) $c->id; ?>"
								data-avail="<?php echo $c->available ? '1' : '0'; ?>">
								<td class="drag-handle" aria-label="Drag to reorder">≡</td>
								<td>#<?php echo (int) $c->id; ?></td>

								<?php
								foreach ( $langs as $ln ) :
									$raw   = $c->{"name_{$ln}"} ?? '';
									$is_rtl = in_array( $ln, $rtl_langs, true );
									?>
									<td <?php echo $is_rtl ? 'dir="rtl"' : ''; ?>>
										<?php echo ( '' !== $raw ) ? esc_html( $raw ) : '—'; ?>
									</td>
								<?php endforeach; ?>

								<td>
									<?php if ( ! empty( $c->image ) ) : ?>
										<img src="<?php echo esc_url( $c->image ); ?>"
											style="height:40px;border-radius:8px;border:1px solid #eef2f7;"
											alt="">
									<?php else : ?>
										—
									<?php endif; ?>
								</td>

								<td>
									<label class="switch">
										<input type="checkbox"
											class="cat-toggle-av"
											data-id="<?php echo (int) $c->id; ?>"
											<?php checked( $c->available ); ?>>
										<span class="slider"></span>
									</label>
								</td>

								<td>
									<a class="em-btn-sm em-blue"
										href="<?php echo esc_url( admin_url( 'admin.php?page=mimamebu_categories&edit_cat=' . (int) $c->id ) ); ?>">
										Edit
									</a>

									<a class="em-btn-sm em-red em-del-row"
										href="#"
										data-id="<?php echo (int) $c->id; ?>">
										Delete
									</a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
			</div>

			

		</div>
		<?php
	}

	/* ---------------------------------------------------------
	   Helpers
	--------------------------------------------------------- */

	/**
	 * Get active languages.
	 *
	 * @return string[]
	 * @phpcsSuppress WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
	 */
	private function get_active_languages() {
		$langs = get_option( 'mimamebu_active_languages', array( 'en' ) );
		return array_map( 'sanitize_text_field', (array) $langs );
	}

	/* ---------------------------------------------------------
	   SQL SAFE METHODS (مثل overview، بدون ارور پلاگین‌چکر)
	--------------------------------------------------------- */

	/**
	 * Get single category row.
	 *
	 * @param int $id Category ID.
	 * @return array
	 * @phpcsSuppress WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
	 */
	private function get_category( int $id ) {
		if ( $id <= 0 ) {
			return array();
		}

		global $wpdb;

        // Use object cache to avoid repeated direct DB calls (Plugin Check: NoCaching).
        $cache_key = 'mmb_cat_' . $id;
        $cached    = wp_cache_get( $cache_key, 'mima-menu-builder' );
        if ( false !== $cached ) {
            return is_array( $cached ) ? $cached : array();
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        // Table name is safe (wpdb prefix + fixed suffix). We only prepare scalar values.
        $tbl = $this->t_cats;

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM `{$tbl}` WHERE id = %d",
                $id
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery

        $row = $row ?: array();

        // Cache for 5 minutes.
        wp_cache_set( $cache_key, $row, 'mima-menu-builder', 300 );

        return $row;
    }

	/**
	 * Get all categories ordered.
	 *
	 * @return array
	 * @phpcsSuppress WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
	 */
	private function get_all_categories() {
		global $wpdb;

		// Cache categories list briefly to reduce direct DB calls.
		$cache_key = 'mmb_all_categories';
		$cached    = wp_cache_get( $cache_key, 'mima-menu-builder' );
		if ( false !== $cached ) {
			return is_array( $cached ) ? $cached : array();
		}

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$tbl = $this->t_cats;
			$rows = $wpdb->get_results( "SELECT * FROM `{$tbl}` ORDER BY category_order ASC, id ASC" );
			// Cache for 60 seconds.
			wp_cache_set( $cache_key, $rows, 'mima-menu-builder', 60 );
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return $rows;
	}
}