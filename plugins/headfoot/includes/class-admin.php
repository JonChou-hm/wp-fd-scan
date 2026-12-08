<?php
/**
 * Admin screens: meta box, notices, and the target search.
 *
 * @package HeadFoot
 */

namespace HeadFoot;

defined( 'ABSPATH' ) || exit;

/**
 * Meta box, admin notices, and the AJAX search for specific targets.
 */
class Admin {

	const NONCE_FIELD  = 'headfoot_meta_box_nonce';
	const NONCE_ACTION = 'headfoot_save_meta_box';
	const SEARCH_NONCE = 'headfoot_search_targets';
	const SEARCH_LIMIT = 20;

	/**
	 * Adds the hooks.
	 */
	public function __construct() {
		// Priority 1 on the generic hook registers the box before SEO plugins, which use priority 10. Same-priority boxes keep registration order.
		add_action( 'add_meta_boxes', [ $this, 'add_meta_box' ], 1 );
		add_action( 'save_post_' . Post_Type::POST_TYPE, [ $this, 'save' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
		add_action( 'wp_ajax_' . self::SEARCH_NONCE, [ $this, 'search_targets' ] );
		add_action( 'admin_notices', [ $this, 'notices' ] );
		add_filter( 'enter_title_here', [ $this, 'title_placeholder' ], 10, 2 );
		add_filter( 'manage_' . Post_Type::POST_TYPE . '_posts_columns', [ $this, 'columns' ] );
		add_action( 'manage_' . Post_Type::POST_TYPE . '_posts_custom_column', [ $this, 'column_content' ], 10, 2 );
		add_action( 'restrict_manage_posts', [ $this, 'type_filter' ] );
		add_action( 'pre_get_posts', [ $this, 'apply_type_filter' ] );
	}

	/**
	 * Adds the columns Type, Display Rules, and Shortcode before the date.
	 *
	 * @param array $columns List table columns.
	 * @return array
	 */
	public function columns( $columns ) {
		$date = isset( $columns['date'] ) ? $columns['date'] : '';
		unset( $columns['date'] );

		$columns['headfoot_type']      = esc_html__( 'Type', 'headfoot' );
		$columns['headfoot_rules']     = esc_html__( 'Display Rules', 'headfoot' );
		$columns['headfoot_shortcode'] = esc_html__( 'Shortcode', 'headfoot' );

		if ( $date ) {
			$columns['date'] = $date;
		}

		return $columns;
	}

	/**
	 * Prints the content of the custom columns.
	 *
	 * @param string $column  Column name.
	 * @param int    $post_id Post ID.
	 * @return void
	 */
	public function column_content( $column, $post_id ) {
		switch ( $column ) {
			case 'headfoot_type':
				echo esc_html( Post_Type::get_type_label( get_post_meta( $post_id, Post_Type::META_TYPE, true ) ) );
				break;

			case 'headfoot_rules':
				$include = get_post_meta( $post_id, Post_Type::META_INCLUDE, true );
				$exclude = get_post_meta( $post_id, Post_Type::META_EXCLUDE, true );
				$roles   = get_post_meta( $post_id, Post_Type::META_ROLES, true );

				$include = is_array( $include ) ? $include : [];
				$exclude = is_array( $exclude ) ? $exclude : [];
				$roles   = is_array( $roles ) ? $roles : [];

				if ( empty( $include ) ) {
					echo '<span class="headfoot-rules-empty">' . esc_html__( 'No display rule. The template never shows.', 'headfoot' ) . '</span>';
				} else {
					echo esc_html( implode( ', ', array_map( [ Rules::class, 'get_label' ], $include ) ) );
				}

				if ( ! empty( $exclude ) ) {
					/* translators: %s: Comma separated rule labels. */
					echo '<br><span class="headfoot-rules-exclude">' . esc_html( sprintf( __( 'Except: %s', 'headfoot' ), implode( ', ', array_map( [ Rules::class, 'get_label' ], $exclude ) ) ) ) . '</span>';
				}

				if ( ! empty( $roles ) && ! in_array( 'all', $roles, true ) ) {
					$options = Rules::get_role_options();
					$labels  = [];

					foreach ( $roles as $role ) {
						$labels[] = isset( $options[ $role ] ) ? $options[ $role ] : $role;
					}

					/* translators: %s: Comma separated role labels. */
					echo '<br><span class="headfoot-rules-roles">' . esc_html( sprintf( __( 'Users: %s', 'headfoot' ), implode( ', ', $labels ) ) ) . '</span>';
				}
				break;

			case 'headfoot_shortcode':
				printf(
					'<input type="text" class="code headfoot-shortcode-field" readonly onfocus="this.select();" value="%s">',
					esc_attr( '[' . Shortcode::TAG . ' id="' . (int) $post_id . '"]' )
				);
				break;
		}
	}

	/**
	 * Prints the type dropdown above the list table.
	 *
	 * @param string $post_type Post type of the list table.
	 * @return void
	 */
	public function type_filter( $post_type ) {
		if ( Post_Type::POST_TYPE !== $post_type ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only filter of the list table.
		$current = isset( $_GET['headfoot_type'] ) ? sanitize_key( wp_unslash( $_GET['headfoot_type'] ) ) : '';
		?>
		<label class="screen-reader-text" for="headfoot-type-filter"><?php esc_html_e( 'Filter by type', 'headfoot' ); ?></label>
		<select name="headfoot_type" id="headfoot-type-filter">
			<option value=""><?php esc_html_e( 'All types', 'headfoot' ); ?></option>
			<?php foreach ( Post_Type::get_types() as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current, $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Applies the type dropdown to the list table query.
	 *
	 * @param \WP_Query $query Current query.
	 * @return void
	 */
	public function apply_type_filter( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || Post_Type::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only filter of the list table.
		$type = isset( $_GET['headfoot_type'] ) ? sanitize_key( wp_unslash( $_GET['headfoot_type'] ) ) : '';

		if ( ! isset( Post_Type::get_types()[ $type ] ) ) {
			return;
		}

		$meta_query   = (array) $query->get( 'meta_query' );
		$meta_query[] = [
			'key'   => Post_Type::META_TYPE,
			'value' => $type,
		];

		$query->set( 'meta_query', $meta_query ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
	}

	/**
	 * Tells whether the current screen belongs to the plugin.
	 *
	 * @return bool
	 */
	private function is_plugin_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return $screen && Post_Type::POST_TYPE === $screen->post_type;
	}

	/**
	 * Registers the meta box.
	 *
	 * @param string $post_type Post type of the edit screen.
	 * @return void
	 */
	public function add_meta_box( $post_type ) {
		if ( Post_Type::POST_TYPE !== $post_type ) {
			return;
		}

		add_meta_box(
			'headfoot-template-settings',
			esc_html__( 'Template Settings', 'headfoot' ),
			[ $this, 'render_meta_box' ],
			Post_Type::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Changes the title placeholder on the edit screen.
	 *
	 * @param string   $placeholder Placeholder text.
	 * @param \WP_Post $post        Post object.
	 * @return string
	 */
	public function title_placeholder( $placeholder, $post ) {
		if ( $post && Post_Type::POST_TYPE === $post->post_type ) {
			return esc_html__( 'Template name, for example Main Header', 'headfoot' );
		}

		return $placeholder;
	}

	/**
	 * Loads the meta box assets on the edit screen.
	 *
	 * @param string $hook Current admin page.
	 * @return void
	 */
	public function enqueue( $hook ) {
		if ( ! $this->is_plugin_screen() ) {
			return;
		}

		if ( 'edit.php' === $hook ) {
			wp_enqueue_style( 'headfoot-list-table', HEADFOOT_URL . 'assets/admin/list-table.css', [], HEADFOOT_VERSION );
			return;
		}

		if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) ) {
			return;
		}

		wp_enqueue_style( 'headfoot-meta-box', HEADFOOT_URL . 'assets/admin/meta-box.css', [], HEADFOOT_VERSION );
		wp_enqueue_script( 'headfoot-meta-box', HEADFOOT_URL . 'assets/admin/meta-box.js', [ 'jquery', 'jquery-ui-autocomplete' ], HEADFOOT_VERSION, true );
		wp_localize_script(
			'headfoot-meta-box',
			'headfootMetaBox',
			[
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( self::SEARCH_NONCE ),
				'action'    => self::SEARCH_NONCE,
				'specific'  => Rules::SPECIFIC,
				'noResults' => esc_html__( 'No results.', 'headfoot' ),
			]
		);
	}

	/**
	 * Prints the meta box.
	 *
	 * @param \WP_Post $post Current post.
	 * @return void
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );

		$type    = Post_Type::sanitize_type( get_post_meta( $post->ID, Post_Type::META_TYPE, true ) );
		$include = get_post_meta( $post->ID, Post_Type::META_INCLUDE, true );
		$exclude = get_post_meta( $post->ID, Post_Type::META_EXCLUDE, true );
		$roles   = get_post_meta( $post->ID, Post_Type::META_ROLES, true );
		$canvas  = get_post_meta( $post->ID, Post_Type::META_CANVAS, true );

		$include = is_array( $include ) ? $include : [];
		$exclude = is_array( $exclude ) ? $exclude : [];
		$roles   = is_array( $roles ) ? $roles : [];

		// A new template starts with the rule Entire Website.
		if ( 'auto-draft' === $post->post_status && empty( $include ) ) {
			$include = [ 'global' ];
		}
		?>
		<table class="form-table headfoot-meta-box" role="presentation">
			<tbody>
				<tr>
					<th scope="row"><label for="headfoot_type"><?php esc_html_e( 'Type', 'headfoot' ); ?></label></th>
					<td>
						<select name="headfoot_type" id="headfoot_type">
							<?php foreach ( Post_Type::get_types() as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $type, $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Display On', 'headfoot' ); ?></th>
					<td>
						<?php $this->render_rule_list( 'headfoot_include_rules', $include, 'headfoot-include-rules' ); ?>
						<p class="description"><?php esc_html_e( 'The template shows on every request that matches one of these rules. A template with no rule never shows.', 'headfoot' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Do Not Display On', 'headfoot' ); ?></th>
					<td>
						<?php $this->render_rule_list( 'headfoot_exclude_rules', $exclude, 'headfoot-exclude-rules' ); ?>
						<p class="description"><?php esc_html_e( 'An exclusion always wins over a display rule.', 'headfoot' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="headfoot_user_roles"><?php esc_html_e( 'User Roles', 'headfoot' ); ?></label></th>
					<td>
						<select name="headfoot_user_roles[]" id="headfoot_user_roles" multiple size="6">
							<?php foreach ( Rules::get_role_options() as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( in_array( $value, $roles, true ) ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Hold Ctrl or Cmd to select several. An empty selection shows the template to everyone.', 'headfoot' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Elementor Canvas', 'headfoot' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="headfoot_show_on_canvas" value="1" <?php checked( '1', $canvas ); ?>>
							<?php esc_html_e( 'Enable on pages that use the Elementor Canvas page template', 'headfoot' ); ?>
						</label>
					</td>
				</tr>
			</tbody>
		</table>
		<template id="tmpl-headfoot-rule-row"><?php $this->render_rule_row( '', '' ); ?></template>
		<?php
	}

	/**
	 * Prints a repeatable list of rule rows.
	 *
	 * @param string $name  Field name without brackets.
	 * @param array  $rules Stored rules.
	 * @param string $id    HTML id of the list.
	 * @return void
	 */
	private function render_rule_list( $name, $rules, $id ) {
		?>
		<div class="headfoot-rule-list" id="<?php echo esc_attr( $id ); ?>" data-name="<?php echo esc_attr( $name . '[]' ); ?>">
			<?php foreach ( $rules as $rule ) : ?>
				<?php $this->render_rule_row( $name . '[]', $rule ); ?>
			<?php endforeach; ?>
		</div>
		<button type="button" class="button headfoot-add-rule" data-target="#<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Add Rule', 'headfoot' ); ?></button>
		<?php
	}

	/**
	 * Prints one rule row.
	 *
	 * @param string $name Field name with brackets, or an empty string for the row template.
	 * @param string $rule Stored rule, or an empty string.
	 * @return void
	 */
	private function render_rule_row( $name, $rule ) {
		$specific = Rules::is_specific( $rule );
		$selected = $specific ? Rules::SPECIFIC : $rule;
		?>
		<div class="headfoot-rule-row">
			<select class="headfoot-rule-select" aria-label="<?php esc_attr_e( 'Rule', 'headfoot' ); ?>">
				<?php foreach ( Rules::get_groups() as $group ) : ?>
					<?php
					if ( empty( $group['rules'] ) || ! is_array( $group['rules'] ) ) {
						continue;
					}
					?>
					<optgroup label="<?php echo esc_attr( $group['label'] ); ?>">
						<?php foreach ( $group['rules'] as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $selected, (string) $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</optgroup>
				<?php endforeach; ?>
			</select>
			<span class="headfoot-rule-target" <?php echo $specific ? '' : 'hidden'; ?>>
				<input type="text" class="headfoot-rule-search" autocomplete="off" placeholder="<?php esc_attr_e( 'Search pages, posts, and terms', 'headfoot' ); ?>" value="<?php echo $specific ? esc_attr( Rules::get_label( $rule ) ) : ''; ?>">
			</span>
			<input type="hidden" class="headfoot-rule-value" <?php echo $name ? 'name="' . esc_attr( $name ) . '"' : ''; ?> value="<?php echo esc_attr( $rule ); ?>">
			<button type="button" class="button-link headfoot-rule-remove" aria-label="<?php esc_attr_e( 'Remove rule', 'headfoot' ); ?>"><span class="dashicons dashicons-no-alt"></span></button>
		</div>
		<?php
	}

	/**
	 * Saves the meta box.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function save( $post_id ) {
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$type = isset( $_POST['headfoot_type'] ) ? sanitize_key( wp_unslash( $_POST['headfoot_type'] ) ) : 'header';
		update_post_meta( $post_id, Post_Type::META_TYPE, Post_Type::sanitize_type( $type ) );

		update_post_meta( $post_id, Post_Type::META_INCLUDE, Rules::sanitize_list( $this->read_list( 'headfoot_include_rules' ) ) );
		update_post_meta( $post_id, Post_Type::META_EXCLUDE, Rules::sanitize_list( $this->read_list( 'headfoot_exclude_rules' ) ) );
		update_post_meta( $post_id, Post_Type::META_ROLES, Rules::sanitize_roles( $this->read_list( 'headfoot_user_roles' ) ) );

		update_post_meta( $post_id, Post_Type::META_CANVAS, empty( $_POST['headfoot_show_on_canvas'] ) ? '0' : '1' );

		Elementor\Panel_Controls::sync_page_settings( $post_id );
	}

	/**
	 * Reads a list field from the request.
	 *
	 * The nonce test in save() runs before this method.
	 *
	 * @param string $field Field name.
	 * @return array
	 */
	private function read_list( $field ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in save().
		if ( ! isset( $_POST[ $field ] ) || ! is_array( $_POST[ $field ] ) ) {
			return [];
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in save().
		return array_map( 'sanitize_text_field', wp_unslash( $_POST[ $field ] ) );
	}

	/**
	 * Answers the AJAX search for specific targets.
	 *
	 * Returns at most 20 posts and terms that the current user can read.
	 *
	 * @return void
	 */
	public function search_targets() {
		check_ajax_referer( self::SEARCH_NONCE, 'nonce' );

		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_send_json_error( esc_html__( 'You are not allowed to search targets.', 'headfoot' ), 403 );
		}

		$term = isset( $_GET['term'] ) ? sanitize_text_field( wp_unslash( $_GET['term'] ) ) : '';
		$term = trim( $term );

		if ( '' === $term ) {
			wp_send_json( [] );
		}

		$results    = [];
		$post_types = array_diff(
			get_post_types( [ 'public' => true ] ),
			[ Post_Type::POST_TYPE, 'attachment', 'elementor_library', 'e-landing-page', 'e-floating-buttons' ]
		);

		if ( is_numeric( $term ) ) {
			$post = get_post( (int) $term );

			if ( $post && in_array( $post->post_type, $post_types, true ) && current_user_can( 'read_post', $post->ID ) ) {
				$results[] = $this->post_result( $post );
			}
		}

		$posts = get_posts(
			[
				's'                => $term,
				'post_type'        => array_values( $post_types ),
				'post_status'      => [ 'publish', 'private', 'draft', 'pending', 'future' ],
				'posts_per_page'   => self::SEARCH_LIMIT,
				'no_found_rows'    => true,
				'suppress_filters' => false,
				'lang'             => '', // Polylang: search every language.
			]
		);

		foreach ( $posts as $post ) {
			if ( ! current_user_can( 'read_post', $post->ID ) ) {
				continue;
			}

			$results[ 'post:' . $post->ID ] = $this->post_result( $post );
		}

		$results = array_values( array_unique( $results, SORT_REGULAR ) );

		if ( count( $results ) < self::SEARCH_LIMIT ) {
			$taxonomies = array_diff( get_taxonomies( [ 'public' => true ] ), [ 'post_format' ] );
			$terms      = get_terms(
				[
					'taxonomy'   => array_values( $taxonomies ),
					'name__like' => $term,
					'number'     => self::SEARCH_LIMIT - count( $results ),
					'hide_empty' => false,
					'lang'       => '', // Polylang: search every language.
				]
			);

			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $found ) {
					$results[] = [
						'value' => 'term:' . $found->term_id,
						'label' => Rules::get_label( 'term:' . $found->term_id ),
					];
				}
			}
		}

		wp_send_json( array_slice( $results, 0, self::SEARCH_LIMIT ) );
	}

	/**
	 * Builds one search result for a post.
	 *
	 * @param \WP_Post $post Post object.
	 * @return array
	 */
	private function post_result( $post ) {
		return [
			'value' => 'post:' . $post->ID,
			'label' => Rules::get_label( 'post:' . $post->ID ),
		];
	}

	/**
	 * Prints the admin notices.
	 *
	 * @return void
	 */
	public function notices() {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}

		$screen    = get_current_screen();
		$screen_id = $screen ? $screen->id : '';
		$on_plugin = $this->is_plugin_screen();

		if ( Plugin::instance()->is_uae_active() && ( $on_plugin || 'plugins' === $screen_id ) ) {
			printf(
				'<div class="notice notice-warning"><p>%s</p></div>',
				esc_html__( 'HeadFoot renders nothing while Elementor Header & Footer Builder (Ultimate Addons for Elementor) is active. Deactivate one of the two plugins.', 'headfoot' )
			);
			return;
		}

		if ( $on_plugin && ! Settings::is_settings_screen() && 'generic' === Compat\Theme_Loader::get_method() && ! Compat\Theme_Loader::get_known_theme() ) {
			printf(
				'<div class="notice notice-info"><p>%s</p></div>',
				sprintf(
					/* translators: 1: Theme name, 2: Link to the configuration page. */
					esc_html__( 'The theme %1$s has no dedicated integration. The plugin replaces the header.php and footer.php files of the theme with a generic fallback. If the page layout breaks, change the theme integration in the %2$s.', 'headfoot' ),
					'<strong>' . esc_html( wp_get_theme()->get( 'Name' ) ) . '</strong>',
					'<a href="' . esc_url( Settings::get_url() ) . '">' . esc_html__( 'Header & Footer Settings', 'headfoot' ) . '</a>'
				)
			);
		}
	}
}
