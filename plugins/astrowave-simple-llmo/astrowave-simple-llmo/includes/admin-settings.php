<?php
/**
 * Settings screen: organization details and the per-page list.
 *
 * @package Simple_LLMO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the settings screen under Settings.
 */
function simple_llmo_admin_menu() {
	add_options_page(
		__( 'Simple LLMO', 'astrowave-simple-llmo' ),
		__( 'Simple LLMO', 'astrowave-simple-llmo' ),
		'manage_options',
		'simple-llmo',
		'simple_llmo_render_settings_page'
	);
}
add_action( 'admin_menu', 'simple_llmo_admin_menu' );

/**
 * Registers the organization option.
 */
function simple_llmo_register_settings() {
	register_setting(
		'simple_llmo',
		'simple_llmo_organization',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'simple_llmo_sanitize_organization',
			'default'           => array(),
		)
	);

	register_setting(
		'simple_llmo_llms',
		'simple_llmo_llms_txt',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'simple_llmo_sanitize_checkbox',
			'default'           => '1',
		)
	);
}
add_action( 'admin_init', 'simple_llmo_register_settings' );

/**
 * Sanitizes a checkbox value to '1' or '0'.
 *
 * @param mixed $input Submitted value.
 * @return string
 */
function simple_llmo_sanitize_checkbox( $input ) {
	return '1' === (string) $input ? '1' : '0';
}

/**
 * Sanitizes the organization option.
 *
 * @param mixed $input Submitted value.
 * @return array<string, string>
 */
function simple_llmo_sanitize_organization( $input ) {
	$input = is_array( $input ) ? $input : array();
	$clean = array();

	foreach ( array( 'name', 'telephone', 'postal_code', 'region', 'locality', 'street' ) as $key ) {
		$clean[ $key ] = isset( $input[ $key ] ) && is_string( $input[ $key ] ) ? sanitize_text_field( $input[ $key ] ) : '';
	}

	$clean['description'] = isset( $input['description'] ) && is_string( $input['description'] )
		? trim( preg_replace( '/\s+/u', ' ', sanitize_textarea_field( $input['description'] ) ) )
		: '';

	$clean['logo'] = isset( $input['logo'] ) && is_string( $input['logo'] ) ? esc_url_raw( trim( $input['logo'] ), array( 'http', 'https' ) ) : '';

	$country          = isset( $input['country'] ) && is_string( $input['country'] ) ? strtoupper( trim( $input['country'] ) ) : '';
	$clean['country'] = preg_match( '/^[A-Z]{2}$/', $country ) ? $country : '';

	$same_as          = isset( $input['same_as'] ) && is_string( $input['same_as'] ) ? $input['same_as'] : '';
	$clean['same_as'] = implode( "\n", simple_llmo_parse_urls( $same_as ) );

	return $clean;
}

/**
 * Returns all pages in tree order with their depth.
 *
 * @return array<int, array{post:WP_Post,depth:int}>
 */
function simple_llmo_get_page_rows() {
	$pages = get_pages(
		array(
			'post_status' => array( 'publish', 'private', 'draft', 'pending', 'future' ),
			'sort_column' => 'menu_order,post_title',
		)
	);
	if ( ! $pages ) {
		return array();
	}

	$ids       = wp_list_pluck( $pages, 'ID' );
	$by_parent = array();
	foreach ( $pages as $page ) {
		// A page whose parent is not listed (for example, in the trash) is shown at the top level.
		$parent                 = in_array( $page->post_parent, $ids, true ) ? $page->post_parent : 0;
		$by_parent[ $parent ][] = $page;
	}

	$rows = array();
	$walk = function ( $parent, $depth ) use ( &$walk, &$rows, $by_parent ) {
		if ( empty( $by_parent[ $parent ] ) || $depth > 50 ) {
			return;
		}
		foreach ( $by_parent[ $parent ] as $page ) {
			$rows[] = array(
				'post'  => $page,
				'depth' => $depth,
			);
			$walk( $page->ID, $depth + 1 );
		}
	};
	$walk( 0, 0 );

	return $rows;
}

/**
 * Renders the settings screen.
 */
