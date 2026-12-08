<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MimaMenu_Page_Categories {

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
		$this->t_cats = $wpdb->prefix . 'mimamenu_categories';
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

		// This value is used only to display the form, so no nonce check is required here.
		$edit_id  = isset( $_GET['edit_cat'] ) ? (int) $_GET['edit_cat'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$edit_row = $edit_id ? $this->get_category( $edit_id ) : array();

		$all_cats = $this->get_all_categories();
		?>
		<div class="wrap">
			<div class="mimamenu-page-header">
				<div>
					<h1 class="mimamenu-page-title"><?php echo esc_html__('Categories', 'mima-menu-builder'); ?></h1>
					<p class="mimamenu-page-description"><?php echo esc_html__('Organize menu sections, images, sorting, and category visibility.', 'mima-menu-builder'); ?></p>
				</div>
			</div>

			<div class="em-card-actions">
				<button type="button" id="em-add-category" class="em-btn em-btn-primary">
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

						<?php wp_nonce_field( 'mimamenu_category_nonce', 'mimamenu_category_nonce' ); ?>
						<input type="hidden" name="action" value="ezm_save_category">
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
			<div class="em-card big em-compact <?php echo empty( $all_cats ) ? 'em-list-empty' : ''; ?>" style="margin-top:12px;">
				<div class="em-card-title">Categories List</div>

				<div class="em-filterbox">
					<div class="em-filterbox__title">Filters</div>
					<div class="em-filterbox__grid em-filters-inline em-filters-compact">
						<div class="em-inline-field em-no-label">
							<select id="fc-cat" class="mimamenu-select" aria-label="Category" <?php disabled( empty( $all_cats ) ); ?>>
								<option value="">All categories</option>
								<?php foreach ( $all_cats as $filter_cat ) : ?>
									<?php
									$filter_label = '';
									foreach ( $langs as $filter_ln ) {
										$filter_label = trim( (string) ( $filter_cat->{"name_{$filter_ln}"} ?? '' ) );
										if ( '' !== $filter_label ) {
											break;
										}
									}
									if ( '' === $filter_label ) {
										$filter_label = '#' . (int) $filter_cat->id;
									}
									?>
									<option value="<?php echo esc_attr( $filter_label ); ?>"><?php echo esc_html( $filter_label ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>

						<div class="em-inline-field em-toggle">
							<label class="switch small"><input type="checkbox" id="fc-avail" aria-label="Available only" <?php disabled( empty( $all_cats ) ); ?>><span class="slider"></span></label>
							<span class="em-switchtext">Available only</span>
						</div>

						<div class="em-inline-field em-no-label">
							<input type="text" id="fc-search" class="em-search" placeholder="Search..." <?php disabled( empty( $all_cats ) ); ?>>
						</div>
					</div>
				</div>

				<?php if ( empty( $all_cats ) ) : ?>
					<div class="em-empty-line">No categories yet.</div>
				<?php else : ?>
					<div class="em-table-toolbar em-cats-bulkbar" aria-label="Bulk category actions">
						<div class="em-bulk-left">
							<label class="em-bulk-selectall">
								<input type="checkbox" id="emCatsSelectAll" aria-label="Select all visible categories">
								<span>Select all visible</span>
							</label>
							<span id="emCatsSelectedCount" class="em-muted">0 selected</span>
						</div>
						<div class="em-bulk-actions">
							<button type="button" class="em-btn em-btn-ghost em-cats-bulk-action" data-action="available" disabled>Mark Available</button>
							<button type="button" class="em-btn em-btn-ghost em-cats-bulk-action" data-action="unavailable" disabled>Mark Unavailable</button>
							<button type="button" class="em-btn em-btn-danger em-cats-bulk-action" data-action="delete" disabled>Delete Selected</button>
						</div>
					</div>

					<table class="em-table" id="emCatsTable">
						<thead>
							<tr>
								<th></th>
								<th class="em-check-col"><input type="checkbox" id="emCatsSelectAllHead" aria-label="Select all visible categories"></th>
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
						<?php foreach ( $all_cats as $c ) : ?>
							<?php
								$cat_names_for_search = array();
								foreach ( $langs as $search_ln ) {
									$cat_names_for_search[] = $c->{"name_{$search_ln}"} ?? '';
								}
							?>
							<tr data-id="<?php echo (int) $c->id; ?>"
								data-names="<?php echo esc_attr( implode( ' ', $cat_names_for_search ) ); ?>"
								data-avail="<?php echo $c->available ? '1' : '0'; ?>">
								<td class="drag-handle" aria-label="Drag to reorder">≡</td>
								<td class="em-check-col"><input type="checkbox" class="em-cat-check" value="<?php echo (int) $c->id; ?>" aria-label="Select category #<?php echo (int) $c->id; ?>"></td>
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
									<div class="em-actions-inline">
										<a class="em-btn-icon em-blue"
											href="<?php echo esc_url( admin_url( 'admin.php?page=mimamenu_categories&edit_cat=' . (int) $c->id ) ); ?>"
											title="Edit" aria-label="Edit category #<?php echo (int) $c->id; ?>">
											<span class="dashicons dashicons-edit" aria-hidden="true"></span>
										</a>

										<button type="button" class="em-btn-icon em-purple em-duplicate-cat"
											data-id="<?php echo (int) $c->id; ?>"
											title="Duplicate" aria-label="Duplicate category #<?php echo (int) $c->id; ?>">
											<span class="dashicons dashicons-admin-page" aria-hidden="true"></span>
										</button>

										<button type="button" class="em-btn-icon em-red em-delete-cat"
											data-id="<?php echo (int) $c->id; ?>"
											title="Delete" aria-label="Delete category #<?php echo (int) $c->id; ?>">
											<span class="dashicons dashicons-trash" aria-hidden="true"></span>
										</button>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>

			<script>
				window.ezmCats = {
					ajax: "<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>",
					nonce: "<?php echo esc_js( wp_create_nonce( 'mimamenu_categories' ) ); ?>"
				};
			</script>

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
		$langs = get_option( 'mimamenu_active_languages', array( 'en' ) );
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

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query is required for plugin admin/order data. Direct query is required for plugin admin/order data and should not be cached.
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM `wp_mimamenu_categories` WHERE id = %d',
				$id
			),
			ARRAY_A
		) ?: array();
	}

	/**
	 * Get all categories ordered.
	 *
	 * @return array
	 * @phpcsSuppress WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
	 */
	private function get_all_categories() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query is required for plugin admin/order data. Direct query is required for plugin admin/order data and should not be cached.
		return $wpdb->get_results(
			'SELECT * FROM `wp_mimamenu_categories` ORDER BY category_order ASC, id ASC'
		);
	}
}

