<?php
/**
 * Pantallas de administración.
 *
 * @package CINSIG_Certificados
 */

defined( 'ABSPATH' ) || exit;

class CINSIG_Admin {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 9 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_cinsig_save_courses', array( __CLASS__, 'save_courses' ) );
		add_action( 'admin_post_cinsig_save_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_post_cinsig_save_badges', array( __CLASS__, 'save_badges' ) );
		add_action( 'admin_post_cinsig_export', array( __CLASS__, 'export_csv' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CINSIG_FILE ), array( __CLASS__, 'plugin_links' ) );
	}

	/**
	 * Menú "Certificados".
	 */
	public static function menu() {
		add_menu_page( __( 'Certificates', 'insignio-certificados-insignias-tutor-lms' ), __( 'Certificates', 'insignio-certificados-insignias-tutor-lms' ), 'manage_options', 'cinsig-certificados', array( __CLASS__, 'page_issued' ), 'dashicons-awards', 56 );
		add_submenu_page( 'cinsig-certificados', __( 'Issued certificates', 'insignio-certificados-insignias-tutor-lms' ), __( 'Issued', 'insignio-certificados-insignias-tutor-lms' ), 'manage_options', 'cinsig-certificados', array( __CLASS__, 'page_issued' ) );
		add_submenu_page( 'cinsig-certificados', __( 'Assign template by course', 'insignio-certificados-insignias-tutor-lms' ), __( 'By course', 'insignio-certificados-insignias-tutor-lms' ), 'manage_options', 'cinsig-cursos', array( __CLASS__, 'page_courses' ) );
		add_submenu_page( 'cinsig-certificados', __( 'Badges', 'insignio-certificados-insignias-tutor-lms' ), __( 'Badges', 'insignio-certificados-insignias-tutor-lms' ), 'manage_options', 'cinsig-insignias', array( __CLASS__, 'page_badges' ) );
		add_submenu_page( 'cinsig-certificados', __( 'Certificate settings', 'insignio-certificados-insignias-tutor-lms' ), __( 'Settings', 'insignio-certificados-insignias-tutor-lms' ), 'manage_options', 'cinsig-ajustes', array( __CLASS__, 'page_settings' ) );
	}

	/**
	 * CSS en nuestras pantallas.
	 *
	 * @param string $hook Pantalla.
	 */
	public static function assets( $hook ) {
		if ( false !== strpos( (string) $hook, 'cinsig-' ) ) {
			wp_enqueue_style( 'cinsig-admin', CINSIG_URL . 'assets/css/admin.css', array(), CINSIG_VERSION );
		}
		if ( false !== strpos( (string) $hook, 'cinsig-ajustes' ) ) {
			wp_enqueue_media();
			wp_enqueue_script( 'cinsig-admin', CINSIG_URL . 'assets/js/cinsig-admin.js', array( 'jquery' ), CINSIG_VERSION, true );
			wp_localize_script(
				'cinsig-admin',
				'CINSIG_ADMIN',
				array(
					'logoTitle'  => __( 'Logo for certificates and badges', 'insignio-certificados-insignias-tutor-lms' ),
					'logoButton' => __( 'Use this logo', 'insignio-certificados-insignias-tutor-lms' ),
				)
			);
		}
	}

	/**
	 * Enlaces en la lista de plugins.
	 *
	 * @param array $links Enlaces.
	 * @return array
	 */
	public static function plugin_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . CINSIG_Templates::POST_TYPE ) ) . '">' . esc_html__( 'Templates', 'insignio-certificados-insignias-tutor-lms' ) . '</a>' );
		return $links;
	}

	/**
	 * Plantillas publicadas.
	 *
	 * @return WP_Post[]
	 */
	public static function templates() {
		return get_posts(
			array(
				'post_type'      => CINSIG_Templates::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
	}

	/**
	 * Tipo de contenido de cursos de Tutor.
	 *
	 * @return string
	 */
	public static function course_type() {
		return function_exists( 'tutor' ) && ! empty( tutor()->course_post_type ) ? tutor()->course_post_type : 'courses';
	}

	/**
	 * Aviso si no hay plantillas.
	 */
	private static function notice_no_templates() {
		if ( ! self::templates() ) {
			echo '<div class="notice notice-warning"><p>' . wp_kses_post(
				sprintf(
					/* translators: 1: opening link tag, 2: closing link tag */
					__( 'No templates have been published yet. %1$sCreate your first template%2$s by uploading your certificate design.', 'insignio-certificados-insignias-tutor-lms' ),
					'<a href="' . esc_url( admin_url( 'post-new.php?post_type=' . CINSIG_Templates::POST_TYPE ) ) . '">',
					'</a>'
				)
			) . '</p></div>';
		}
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Certificados emitidos.
	 */
	public static function page_issued() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insignio-certificados-insignias-tutor-lms' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Filtros de solo lectura del listado.
		$search   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$course   = isset( $_GET['course'] ) ? absint( $_GET['course'] ) : 0;
		$paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$per_page = 30;
		$data     = CINSIG_Data::list_completions( $paged, $per_page, $search, $course );
		$all      = CINSIG_Data::list_completions( 1, 1 );
		$courses  = get_posts(
			array(
				'post_type'      => self::course_type(),
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Issued certificates', 'insignio-certificados-insignias-tutor-lms' ); ?></h1>
			<a class="page-title-action" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . CINSIG_Templates::POST_TYPE ) ); ?>"><?php esc_html_e( 'Templates', 'insignio-certificados-insignias-tutor-lms' ); ?></a>
			<hr class="wp-header-end">
			<?php self::notice_no_templates(); ?>
			<p class="description"><?php esc_html_e( 'Every course completed in Tutor LMS generates a certificate with its own ID. This list is read directly from Tutor LMS and includes certificates issued before this plugin was installed; their previous links still work.', 'insignio-certificados-insignias-tutor-lms' ); ?></p>

			<div class="cinsig-stat"><strong><?php echo esc_html( number_format_i18n( $all['total'] ) ); ?></strong><?php echo esc_html( _n( 'certificate in total', 'certificates in total', (int) $all['total'], 'insignio-certificados-insignias-tutor-lms' ) ); ?></div>

			<form method="get" class="cinsig-filters">
				<input type="hidden" name="page" value="cinsig-certificados">
				<select name="course">
					<option value="0"><?php esc_html_e( 'All courses', 'insignio-certificados-insignias-tutor-lms' ); ?></option>
					<?php foreach ( $courses as $c ) : ?>
						<option value="<?php echo esc_attr( $c->ID ); ?>" <?php selected( $course, $c->ID ); ?>><?php echo esc_html( get_the_title( $c ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Name, email or ID', 'insignio-certificados-insignias-tutor-lms' ); ?>">
				<button class="button"><?php esc_html_e( 'Filter', 'insignio-certificados-insignias-tutor-lms' ); ?></button>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cinsig_export&course=' . $course . '&s=' . rawurlencode( $search ) ), 'cinsig_export' ) ); ?>"><?php esc_html_e( 'Export CSV', 'insignio-certificados-insignias-tutor-lms' ); ?></a>
			</form>

			<table class="widefat striped cinsig-admin-table">
				<thead><tr><th><?php esc_html_e( 'Student', 'insignio-certificados-insignias-tutor-lms' ); ?></th><th><?php esc_html_e( 'Email', 'insignio-certificados-insignias-tutor-lms' ); ?></th><th><?php esc_html_e( 'Course', 'insignio-certificados-insignias-tutor-lms' ); ?></th><th><?php esc_html_e( 'Completed', 'insignio-certificados-insignias-tutor-lms' ); ?></th><th><?php esc_html_e( 'Certificate ID', 'insignio-certificados-insignias-tutor-lms' ); ?></th><th><?php esc_html_e( 'Template', 'insignio-certificados-insignias-tutor-lms' ); ?></th><th></th></tr></thead>
				<tbody>
				<?php if ( ! $data['rows'] ) : ?>
					<tr><td colspan="7"><?php esc_html_e( 'No certificates found.', 'insignio-certificados-insignias-tutor-lms' ); ?></td></tr>
				<?php endif; ?>
				<?php
				foreach ( $data['rows'] as $r ) :
					$u   = get_userdata( $r->user_id );
					$tid = CINSIG_Data::template_for_course( $r->course_id );
					?>
					<tr>
						<td><?php echo $u ? '<a href="' . esc_url( get_edit_user_link( $u->ID ) ) . '">' . esc_html( $u->display_name ) . '</a>' : '<em>' . esc_html__( 'Deleted user', 'insignio-certificados-insignias-tutor-lms' ) . '</em>'; ?></td>
						<td><?php echo esc_html( $u ? $u->user_email : '' ); ?></td>
						<td><?php echo esc_html( get_the_title( $r->course_id ) ); ?></td>
						<td><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' H:i', strtotime( $r->date ) ) ); ?></td>
						<td><code><?php echo esc_html( strtoupper( $r->hash ) ); ?></code></td>
						<td><?php echo $tid ? esc_html( get_the_title( $tid ) ) : '<span style="color:#b32d2e">' . esc_html__( 'No template', 'insignio-certificados-insignias-tutor-lms' ) . '</span>'; ?></td>
						<td><?php if ( $r->hash ) : ?><a class="button button-small" target="_blank" href="<?php echo esc_url( CINSIG_Data::certificate_url( $r->hash ) ); ?>"><?php esc_html_e( 'View', 'insignio-certificados-insignias-tutor-lms' ); ?></a><?php endif; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php
			$pages = (int) ceil( $data['total'] / $per_page );
			if ( $pages > 1 ) {
				echo '<div class="tablenav"><div class="tablenav-pages">';
				echo paginate_links( // phpcs:ignore
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'format'  => '',
						'current' => $paged,
						'total'   => $pages,
					)
				);
				echo '</div></div>';
			}
			?>
		</div>
		<?php
	}

	/**
	 * Exporta CSV de emitidos.
	 */
	public static function export_csv() {
		check_admin_referer( 'cinsig_export' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insignio-certificados-insignias-tutor-lms' ) );
		}
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$course = isset( $_GET['course'] ) ? absint( $_GET['course'] ) : 0;
		$data   = CINSIG_Data::list_completions( 1, 100000, $search, $course );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=certificados-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Salida directa del CSV (BOM para Excel).
		fputcsv(
			$out,
			array(
				__( 'Student', 'insignio-certificados-insignias-tutor-lms' ),
				__( 'Email', 'insignio-certificados-insignias-tutor-lms' ),
				__( 'Course', 'insignio-certificados-insignias-tutor-lms' ),
				__( 'Completed', 'insignio-certificados-insignias-tutor-lms' ),
				__( 'Certificate ID', 'insignio-certificados-insignias-tutor-lms' ),
				__( 'Link', 'insignio-certificados-insignias-tutor-lms' ),
			)
		);
		foreach ( $data['rows'] as $r ) {
			$u = get_userdata( $r->user_id );
			fputcsv(
				$out,
				array(
					$u ? $u->display_name : '',
					$u ? $u->user_email : '',
					html_entity_decode( get_the_title( $r->course_id ), ENT_QUOTES, 'UTF-8' ),
					$r->date,
					strtoupper( $r->hash ),
					$r->hash ? CINSIG_Data::certificate_url( $r->hash ) : '',
				)
			);
		}
		fclose( $out ); // phpcs:ignore
		exit;
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Asignación por curso.
	 */
	public static function page_courses() {
		$templates = self::templates();
		$settings  = CINSIG_Data::settings();
		$default   = (int) $settings['default_template'];
		$courses   = get_posts(
			array(
				'post_type'      => self::course_type(),
				'post_status'    => array( 'publish', 'private', 'draft', 'pending', 'future' ),
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$def_name  = $default && CINSIG_Data::is_valid_template( $default ) ? get_the_title( $default ) : '';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Certificate template by course', 'insignio-certificados-insignias-tutor-lms' ); ?></h1>
			<?php
			self::notice_no_templates();
			if ( isset( $_GET['updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo muestra un aviso.
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Assignments saved.', 'insignio-certificados-insignias-tutor-lms' ) . '</p></div>';
			}
			?>
			<p>
			<?php
			echo wp_kses_post(
				sprintf(
					/* translators: 1: default template name, 2: opening link tag, 3: closing link tag */
					__( 'Default template: %1$s — %2$schange%3$s. Courses set to “Default” use that template.', 'insignio-certificados-insignias-tutor-lms' ),
					'<strong>' . ( $def_name ? esc_html( $def_name ) : esc_html__( 'none', 'insignio-certificados-insignias-tutor-lms' ) ) . '</strong>',
					'<a href="' . esc_url( admin_url( 'admin.php?page=cinsig-ajustes' ) ) . '">',
					'</a>'
				)
			);
			?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cinsig_save_courses">
				<?php wp_nonce_field( 'cinsig_save_courses' ); ?>
				<table class="widefat striped cinsig-admin-table">
					<thead><tr><th><?php esc_html_e( 'Course', 'insignio-certificados-insignias-tutor-lms' ); ?></th><th><?php esc_html_e( 'Status', 'insignio-certificados-insignias-tutor-lms' ); ?></th><th><?php esc_html_e( 'Issued certificates', 'insignio-certificados-insignias-tutor-lms' ); ?></th><th><?php esc_html_e( 'Template', 'insignio-certificados-insignias-tutor-lms' ); ?></th></tr></thead>
					<tbody>
					<?php
					foreach ( $courses as $c ) :
						$cur   = (string) get_post_meta( $c->ID, CINSIG_Data::META_COURSE_TEMPLATE, true );
						$count = CINSIG_Data::list_completions( 1, 1, '', $c->ID )['total'];
						?>
						<tr>
							<td><strong><?php echo esc_html( get_the_title( $c ) ); ?></strong></td>
							<td><?php echo esc_html( get_post_status_object( $c->post_status )->label ); ?></td>
							<td><?php echo esc_html( $count ); ?></td>
							<td>
								<select name="cinsig_course[<?php echo esc_attr( $c->ID ); ?>]">
									<option value="0" <?php selected( '' === $cur || '0' === $cur ); ?>><?php esc_html_e( 'Default', 'insignio-certificados-insignias-tutor-lms' ); ?><?php echo $def_name ? ' (' . esc_html( $def_name ) . ')' : ''; ?></option>
									<?php foreach ( $templates as $t ) : ?>
										<option value="<?php echo esc_attr( $t->ID ); ?>" <?php selected( $cur, (string) $t->ID ); ?>><?php echo esc_html( get_the_title( $t ) ); ?></option>
									<?php endforeach; ?>
									<option value="-1" <?php selected( $cur, '-1' ); ?>><?php esc_html_e( 'No certificate', 'insignio-certificados-insignias-tutor-lms' ); ?></option>
								</select>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php submit_button( __( 'Save assignments', 'insignio-certificados-insignias-tutor-lms' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Guarda asignaciones por curso.
	 */
	public static function save_courses() {
		check_admin_referer( 'cinsig_save_courses' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insignio-certificados-insignias-tutor-lms' ) );
		}
		$map = isset( $_POST['cinsig_course'] ) && is_array( $_POST['cinsig_course'] ) ? wp_unslash( $_POST['cinsig_course'] ) : array(); // phpcs:ignore
		foreach ( $map as $course_id => $tpl ) {
			$course_id = absint( $course_id );
			$tpl       = (int) $tpl;
			if ( self::course_type() !== get_post_type( $course_id ) ) {
				continue;
			}
			if ( 0 === $tpl ) {
				delete_post_meta( $course_id, CINSIG_Data::META_COURSE_TEMPLATE );
			} elseif ( -1 === $tpl || CINSIG_Data::is_valid_template( $tpl ) ) {
				update_post_meta( $course_id, CINSIG_Data::META_COURSE_TEMPLATE, (string) $tpl );
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=cinsig-cursos&updated=1' ) );
		exit;
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Ajustes.
	 */
	public static function page_settings() {
		$s     = CINSIG_Data::settings();
		$pages = get_pages( array( 'post_status' => 'publish' ) );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Certificate settings', 'insignio-certificados-insignias-tutor-lms' ); ?></h1>
			<?php
			if ( isset( $_GET['updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo muestra un aviso.
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'insignio-certificados-insignias-tutor-lms' ) . '</p></div>';
			}
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cinsig_save_settings">
				<?php wp_nonce_field( 'cinsig_save_settings' ); ?>
				<?php
				$brand    = CINSIG_Brand::get();
				$detected = CINSIG_Brand::detect();
				$auto     = '' === $s['brand_primary'] && '' === $s['brand_accent'];
				?>
				<h2><?php esc_html_e( 'Brand', 'insignio-certificados-insignias-tutor-lms' ); ?></h2>
				<p><?php esc_html_e( 'Certificates, badges and buttons use your site’s logo, name and colors. They are detected automatically; change them here if you want different ones.', 'insignio-certificados-insignias-tutor-lms' ); ?></p>
				<div class="cinsig-brand-preview">
					<?php if ( $brand['logo_url'] ) : ?>
						<img src="<?php echo esc_url( $brand['logo_url'] ); ?>" alt="">
					<?php endif; ?>
					<span class="sw" style="background:<?php echo esc_attr( $brand['primary'] ); ?>" title="<?php esc_attr_e( 'Primary', 'insignio-certificados-insignias-tutor-lms' ); ?>"></span>
					<span class="sw" style="background:<?php echo esc_attr( $brand['accent'] ); ?>" title="<?php esc_attr_e( 'Accent', 'insignio-certificados-insignias-tutor-lms' ); ?>"></span>
					<?php /* translators: %s: where the brand colors were taken from (theme, Elementor, etc.) */ ?>
					<span><strong><?php echo esc_html( $brand['name'] ); ?></strong><small><?php echo esc_html( sprintf( __( 'Colors taken from: %s', 'insignio-certificados-insignias-tutor-lms' ), $brand['source'] ) ); ?></small></span>
				</div>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Name', 'insignio-certificados-insignias-tutor-lms' ); ?></th>
						<td>
							<input type="text" name="brand_name" value="<?php echo esc_attr( $s['brand_name'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) ); ?>">
							<p class="description"><?php esc_html_e( 'Empty = site name. Used in {site_name}, as the organization on LinkedIn and on the certificate page.', 'insignio-certificados-insignias-tutor-lms' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Logo', 'insignio-certificados-insignias-tutor-lms' ); ?></th>
						<td>
							<input type="hidden" name="brand_logo" id="cinsig-brand-logo" value="<?php echo (int) $s['brand_logo']; ?>">
							<button type="button" class="button" id="cinsig-brand-logo-pick"><?php esc_html_e( 'Choose logo', 'insignio-certificados-insignias-tutor-lms' ); ?></button>
							<button type="button" class="button-link" id="cinsig-brand-logo-clear" <?php echo $s['brand_logo'] ? '' : 'hidden'; ?>><?php esc_html_e( 'Use the site logo', 'insignio-certificados-insignias-tutor-lms' ); ?></button>
							<p class="description"><?php esc_html_e( 'If none is chosen, the theme logo (Appearance → Customize → Site Identity) or the site icon is used.', 'insignio-certificados-insignias-tutor-lms' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Colors', 'insignio-certificados-insignias-tutor-lms' ); ?></th>
						<td>
							<label><input type="checkbox" name="brand_auto" id="cinsig-brand-auto" value="1" <?php checked( $auto ); ?>> <?php esc_html_e( 'Use my site colors', 'insignio-certificados-insignias-tutor-lms' ); ?><?php echo $detected['source'] ? ' (' . esc_html( $detected['source'] ) . ')' : ''; ?></label>
							<p class="cinsig-brand-colors" <?php echo $auto ? 'hidden' : ''; ?>>
								<label><?php esc_html_e( 'Primary', 'insignio-certificados-insignias-tutor-lms' ); ?> <input type="color" name="brand_primary" value="<?php echo esc_attr( $brand['primary'] ); ?>"></label>
								&nbsp;&nbsp;
								<label><?php esc_html_e( 'Accent', 'insignio-certificados-insignias-tutor-lms' ); ?> <input type="color" name="brand_accent" value="<?php echo esc_attr( $brand['accent'] ); ?>"></label>
							</p>
							<?php if ( ! $detected['source'] ) : ?>
								<p class="description"><?php esc_html_e( 'We couldn’t find colors in your theme or in Elementor, so blue and gold are used. Uncheck the box to choose your own.', 'insignio-certificados-insignias-tutor-lms' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Certificates', 'insignio-certificados-insignias-tutor-lms' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Default template', 'insignio-certificados-insignias-tutor-lms' ); ?></th>
						<td>
							<select name="default_template">
								<option value="0"><?php esc_html_e( '— None —', 'insignio-certificados-insignias-tutor-lms' ); ?></option>
								<?php foreach ( self::templates() as $t ) : ?>
									<option value="<?php echo esc_attr( $t->ID ); ?>" <?php selected( (int) $s['default_template'], $t->ID ); ?>><?php echo esc_html( get_the_title( $t ) ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Used for every course that has no template assigned.', 'insignio-certificados-insignias-tutor-lms' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Date format', 'insignio-certificados-insignias-tutor-lms' ); ?></th>
						<td>
							<input type="text" name="date_format" value="<?php echo esc_attr( $s['date_format'] ); ?>" class="regular-text">
							<p class="description">
							<?php
							echo wp_kses_post(
								sprintf(
									/* translators: 1: example date, 2: opening link tag, 3: closing link tag */
									__( 'Current example: %1$s. Use the %2$sPHP format%3$s.', 'insignio-certificados-insignias-tutor-lms' ),
									'<strong>' . esc_html( date_i18n( $s['date_format'] ) ) . '</strong>',
									'<a href="https://wordpress.org/documentation/article/customize-date-and-time-format/" target="_blank" rel="noopener">',
									'</a>'
								)
							);
							?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Instructor name', 'insignio-certificados-insignias-tutor-lms' ); ?></th>
						<td>
							<input type="text" name="instructor_name" value="<?php echo esc_attr( $s['instructor_name'] ); ?>" class="regular-text">
							<p class="description"><?php esc_html_e( 'Fixed value for {instructor_name}. Empty = author of each course.', 'insignio-certificados-insignias-tutor-lms' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Button text', 'insignio-certificados-insignias-tutor-lms' ); ?></th>
						<td><input type="text" name="button_label" value="<?php echo esc_attr( $s['button_label'] ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Menu in the student dashboard', 'insignio-certificados-insignias-tutor-lms' ); ?></th>
						<td><input type="text" name="menu_label" value="<?php echo esc_attr( $s['menu_label'] ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Base page for certificates', 'insignio-certificados-insignias-tutor-lms' ); ?></th>
						<td>
							<select name="verify_page">
								<?php /* translators: %s: home page URL with the certificate parameter */ ?>
								<option value="0"><?php echo esc_html( sprintf( __( 'Home page (%s)', 'insignio-certificados-insignias-tutor-lms' ), home_url( '/' ) . '?cert_hash=…' ) ); ?></option>
								<?php foreach ( $pages as $p ) : ?>
									<option value="<?php echo esc_attr( $p->ID ); ?>" <?php selected( (int) $s['verify_page'], $p->ID ); ?>><?php echo esc_html( $p->post_title ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description">
							<?php
							echo wp_kses_post(
								sprintf(
									/* translators: 1: URL parameter, 2: shortcode */
									__( 'The %1$s links work on any URL of the site, including those generated earlier by Tutor LMS Pro. This only defines how new links look. For a certificate lookup on a page, use the shortcode %2$s.', 'insignio-certificados-insignias-tutor-lms' ),
									'<code>?cert_hash=</code>',
									'<code>[cinsig_verificar_certificado]</code>'
								)
							);
							?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row">LinkedIn</th>
						<td>
							<label><input type="checkbox" name="linkedin_enabled" value="1" <?php checked( $s['linkedin_enabled'] ); ?>> <?php esc_html_e( 'Show the “Add to LinkedIn” button to the student (on their certificate, their certificate list and their badges)', 'insignio-certificados-insignias-tutor-lms' ); ?></label>
							<p style="margin-top:10px"><label><?php esc_html_e( 'Issuing organization', 'insignio-certificados-insignias-tutor-lms' ); ?><br><input type="text" name="linkedin_org_name" value="<?php echo esc_attr( $s['linkedin_org_name'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( $brand['name'] ); ?>"></label></p>
							<p><label><?php esc_html_e( 'LinkedIn company page ID (optional)', 'insignio-certificados-insignias-tutor-lms' ); ?><br><input type="text" name="linkedin_org_id" value="<?php echo esc_attr( $s['linkedin_org_id'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'E.g. 12345678', 'insignio-certificados-insignias-tutor-lms' ); ?>"></label></p>
							<p class="description">
							<?php
							echo wp_kses_post(
								sprintf(
									/* translators: %s: example LinkedIn admin URL */
									__( 'With the ID, LinkedIn shows the company logo next to the certificate. It is the number in the URL of the company page admin panel (%s). Without an ID, the name above is used.', 'insignio-certificados-insignias-tutor-lms' ),
									'linkedin.com/company/<strong>12345678</strong>/admin'
								)
							);
							?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Fonts', 'insignio-certificados-insignias-tutor-lms' ); ?></th>
						<td>
							<label><input type="checkbox" name="google_fonts" value="1" <?php checked( $s['google_fonts'] ); ?>> <?php esc_html_e( 'Load certificate fonts from Google Fonts', 'insignio-certificados-insignias-tutor-lms' ); ?></label>
							<p class="description"><?php esc_html_e( 'If you turn this off, certificates use the visitor’s system fonts and no connection to Google is made.', 'insignio-certificados-insignias-tutor-lms' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Verification', 'insignio-certificados-insignias-tutor-lms' ); ?></th>
						<td><label><input type="checkbox" name="show_verify_box" value="1" <?php checked( $s['show_verify_box'] ); ?>> <?php esc_html_e( 'Show a “Valid certificate” box with the details below the certificate', 'insignio-certificados-insignias-tutor-lms' ); ?></label></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Included templates', 'insignio-certificados-insignias-tutor-lms' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Ready-made designs with your logo and colors, with the fields already placed. Each button creates a new template; existing ones are not modified.', 'insignio-certificados-insignias-tutor-lms' ); ?></p>
			<p class="cinsig-preset-row">
				<?php foreach ( CINSIG_Presets::styles() as $slug => $label ) : ?>
					<?php /* translators: %s: design name */ ?>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cinsig_install_preset&style=' . $slug ), 'cinsig_install_preset' ) ); ?>"><?php echo esc_html( sprintf( __( 'Create “%s”', 'insignio-certificados-insignias-tutor-lms' ), $label ) ); ?></a>
				<?php endforeach; ?>
			</p>

			<?php if ( ! defined( 'CINSIGP_VERSION' ) ) : ?>
				<?php $pro_url = (string) apply_filters( 'cinsig_pro_url', CINSIG_PRO_URL ); ?>
				<div class="cinsig-pro-box">
					<h2><?php esc_html_e( 'Certificates and Badges Pro', 'insignio-certificados-insignias-tutor-lms' ); ?></h2>
					<p><?php esc_html_e( 'Optional add-on with LMS statistics and Excel export, your own background image on certificates, custom badges per course, automatic certificate delivery by email, and more designs.', 'insignio-certificados-insignias-tutor-lms' ); ?></p>
					<?php if ( $pro_url ) : ?>
						<p><a class="button" href="<?php echo esc_url( $pro_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Learn about the Pro version', 'insignio-certificados-insignias-tutor-lms' ); ?></a></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Shortcodes', 'insignio-certificados-insignias-tutor-lms' ); ?></h2>
			<ul style="list-style:disc;padding-left:20px">
				<li><code>[cinsig_mis_certificados]</code> — <?php esc_html_e( 'list of certificates for the logged-in student.', 'insignio-certificados-insignias-tutor-lms' ); ?></li>
				<?php /* translators: %s: shortcode attribute example */ ?>
				<li><code>[cinsig_certificado_boton]</code> — <?php echo wp_kses_post( sprintf( __( 'certificate button for the current course (for course templates built with Elementor). Accepts %s.', 'insignio-certificados-insignias-tutor-lms' ), '<code>course_id="123"</code>' ) ); ?></li>
				<li><code>[cinsig_verificar_certificado]</code> — <?php esc_html_e( 'form to verify a certificate by its ID.', 'insignio-certificados-insignias-tutor-lms' ); ?></li>
				<?php /* translators: %s: shortcode attribute example */ ?>
				<li><code>[cinsig_insignias]</code> — <?php echo wp_kses_post( sprintf( __( 'student badges (earned and not yet earned). %s hides the locked ones.', 'insignio-certificados-insignias-tutor-lms' ), '<code>mostrar="ganadas"</code>' ) ); ?></li>
				<li><code>[cinsig_insignias_resumen n="6"]</code> — <?php esc_html_e( 'compact row of badges for home pages.', 'insignio-certificados-insignias-tutor-lms' ); ?></li>
			</ul>
		</div>
		<?php
	}

	/**
	 * Guarda ajustes.
	 */
	public static function save_settings() {
		check_admin_referer( 'cinsig_save_settings' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insignio-certificados-insignias-tutor-lms' ) );
		}
		$s                     = CINSIG_Data::settings();
		$tpl                   = isset( $_POST['default_template'] ) ? absint( $_POST['default_template'] ) : 0;
		$s['default_template'] = ( $tpl && CINSIG_Data::is_valid_template( $tpl ) ) ? $tpl : 0;
		$s['date_format']      = isset( $_POST['date_format'] ) && '' !== trim( wp_unslash( $_POST['date_format'] ) ) ? sanitize_text_field( wp_unslash( $_POST['date_format'] ) ) : __( 'F j, Y', 'insignio-certificados-insignias-tutor-lms' ); // phpcs:ignore
		$s['instructor_name']  = isset( $_POST['instructor_name'] ) ? sanitize_text_field( wp_unslash( $_POST['instructor_name'] ) ) : '';
		$s['button_label']     = isset( $_POST['button_label'] ) && '' !== $_POST['button_label'] ? sanitize_text_field( wp_unslash( $_POST['button_label'] ) ) : __( 'View certificate', 'insignio-certificados-insignias-tutor-lms' );
		$s['menu_label']       = isset( $_POST['menu_label'] ) && '' !== $_POST['menu_label'] ? sanitize_text_field( wp_unslash( $_POST['menu_label'] ) ) : __( 'Certificates', 'insignio-certificados-insignias-tutor-lms' );
		$s['verify_page']      = isset( $_POST['verify_page'] ) ? absint( $_POST['verify_page'] ) : 0;
		$s['show_verify_box']  = empty( $_POST['show_verify_box'] ) ? 0 : 1;
		$s['google_fonts']     = empty( $_POST['google_fonts'] ) ? 0 : 1;
		$s['linkedin_enabled']  = empty( $_POST['linkedin_enabled'] ) ? 0 : 1;
		$s['linkedin_org_name'] = isset( $_POST['linkedin_org_name'] ) ? sanitize_text_field( wp_unslash( $_POST['linkedin_org_name'] ) ) : '';
		$s['linkedin_org_id']   = isset( $_POST['linkedin_org_id'] ) ? preg_replace( '/\D/', '', wp_unslash( $_POST['linkedin_org_id'] ) ) : ''; // phpcs:ignore
		$s['brand_name']        = isset( $_POST['brand_name'] ) ? sanitize_text_field( wp_unslash( $_POST['brand_name'] ) ) : '';
		$s['brand_logo']        = isset( $_POST['brand_logo'] ) ? absint( $_POST['brand_logo'] ) : 0;
		if ( ! empty( $_POST['brand_auto'] ) ) {
			$s['brand_primary'] = '';
			$s['brand_accent']  = '';
		} else {
			$s['brand_primary'] = isset( $_POST['brand_primary'] ) ? (string) sanitize_hex_color( wp_unslash( $_POST['brand_primary'] ) ) : '';
			$s['brand_accent']  = isset( $_POST['brand_accent'] ) ? (string) sanitize_hex_color( wp_unslash( $_POST['brand_accent'] ) ) : '';
		}
		update_option( CINSIG_Data::OPTION, $s );
		CINSIG_Brand::flush();
		wp_safe_redirect( admin_url( 'admin.php?page=cinsig-ajustes&updated=1' ) );
		exit;
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Insignias.
	 */
	public static function page_badges() {
		$s = CINSIG_Data::settings();
		?>
		<div class="wrap cinsig-badges-admin">
			<h1><?php esc_html_e( 'Badges', 'insignio-certificados-insignias-tutor-lms' ); ?></h1>
			<?php
			if ( isset( $_GET['updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo muestra un aviso. // phpcs:ignore
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Badges saved.', 'insignio-certificados-insignias-tutor-lms' ) . '</p></div>';
			}
			?>
			<p><?php esc_html_e( 'Each course has its own badge: students earn it automatically when they complete the course in Tutor LMS (courses they already completed count too). If you don’t upload an image, a badge generated with the brand colors is used.', 'insignio-certificados-insignias-tutor-lms' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cinsig_save_badges">
				<?php wp_nonce_field( 'cinsig_save_badges' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'General', 'insignio-certificados-insignias-tutor-lms' ); ?></th>
						<td>
							<label><input type="checkbox" name="badges_enabled" value="1" <?php checked( $s['badges_enabled'] ); ?>> <?php esc_html_e( 'Enable badges', 'insignio-certificados-insignias-tutor-lms' ); ?></label><br>
							<label><input type="checkbox" name="badges_popup" value="1" <?php checked( $s['badges_popup'] ); ?>> <?php esc_html_e( 'Show the “New badge!” notice (with confetti) when a student earns one', 'insignio-certificados-insignias-tutor-lms' ); ?></label><br>
							<label><input type="checkbox" name="badges_milestones" value="1" <?php checked( $s['badges_milestones'] ); ?>> <?php esc_html_e( 'Badges for number of courses completed (1, 3, 5, 10 and 20)', 'insignio-certificados-insignias-tutor-lms' ); ?></label>
							<p style="margin-top:10px"><label><?php esc_html_e( 'Colors for generated badges', 'insignio-certificados-insignias-tutor-lms' ); ?><br>
								<select name="badges_colors">
									<option value="brand" <?php selected( $s['badges_colors'], 'brand' ); ?>><?php esc_html_e( 'Shades of my brand colors', 'insignio-certificados-insignias-tutor-lms' ); ?></option>
									<option value="varied" <?php selected( $s['badges_colors'], 'varied' ); ?>><?php esc_html_e( 'Varied (purple, blue, green, coral…)', 'insignio-certificados-insignias-tutor-lms' ); ?></option>
								</select></label></p>
							<p style="margin-top:10px"><label><?php esc_html_e( 'Name in the student dashboard menu', 'insignio-certificados-insignias-tutor-lms' ); ?><br><input type="text" name="badges_menu_label" value="<?php echo esc_attr( $s['badges_menu_label'] ); ?>" class="regular-text"></label></p>
						</td>
					</tr>
				</table>
				<h2><?php esc_html_e( 'Badge for each course', 'insignio-certificados-insignias-tutor-lms' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Uncheck a course so it does not award a badge.', 'insignio-certificados-insignias-tutor-lms' ); ?></p>
				<table class="widefat striped cinsig-badges-table">
					<thead><tr><th style="width:80px"><?php esc_html_e( 'Badge', 'insignio-certificados-insignias-tutor-lms' ); ?></th><th style="width:60px"><?php esc_html_e( 'Active', 'insignio-certificados-insignias-tutor-lms' ); ?></th><th><?php esc_html_e( 'Course', 'insignio-certificados-insignias-tutor-lms' ); ?></th></tr></thead>
					<tbody>
					<?php
					foreach ( CINSIG_Badges::courses() as $c ) :
						$cfg   = CINSIG_Badges::course_config( $c->ID );
						$title = CINSIG_Badges::short_title( get_the_title( $c ) );
						$badge = CINSIG_Badges::course_badge( $c->ID );
						$badge = $badge ? $badge : array(
							'img'  => CINSIG_Badges::svg_uri( CINSIG_Badges::icon_for( $title ), CINSIG_Badges::palette( $c->ID ) ),
							'name' => $title,
						);
						?>
						<tr>
							<td><img src="<?php echo esc_attr( $badge['img'] ); ?>" alt="" style="width:56px;height:62px;object-fit:contain"></td>
							<td><input type="hidden" name="b[<?php echo (int) $c->ID; ?>][seen]" value="1"><input type="checkbox" name="b[<?php echo (int) $c->ID; ?>][enabled]" value="1" <?php checked( $cfg['enabled'] ); ?>></td>
							<td><strong><?php echo esc_html( $badge['name'] ); ?></strong><?php echo 'private' === $c->post_status ? ' <em>' . esc_html__( '(private)', 'insignio-certificados-insignias-tutor-lms' ) . '</em>' : ''; ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php do_action( 'cinsig_badges_admin_after' ); ?>
				<?php submit_button( __( 'Save badges', 'insignio-certificados-insignias-tutor-lms' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Guarda insignias.
	 */
	public static function save_badges() {
		check_admin_referer( 'cinsig_save_badges' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insignio-certificados-insignias-tutor-lms' ) );
		}
		$s                      = array();
		$s['badges_enabled']    = empty( $_POST['badges_enabled'] ) ? 0 : 1;
		$s['badges_popup']      = empty( $_POST['badges_popup'] ) ? 0 : 1;
		$s['badges_milestones'] = empty( $_POST['badges_milestones'] ) ? 0 : 1;
		$s['badges_colors']     = isset( $_POST['badges_colors'] ) && 'varied' === $_POST['badges_colors'] ? 'varied' : 'brand';
		$s['badges_menu_label'] = isset( $_POST['badges_menu_label'] ) && '' !== trim( wp_unslash( $_POST['badges_menu_label'] ) ) ? sanitize_text_field( wp_unslash( $_POST['badges_menu_label'] ) ) : __( 'Badges', 'insignio-certificados-insignias-tutor-lms' ); // phpcs:ignore
		CINSIG_Data::update_settings( $s );
		$rows = isset( $_POST['b'] ) && is_array( $_POST['b'] ) ? wp_unslash( $_POST['b'] ) : array(); // phpcs:ignore
		foreach ( CINSIG_Badges::courses() as $c ) {
			if ( ! isset( $rows[ $c->ID ] ) ) {
				continue;
			}
			$cfg            = CINSIG_Badges::course_config( $c->ID );
			$cfg['enabled'] = empty( $rows[ $c->ID ]['enabled'] ) ? 0 : 1;
			update_post_meta( $c->ID, CINSIG_Badges::META_COURSE, $cfg );
		}
		update_option( 'cinsig_flush_rewrite', 1 );
		wp_safe_redirect( admin_url( 'admin.php?page=cinsig-insignias&updated=1' ) );
		exit;
	}
}
