<?php
/**
 * Reports › Templates: the list of templates, the starters to begin from, and the template builder.
 *
 * The builder is a script (assets/js/builder.js) that edits the definition as JSON and posts it back here, where it's
 * cleaned by RecapKit_Templates::sanitize().
 *
 * @package RecapKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Templates screen.
 */
final class RecapKit_Builder {

	/** Hooks. */
	public static function init() {
		foreach ( array( 'create', 'save', 'action', 'preview' ) as $action ) {
			add_action( 'admin_post_recapkit_template_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/** Stops anyone who can't manage templates. */
	private static function guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You can\'t manage report templates.', 'recapkit' ), 403 );
		}
	}

	/** The template being edited, from the URL. */
	private static function editing() {
		return absint( $_GET['template'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen state
	}

	/** The builder script, only on the builder. */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'recapkit-templates' ) || 'edit' !== sanitize_key( wp_unslash( $_GET['action'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen state
			return;
		}
		$template = RecapKit_Templates::get( self::editing() );
		if ( ! $template ) {
			return;
		}
		$types = array();
		foreach ( RecapKit_Blocks::types() as $key => $type ) {
			$types[ $key ] = array(
				'label' => $type[0],
				'about' => $type[1],
				'icon'  => $type[2],
			);
		}
		wp_enqueue_script( 'recapkit-builder', RECAPKIT_URL . 'assets/js/builder.js', array( 'jquery', 'jquery-ui-sortable', 'wp-a11y' ), RecapKit_Plugin::ver( 'assets/js/builder.js' ), true );
		wp_localize_script(
			'recapkit-builder',
			'recapkitBuilder',
			array(
				'definition' => array( 'sections' => $template['sections'] ),
				'types'      => $types,
				'limits'     => array(
					'sections' => RecapKit_Templates::LIMITS['sections'],
					'blocks'   => RecapKit_Templates::LIMITS['blocks'],
					'items'    => RecapKit_Blocks::LIMITS['items'],
				),
				'i18n'       => self::strings(),
			)
		);
	}

	/** Builder strings. */
	private static function strings() {
		return array(
			'section'       => __( 'Section', 'recapkit' ),
			'sectionTitle'  => __( 'Section title', 'recapkit' ),
			'intro'         => __( 'Introduction (optional, printed under the title)', 'recapkit' ),
			'addSection'    => __( 'Add section', 'recapkit' ),
			'addBlock'      => __( 'Add block', 'recapkit' ),
			'chooseBlock'   => __( 'Choose a block', 'recapkit' ),
			'cancel'        => __( 'Cancel', 'recapkit' ),
			'moveUp'        => __( 'Move up', 'recapkit' ),
			'moveDown'      => __( 'Move down', 'recapkit' ),
			'remove'        => __( 'Remove', 'recapkit' ),
			'edit'          => __( 'Edit', 'recapkit' ),
			'done'          => __( 'Done', 'recapkit' ),
			'drag'          => __( 'Drag to reorder', 'recapkit' ),
			'label'         => __( 'Label', 'recapkit' ),
			'labelHelp'     => __( 'Shown above the block in the report and on the report screen.', 'recapkit' ),
			'help'          => __( 'Help for whoever fills it in (not printed)', 'recapkit' ),
			'placeholder'   => __( 'Placeholder', 'recapkit' ),
			'defaultText'   => __( 'Starting text (each new report begins with it)', 'recapkit' ),
			'content'       => __( 'Text (the same in every report; basic HTML allowed)', 'recapkit' ),
			'rows'          => __( 'Rows', 'recapkit' ),
			'items'         => __( 'Items', 'recapkit' ),
			'columns'       => __( 'Columns', 'recapkit' ),
			'measures'      => __( 'Measures', 'recapkit' ),
			'parties'       => __( 'Who signs', 'recapkit' ),
			'links'         => __( 'Links every new report starts with', 'recapkit' ),
			'addRow'        => __( 'Add row', 'recapkit' ),
			'addItem'       => __( 'Add item', 'recapkit' ),
			'addColumn'     => __( 'Add column', 'recapkit' ),
			'addMeasure'    => __( 'Add measure', 'recapkit' ),
			'addParty'      => __( 'Add person', 'recapkit' ),
			'addLink'       => __( 'Add link', 'recapkit' ),
			'notes'         => __( 'Allow a note on each item', 'recapkit' ),
			'unit'          => __( 'Unit', 'recapkit' ),
			'better'        => __( 'Better when', 'recapkit' ),
			'higher'        => __( 'Higher', 'recapkit' ),
			'lower'         => __( 'Lower', 'recapkit' ),
			'neither'       => __( 'Neither', 'recapkit' ),
			'beforeLabel'   => __( 'First column title (default: Before)', 'recapkit' ),
			'afterLabel'    => __( 'Second column title (default: After)', 'recapkit' ),
			'perRow'        => __( 'Images per row', 'recapkit' ),
			'tone'          => __( 'Colour', 'recapkit' ),
			'tones'         => array(
				'info'    => __( 'Accent', 'recapkit' ),
				'success' => __( 'Green', 'recapkit' ),
				'warning' => __( 'Amber', 'recapkit' ),
				'danger'  => __( 'Red', 'recapkit' ),
			),
			'title'         => __( 'Title', 'recapkit' ),
			'url'           => __( 'URL', 'recapkit' ),
			'empty'         => __( 'No blocks yet.', 'recapkit' ),
			'noSections'    => __( 'No sections yet. Add one to start.', 'recapkit' ),
			'confirmRemove' => __( 'Remove this section and its blocks?', 'recapkit' ),
			'moved'         => __( 'Moved.', 'recapkit' ),
			'removed'       => __( 'Removed.', 'recapkit' ),
			'added'         => __( 'Added.', 'recapkit' ),
			'unsaved'       => __( 'You have unsaved changes.', 'recapkit' ),
			'limit'         => __( 'Limit reached.', 'recapkit' ),
			'untitled'      => __( 'Untitled', 'recapkit' ),
			/* translators: 1: number of sections, 2: number of blocks */
			'counts'        => __( 'Sections: %1$d · Blocks: %2$d', 'recapkit' ),
		);
	}

	/* ------------------------------------------------------------------ pages */

	/** Reports › Templates: list, starter chooser or builder. */
	public static function page() {
		self::guard();
		$action = sanitize_key( wp_unslash( $_GET['action'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen state
		if ( 'import' === $action ) {
			RecapKit_Transfer::page();
			return;
		}
		if ( 'edit' === $action && RecapKit_Templates::get( self::editing() ) ) {
			self::builder( RecapKit_Templates::get( self::editing() ) );
			return;
		}
		$templates = RecapKit_Templates::all();
		if ( 'new' === $action || ! $templates ) {
			self::starters( ! $templates );
			return;
		}
		self::listing( $templates );
	}

	/** Messages after an action. */
	private static function notices() {
		$done = sanitize_key( wp_unslash( $_GET['done'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
		$text = array(
			'saved'      => __( 'Template saved.', 'recapkit' ),
			'created'    => __( 'Template created. Shape it below, then save.', 'recapkit' ),
			'duplicated' => __( 'Template duplicated.', 'recapkit' ),
			'on'         => __( 'Template turned on: it can be used for new reports.', 'recapkit' ),
			'off'        => __( 'Template turned off: existing reports keep working.', 'recapkit' ),
			'deleted'    => __( 'Template deleted.', 'recapkit' ),
			'imported'   => __( 'Templates imported.', 'recapkit' ),
			'in_use'     => __( 'Reports use this template, so it was turned off instead of deleted.', 'recapkit' ),
		);
		if ( isset( $text[ $done ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $text[ $done ] ) . '</p></div>';
		}
		do_action( 'recapkit_templates_notices' );
	}

	/** Pick a starter. */
	private static function starters( $first ) {
		?>
		<div class="wrap recapkit-wrap">
			<h1><?php echo $first ? esc_html__( 'Create your first template', 'recapkit' ) : esc_html__( 'Add template', 'recapkit' ); ?></h1>
			<?php self::notices(); ?>
			<p class="recapkit-lead"><?php esc_html_e( 'A template is the shape of a report: its sections and the blocks your team fills in. Start from one of these and change anything.', 'recapkit' ); ?></p>
			<div class="recapkit-cards">
				<?php foreach ( RecapKit_Templates::starters() as $key => $starter ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="recapkit-card<?php echo 'blank' === $key ? ' is-blank' : ''; ?>">
						<input type="hidden" name="action" value="recapkit_template_create">
						<input type="hidden" name="starter" value="<?php echo esc_attr( $key ); ?>">
						<?php wp_nonce_field( 'recapkit_template_create' ); ?>
						<h2 class="recapkit-card-title"><?php echo esc_html( $starter['name'] ); ?></h2>
						<p class="recapkit-card-text"><?php echo esc_html( $starter['description'] ); ?></p>
						<?php if ( 'blank' !== $key ) : ?>
							<ul class="recapkit-card-list">
								<?php foreach ( $starter['sections'] as $section ) : ?>
									<li><?php echo esc_html( $section['title'] ); ?></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
						<button type="submit" class="button <?php echo 'blank' === $key ? '' : 'button-primary'; ?>">
							<?php echo 'blank' === $key ? esc_html__( 'Start blank', 'recapkit' ) : esc_html__( 'Use this template', 'recapkit' ); ?>
							<?php if ( 'blank' !== $key ) : ?>
								<span class="screen-reader-text"><?php echo esc_html( $starter['name'] ); ?></span>
							<?php endif; ?>
						</button>
					</form>
				<?php endforeach; ?>
			</div>
			<?php do_action( 'recapkit_templates_after_starters' ); ?>
			<?php if ( ! $first ) : ?>
				<p><a href="<?php echo esc_url( RecapKit_Plugin::url( 'recapkit-templates' ) ); ?>">&larr; <?php esc_html_e( 'All templates', 'recapkit' ); ?></a></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/** The templates list. */
	private static function listing( array $templates ) {
		$counts = RecapKit_Templates::report_counts();
		?>
		<div class="wrap recapkit-wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Templates', 'recapkit' ); ?></h1>
			<a class="page-title-action" href="<?php echo esc_url( RecapKit_Plugin::url( 'recapkit-templates', array( 'action' => 'new' ) ) ); ?>"><?php esc_html_e( 'Add template', 'recapkit' ); ?></a>
			<?php do_action( 'recapkit_templates_title_actions' ); ?>
			<hr class="wp-header-end">
			<?php self::notices(); ?>
			<table class="widefat striped recapkit-templates">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Template', 'recapkit' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Sections', 'recapkit' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Reports', 'recapkit' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'recapkit' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $templates as $t ) : ?>
						<?php $n = $counts[ $t['id'] ] ?? 0; ?>
						<tr>
							<td data-label="<?php esc_attr_e( 'Template', 'recapkit' ); ?>">
								<strong><a class="row-title" href="
								<?php
								echo esc_url(
									RecapKit_Plugin::url(
										'recapkit-templates',
										array(
											'action'   => 'edit',
											'template' => $t['id'],
										)
									)
								);
								?>
																	"><?php echo esc_html( $t['name'] ); ?></a></strong>
								<?php if ( '' !== $t['description'] ) : ?>
									<p class="recapkit-muted"><?php echo esc_html( $t['description'] ); ?></p>
								<?php endif; ?>
								<div class="recapkit-row-links">
									<a href="
									<?php
									echo esc_url(
										RecapKit_Plugin::url(
											'recapkit-templates',
											array(
												'action'   => 'edit',
												'template' => $t['id'],
											)
										)
									);
									?>
												"><?php esc_html_e( 'Edit', 'recapkit' ); ?><span class="screen-reader-text"> <?php echo esc_html( $t['name'] ); ?></span></a>
									<?php
									self::action_button( $t['id'], 'duplicate', __( 'Duplicate', 'recapkit' ), $t['name'] );
									self::action_button( $t['id'], $t['active'] ? 'off' : 'on', $t['active'] ? __( 'Turn off', 'recapkit' ) : __( 'Turn on', 'recapkit' ), $t['name'] );
									do_action( 'recapkit_template_row_actions', $t );
									if ( ! $n ) {
										/* translators: %s: template name */
										self::action_button( $t['id'], 'delete', __( 'Delete', 'recapkit' ), $t['name'], sprintf( __( 'Delete the template "%s"? This can\'t be undone.', 'recapkit' ), $t['name'] ) );
									}
									?>
								</div>
							</td>
							<td data-label="<?php esc_attr_e( 'Sections', 'recapkit' ); ?>"><?php echo esc_html( (string) count( $t['sections'] ) ); ?></td>
							<td data-label="<?php esc_attr_e( 'Reports', 'recapkit' ); ?>"><?php echo esc_html( number_format_i18n( $n ) ); ?></td>
							<td data-label="<?php esc_attr_e( 'Status', 'recapkit' ); ?>"><span class="recapkit-status recapkit-status-<?php echo $t['active'] ? 'approved' : 'draft'; ?>"><?php echo $t['active'] ? esc_html__( 'On', 'recapkit' ) : esc_html__( 'Off', 'recapkit' ); ?></span></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php do_action( 'recapkit_templates_after_list' ); ?>
		</div>
		<?php
	}

	/** A small POST form with one button for a template action. */
	private static function action_button( $id, $what, $label, $name, $confirm = '' ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="recapkit-inline-form">
			<input type="hidden" name="action" value="recapkit_template_action">
			<input type="hidden" name="template" value="<?php echo esc_attr( (string) $id ); ?>">
			<input type="hidden" name="do" value="<?php echo esc_attr( $what ); ?>">
			<?php wp_nonce_field( 'recapkit_template_' . $id ); ?>
			<button type="submit" class="button-link<?php echo 'delete' === $what ? ' recapkit-danger' : ''; ?>"<?php echo $confirm ? ' data-confirm="' . esc_attr( $confirm ) . '"' : ''; ?>><?php echo esc_html( $label ); ?><span class="screen-reader-text"> <?php echo esc_html( $name ); ?></span></button>
		</form>
		<?php
	}

	/** The builder. */
	private static function builder( array $t ) {
		$back = RecapKit_Plugin::url( 'recapkit-templates' );
		?>
		<div class="wrap recapkit-wrap recapkit-builder-wrap">
			<p class="recapkit-back"><a href="<?php echo esc_url( $back ); ?>">&larr; <?php esc_html_e( 'All templates', 'recapkit' ); ?></a></p>
			<h1 class="screen-reader-text"><?php esc_html_e( 'Edit template', 'recapkit' ); ?></h1>
			<?php self::notices(); ?>
			<noscript><div class="notice notice-error"><p><?php esc_html_e( 'The template builder needs JavaScript.', 'recapkit' ); ?></p></div></noscript>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="recapkit-builder-form">
				<input type="hidden" name="action" value="recapkit_template_save">
				<input type="hidden" name="template" value="<?php echo esc_attr( (string) $t['id'] ); ?>">
				<input type="hidden" name="definition" id="recapkit-definition" value="">
				<?php wp_nonce_field( 'recapkit_template_save_' . $t['id'] ); ?>
				<div class="recapkit-builder">
					<div class="recapkit-builder-main">
						<div class="recapkit-template-head">
							<label class="screen-reader-text" for="recapkit-name"><?php esc_html_e( 'Template name', 'recapkit' ); ?></label>
							<input type="text" id="recapkit-name" name="name" class="recapkit-name" value="<?php echo esc_attr( $t['name'] ); ?>" maxlength="120" placeholder="<?php esc_attr_e( 'Template name', 'recapkit' ); ?>" required>
							<div class="recapkit-template-fields">
								<p>
									<label for="recapkit-cover"><?php esc_html_e( 'Cover title', 'recapkit' ); ?></label>
									<input type="text" id="recapkit-cover" name="cover" class="widefat" value="<?php echo esc_attr( $t['cover'] ); ?>" maxlength="80" placeholder="<?php esc_attr_e( 'e.g. Website Care Report', 'recapkit' ); ?>">
								</p>
								<p>
									<label for="recapkit-description"><?php esc_html_e( 'Description', 'recapkit' ); ?></label>
									<input type="text" id="recapkit-description" name="description" class="widefat" value="<?php echo esc_attr( $t['description'] ); ?>" maxlength="300" placeholder="<?php esc_attr_e( 'Shown when picking a template for a new report', 'recapkit' ); ?>">
								</p>
							</div>
						</div>
						<div id="recapkit-sections" class="recapkit-sections" aria-label="<?php esc_attr_e( 'Sections', 'recapkit' ); ?>"></div>
						<p><button type="button" class="button recapkit-add-section"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> <?php esc_html_e( 'Add section', 'recapkit' ); ?></button></p>
					</div>
					<aside class="recapkit-builder-side">
						<div class="recapkit-panel">
							<h2><?php esc_html_e( 'Template', 'recapkit' ); ?></h2>
							<label class="recapkit-toggle"><input type="checkbox" name="active" value="1" <?php checked( $t['active'] ); ?>> <?php esc_html_e( 'Can be used for new reports', 'recapkit' ); ?></label>
							<p class="recapkit-stats" aria-live="polite"></p>
							<p><button type="submit" class="button button-primary button-large widefat"><?php esc_html_e( 'Save template', 'recapkit' ); ?></button></p>
							<p><button type="button" class="button widefat recapkit-preview-template"><?php esc_html_e( 'Preview with sample content', 'recapkit' ); ?></button></p>
							<p class="description"><?php esc_html_e( 'Reports already written keep the version of the template they were made from.', 'recapkit' ); ?></p>
						</div>
					</aside>
				</div>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" target="recapkit-preview" id="recapkit-preview-form">
				<input type="hidden" name="action" value="recapkit_template_preview">
				<input type="hidden" name="definition" value="">
				<input type="hidden" name="name" value="">
				<input type="hidden" name="cover" value="">
				<?php wp_nonce_field( 'recapkit_template_preview' ); ?>
			</form>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ handlers */

	/** Creates a template from a starter and opens it in the builder. */
	public static function handle_create() {
		check_admin_referer( 'recapkit_template_create' );
		self::guard();
		$starter = RecapKit_Templates::starter( sanitize_key( wp_unslash( $_POST['starter'] ?? '' ) ) );
		if ( ! $starter ) {
			wp_die( esc_html__( 'Unknown starter template.', 'recapkit' ), 400 );
		}
		$id = RecapKit_Templates::save( 0, $starter['name'], $starter, true );
		if ( is_wp_error( $id ) ) {
			wp_die( esc_html( $id->get_error_message() ) );
		}
		wp_safe_redirect(
			RecapKit_Plugin::url(
				'recapkit-templates',
				array(
					'action'   => 'edit',
					'template' => $id,
					'done'     => 'created',
				)
			)
		);
		exit;
	}

	/** Saves the builder. */
	public static function handle_save() {
		$id = absint( $_POST['template'] ?? 0 );
		check_admin_referer( 'recapkit_template_save_' . $id );
		self::guard();
		if ( ! RecapKit_Templates::get( $id ) ) {
			wp_die( esc_html__( 'That template no longer exists.', 'recapkit' ), 404 );
		}
		$def                = self::posted_definition();
		$def['description'] = wp_unslash( $_POST['description'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned in RecapKit_Templates::sanitize()
		$def['cover']       = wp_unslash( $_POST['cover'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned in RecapKit_Templates::sanitize()
		$result             = RecapKit_Templates::save( $id, sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ), $def, ! empty( $_POST['active'] ) );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
		wp_safe_redirect(
			RecapKit_Plugin::url(
				'recapkit-templates',
				array(
					'action'   => 'edit',
					'template' => $id,
					'done'     => 'saved',
				)
			)
		);
		exit;
	}

	/** The definition posted by the builder (JSON), decoded; cleaned later. */
	private static function posted_definition() {
		$json = wp_unslash( $_POST['definition'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- JSON, decoded and cleaned by the caller after its nonce check
		if ( ! is_string( $json ) || strlen( $json ) > 1048576 ) {
			return array( 'sections' => array() );
		}
		$def = json_decode( $json, true );
		return is_array( $def ) ? $def : array( 'sections' => array() );
	}

	/** Duplicate, turn on, turn off, delete. */
	public static function handle_action() {
		$id = absint( $_POST['template'] ?? 0 );
		check_admin_referer( 'recapkit_template_' . $id );
		self::guard();
		$t  = RecapKit_Templates::get( $id );
		$do = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
		if ( ! $t ) {
			wp_safe_redirect( RecapKit_Plugin::url( 'recapkit-templates' ) );
			exit;
		}
		$done = '';
		switch ( $do ) {
			case 'duplicate':
				/* translators: %s: template name */
				RecapKit_Templates::save( 0, sprintf( __( '%s (copy)', 'recapkit' ), $t['name'] ), $t, false );
				$done = 'duplicated';
				break;
			case 'on':
			case 'off':
				wp_update_post(
					array(
						'ID'          => $id,
						'post_status' => 'on' === $do ? 'publish' : 'draft',
					)
				);
				$done = $do;
				break;
			case 'delete':
				if ( ! empty( RecapKit_Templates::report_counts()[ $id ] ) ) {
					wp_update_post(
						array(
							'ID'          => $id,
							'post_status' => 'draft',
						)
					);
					$done = 'in_use';
				} else {
					wp_delete_post( $id, true );
					$done = 'deleted';
				}
				break;
		}
		wp_safe_redirect( RecapKit_Plugin::url( 'recapkit-templates', $done ? array( 'done' => $done ) : array() ) );
		exit;
	}

	/** The template drawn with sample content, in a new tab. */
	public static function handle_preview() {
		check_admin_referer( 'recapkit_template_preview' );
		self::guard();
		$def          = RecapKit_Templates::sanitize( self::posted_definition() );
		$def['name']  = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		$def['cover'] = sanitize_text_field( wp_unslash( $_POST['cover'] ?? '' ) );
		$values       = array();
		foreach ( $def['sections'] as $section ) {
			foreach ( $section['blocks'] as $block ) {
				$values[ $block['id'] ] = self::sample( $block );
			}
		}
		$details = array(
			'client'   => __( 'Sample Client Ltd', 'recapkit' ),
			'website'  => 'https://example.com',
			'date'     => wp_date( 'Y-m-d' ),
			'period'   => wp_date( 'F Y' ),
			'prepared' => '',
		);
		/* translators: %s: template name */
		$data = RecapKit_Render::assemble( 0, sprintf( __( 'Preview: %s', 'recapkit' ), $def['name'] ), $def, $values, $details, false );
		nocache_headers();
		echo RecapKit_PDF::render_html( $data, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the report template escapes every value
		exit;
	}

	/** Sample content for a block in the template preview. */
	private static function sample( array $block ) {
		$c = $block['config'];
		switch ( $block['type'] ) {
			case 'text':
				return '' !== $c['default'] ? $c['default'] : '<p>' . esc_html__( 'This is where the report\'s own text goes: what happened, what was found and what it means for the client. A few short paragraphs read best.', 'recapkit' ) . '</p>';
			case 'facts':
				$out = array();
				foreach ( $c['rows'] as $row ) {
					$out[ $row['id'] ] = '' !== $row['placeholder'] ? $row['placeholder'] : __( 'Sample value', 'recapkit' );
				}
				return $out;
			case 'checklist':
				$out    = array();
				$states = array( 'done', 'done', 'done', 'todo', 'na' );
				foreach ( $c['items'] as $i => $item ) {
					$out[ $item['id'] ] = array(
						's' => $states[ $i % count( $states ) ],
						'n' => $c['notes'] && 3 === $i % 5 ? __( 'Planned for next month', 'recapkit' ) : '',
					);
				}
				return $out;
			case 'table':
				$out = array();
				for ( $r = 1; $r <= 3; $r++ ) {
					$row = array();
					foreach ( $c['columns'] as $col ) {
						/* translators: 1: column, 2: row number */
						$row[ $col['id'] ] = sprintf( __( '%1$s %2$d', 'recapkit' ), $col['label'], $r );
					}
					$out[] = $row;
				}
				return $out;
			case 'metrics':
				$out = array();
				foreach ( $c['metrics'] as $i => $m ) {
					$b               = 40 + 13 * $i;
					$out[ $m['id'] ] = array(
						'b' => (string) $b,
						'a' => (string) ( 'down' === $m['better'] ? $b - 9 : $b + 17 ),
					);
				}
				return $out;
			case 'links':
				return $c['defaults'] ? $c['defaults'] : array(
					array(
						't' => __( 'Example link', 'recapkit' ),
						'u' => 'https://example.com/',
					),
				);
			case 'callout':
				return '' !== $c['placeholder'] ? $c['placeholder'] : __( 'The one thing the client should take away from this report.', 'recapkit' );
			case 'signoff':
				return array();
			case 'code':
				return "add_filter( 'example_setting', '__return_true' );\n\n// " . __( 'Code, commands or settings appear exactly as typed.', 'recapkit' );
		}
		return null;
	}
}