function simple_llmo_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects which tab to show.
	$tabs = array(
		'organization' => __( 'Organization', 'astrowave-simple-llmo' ),
		'pages'        => __( 'Pages', 'astrowave-simple-llmo' ),
		'llms'         => __( 'llms.txt', 'astrowave-simple-llmo' ),
	);
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects which tab to show.
	$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'organization';
	$tab  = isset( $tabs[ $tab ] ) ? $tab : 'organization';
	$base = admin_url( 'options-general.php?page=simple-llmo' );
	$seo  = simple_llmo_detect_seo_plugin();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Simple LLMO', 'astrowave-simple-llmo' ); ?></h1>

		<?php if ( '' !== $seo ) : ?>
			<div class="notice notice-warning inline">
				<p>
					<?php
					printf(
						/* translators: %s: name of the active SEO plugin. */
						esc_html__( '%s is active. To avoid duplicate structured data, Simple LLMO is not outputting anything.', 'astrowave-simple-llmo' ),
						esc_html( $seo )
					);
					?>
				</p>
			</div>
		<?php endif; ?>

		<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a notice. ?>
		<?php if ( 'pages' === $tab && isset( $_GET['updated'] ) ) : ?>
			<div class="notice notice-success inline is-dismissible">
				<p><?php esc_html_e( 'Settings saved.', 'astrowave-simple-llmo' ); ?></p>
			</div>
		<?php endif; ?>

		<h2 class="nav-tab-wrapper">
			<?php foreach ( $tabs as $key => $label ) : ?>
				<a href="<?php echo esc_url( add_query_arg( 'tab', $key, $base ) ); ?>" class="nav-tab<?php echo $key === $tab ? ' nav-tab-active' : ''; ?>">
					<?php echo esc_html( $label ); ?>
				</a>
			<?php endforeach; ?>
		</h2>

		<?php
		if ( 'pages' === $tab ) {
			simple_llmo_render_pages_tab();
		} elseif ( 'llms' === $tab ) {
			simple_llmo_render_llms_tab();
		} else {
			simple_llmo_render_organization_tab();
		}
		?>
	</div>
	<?php
}

/**
 * Renders the organization form.
 */
function simple_llmo_render_organization_tab() {
	$settings = simple_llmo_get_organization_settings();
	$fields   = array(
		'name'        => array(
			'label'       => __( 'Name', 'astrowave-simple-llmo' ),
			'description' => __( 'Company or site owner name. If empty, the site title is used.', 'astrowave-simple-llmo' ),
			'placeholder' => get_bloginfo( 'name' ),
		),
		'description' => array(
			'label'       => __( 'Description', 'astrowave-simple-llmo' ),
			'description' => __( 'One or two sentences on what the organization does.', 'astrowave-simple-llmo' ),
			'type'        => 'textarea',
		),
		'logo'        => array(
			'label'       => __( 'Logo URL', 'astrowave-simple-llmo' ),
			'description' => __( 'URL of a PNG or JPEG image, at least 112 x 112 px. If empty, the site icon is used.', 'astrowave-simple-llmo' ),
			'type'        => 'url',
		),
		'telephone'   => array(
			'label'       => __( 'Telephone', 'astrowave-simple-llmo' ),
			'description' => __( 'With the country code, for example +81-3-1234-5678.', 'astrowave-simple-llmo' ),
		),
		'postal_code' => array(
			'label' => __( 'Postal code', 'astrowave-simple-llmo' ),
		),
		'region'      => array(
			'label' => __( 'State / Prefecture', 'astrowave-simple-llmo' ),
		),
		'locality'    => array(
			'label' => __( 'City', 'astrowave-simple-llmo' ),
		),
		'street'      => array(
			'label' => __( 'Street address', 'astrowave-simple-llmo' ),
		),
		'country'     => array(
			'label'       => __( 'Country code', 'astrowave-simple-llmo' ),
			'description' => __( 'Two letters, for example JP.', 'astrowave-simple-llmo' ),
			'class'       => 'small-text',
			'maxlength'   => 2,
		),
		'same_as'     => array(
			'label'       => __( 'Official accounts (sameAs)', 'astrowave-simple-llmo' ),
			'description' => __( 'URLs of your official accounts and profiles, such as X, Facebook or Instagram. One URL per line. They show that these accounts belong to the same organization as this site.', 'astrowave-simple-llmo' ),
			'type'        => 'textarea',
		),
	);
	?>
	<p><?php esc_html_e( 'This information is output on every page as the Organization data. Only fill in what is also shown on your site. Empty fields are left out.', 'astrowave-simple-llmo' ); ?></p>

	<form method="post" action="options.php">
		<?php settings_fields( 'simple_llmo' ); ?>
		<table class="form-table" role="presentation">
			<?php foreach ( $fields as $key => $field ) : ?>
				<?php
				$id   = 'simple-llmo-' . $key;
				$name = 'simple_llmo_organization[' . $key . ']';
				$type = isset( $field['type'] ) ? $field['type'] : 'text';
				?>
				<tr>
					<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $field['label'] ); ?></label></th>
					<td>
						<?php if ( 'textarea' === $type ) : ?>
							<textarea id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" rows="3" class="large-text"><?php echo esc_textarea( $settings[ $key ] ); ?></textarea>
						<?php else : ?>
							<input
								type="<?php echo esc_attr( $type ); ?>"
								id="<?php echo esc_attr( $id ); ?>"
								name="<?php echo esc_attr( $name ); ?>"
								value="<?php echo esc_attr( $settings[ $key ] ); ?>"
								class="<?php echo esc_attr( isset( $field['class'] ) ? $field['class'] : 'regular-text' ); ?>"
								<?php if ( isset( $field['placeholder'] ) ) : ?>
									placeholder="<?php echo esc_attr( $field['placeholder'] ); ?>"
								<?php endif; ?>
								<?php if ( isset( $field['maxlength'] ) ) : ?>
									maxlength="<?php echo esc_attr( $field['maxlength'] ); ?>"
								<?php endif; ?>
							>
						<?php endif; ?>
						<?php if ( isset( $field['description'] ) ) : ?>
							<p class="description"><?php echo esc_html( $field['description'] ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</table>
		<?php submit_button(); ?>
	</form>
	<?php
}

