<?php
/**
 * Reports: created from a template, filled in on the edit screen, previewed and exported as a PDF.
 *
 * A report keeps its own copy of the template definition (_recapkit_definition), taken when it's created, so later
 * template edits never change it. Its values are one array (_recapkit_values, keyed by block id) and its cover
 * details another (_recapkit_details).
 *
 * @package RecapKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reports.
 */
final class RecapKit_Reports {

	const META_TEMPLATE = '_recapkit_template_id';
	const META_DEF      = '_recapkit_definition';
	const META_VALUES   = '_recapkit_values';
	const META_DETAILS  = '_recapkit_details';

	/** Hooks. */
	public static function init() {
		add_action( 'admin_post_recapkit_new_report', array( __CLASS__, 'handle_new' ) );
		add_action( 'admin_post_recapkit_preview', array( __CLASS__, 'handle_preview' ) );
		add_action( 'admin_post_recapkit_pdf', array( __CLASS__, 'handle_pdf' ) );
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'load-post-new.php', array( __CLASS__, 'redirect_new' ) );
		add_action( 'add_meta_boxes_' . RecapKit_Post_Types::REPORT, array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post_' . RecapKit_Post_Types::REPORT, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'manage_' . RecapKit_Post_Types::REPORT . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . RecapKit_Post_Types::REPORT . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_filter( 'enter_title_here', array( __CLASS__, 'title_placeholder' ), 10, 2 );
		add_action( 'edit_form_after_title', array( __CLASS__, 'after_title' ) );
		add_filter( 'post_updated_messages', array( __CLASS__, 'messages' ) );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'saved_status' ), 10, 2 );
	}

	/**
	 * A report saved from its screen is "published": reports are never public, and this keeps "Draft" off the list.
	 * Whether it's ready to send is the review status (RecapKit_Review), not the post status.
	 */
	public static function saved_status( $data, $postarr ) {
		if ( RecapKit_Post_Types::REPORT === $data['post_type'] && isset( $postarr['recapkit_nonce'] ) && in_array( $data['post_status'], array( 'auto-draft', 'draft', 'pending', 'future' ), true ) ) {
			$data['post_status'] = 'publish';
		}
		return $data;
	}

	/* ------------------------------------------------------------------ data */

	/** A report's definition (its copy of the template). */
	public static function definition( $post_id ) {
		$def = get_post_meta( $post_id, self::META_DEF, true );
		return is_array( $def ) ? $def : array(
			'sections' => array(),
			'cover'    => '',
			'name'     => '',
		);
	}

	/** A report's values, keyed by block id. */
	public static function values( $post_id ) {
		$values = get_post_meta( $post_id, self::META_VALUES, true );
		return is_array( $values ) ? $values : array();
	}

	/** A report's cover details. */
	public static function details( $post_id ) {
		$details = get_post_meta( $post_id, self::META_DETAILS, true );
		return array_merge(
			array(
				'client'   => '',
				'website'  => '',
				'date'     => '',
				'period'   => '',
				'prepared' => '',
			),
			is_array( $details ) ? $details : array()
		);
	}

	/* ------------------------------------------------------------------ creating a report */

	/** post-new.php for reports goes to the template chooser, which creates the report with its template. */
	public static function redirect_new() {
		if ( RecapKit_Post_Types::REPORT === sanitize_key( wp_unslash( $_GET['post_type'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing
			wp_safe_redirect( RecapKit_Plugin::url( 'recapkit-add' ) );
			exit;
		}
	}

	/** Reports › Add report: pick a template. */
	public static function chooser_page() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$templates = RecapKit_Templates::all( true );
		?>
		<div class="wrap recapkit-wrap">
			<h1><?php esc_html_e( 'Add report', 'recapkit' ); ?></h1>
			<?php if ( ! $templates ) : ?>
				<div class="recapkit-empty">
					<span class="dashicons dashicons-media-document" aria-hidden="true"></span>
					<h2><?php esc_html_e( 'No templates yet', 'recapkit' ); ?></h2>
					<?php if ( current_user_can( 'manage_options' ) ) : ?>
						<p><?php esc_html_e( 'A report is made from a template: the sections and blocks your team fills in. Start from a ready-made one or build your own.', 'recapkit' ); ?></p>
						<p><a class="button button-primary button-hero" href="<?php echo esc_url( RecapKit_Plugin::url( 'recapkit-templates', array( 'action' => 'new' ) ) ); ?>"><?php esc_html_e( 'Create a template', 'recapkit' ); ?></a></p>
					<?php else : ?>
						<p><?php esc_html_e( 'An administrator needs to create a template first, in Reports › Templates.', 'recapkit' ); ?></p>
					<?php endif; ?>
				</div>
			<?php else : ?>
				<p class="recapkit-lead"><?php esc_html_e( 'Which template is this report for?', 'recapkit' ); ?></p>
				<div class="recapkit-cards">
					<?php foreach ( $templates as $template ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="recapkit-card">
							<input type="hidden" name="action" value="recapkit_new_report">
							<input type="hidden" name="template" value="<?php echo esc_attr( (string) $template['id'] ); ?>">
							<?php wp_nonce_field( 'recapkit_new_report' ); ?>
							<h2 class="recapkit-card-title"><?php echo esc_html( $template['name'] ); ?></h2>
							<?php if ( '' !== $template['description'] ) : ?>
								<p class="recapkit-card-text"><?php echo esc_html( $template['description'] ); ?></p>
							<?php endif; ?>
							<p class="recapkit-card-meta">
								<?php
								/* translators: %d: number of sections */
								echo esc_html( sprintf( _n( '%d section', '%d sections', count( $template['sections'] ), 'recapkit' ), count( $template['sections'] ) ) );
								?>
							</p>
							<button type="submit" class="button button-primary">
								<?php esc_html_e( 'Start report', 'recapkit' ); ?>
								<span class="screen-reader-text">
									<?php
									/* translators: %s: template name */
									echo esc_html( sprintf( __( 'from %s', 'recapkit' ), $template['name'] ) );
									?>
								</span>
							</button>
						</form>
					<?php endforeach; ?>
				</div>
				<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<p><a href="<?php echo esc_url( RecapKit_Plugin::url( 'recapkit-templates' ) ); ?>"><?php esc_html_e( 'Manage templates', 'recapkit' ); ?></a></p>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Creates a draft report from a template and opens it. */
	public static function handle_new() {
		check_admin_referer( 'recapkit_new_report' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You can\'t add reports.', 'recapkit' ), 403 );
		}
		$template = RecapKit_Templates::get( absint( $_POST['template'] ?? 0 ) );
		if ( ! $template || ! $template['active'] ) {
			wp_die( esc_html__( 'That template isn\'t available.', 'recapkit' ), 404 );
		}
		$id = wp_insert_post(
			array(
				'post_type'   => RecapKit_Post_Types::REPORT,
				'post_status' => 'auto-draft', // a real report on its first save; WordPress clears abandoned ones after a week
				'post_title'  => '',
				'post_author' => get_current_user_id(),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			wp_die( esc_html( $id->get_error_message() ) );
		}
		$def    = array(
			'name'     => $template['name'],
			'cover'    => $template['cover'],
			'sections' => $template['sections'],
		);
		$values = array();
		foreach ( $def['sections'] as $section ) {
			foreach ( $section['blocks'] as $block ) {
				$default = RecapKit_Blocks::default_value( $block );
				if ( null !== $default && array() !== $default && '' !== $default ) {
					$values[ $block['id'] ] = $default;
				}
			}
		}
		update_post_meta( $id, self::META_TEMPLATE, $template['id'] );
		update_post_meta( $id, self::META_DEF, wp_slash( $def ) );
		update_post_meta( $id, self::META_VALUES, wp_slash( $values ) );
		update_post_meta( $id, self::META_DETAILS, array( 'date' => wp_date( 'Y-m-d' ) ) );
		wp_safe_redirect( admin_url( 'post.php?post=' . $id . '&action=edit' ) );
		exit;
	}

	/* ------------------------------------------------------------------ edit screen */

	/** Scripts and styles for the report screen. */
	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || RecapKit_Post_Types::REPORT !== $screen->post_type || ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		wp_dequeue_script( 'autosave' ); // reports save their own fields on Save; a browser backup of the title only confuses
		wp_enqueue_media();
		wp_enqueue_script( 'recapkit-report', RECAPKIT_URL . 'assets/js/report.js', array( 'jquery' ), RecapKit_Plugin::ver( 'assets/js/report.js' ), true );
		wp_localize_script(
			'recapkit-report',
			'recapkitReport',
			array(
				'choose' => __( 'Add images', 'recapkit' ),
				'use'    => __( 'Add to report', 'recapkit' ),
			)
		);
	}

	/** One box for the cover details, one per section, and the side box with preview and PDF. */
	public static function meta_boxes( $post ) {
		remove_meta_box( 'submitdiv', RecapKit_Post_Types::REPORT, 'side' );
		add_meta_box( 'recapkit-report', __( 'Report', 'recapkit' ), array( __CLASS__, 'box_report' ), null, 'side', 'high' );
		add_meta_box( 'recapkit-details', __( 'Client and report', 'recapkit' ), array( __CLASS__, 'box_details' ), null, 'normal', 'high' );
		foreach ( self::definition( $post->ID )['sections'] as $section ) {
			add_meta_box( 'recapkit-' . $section['id'], $section['title'], array( __CLASS__, 'box_section' ), null, 'normal', 'high', array( 'section' => $section ) );
		}
	}

	/** Template name under the title. */
	public static function after_title( $post ) {
		if ( RecapKit_Post_Types::REPORT !== $post->post_type ) {
			return;
		}
		$def = self::definition( $post->ID );
		if ( '' !== (string) ( $def['name'] ?? '' ) ) {
			/* translators: %s: template name */
			echo '<p class="recapkit-template-name">' . esc_html( sprintf( __( 'Template: %s', 'recapkit' ), $def['name'] ) ) . '</p>';
		}
	}

	/** Side box: save, preview, PDF, trash. */
	public static function box_report( $post ) {
		$saved = 'auto-draft' !== $post->post_status;
		$can   = RecapKit_Review::can_edit( $post->ID );
		wp_nonce_field( 'recapkit_save_' . $post->ID, 'recapkit_nonce' );
		echo '<div class="recapkit-report-box">';
		if ( $can ) {
			echo '<p><button type="submit" name="save" id="publish" class="button button-primary button-large recapkit-save">' . esc_html__( 'Save report', 'recapkit' ) . '</button></p>';
		}
		do_action( 'recapkit_report_box', $post );
		if ( $saved ) {
			echo '<p class="recapkit-actions">';
			echo '<a class="button" target="_blank" rel="noopener" href="' . esc_url( self::action_url( 'recapkit_preview', $post->ID ) ) . '">' . esc_html__( 'Preview', 'recapkit' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'recapkit' ) . '</span></a> ';
			echo '<a class="button" href="' . esc_url( self::action_url( 'recapkit_pdf', $post->ID ) ) . '">' . esc_html__( 'Download PDF', 'recapkit' ) . '</a>';
			echo '</p>';
			echo '<p class="description">' . esc_html__( 'Preview and PDF show the last saved version.', 'recapkit' ) . '</p>';
		}
		if ( current_user_can( 'delete_post', $post->ID ) ) {
			echo '<p class="recapkit-trash"><a class="submitdelete" href="' . esc_url( get_delete_post_link( $post->ID ) ) . '">' . esc_html__( 'Move to Trash', 'recapkit' ) . '</a></p>';
		}
		echo '</div>';
	}

	/** Cover details. */
	public static function box_details( $post ) {
		$d    = self::details( $post->ID );
		$lock = ! RecapKit_Review::can_edit( $post->ID );
		$rows = array(
			'client'   => array( __( 'Client', 'recapkit' ), 'text', __( 'Acme Bakery', 'recapkit' ) ),
			'website'  => array( __( 'Website', 'recapkit' ), 'url', 'https://' ),
			'date'     => array( __( 'Report date', 'recapkit' ), 'date', '' ),
			'period'   => array( __( 'Period', 'recapkit' ), 'text', __( 'e.g. October 2026', 'recapkit' ) ),
			'prepared' => array( __( 'Prepared by', 'recapkit' ), 'text', (string) RecapKit_Settings::get( 'company' ) ),
		);
		echo '<fieldset' . ( $lock ? ' disabled' : '' ) . '><table class="recapkit-facts-input"><tbody>';
		foreach ( $rows as $key => $row ) {
			printf(
				'<tr><th scope="row"><label for="recapkit-d-%1$s">%2$s</label></th><td><input type="%3$s" class="regular-text" id="recapkit-d-%1$s" name="recapkit[d][%1$s]" value="%4$s" placeholder="%5$s"></td></tr>',
				esc_attr( $key ),
				esc_html( $row[0] ),
				esc_attr( $row[1] ),
				esc_attr( $d[ $key ] ),
				esc_attr( $row[2] )
			);
		}
		echo '</tbody></table></fieldset>';
	}

	/** One section's blocks. */
	public static function box_section( $post, $box ) {
		$section = $box['args']['section'];
		$values  = self::values( $post->ID );
		$lock    = ! RecapKit_Review::can_edit( $post->ID );
		if ( '' !== $section['intro'] ) {
			echo '<p class="recapkit-section-intro">' . esc_html( $section['intro'] ) . '</p>';
		}
		if ( ! $section['blocks'] ) {
			echo '<p class="description">' . esc_html__( 'This section has no blocks.', 'recapkit' ) . '</p>';
		}
		echo '<fieldset' . ( $lock ? ' disabled' : '' ) . '>';
		foreach ( $section['blocks'] as $block ) {
			echo '<div class="recapkit-block recapkit-block-' . esc_attr( $block['type'] ) . '">';
			if ( '' !== $block['label'] ) {
				echo '<h3 class="recapkit-block-label">' . esc_html( $block['label'] ) . '</h3>';
			}
			if ( '' !== $block['help'] ) {
				echo '<p class="description recapkit-block-help">' . esc_html( $block['help'] ) . '</p>';
			}
			RecapKit_Blocks::input( $block, $values[ $block['id'] ] ?? null, 'recapkit[v][' . $block['id'] . ']' );
			echo '</div>';
		}
		echo '</fieldset>';
	}

	/** Saves the cover details and values, each cleaned against the report's own definition. */
	public static function save( $post_id, $post ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! isset( $_POST['recapkit_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['recapkit_nonce'] ) ), 'recapkit_save_' . $post_id ) || ! current_user_can( 'edit_post', $post_id ) || ! RecapKit_Review::can_edit( $post_id ) ) {
			return;
		}
		$posted = isset( $_POST['recapkit'] ) && is_array( $_POST['recapkit'] ) ? wp_unslash( $_POST['recapkit'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is cleaned below, by its block type

		$d       = is_array( $posted['d'] ?? null ) ? $posted['d'] : array();
		$details = array(
			'client'   => RecapKit_Blocks::line( $d['client'] ?? '' ),
			'website'  => RecapKit_Blocks::url( $d['website'] ?? '' ),
			'date'     => RecapKit_Blocks::date( $d['date'] ?? '' ),
			'period'   => RecapKit_Blocks::line( $d['period'] ?? '', 100 ),
			'prepared' => RecapKit_Blocks::line( $d['prepared'] ?? '' ),
		);
		update_post_meta( $post_id, self::META_DETAILS, wp_slash( $details ) );

		$raw    = is_array( $posted['v'] ?? null ) ? $posted['v'] : array();
		$values = array();
		foreach ( self::definition( $post_id )['sections'] as $section ) {
			foreach ( $section['blocks'] as $block ) {
				$value = RecapKit_Blocks::sanitize_value( $block, $raw[ $block['id'] ] ?? null );
				if ( null !== $value && array() !== $value && '' !== $value ) {
					$values[ $block['id'] ] = $value;
				}
			}
		}
		update_post_meta( $post_id, self::META_VALUES, wp_slash( $values ) );

		// A report with no title is named after its client and template.
		if ( '' === trim( $post->post_title ) ) {
			$def   = self::definition( $post_id );
			$title = trim( implode( ' – ', array_filter( array( $details['client'] ? $details['client'] : ( $details['website'] ? wp_parse_url( $details['website'], PHP_URL_HOST ) : '' ), $def['name'] ?? '' ) ) ) );
			if ( '' !== $title ) {
				remove_action( 'save_post_' . RecapKit_Post_Types::REPORT, array( __CLASS__, 'save' ), 10 );
				wp_update_post(
					array(
						'ID'         => $post_id,
						'post_title' => $title,
					)
				);
				add_action( 'save_post_' . RecapKit_Post_Types::REPORT, array( __CLASS__, 'save' ), 10, 2 );
			}
		}
		do_action( 'recapkit_report_saved', $post_id );
	}

	/** Title placeholder. */
	public static function title_placeholder( $text, $post ) {
		return RecapKit_Post_Types::REPORT === $post->post_type ? __( 'Report title (left empty: client and template)', 'recapkit' ) : $text;
	}

	/** "Report saved." messages. */
	public static function messages( $messages ) {
		$saved                                   = __( 'Report saved.', 'recapkit' );
		$messages[ RecapKit_Post_Types::REPORT ] = array_fill( 1, 10, $saved );
		return $messages;
	}

	/* ------------------------------------------------------------------ list */

	/** Columns: title, template, client, website, date. */
	public static function columns( $columns ) {
		$out = array(
			'cb'                => $columns['cb'] ?? '',
			'title'             => __( 'Report', 'recapkit' ),
			'recapkit_template' => __( 'Template', 'recapkit' ),
			'recapkit_client'   => __( 'Client', 'recapkit' ),
			'recapkit_website'  => __( 'Website', 'recapkit' ),
			'recapkit_date'     => __( 'Report date', 'recapkit' ),
		);
		return apply_filters( 'recapkit_report_columns', $out );
	}

	/** One column's cell. */
	public static function column( $column, $post_id ) {
		$details = self::details( $post_id );
		switch ( $column ) {
			case 'recapkit_template':
				echo esc_html( (string) ( self::definition( $post_id )['name'] ?? '' ) );
				break;
			case 'recapkit_client':
				echo esc_html( '' !== $details['client'] ? $details['client'] : '—' );
				break;
			case 'recapkit_website':
				echo $details['website'] ? '<a href="' . esc_url( $details['website'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( (string) wp_parse_url( $details['website'], PHP_URL_HOST ) ) . '</a>' : '—';
				break;
			case 'recapkit_date':
				echo esc_html( $details['date'] ? date_i18n( get_option( 'date_format' ), strtotime( $details['date'] ) ) : '—' );
				break;
		}
		do_action( 'recapkit_report_column', $column, $post_id );
	}

	/** Preview and PDF in the list's row actions. */
	public static function row_actions( $actions, $post ) {
		if ( RecapKit_Post_Types::REPORT !== $post->post_type || 'trash' === $post->post_status || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}
		unset( $actions['inline hide-if-no-js'] );
		$actions['recapkit_preview'] = '<a href="' . esc_url( self::action_url( 'recapkit_preview', $post->ID ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Preview', 'recapkit' ) . '</a>';
		$actions['recapkit_pdf']     = '<a href="' . esc_url( self::action_url( 'recapkit_pdf', $post->ID ) ) . '">' . esc_html__( 'PDF', 'recapkit' ) . '</a>';
		return $actions;
	}

	/* ------------------------------------------------------------------ preview and PDF */

	/** Nonced admin-post URL for preview or PDF. */
	public static function action_url( $action, $post_id ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . $action . '&report=' . (int) $post_id ), $action . '_' . (int) $post_id );
	}

	/** The report a preview or PDF request is for, after the nonce and capability checks. */
	private static function requested_report( $action ) {
		$post_id = absint( $_GET['report'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked on the next line
		check_admin_referer( $action . '_' . $post_id );
		$post = get_post( $post_id );
		if ( ! $post || RecapKit_Post_Types::REPORT !== $post->post_type || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You can\'t view this report.', 'recapkit' ), 403 );
		}
		return $post_id;
	}

	/** The report in the browser. */
	public static function handle_preview() {
		$post_id = self::requested_report( 'recapkit_preview' );
		nocache_headers();
		echo RecapKit_PDF::render_html( RecapKit_Render::data( $post_id ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the report template escapes every value
		exit;
	}

	/** The report as a PDF download. */
	public static function handle_pdf() {
		RecapKit_PDF::download( RecapKit_Render::data( self::requested_report( 'recapkit_pdf' ) ) );
	}
}
