<?php
/**
 * The "keep this category" checkbox of the category screens.
 *
 * @package CreatorAssistantCategories
 */

declare( strict_types=1 );

namespace CreatorAssistantCategories\Admin;

use CreatorAssistantCategories\Config;
use CreatorAssistantCategories\Protected_Branches;
use WP_Term;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets the site owner protect a category from the plugin.
 *
 * Design decisions (agreed with the user): after an application the category
 * structure belongs to the plugin, and the categories made by hand are
 * adopted as topics or deleted. Some of them are not topics but serve the
 * theme or the menus ("Featured", "Editor's pick"): a flag on the category
 * protects the whole branch (Protected_Branches), instead of a list of
 * exceptions in the plugin's page, because the owner decides where the
 * category is created or edited. Only a category made by hand can be
 * protected, and a protected branch holds no category of the plugin: the
 * forms say why when the checkbox is not offered, and a protected category
 * that ends up under one of the plugin's loses the flag.
 */
final class Category_Protection {

	public const FIELD        = 'creator_assistant_categories_protected';
	public const NONCE_FIELD  = 'creator_assistant_categories_protection_nonce';
	public const NONCE_ACTION = 'creator_assistant_categories_protection';
	public const CAPABILITY   = 'manage_categories';
	public const COLUMN       = 'creator_assistant_categories_protected';
	public const LOST_NOTICE  = 'creator_assistant_categories_protection_lost_';

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'category_add_form_fields', array( self::class, 'render_add_field' ) );
		add_action( 'category_edit_form_fields', array( self::class, 'render_edit_field' ) );
		add_action( 'created_category', array( self::class, 'save_created' ), 10, 3 );
		add_action( 'edited_category', array( self::class, 'save_edited' ) );
		// After save_edited(): the flag it may have just set is checked too.
		add_action( 'edited_category', array( self::class, 'release_conflicts' ), 20 );
		add_action( 'admin_notices', array( self::class, 'render_lost_notice' ) );
		add_filter( 'manage_edit-category_columns', array( self::class, 'add_column' ) );
		add_filter( 'manage_category_custom_column', array( self::class, 'render_column' ), 10, 3 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_add_form_reset' ) );
	}

	/**
	 * Unticks the checkbox of the "Add New Category" form after a category is
	 * added. Handles admin_enqueue_scripts.
	 *
	 * WordPress adds the category over AJAX and then clears the text fields
	 * of the form, but not the checkboxes: without this, the next category
	 * added on the same screen would be protected too, without the owner
	 * ticking the box again. Inline on WordPress's own script of the screen
	 * (admin-tags), which sends the request: a file of ours would be loaded
	 * for three lines.
	 *
	 * @param mixed $hook_suffix The admin page (any value another plugin passes).
	 *
	 * @return void
	 */
	public static function enqueue_add_form_reset( $hook_suffix ): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( 'edit-tags.php' !== $hook_suffix || null === $screen || 'category' !== $screen->taxonomy ) {
			return;
		}

		// A response with <wp_error> means the category was not added: the
		// form keeps what the owner typed, the checkbox too. The second part
		// shows the warning of a category added under one of the plugin's
		// (render_branch_notice()) when the parent is chosen.
		wp_add_inline_script(
			'admin-tags',
			"jQuery( function ( $ ) {
				$( document ).ajaxSuccess( function ( event, xhr, settings ) {
					if ( 'string' === typeof settings.data && -1 !== settings.data.indexOf( 'action=add-tag' ) && -1 === String( xhr.responseText ).indexOf( '<wp_error' ) ) {
						$( '#creator-assistant-categories-protected' ).prop( 'checked', false );
					}
				} );
				var notice = $( '#creator-assistant-categories-branch-notice' );
				var below = notice.data( 'pluginBranch' ) || [];
				$( '#parent' ).on( 'change', function () {
					notice.prop( 'hidden', -1 === below.indexOf( parseInt( $( this ).val(), 10 ) ) );
				} );
			} );"
		);
	}

	/**
	 * Prints the checkbox on the "Add New Category" form, and the warning for
	 * a category added under one of the plugin's, which the form shows once
	 * a parent is chosen.
	 *
	 * @return void
	 */
	public static function render_add_field(): void {
		?>
		<div class="form-field">
			<?php self::render_checkbox( false, 'free' ); ?>
		</div>
		<?php
		self::render_branch_notice( false, Protected_Branches::under_plugin() );
	}

	/**
	 * Prints the checkbox on the "Edit Category" screen, or the reason why
	 * there is none.
	 *
	 * @param mixed $term The category being edited (any value another plugin passes).
	 *
	 * @return void
	 */
	public static function render_edit_field( $term ): void {
		if ( ! $term instanceof WP_Term ) {
			return;
		}

		$managed = '' !== (string) get_term_meta( $term->term_id, Config::MANAGED_META, true );
		$state   = $managed ? 'managed' : ( Protected_Branches::can_protect( $term->term_id ) ? 'free' : 'blocked' );

		?>
		<tr class="form-field">
			<th scope="row"><?php esc_html_e( 'Creator Assistant Categories', 'creator-assistant-categories' ); ?></th>
			<td>
				<?php
				self::render_checkbox( '' !== (string) get_term_meta( $term->term_id, Config::PROTECTED_META, true ), $state );

				// A hand-made category under one of the plugin's: warned on load.
				if ( ! $managed && in_array( (int) $term->parent, Protected_Branches::under_plugin(), true ) ) {
					self::render_branch_notice( true, array() );
				}
				?>
			</td>
		</tr>
		<?php
	}

	/**
	 * The checkbox with its explanation and the nonce, or the reason why the
	 * category cannot be protected.
	 *
	 * @param bool   $checked Whether the category is protected.
	 * @param string $state   'free' (can be protected), 'blocked' (a category of the plugin is above or below it) or 'managed' (it is one of the plugin's).
	 *
	 * @return void
	 */
	private static function render_checkbox( bool $checked, string $state ): void {
		if ( 'managed' === $state ) {
			?>
			<p class="description"><?php esc_html_e( 'This category was created by the analysis, so it cannot be protected: only the categories you made yourself can.', 'creator-assistant-categories' ); ?></p>
			<?php
			return;
		}

		// No referer field: the category forms already print one.
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD, false );
		?>
		<label for="creator-assistant-categories-protected">
			<input type="checkbox" id="creator-assistant-categories-protected" name="<?php echo esc_attr( self::FIELD ); ?>" value="1" <?php checked( $checked ); ?> <?php disabled( 'blocked' === $state ); ?>>
			<?php esc_html_e( 'Protect this category and its branch from Creator Assistant Categories', 'creator-assistant-categories' ); ?>
		</label>
		<?php if ( 'blocked' === $state ) : ?>
			<p class="description"><?php esc_html_e( 'It cannot be protected: a category created by the analysis is above or below it. Move this category out of the categories created by the analysis first.', 'creator-assistant-categories' ); ?></p>
		<?php endif; ?>
		<p class="description"><?php esc_html_e( 'Protected: a service category for your theme or other plugins (for example "Featured"). It is never used to classify articles, nor changed or deleted, and the categories above and below it are protected with it. Not protected: a suggestion for the analysis, which can adopt it as a topic category or delete it.', 'creator-assistant-categories' ); ?></p>
		<?php
	}

	/**
	 * The warning for a category made by hand under one of the plugin's.
	 *
	 * @param bool  $visible Whether it shows now (the edit screen) or only when the script finds a parent below the plugin's categories (the add form).
	 * @param int[] $below   Term IDs the add form's script compares the chosen parent with.
	 *
	 * @return void
	 */
	private static function render_branch_notice( bool $visible, array $below ): void {
		?>
		<div class="notice notice-warning inline" id="creator-assistant-categories-branch-notice" data-plugin-branch="<?php echo esc_attr( (string) wp_json_encode( array_values( $below ) ) ); ?>" <?php echo $visible ? '' : 'hidden'; ?>>
			<p><?php esc_html_e( 'This category is under a category created by the analysis: the next application may delete it, and it cannot be protected.', 'creator-assistant-categories' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Adds the "Protected" column to the list of categories. Handles
	 * manage_edit-category_columns.
	 *
	 * @param mixed $columns Column ID => title (any value another plugin passes).
	 *
	 * @return mixed
	 */
	public static function add_column( $columns ) {
		if ( is_array( $columns ) ) {
			$columns[ self::COLUMN ] = __( 'Protected', 'creator-assistant-categories' );
		}

		return $columns;
	}

	/**
	 * The content of the "Protected" column: "Protected" for the category the
	 * owner flagged, "Protected (branch of X)" for the ones the branch covers.
	 * Handles manage_category_custom_column.
	 *
	 * @param mixed $content     Content of the column so far.
	 * @param mixed $column_name Column ID.
	 * @param mixed $term_id     Category ID.
	 *
	 * @return mixed
	 */
	public static function render_column( $content, $column_name = '', $term_id = 0 ) {
		if ( self::COLUMN !== $column_name || ! is_numeric( $term_id ) ) {
			return $content;
		}

		$owners = Protected_Branches::owners( (int) $term_id );

		if ( array() === $owners ) {
			return $content;
		}

		if ( in_array( (int) $term_id, $owners, true ) ) {
			return esc_html__( 'Protected', 'creator-assistant-categories' );
		}

		$names = array();

		foreach ( $owners as $owner ) {
			$term = get_term( $owner, 'category' );

			if ( $term instanceof WP_Term ) {
				$names[] = $term->name;
			}
		}

		/* translators: %s: names of the protected categories whose branch holds this one. */
		return esc_html( sprintf( __( 'Protected (branch of %s)', 'creator-assistant-categories' ), implode( ', ', $names ) ) );
	}

	/**
	 * Saves the checkbox of the "Add New Category" form. Handles
	 * created_category.
	 *
	 * Only the category the form creates: WordPress passes the form's fields
	 * to wp_insert_term() as its arguments, so they carry action=add-tag. A
	 * category another plugin creates during the same request (hooked on the
	 * new one) comes with arguments of its own and is left alone.
	 *
	 * @param mixed $term_id The category ID (any value another plugin passes).
	 * @param mixed $tt_id   The term taxonomy ID (unused).
	 * @param mixed $args    The arguments of wp_insert_term().
	 *
	 * @return void
	 */
	public static function save_created( $term_id, $tt_id = 0, $args = array() ): void {
		unset( $tt_id );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- routing only, save() verifies the nonce.
		$request_action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';
		$taxonomy       = isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( 'add-tag' !== $request_action || 'category' !== $taxonomy || ! is_array( $args ) || 'add-tag' !== ( $args['action'] ?? '' ) ) {
			return;
		}

		self::save( $term_id );
	}

	/**
	 * Saves the checkbox of the "Edit Category" screen. Handles
	 * edited_category.
	 *
	 * Only the category being edited: another category updated during the
	 * same request (by another plugin) must not take this one's flag.
	 *
	 * @param mixed $term_id The category ID (any value another plugin passes).
	 *
	 * @return void
	 */
	public static function save_edited( $term_id ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- routing only, save() verifies the nonce.
		if ( ! isset( $_POST['tag_ID'] ) || ! is_numeric( $term_id ) || (int) $_POST['tag_ID'] !== (int) $term_id ) {
			return;
		}

		self::save( $term_id );
	}

	/**
	 * Saves the checkbox for a category the form is about.
	 *
	 * Only a request that comes from our form changes the flag: quick edit,
	 * the REST API and wp_insert_term() calls (the plugin's own included)
	 * save a category without the checkbox, and must not read its absence as
	 * "not protected".
	 *
	 * @param mixed $term_id The category ID.
	 *
	 * @return void
	 */
	private static function save( $term_id ): void {
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) || ! is_numeric( $term_id ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION ) || ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		if ( isset( $_POST[ self::FIELD ] ) ) {
			// Also checked here: the form does not offer the checkbox for a
			// category of the plugin, but a request can still send the field.
			if ( Protected_Branches::can_protect( (int) $term_id ) ) {
				update_term_meta( (int) $term_id, Config::PROTECTED_META, '1' );
			}
		} else {
			delete_term_meta( (int) $term_id, Config::PROTECTED_META );
		}
	}

	/**
	 * Takes the flag off the categories that ended up in a branch with a
	 * category of the plugin, and remembers it for the notice. Handles
	 * edited_category.
	 *
	 * Design decision (agreed with the user): a protected category moved
	 * under one of the plugin's loses the protection, since a protected branch
	 * holds no category of the plugin. Also done before every preview and
	 * application (Category_Applier), for the changes made by other means
	 * (quick edit, REST, other plugins).
	 *
	 * @return void
	 */
	public static function release_conflicts(): void {
		// Only the saves of the category screens (edit form and quick edit): the
		// check reads every category, and the application itself updates one per
		// category it moves. The other ways (REST, other plugins) are caught
		// before the preview and the application.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- routing only, nothing is saved from the request.
		$request_action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';

		if ( ! in_array( $request_action, array( 'editedtag', 'inline-save-tax' ), true ) ) {
			return;
		}

		$released = Protected_Branches::release_conflicts();

		if ( array() !== $released && get_current_user_id() > 0 ) {
			set_transient( self::LOST_NOTICE . get_current_user_id(), $released, 5 * MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Tells the user which categories lost the protection, once. Handles
	 * admin_notices.
	 *
	 * @return void
	 */
	public static function render_lost_notice(): void {
		$key  = self::LOST_NOTICE . get_current_user_id();
		$lost = get_transient( $key );

		if ( ! is_array( $lost ) ) {
			return;
		}

		delete_transient( $key );

		foreach ( $lost as $category ) {
			if ( ! is_array( $category ) || ! is_scalar( $category['name'] ?? null ) ) {
				continue;
			}

			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html(
				sprintf(
					/* translators: %s: category name. */
					__( 'The category “%s” is no longer protected: its branch now holds a category created by the analysis, and a protected branch cannot.', 'creator-assistant-categories' ),
					(string) $category['name']
				)
			) . '</p></div>';
		}
	}
}