/**
 * Renders the llms.txt setting.
 */
function simple_llmo_render_llms_tab() {
	$url = home_url( '/llms.txt' );
	?>
	<p><?php esc_html_e( 'llms.txt is a text file that lists the pages of your site for AI services. This plugin creates it from your pages, custom post types such as products, their FAQs and recent posts, and keeps it up to date automatically.', 'astrowave-simple-llmo' ); ?></p>

	<?php if ( simple_llmo_llms_txt_file_exists() ) : ?>
		<div class="notice notice-warning inline">
			<p><?php esc_html_e( 'An llms.txt file already exists in the site root. While it is there, the server shows that file instead of the one made by this plugin. To use this plugin\'s llms.txt, delete that file (and turn off the plugin that made it). To keep that file, uncheck the box below.', 'astrowave-simple-llmo' ); ?></p>
		</div>
	<?php endif; ?>

	<form method="post" action="options.php">
		<?php settings_fields( 'simple_llmo_llms' ); ?>
		<input type="hidden" name="simple_llmo_llms_txt" value="0">
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'llms.txt', 'astrowave-simple-llmo' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="simple_llmo_llms_txt" value="1" <?php checked( simple_llmo_llms_txt_setting_on() ); ?>>
						<?php esc_html_e( 'Output llms.txt', 'astrowave-simple-llmo' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Uncheck this if you do not need llms.txt, or if another plugin already makes one.', 'astrowave-simple-llmo' ); ?></p>
					<?php if ( simple_llmo_llms_txt_is_enabled() && ! simple_llmo_llms_txt_file_exists() ) : ?>
						<p><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $url ); ?></a></p>
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<?php submit_button(); ?>
	</form>
	<?php
}

/**
 * Shows which custom post types are included automatically. Display only, no settings.
 */
function simple_llmo_render_custom_post_types_note() {
	$links = array();
	foreach ( simple_llmo_custom_post_types() as $type ) {
		$object = get_post_type_object( $type );
		if ( ! $object ) {
			continue;
		}
		$name = esc_html( simple_llmo_plain_text( $object->labels->name ) );
		if ( current_user_can( $object->cap->edit_posts ) ) {
			$name = '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . $type ) ) . '">' . $name . '</a>';
		}
		$links[] = $name;
	}
	if ( ! $links ) {
		return;
	}
	?>
	<p>
		<?php
		echo wp_kses(
			sprintf(
				/* translators: %s: list of custom post type names. */
				__( 'Custom post types (included automatically): %s', 'astrowave-simple-llmo' ),
				wp_sprintf( '%l', $links )
			),
			array( 'a' => array( 'href' => array() ) )
		);
		?>
		<br>
		<?php esc_html_e( 'You can add an FAQ in the editor of each item. They are also listed in llms.txt.', 'astrowave-simple-llmo' ); ?>
	</p>
	<?php
}

/**
 * Renders the list of pages.
 */
function simple_llmo_render_pages_tab() {
	$rows = simple_llmo_get_page_rows();
	?>
	<p><?php esc_html_e( 'Structured data is output on every page automatically. Uncheck a page to turn it off there. To add an FAQ, open the page editor.', 'astrowave-simple-llmo' ); ?></p>

	<?php simple_llmo_render_custom_post_types_note(); ?>

	<?php if ( ! $rows ) : ?>
		<p><?php esc_html_e( 'No pages found.', 'astrowave-simple-llmo' ); ?></p>
		<?php return; ?>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="simple_llmo_save_pages">
		<?php wp_nonce_field( 'simple_llmo_save_pages' ); ?>

		<table class="widefat striped" style="max-width: 900px;">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Page', 'astrowave-simple-llmo' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Output', 'astrowave-simple-llmo' ); ?></th>
					<th scope="col"><?php esc_html_e( 'FAQ', 'astrowave-simple-llmo' ); ?></th>
					<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'astrowave-simple-llmo' ); ?></span></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<?php
					$page      = $row['post'];
					$title     = '' !== trim( $page->post_title ) ? $page->post_title : __( '(no title)', 'astrowave-simple-llmo' );
					$enabled   = ! get_post_meta( $page->ID, '_simple_llmo_disabled', true );
					$status    = 'publish' !== $page->post_status ? get_post_status_object( $page->post_status ) : null;
					$edit_link = get_edit_post_link( $page->ID );
					$field_id  = 'simple-llmo-output-' . $page->ID;
					?>
					<tr>
						<td>
							<input type="hidden" name="simple_llmo_listed[]" value="<?php echo esc_attr( $page->ID ); ?>">
							<label for="<?php echo esc_attr( $field_id ); ?>">
								<?php echo esc_html( str_repeat( '— ', $row['depth'] ) . $title ); ?>
							</label>
							<?php if ( $status ) : ?>
								<span class="post-state">— <?php echo esc_html( $status->label ); ?></span>
							<?php endif; ?>
						</td>
						<td>
							<input type="checkbox" id="<?php echo esc_attr( $field_id ); ?>" name="simple_llmo_output[]" value="<?php echo esc_attr( $page->ID ); ?>" <?php checked( $enabled ); ?>>
						</td>
						<td>
							<?php simple_llmo_print_faq_summary( $page->ID ); ?>
						</td>
						<td>
							<?php if ( $edit_link ) : ?>
								<a href="<?php echo esc_url( $edit_link ); ?>"><?php esc_html_e( 'Edit page', 'astrowave-simple-llmo' ); ?></a>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php submit_button(); ?>
	</form>
	<?php
}

/**
 * Saves which pages output structured data.
 */
function simple_llmo_handle_save_pages() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to change these settings.', 'astrowave-simple-llmo' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'simple_llmo_save_pages' );

	$listed  = isset( $_POST['simple_llmo_listed'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['simple_llmo_listed'] ) ) : array();
	$enabled = isset( $_POST['simple_llmo_output'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['simple_llmo_output'] ) ) : array();

	foreach ( $listed as $page_id ) {
		if ( ! $page_id || 'page' !== get_post_type( $page_id ) ) {
			continue;
		}
		if ( in_array( $page_id, $enabled, true ) ) {
			delete_post_meta( $page_id, '_simple_llmo_disabled' );
		} else {
			update_post_meta( $page_id, '_simple_llmo_disabled', '1' );
		}
	}

	wp_safe_redirect( admin_url( 'options-general.php?page=simple-llmo&tab=pages&updated=1' ) );
	exit;
}
add_action( 'admin_post_simple_llmo_save_pages', 'simple_llmo_handle_save_pages' );
