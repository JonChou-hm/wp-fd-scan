<?php
/**
 * Settings screen under Settings > Acknowledgify.
 *
 * Every form control is rendered through one of the render_*_row() helpers
 * below. That is deliberate: the previous version built each row by hand and
 * several inputs ended up with no associated label, because the visible text
 * lived in a <th> that was never tied to the field. Going through a helper
 * makes a label mandatory by construction.
 *
 * @package Acknowledgify
 */

namespace Acknowledgify\Admin;

use Acknowledgify\Includes\Helper;
use Acknowledgify\Includes\Humans_Txt;
use Acknowledgify\Includes\Meta_Tags;
use Acknowledgify\Includes\Tokens;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the settings screen and handles saving, export and import.
 */
class Settings {

	/**
	 * Nonce action and field name shared by export and import.
	 */
	const NONCE_ACTION = 'acknowledgify_settings_nonce';
	const NONCE_NAME   = 'acknowledgify_nonce';

	/**
	 * Transient prefix for a notice that has to survive a page reload.
	 */
	const NOTICE_TRANSIENT = 'acknowledgify_notice';

	/**
	 * Tab slugs, in display order.
	 *
	 * @return array Slug => array( 'label' => string, 'toggle' => string|null ).
	 */
	private static function get_tabs() {
		return array(
			'general' => array(
				'label'  => __( 'General', 'acknowledgify' ),
				'toggle' => null,
			),
			'humans'  => array(
				'label'  => __( 'humans.txt', 'acknowledgify' ),
				'toggle' => 'enable_humans_txt',
			),
			'meta'    => array(
				'label'  => __( 'Meta Tags', 'acknowledgify' ),
				'toggle' => 'enable_meta_tags',
			),
			'footer'  => array(
				'label'  => __( 'Footer Link', 'acknowledgify' ),
				'toggle' => 'enable_footer_link',
			),
		);
	}

	/**
	 * Human-readable labels for the meta tag fields.
	 *
	 * @return array Setting key => label.
	 */
	private static function get_meta_labels() {
		return array(
			'meta_author'         => __( 'Author', 'acknowledgify' ),
			'meta_designer'       => __( 'Designer', 'acknowledgify' ),
			'meta_developer'      => __( 'Developer', 'acknowledgify' ),
			'meta_copyright'      => __( 'Copyright', 'acknowledgify' ),
			'meta_owner'          => __( 'Owner', 'acknowledgify' ),
			'meta_publisher'      => __( 'Publisher', 'acknowledgify' ),
			'meta_manage'         => __( 'Managed by', 'acknowledgify' ),
			'meta_power'          => __( 'Powered by', 'acknowledgify' ),
			'meta_acknowledgment' => __( 'Acknowledgment', 'acknowledgify' ),
		);
	}

	/**
	 * DOM id for a setting's control.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	private static function field_id( $key ) {
		return 'ack-' . str_replace( '_', '-', $key );
	}

	/**
	 * Field name attribute for a setting.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	private static function field_name( $key ) {
		return ACKNOWLEDGIFY_OPTION . '[' . $key . ']';
	}

	/**
	 * Which tab to open.
	 *
	 * Read from the query string so the tab survives the round trip through
	 * options.php, which redirects without the fragment. This only selects
	 * which panel is visible, so it needs sanitising against the tab list but
	 * no nonce.
	 *
	 * @return string Tab slug.
	 */
	private static function get_active_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display preference only, validated against a fixed list.
		$requested = isset( $_GET['ack_tab'] ) ? sanitize_key( wp_unslash( $_GET['ack_tab'] ) ) : '';

		return array_key_exists( $requested, self::get_tabs() ) ? $requested : 'general';
	}

	/**
	 * Print the description and code sample that follow a control.
	 *
	 * @param array $args Row arguments.
	 * @return void
	 */
	private static function render_help( $args ) {
		if ( '' !== $args['description'] ) {
			printf(
				'<p class="description" id="%1$s">%2$s</p>',
				esc_attr( $args['describedby'] ),
				esc_html( $args['description'] )
			);
		}

		if ( '' !== $args['code'] ) {
			printf( '<p class="ack-code"><code>%s</code></p>', esc_html( $args['code'] ) );
		}
	}

	/**
	 * Shared argument handling for every row helper.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Visible label text.
	 * @param array  $args  Optional overrides.
	 * @return array
	 */
	private static function prepare_row( $key, $label, $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'type'        => 'text',
				'description' => '',
				'code'        => '',
				'placeholder' => '',
				'class'       => 'regular-text',
				'row_id'      => '',
				'tokens'      => false,
			)
		);

		if ( $args['tokens'] && '' !== $args['description'] ) {
			$args['description'] .= ' ' . __( 'Placeholder tokens work here.', 'acknowledgify' );
		}

		$args['id']          = self::field_id( $key );
		$args['name']        = self::field_name( $key );
		$args['label']       = $label;
		$args['describedby'] = $args['id'] . '-description';

		return $args;
	}

	/**
	 * Open a form-table row and print its label cell.
	 *
	 * @param array $args Prepared row arguments.
	 * @return void
	 */
	private static function open_row( $args ) {
		printf(
			'<tr%s><th scope="row"><label for="%s">%s</label></th><td>',
			$args['row_id'] ? ' id="' . esc_attr( $args['row_id'] ) . '"' : '',
			esc_attr( $args['id'] ),
			esc_html( $args['label'] )
		);
	}

	/**
	 * Render a single-line input row.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Visible label.
	 * @param array  $args  Optional overrides.
	 * @return void
	 */
	private static function render_text_row( $key, $label, $args = array() ) {
		$args = self::prepare_row( $key, $label, $args );

		self::open_row( $args );

		printf(
			'<input type="%1$s" id="%2$s" name="%3$s" value="%4$s" class="%5$s"%6$s%7$s />',
			esc_attr( $args['type'] ),
			esc_attr( $args['id'] ),
			esc_attr( $args['name'] ),
			esc_attr( (string) Helper::get_setting( $key, '' ) ),
			esc_attr( $args['class'] ),
			$args['placeholder'] ? ' placeholder="' . esc_attr( $args['placeholder'] ) . '"' : '',
			'' !== $args['description'] ? ' aria-describedby="' . esc_attr( $args['describedby'] ) . '"' : ''
		);

		self::render_help( $args );

		echo '</td></tr>';
	}

	/**
	 * Render a textarea row.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Visible label.
	 * @param array  $args  Optional overrides.
	 * @return void
	 */
	private static function render_textarea_row( $key, $label, $args = array() ) {
		$args = self::prepare_row(
			$key,
			$label,
			wp_parse_args(
				$args,
				array(
					'rows'  => 8,
					'class' => 'large-text code',
				)
			)
		);

		self::open_row( $args );

		printf(
			'<textarea id="%1$s" name="%2$s" rows="%3$d" class="%4$s"%5$s>%6$s</textarea>',
			esc_attr( $args['id'] ),
			esc_attr( $args['name'] ),
			(int) $args['rows'],
			esc_attr( $args['class'] ),
			'' !== $args['description'] ? ' aria-describedby="' . esc_attr( $args['describedby'] ) . '"' : '',
			esc_textarea( (string) Helper::get_setting( $key, '' ) )
		);

		self::render_help( $args );

		echo '</td></tr>';
	}

	/**
	 * Render a select row.
	 *
	 * Options come from Helper::get_allowed_values(), so the control can only
	 * ever offer values the sanitiser will accept.
	 *
	 * @param string $key    Setting key.
	 * @param string $label  Visible label.
	 * @param array  $labels Value => visible option text.
	 * @param array  $args   Optional overrides.
	 * @return void
	 */
	private static function render_select_row( $key, $label, $labels, $args = array() ) {
		$args = self::prepare_row( $key, $label, $args );

		self::open_row( $args );

		printf(
			'<select id="%1$s" name="%2$s"%3$s>',
			esc_attr( $args['id'] ),
			esc_attr( $args['name'] ),
			'' !== $args['description'] ? ' aria-describedby="' . esc_attr( $args['describedby'] ) . '"' : ''
		);

		$current = Helper::get_setting( $key );
		$allowed = Helper::get_allowed_values();
		$values  = isset( $allowed[ $key ] ) ? $allowed[ $key ] : array_keys( $labels );

		foreach ( $values as $value ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $value ),
				selected( $current, $value, false ),
				esc_html( $labels[ $value ] ?? $value )
			);
		}

		echo '</select>';

		self::render_help( $args );

		echo '</td></tr>';
	}

	/**
	 * Render a colour picker row.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Visible label.
	 * @param array  $args  Optional overrides.
	 * @return void
	 */
	private static function render_color_row( $key, $label, $args = array() ) {
		$args = self::prepare_row(
			$key,
			$label,
			wp_parse_args( $args, array( 'class' => 'regular-text ack-color-picker' ) )
		);

		self::open_row( $args );

		printf(
			'<input type="text" id="%1$s" name="%2$s" value="%3$s" class="%4$s" data-default-color="%5$s"%6$s />',
			esc_attr( $args['id'] ),
			esc_attr( $args['name'] ),
			esc_attr( (string) Helper::get_setting( $key, '' ) ),
			esc_attr( $args['class'] ),
			esc_attr( (string) Helper::get_default( $key ) ),
			'' !== $args['description'] ? ' aria-describedby="' . esc_attr( $args['describedby'] ) . '"' : ''
		);

		self::render_help( $args );

		echo '</td></tr>';
	}

	/**
	 * Render a feature toggle.
	 *
	 * The switch appearance is driven entirely by :checked in CSS. The previous
	 * version mirrored the state into a data-toggle attribute with JavaScript,
	 * which meant the visual state was wrong without JavaScript, and gave the
	 * checkbox an empty <label> so a screen reader announced no name at all.
	 *
	 * @param string $key         Setting key.
	 * @param string $label       Switch label text.
	 * @param string $description Help text.
	 * @return void
	 */
	private static function render_toggle_row( $key, $label, $description ) {
		$id          = self::field_id( $key );
		$describedby = $id . '-description';
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $label ); ?></th>
			<td>
				<span class="ack-switch">
					<input
						type="checkbox"
						id="<?php echo esc_attr( $id ); ?>"
						name="<?php echo esc_attr( self::field_name( $key ) ); ?>"
						value="1"
						data-ack-feature="<?php echo esc_attr( $key ); ?>"
						aria-describedby="<?php echo esc_attr( $describedby ); ?>"
						<?php checked( 1, (int) Helper::get_setting( $key, 0 ) ); ?> />
					<label for="<?php echo esc_attr( $id ); ?>">
						<span class="ack-switch__track" aria-hidden="true"></span>
						<span class="ack-switch__text"><?php echo esc_html( $label ); ?></span>
					</label>
				</span>
				<p class="description" id="<?php echo esc_attr( $describedby ); ?>"><?php echo esc_html( $description ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Notice shown at the top of a feature panel when that feature is off.
	 *
	 * The tab itself is always visible now. Previously a feature's tab only
	 * appeared once its toggle had been saved, so flipping a switch looked
	 * like it did nothing until you found Save Changes. The fields stay
	 * editable while the feature is off, so a site can be set up first and
	 * switched on last.
	 *
	 * @param string $toggle_key Setting key of the controlling toggle.
	 * @return void
	 */
	private static function render_feature_off_notice( $toggle_key ) {
		printf(
			'<div class="ack-panel-notice" data-ack-off-notice="%1$s"%2$s><p>%3$s</p></div>',
			esc_attr( $toggle_key ),
			(int) Helper::get_setting( $toggle_key, 0 ) === 1 ? ' hidden' : '',
			esc_html__( 'This feature is switched off, so nothing is published yet. You can still fill everything in here, then turn it on under General.', 'acknowledgify' )
		);
	}

	/**
	 * Render the collapsible placeholder token reference.
	 *
	 * Discoverability matters more than documentation here: the table lists
	 * every token alongside what it resolves to on this site, so there is
	 * nothing to look up and no guessing about what a token will produce.
	 *
	 * @return void
	 */
	private static function render_token_reference() {
		$reference = Tokens::get_reference();

		if ( empty( $reference ) ) {
			return;
		}
		?>
		<details class="ack-tokens">
			<summary><?php esc_html_e( 'Placeholder tokens', 'acknowledgify' ); ?></summary>
			<p><?php esc_html_e( 'Type a token into any credit field and it is replaced when the page is served. Set a site up once, export the settings, and every site you import them into fills in its own details.', 'acknowledgify' ); ?></p>
			<table class="ack-tokens__table">
				<caption class="screen-reader-text"><?php esc_html_e( 'Available placeholder tokens and the value each one has on this site', 'acknowledgify' ); ?></caption>
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Token', 'acknowledgify' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Meaning', 'acknowledgify' ); ?></th>
						<th scope="col"><?php esc_html_e( 'On this site', 'acknowledgify' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $reference as $token => $details ) : ?>
						<tr>
							<td><code>%%<?php echo esc_html( $token ); ?>%%</code></td>
							<td><?php echo esc_html( $details['label'] ); ?></td>
							<td><?php echo '' !== $details['value'] ? esc_html( $details['value'] ) : '<span class="ack-muted">' . esc_html__( 'not set', 'acknowledgify' ) . '</span>'; ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</details>
		<?php
	}

	/**
	 * Render one credit row.
	 *
	 * @param int    $index    Row index, or -1 for the blank template row.
	 * @param array  $credit   Row values.
	 * @param string $template Template owning this row.
	 * @return void
	 */
	private static function render_credit_row( $index, $credit, $template ) {
		$slot   = -1 === $index ? '__INDEX__' : (string) $index;
		$prefix = 'ack-credit-' . $template . '-' . $slot;
		$fields = array(
			'role' => array(
				'label'       => __( 'Role', 'acknowledgify' ),
				'placeholder' => __( 'Photography', 'acknowledgify' ),
				'list'        => 'ack-role-suggestions-' . $template,
				'type'        => 'text',
			),
			'name' => array(
				'label'       => __( 'Credit to', 'acknowledgify' ),
				'placeholder' => __( 'Jo Bloggs', 'acknowledgify' ),
				'list'        => '',
				'type'        => 'text',
			),
			'url'  => array(
				'label'       => __( 'Website (optional)', 'acknowledgify' ),
				'placeholder' => 'https://',
				'list'        => '',
				'type'        => 'text',
			),
		);
		?>
		<fieldset class="ack-credit" data-ack-credit-row="<?php echo esc_attr( $slot ); ?>">
			<legend class="screen-reader-text">
				<?php
				printf(
					/* translators: %s is a row number. */
					esc_html__( 'Credit %s', 'acknowledgify' ),
					esc_html( -1 === $index ? '__NUMBER__' : (string) ( $index + 1 ) )
				);
				?>
			</legend>
			<div class="ack-credit__grid">
				<?php foreach ( $fields as $field => $config ) : ?>
					<p class="ack-credit__field ack-credit__field--<?php echo esc_attr( $field ); ?>">
						<label for="<?php echo esc_attr( $prefix . '-' . $field ); ?>"><?php echo esc_html( $config['label'] ); ?></label>
						<input
							type="<?php echo esc_attr( $config['type'] ); ?>"
							id="<?php echo esc_attr( $prefix . '-' . $field ); ?>"
							name="<?php echo esc_attr( ACKNOWLEDGIFY_OPTION . '[' . $template . '_credits][' . $slot . '][' . $field . ']' ); ?>"
							value="<?php echo esc_attr( $credit[ $field ] ); ?>"
							placeholder="<?php echo esc_attr( $config['placeholder'] ); ?>"
							<?php echo $config['list'] ? 'list="' . esc_attr( $config['list'] ) . '"' : ''; ?>
							class="ack-credit__input" />
					</p>
				<?php endforeach; ?>
			</div>
			<button type="button" class="button-link ack-credit__remove">
				<?php esc_html_e( 'Remove', 'acknowledgify' ); ?>
				<span class="screen-reader-text">
					<?php
					printf(
						/* translators: %s is a row number. */
						esc_html__( 'credit %s', 'acknowledgify' ),
						esc_html( -1 === $index ? '__NUMBER__' : (string) ( $index + 1 ) )
					);
					?>
				</span>
			</button>
		</fieldset>
		<?php
	}

	/**
	 * Render the repeatable credits control.
	 *
	 * This replaces the four fixed Agency role fields (Design, Development,
	 * SEO & Performance, Hosting & Maintenance) with rows the user adds as
	 * needed. Someone crediting one person sees one row; someone crediting a
	 * photographer, videographer, copywriter and brand designer adds four,
	 * and nobody waits on a release for a role that is not in a fixed list.
	 *
	 * @param string $template Template owning these rows.
	 * @return void
	 */
	private static function render_credits_repeater( $template ) {
		$credits = Helper::get_credits( $template );
		$blank   = array(
			'role' => '',
			'name' => '',
			'url'  => '',
		);
		?>
		<div class="ack-credits" data-ack-credits="<?php echo esc_attr( $template ); ?>" data-ack-max="<?php echo esc_attr( (string) Helper::max_credits() ); ?>">
			<div class="ack-credits__rows" data-ack-credits-rows>
				<?php
				foreach ( $credits as $index => $credit ) {
					self::render_credit_row( (int) $index, $credit, $template );
				}
				?>
			</div>

			<p class="ack-credits__empty" data-ack-credits-empty<?php echo empty( $credits ) ? '' : ' hidden'; ?>>
				<?php esc_html_e( 'No extra credits yet. Add one for anybody else who worked on the site.', 'acknowledgify' ); ?>
			</p>

			<p>
				<button type="button" class="button" data-ack-credits-add>
					<?php esc_html_e( 'Add credit', 'acknowledgify' ); ?>
				</button>
			</p>

			<datalist id="ack-role-suggestions-<?php echo esc_attr( $template ); ?>">
				<?php foreach ( Humans_Txt::get_role_suggestions() as $role ) : ?>
					<option value="<?php echo esc_attr( $role ); ?>"></option>
				<?php endforeach; ?>
			</datalist>

			<template data-ack-credits-template>
				<?php self::render_credit_row( -1, $blank, $template ); ?>
			</template>
		</div>
		<?php
	}

	/**
	 * Render the whole settings screen.
	 *
	 * @return void
	 */
	public static function render_settings_page() {
		$tabs       = self::get_tabs();
		$active_tab = self::get_active_tab();
		$page_url   = admin_url( 'options-general.php?page=acknowledgify' );

		/*
		 * No "Settings saved." notice is added here on purpose. options.php
		 * registers one itself on a successful save, and because this page
		 * lives under Settings, core includes wp-admin/options-head.php, which
		 * calls settings_errors() and prints it above the heading. Adding our
		 * own produced two identical notices on every save.
		 *
		 * Our own messages (import results) go through the admin_notices hook
		 * in render_admin_notices() instead, so they cannot collide with core.
		 */
		?>
		<div class="wrap acknowledgify-wrap">
			<h1><?php esc_html_e( 'Acknowledgify', 'acknowledgify' ); ?></h1>

			<nav class="nav-tab-wrapper ack-tabs" aria-label="<?php esc_attr_e( 'Acknowledgify settings sections', 'acknowledgify' ); ?>">
				<div role="tablist" class="ack-tabs__list">
					<?php foreach ( $tabs as $slug => $tab ) : ?>
						<a
							role="tab"
							id="ack-tab-<?php echo esc_attr( $slug ); ?>"
							href="<?php echo esc_url( add_query_arg( 'ack_tab', $slug, $page_url ) ); ?>"
							class="nav-tab<?php echo $slug === $active_tab ? ' nav-tab-active' : ''; ?>"
							aria-controls="ack-panel-<?php echo esc_attr( $slug ); ?>"
							aria-selected="<?php echo $slug === $active_tab ? 'true' : 'false'; ?>"
							tabindex="<?php echo $slug === $active_tab ? '0' : '-1'; ?>"
							data-ack-tab="<?php echo esc_attr( $slug ); ?>">
							<?php echo esc_html( $tab['label'] ); ?>
							<?php if ( $tab['toggle'] ) : ?>
								<span
									class="ack-tabs__state"
									data-ack-state-for="<?php echo esc_attr( $tab['toggle'] ); ?>"
									<?php echo (int) Helper::get_setting( $tab['toggle'], 0 ) === 1 ? 'hidden' : ''; ?>>
									<?php esc_html_e( 'Off', 'acknowledgify' ); ?>
								</span>
							<?php endif; ?>
						</a>
					<?php endforeach; ?>
				</div>
			</nav>

			<form method="post" action="options.php" class="ack-form">
				<?php
				settings_fields( 'acknowledgify_options_group' );
				wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME, false );
				printf( '<input type="hidden" name="%s[_schema_version]" value="%d" />', esc_attr( ACKNOWLEDGIFY_OPTION ), (int) ACKNOWLEDGIFY_SCHEMA_VERSION );
				?>

				<div class="ack-panels">

					<?php // ---------- General ---------- ?>
					<section
						id="ack-panel-general"
						class="ack-panel"
						role="tabpanel"
						aria-labelledby="ack-tab-general"
						<?php echo 'general' === $active_tab ? '' : 'hidden'; ?>>

						<h2><?php esc_html_e( 'What to publish', 'acknowledgify' ); ?></h2>
						<p class="ack-lede"><?php esc_html_e( 'Turn on the credits you want on this site. Each one has its own tab above, and you can fill those in before switching anything on.', 'acknowledgify' ); ?></p>

						<table class="form-table" role="presentation">
							<tbody>
							<?php
							self::render_toggle_row(
								'enable_humans_txt',
								__( 'Publish humans.txt', 'acknowledgify' ),
								__( 'Serves a plain-text credits file at /humans.txt. Nothing is written to disk.', 'acknowledgify' )
							);

							self::render_toggle_row(
								'enable_meta_tags',
								__( 'Add meta tags', 'acknowledgify' ),
								__( 'Adds acknowledgment meta tags to the head of every page. Invisible to visitors.', 'acknowledgify' )
							);

							self::render_toggle_row(
								'enable_footer_link',
								__( 'Show footer link', 'acknowledgify' ),
								__( 'Adds a small credit link to the site footer. You choose the text, the destination and how it is placed.', 'acknowledgify' )
							);
							?>
							</tbody>
						</table>

						<hr />

						<h2><?php esc_html_e( 'Copy this setup to another site', 'acknowledgify' ); ?></h2>
						<p><?php esc_html_e( 'Export these settings, then import the file on your other sites. Use placeholder tokens for anything that changes site to site, so the imported settings need no editing afterwards.', 'acknowledgify' ); ?></p>

						<?php self::render_token_reference(); ?>

						<div class="ack-transfer">
							<div class="ack-transfer__block">
								<h3><?php esc_html_e( 'Export', 'acknowledgify' ); ?></h3>
								<p class="description"><?php esc_html_e( 'Downloads a JSON file of every Acknowledgify setting on this site.', 'acknowledgify' ); ?></p>
								<p>
									<button type="button" class="button" id="acknowledgify_export_button">
										<?php esc_html_e( 'Export settings', 'acknowledgify' ); ?>
									</button>
								</p>
							</div>

							<div class="ack-transfer__block">
								<h3><?php esc_html_e( 'Import', 'acknowledgify' ); ?></h3>
								<p>
									<label for="acknowledgify_import_file"><?php esc_html_e( 'Settings file', 'acknowledgify' ); ?></label><br />
									<input type="file" id="acknowledgify_import_file" accept=".json,application/json" aria-describedby="acknowledgify_import_desc" />
								</p>
								<p class="description" id="acknowledgify_import_desc"><?php esc_html_e( 'Importing replaces every setting on this site. Files exported by older versions are upgraded automatically.', 'acknowledgify' ); ?></p>
								<p>
									<button type="button" class="button" id="acknowledgify_import_settings_button">
										<?php esc_html_e( 'Import settings', 'acknowledgify' ); ?>
									</button>
								</p>
							</div>
						</div>
					</section>

					<?php // ---------- humans.txt ---------- ?>
					<section
						id="ack-panel-humans"
						class="ack-panel"
						role="tabpanel"
						aria-labelledby="ack-tab-humans"
						<?php echo 'humans' === $active_tab ? '' : 'hidden'; ?>>

						<?php self::render_feature_off_notice( 'enable_humans_txt' ); ?>

						<h2><?php esc_html_e( 'humans.txt', 'acknowledgify' ); ?></h2>
						<p class="ack-lede">
							<?php esc_html_e( 'A plain-text file crediting the people behind the site. Only the fields you fill in appear.', 'acknowledgify' ); ?>
							<a href="<?php echo esc_url( home_url( '/humans.txt' ) ); ?>" target="_blank" rel="noopener">
								<?php esc_html_e( 'View this site\'s humans.txt', 'acknowledgify' ); ?>
							</a>
						</p>

						<table class="form-table" role="presentation">
							<tbody>
							<?php
							self::render_select_row(
								'humans_template',
								__( 'Template', 'acknowledgify' ),
								array(
									'freelancer' => __( 'Freelancer', 'acknowledgify' ),
									'agency'     => __( 'Agency', 'acknowledgify' ),
									'custom'     => __( 'Custom', 'acknowledgify' ),
								),
								array( 'description' => __( 'Freelancer and Agency give you guided fields. Custom lets you write the file yourself.', 'acknowledgify' ) )
							);
							?>
							</tbody>
						</table>

						<div class="ack-template" data-ack-template="freelancer" hidden>
							<h3><?php esc_html_e( 'About you', 'acknowledgify' ); ?></h3>
							<table class="form-table" role="presentation">
								<tbody>
								<?php
								self::render_text_row(
									'freelancer_name',
									__( 'Name', 'acknowledgify' ),
									array(
										'description' => __( 'Your name, or your business name.', 'acknowledgify' ),
										'tokens'      => true,
									)
								);
								self::render_text_row(
									'freelancer_website',
									__( 'Website', 'acknowledgify' ),
									array(
										'type'        => 'text',
										'placeholder' => 'https://',
										'description' => __( 'Your portfolio or business site. Placeholder tokens work here.', 'acknowledgify' ),
									)
								);
								self::render_text_row(
									'freelancer_email',
									__( 'Email', 'acknowledgify' ),
									array(
										'type'        => 'email',
										'description' => __( 'Published in a public file, so use an address you are happy to share.', 'acknowledgify' ),
									)
								);
								self::render_text_row( 'freelancer_location', __( 'Location', 'acknowledgify' ), array( 'description' => __( 'For example, Brisbane, Australia.', 'acknowledgify' ) ) );
								?>
								</tbody>
							</table>

							<h3><?php esc_html_e( 'About the project', 'acknowledgify' ); ?></h3>
							<table class="form-table" role="presentation">
								<tbody>
								<?php
								self::render_text_row(
									'freelancer_project',
									__( 'Project', 'acknowledgify' ),
									array(
										'description' => __( 'What this site is.', 'acknowledgify' ),
										'code'        => '%%SiteTitle%%',
										'tokens'      => true,
									)
								);
								self::render_text_row(
									'freelancer_role',
									__( 'Your role', 'acknowledgify' ),
									array(
										'description' => __( 'What you did, for example Design and development.', 'acknowledgify' ),
										'tokens'      => true,
									)
								);
								self::render_text_row(
									'freelancer_thanks_to',
									__( 'Thanks to', 'acknowledgify' ),
									array(
										'description' => __( 'Anyone you would like to mention who is not a formal credit.', 'acknowledgify' ),
										'tokens'      => true,
									)
								);
								?>
								</tbody>
							</table>

						</div>

						<div class="ack-template" data-ack-template="agency" hidden>
							<h3><?php esc_html_e( 'About your team', 'acknowledgify' ); ?></h3>
							<table class="form-table" role="presentation">
								<tbody>
								<?php
								self::render_text_row(
									'agency_name',
									__( 'Agency', 'acknowledgify' ),
									array(
										'description' => __( 'Your agency or studio name.', 'acknowledgify' ),
										'tokens'      => true,
									)
								);
								self::render_text_row(
									'agency_website',
									__( 'Website', 'acknowledgify' ),
									array(
										'type'        => 'text',
										'placeholder' => 'https://',
										'description' => __( 'Your agency site. Placeholder tokens work here.', 'acknowledgify' ),
									)
								);
								self::render_text_row(
									'agency_contact',
									__( 'Contact email', 'acknowledgify' ),
									array(
										'type'        => 'email',
										'description' => __( 'Published in a public file, so a general enquiries address usually suits best.', 'acknowledgify' ),
									)
								);
								self::render_text_row( 'agency_location', __( 'Location', 'acknowledgify' ), array( 'description' => __( 'For example, Brisbane, Australia.', 'acknowledgify' ) ) );
								?>
								</tbody>
							</table>

							<h3><?php esc_html_e( 'About the project', 'acknowledgify' ); ?></h3>
							<table class="form-table" role="presentation">
								<tbody>
								<?php
								self::render_text_row(
									'agency_project',
									__( 'Project', 'acknowledgify' ),
									array(
										'description' => __( 'What this site is.', 'acknowledgify' ),
										'code'        => '%%SiteTitle%%',
										'tokens'      => true,
									)
								);
								self::render_text_row(
									'agency_thanks',
									__( 'Special thanks', 'acknowledgify' ),
									array(
										'description' => __( 'Anyone you would like to mention who is not a formal credit.', 'acknowledgify' ),
										'tokens'      => true,
									)
								);
								?>
								</tbody>
							</table>

						</div>

						<div class="ack-template" data-ack-template="custom" hidden>
							<h3><?php esc_html_e( 'Write it yourself', 'acknowledgify' ); ?></h3>
							<table class="form-table" role="presentation">
								<tbody>
								<?php
								self::render_textarea_row(
									'humans_custom_content',
									__( 'File contents', 'acknowledgify' ),
									array(
										'rows'        => 10,
										'description' => __( 'Everything you type appears below the header comment, exactly as written. One credit per line reads best.', 'acknowledgify' ),
										'tokens'      => true,
									)
								);
								?>
								</tbody>
							</table>

							<details class="ack-tokens">
								<summary><?php esc_html_e( 'Line formats you might use', 'acknowledgify' ); ?></summary>
								<ul class="ack-examples">
									<?php
									$examples = array(
										__( 'Name: Made Neat', 'acknowledgify' ),
										__( 'Role: Design and development', 'acknowledgify' ),
										__( 'Website: https://madeneat.com.au', 'acknowledgify' ),
										__( 'Location: Brisbane, Australia', 'acknowledgify' ),
										__( 'Project: %%SiteTitle%%', 'acknowledgify' ),
										__( 'Photography: Jo Bloggs', 'acknowledgify' ),
										__( 'Copywriting: Sam Rivers', 'acknowledgify' ),
										__( 'CMS: WordPress %%WPVersion%%', 'acknowledgify' ),
										__( 'Theme: %%ThemeName%%', 'acknowledgify' ),
										__( 'Copyright: %%CurrentYear%% %%SiteTitle%%', 'acknowledgify' ),
									);

									foreach ( $examples as $example ) {
										printf( '<li><code>%s</code></li>', esc_html( $example ) );
									}
									?>
								</ul>
							</details>

						</div>

						<?php foreach ( array( 'agency', 'freelancer' ) as $credit_template ) : ?>
							<div class="ack-credits-section" data-ack-credits-section="<?php echo esc_attr( $credit_template ); ?>" hidden>
								<?php self::render_credits_section( $credit_template ); ?>
							</div>
						<?php endforeach; ?>

						<?php self::render_preview(); ?>
					</section>

					<?php // ---------- Meta tags ---------- ?>
					<section
						id="ack-panel-meta"
						class="ack-panel"
						role="tabpanel"
						aria-labelledby="ack-tab-meta"
						<?php echo 'meta' === $active_tab ? '' : 'hidden'; ?>>

						<?php self::render_feature_off_notice( 'enable_meta_tags' ); ?>

						<h2><?php esc_html_e( 'Meta tags', 'acknowledgify' ); ?></h2>
						<p class="ack-lede"><?php esc_html_e( 'Each field you fill in becomes one meta tag in the head of every page. Blank fields output nothing.', 'acknowledgify' ); ?></p>

						<table class="form-table" role="presentation">
							<tbody>
							<?php
							$tag_map = Meta_Tags::get_tag_map();

							foreach ( self::get_meta_labels() as $key => $label ) {
								if ( ! isset( $tag_map[ $key ] ) ) {
									continue;
								}

								self::render_text_row(
									$key,
									$label,
									array(
										'code'        => sprintf( '<meta name="%s" content="…">', $tag_map[ $key ] ),
										'description' => '',
										'tokens'      => true,
									)
								);
							}
							?>
							</tbody>
						</table>

						<p class="description"><?php esc_html_e( 'If your theme or SEO plugin already outputs a matching meta tag, leave that field blank to avoid duplicates.', 'acknowledgify' ); ?></p>
					</section>

					<?php // ---------- Footer link ---------- ?>
					<section
						id="ack-panel-footer"
						class="ack-panel"
						role="tabpanel"
						aria-labelledby="ack-tab-footer"
						<?php echo 'footer' === $active_tab ? '' : 'hidden'; ?>>

						<?php self::render_feature_off_notice( 'enable_footer_link' ); ?>

						<h2><?php esc_html_e( 'Footer link', 'acknowledgify' ); ?></h2>
						<p class="ack-lede"><?php esc_html_e( 'A single credit link for your footer. Clear either the text or the address and nothing is output at all.', 'acknowledgify' ); ?></p>

						<table class="form-table" role="presentation">
							<tbody>
							<?php
							self::render_text_row(
								'footer_link_text',
								__( 'Link text', 'acknowledgify' ),
								array(
									'description' => __( 'Basic formatting tags are allowed: strong, em, b, i, u, and span or div with a class.', 'acknowledgify' ),
									'code'        => 'Made by <em>%%SiteTitle%%</em>',
									'tokens'      => true,
								)
							);

							self::render_text_row(
								'footer_link_url',
								__( 'Link address', 'acknowledgify' ),
								array(
									'type'        => 'text',
									'placeholder' => 'https://',
									'description' => __( 'Where the link goes. Opens in a new tab.', 'acknowledgify' ),
									'tokens'      => true,
								)
							);

							self::render_select_row(
								'footer_placement_options',
								__( 'Placement', 'acknowledgify' ),
								array(
									'auto_insert' => __( 'Add it automatically', 'acknowledgify' ),
									'shortcode'   => __( 'I will place a shortcode', 'acknowledgify' ),
									'php_snippet' => __( 'I will call a PHP function', 'acknowledgify' ),
								),
								array( 'description' => __( 'Automatic placement uses the theme footer hook, which works with block themes, Elementor, Bricks and Divi. Use one of the manual options if you need it somewhere specific.', 'acknowledgify' ) )
							);

							self::render_select_row(
								'footer_style_mode',
								__( 'Styling', 'acknowledgify' ),
								array(
									'plugin'   => __( 'Style it here', 'acknowledgify' ),
									'external' => __( 'Style it with my own CSS', 'acknowledgify' ),
								),
								array( 'description' => __( 'Styling applies in all three placements.', 'acknowledgify' ) )
							);
							?>

							<tr id="ack-row-external-help" hidden>
								<th scope="row"><?php esc_html_e( 'CSS hooks', 'acknowledgify' ); ?></th>
								<td>
									<p class="description"><?php esc_html_e( 'No inline styles are output. Target these classes from your theme, page builder or CSS plugin.', 'acknowledgify' ); ?></p>
									<p class="ack-code"><code>.ack-footer-link</code> <code>.ack-footer-link a</code></p>
								</td>
							</tr>

							<?php
							self::render_color_row( 'footer_text_color', __( 'Text colour', 'acknowledgify' ), array( 'row_id' => 'ack-row-text-colour' ) );
							self::render_color_row(
								'footer_bg_color',
								__( 'Background colour', 'acknowledgify' ),
								array(
									'row_id'      => 'ack-row-bg-colour',
									'description' => __( 'Leave empty for no background.', 'acknowledgify' ),
								)
							);
							self::render_select_row(
								'footer_alignment',
								__( 'Alignment', 'acknowledgify' ),
								array(
									'inherit' => __( 'Theme default', 'acknowledgify' ),
									'left'    => __( 'Left', 'acknowledgify' ),
									'center'  => __( 'Centre', 'acknowledgify' ),
									'right'   => __( 'Right', 'acknowledgify' ),
								),
								array( 'row_id' => 'ack-row-alignment' )
							);
							self::render_select_row(
								'footer_font_size',
								__( 'Font size', 'acknowledgify' ),
								array(),
								array( 'row_id' => 'ack-row-font-size' )
							);
							self::render_text_row(
								'footer_custom_class',
								__( 'Extra CSS class', 'acknowledgify' ),
								array( 'description' => __( 'Added alongside ack-footer-link, for your own styling.', 'acknowledgify' ) )
							);
							?>
							</tbody>
						</table>

						<div class="ack-placement-help" data-ack-placement="shortcode" hidden>
							<h3><?php esc_html_e( 'Using the shortcode', 'acknowledgify' ); ?></h3>
							<p><?php esc_html_e( 'Put this anywhere you can add content: a post, a page, a widget or a page builder text block.', 'acknowledgify' ); ?></p>
							<p class="ack-code"><code>[acknowledgify_madeby_footer]</code></p>
						</div>

						<div class="ack-placement-help" data-ack-placement="php_snippet" hidden>
							<h3><?php esc_html_e( 'Using the PHP function', 'acknowledgify' ); ?></h3>
							<p>
								<?php
								printf(
									/* translators: %s is a theme file name, for example footer.php. */
									esc_html__( 'Add this to your child theme where you want the credit to appear, usually %s.', 'acknowledgify' ),
									'footer.php'
								);
								?>
							</p>
							<p class="ack-code"><code>&lt;?php acknowledgify_display_madeby_footer(); ?&gt;</code></p>
							<p><?php esc_html_e( 'The function prints the markup. Pass false to have it returned instead of printed.', 'acknowledgify' ); ?></p>
							<p class="ack-code"><code>&lt;?php $credit = acknowledgify_display_madeby_footer( false ); ?&gt;</code></p>
						</div>
					</section>
				</div>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render an independent template credit list.
	 *
	 * @param string $template Template owning these rows.
	 * @return void
	 */
	private static function render_credits_section( $template ) {
		?>
		<h3><?php esc_html_e( 'Everyone else', 'acknowledgify' ); ?></h3>
		<p class="description ack-lede">
			<?php esc_html_e( 'These credits belong to this template only. Switching templates keeps both lists saved separately. Copying adds missing rows without changing the other list. Save changes to keep your edits.', 'acknowledgify' ); ?>
		</p>
		<?php
		self::render_credits_repeater( $template );
		?>
		<p><button type="button" class="button" data-ack-credits-copy="<?php echo esc_attr( $template ); ?>">
			<?php echo 'agency' === $template ? esc_html__( 'Copy credits from Freelancer', 'acknowledgify' ) : esc_html__( 'Copy credits from Agency', 'acknowledgify' ); ?>
		</button></p>
		<?php
	}

	/**
	 * Render a live preview textarea for a template.
	 *
	 * The preview is the single most reassuring thing on this screen, so it
	 * sits with each template rather than only on one of them, and it shows
	 * tokens already resolved.
	 *
	 * @return void
	 */
	private static function render_preview() {
		$id = 'ack-preview';
		?>
		<div class="ack-preview">
			<h3><label for="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Preview', 'acknowledgify' ); ?></label></h3>
			<p class="description" id="<?php echo esc_attr( $id ); ?>-description">
				<?php esc_html_e( 'What visitors will see at /humans.txt once you save. Tokens are shown resolved.', 'acknowledgify' ); ?>
			</p>
			<textarea
				id="<?php echo esc_attr( $id ); ?>"
				class="large-text code ack-preview__output"
				rows="14"
				readonly
				aria-describedby="<?php echo esc_attr( $id ); ?>-description"
				data-ack-preview></textarea>
		</div>
		<?php
	}

	/**
	 * Cache-busting version string for an enqueued asset.
	 *
	 * The plugin version is the right value for released code. It is the wrong
	 * value while iterating, because reinstalling the same version leaves the
	 * asset URL unchanged and the browser keeps serving the stylesheet it
	 * already has. A CSS or JS fix then appears not to have worked, while PHP
	 * changes take effect immediately.
	 *
	 * With WP_DEBUG on, the file's modification time is used instead, so any
	 * edit produces a new URL. The stat call only happens on this one admin
	 * screen and never on the front end.
	 *
	 * @param string $relative_path Path within the plugin directory.
	 * @return string
	 */
	private static function asset_version( $relative_path ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$path = ACKNOWLEDGIFY_PLUGIN_DIR . $relative_path;

			if ( file_exists( $path ) ) {
				$modified = filemtime( $path );

				if ( false !== $modified ) {
					return ACKNOWLEDGIFY_VERSION . '.' . $modified;
				}
			}
		}

		return ACKNOWLEDGIFY_VERSION;
	}

	/**
	 * Enqueue the settings screen assets.
	 *
	 * The CSS and JS are admin-only and load on this one screen. They are
	 * shipped unminified on purpose: they never reach the front end, so there
	 * is nothing to save on a visitor's page load, and keeping readable source
	 * in the plugin avoids a build step for a few kilobytes.
	 *
	 * @param string $hook Current admin page hook suffix.
	 * @return void
	 */
	public static function enqueue_admin_scripts( $hook ) {
		if ( 'settings_page_acknowledgify' !== $hook ) {
			return;
		}

		$plugin_url = plugin_dir_url( ACKNOWLEDGIFY_PLUGIN_FILE );

		wp_enqueue_style(
			'acknowledgify-admin',
			$plugin_url . 'assets/css/acknowledgify-admin-settings.css',
			array( 'wp-color-picker' ),
			self::asset_version( 'assets/css/acknowledgify-admin-settings.css' )
		);

		wp_enqueue_script(
			'acknowledgify-admin',
			$plugin_url . 'admin/js/admin-settings.js',
			array( 'jquery', 'wp-color-picker', 'wp-a11y' ),
			self::asset_version( 'admin/js/admin-settings.js' ),
			true
		);

		$labels = Humans_Txt::get_labels();

		/*
		 * The preview is built in JavaScript from a description of each
		 * template rather than from two dozen individual label constants, so
		 * adding a field means adding one entry here and nothing in the JS.
		 */
		$preview = array(
			'header'   => Humans_Txt::get_header(),
			'sections' => array(
				'freelancer' => array(
					'identityLabel' => $labels['section_freelancer'],
					'creditsLabel'  => $labels['section_project_credits'],
					'identity'      => array(
						array(
							'id'    => self::field_id( 'freelancer_name' ),
							'label' => $labels['freelancer_name'],
						),
						array(
							'id'    => self::field_id( 'freelancer_website' ),
							'label' => $labels['freelancer_website'],
						),
						array(
							'id'    => self::field_id( 'freelancer_email' ),
							'label' => $labels['freelancer_email'],
						),
						array(
							'id'    => self::field_id( 'freelancer_location' ),
							'label' => $labels['freelancer_location'],
						),
					),
					'before'        => array(
						array(
							'id'    => self::field_id( 'freelancer_project' ),
							'label' => $labels['freelancer_project'],
						),
						array(
							'id'    => self::field_id( 'freelancer_role' ),
							'label' => $labels['freelancer_role'],
						),
					),
					'after'         => array(
						array(
							'id'    => self::field_id( 'freelancer_thanks_to' ),
							'label' => $labels['freelancer_thanks_to'],
						),
					),
				),
				'agency'     => array(
					'identityLabel' => $labels['section_team'],
					'creditsLabel'  => $labels['section_project_credits'],
					'identity'      => array(
						array(
							'id'    => self::field_id( 'agency_name' ),
							'label' => $labels['agency_name'],
						),
						array(
							'id'    => self::field_id( 'agency_website' ),
							'label' => $labels['agency_website'],
						),
						array(
							'id'    => self::field_id( 'agency_contact' ),
							'label' => $labels['agency_contact'],
						),
						array(
							'id'    => self::field_id( 'agency_location' ),
							'label' => $labels['agency_location'],
						),
					),
					'before'        => array(
						array(
							'id'    => self::field_id( 'agency_project' ),
							'label' => $labels['agency_project'],
						),
					),
					'after'         => array(
						array(
							'id'    => self::field_id( 'agency_thanks' ),
							'label' => $labels['agency_thanks'],
						),
					),
				),
				'custom'     => array(
					'sourceId' => self::field_id( 'humans_custom_content' ),
				),
			),
		);

		wp_localize_script(
			'acknowledgify-admin',
			'acknowledgifyAdmin',
			array(
				'adminPost'    => admin_url( 'admin-post.php' ),
				'pageUrl'      => admin_url( 'options-general.php?page=acknowledgify' ),
				'nonce'        => wp_create_nonce( self::NONCE_ACTION ),
				'exportAction' => ACKNOWLEDGIFY_EXPORT_ACTION,
				'importAction' => ACKNOWLEDGIFY_IMPORT_ACTION,
				'maxCredits'   => Helper::max_credits(),
				'preview'      => $preview,
				'tokens'       => Tokens::get_values(),
				'i18n'         => array(
					'selectFile'    => __( 'Choose a JSON file to import first.', 'acknowledgify' ),
					'importFailed'  => __( 'Import failed. Nothing has been changed.', 'acknowledgify' ),
					'readFailed'    => __( 'That file could not be read. Try exporting it again.', 'acknowledgify' ),
					'dismiss'       => __( 'Dismiss this notice.', 'acknowledgify' ),
					'creditAdded'   => __( 'Credit row added.', 'acknowledgify' ),
					'creditRemoved' => __( 'Credit row removed.', 'acknowledgify' ),
					'creditsCopied' => __( 'Credits copied. Save changes to keep them.', 'acknowledgify' ),
					'copyTooMany'   => __( 'There is not enough room to copy all credits. Remove some rows and try again.', 'acknowledgify' ),
					'maxReached'    => __( 'You have reached the maximum number of credits.', 'acknowledgify' ),
					/* translators: %s is a row number. */
					'creditNumber'  => __( 'Credit %s', 'acknowledgify' ),
					/* translators: %s is a row number. */
					'removeCredit'  => __( 'credit %s', 'acknowledgify' ),
				),
			)
		);
	}

	/**
	 * Sanitise a settings array against the known key allow-list.
	 *
	 * Shared by the settings form and the import handler, so both produce
	 * identical option contents for identical input. Unrecognised keys are
	 * dropped by construction: the result is built from a fixed set of keys
	 * rather than copied from the input.
	 *
	 * @param mixed $input Raw settings from a form post or a decoded import file.
	 * @return array Sanitised settings.
	 */
	public static function sanitize_settings( $input ) {
		if ( ! is_array( $input ) ) {
			return array();
		}

		// An older export may still carry the pre-1.2.0 shape, so bring it up
		// to date before reading anything out of it.
		$input = Helper::migrate( $input );

		$defaults = Helper::get_defaults();
		$clean    = array( '_schema_version' => ACKNOWLEDGIFY_SCHEMA_VERSION );

		// General: an unchecked checkbox is absent from the post, not false.
		foreach ( array( 'enable_humans_txt', 'enable_meta_tags', 'enable_footer_link' ) as $key ) {
			$clean[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}

		// humans.txt.
		$clean['humans_template']       = self::sanitize_choice( $input['humans_template'] ?? null, 'humans_template' );
		$clean['humans_custom_content'] = wp_kses_post( (string) ( $input['humans_custom_content'] ?? '' ) );

		// Plain single-line text fields.
		$text_keys = array(
			'freelancer_name',
			'freelancer_location',
			'freelancer_project',
			'freelancer_role',
			'freelancer_thanks_to',
			'agency_name',
			'agency_location',
			'agency_project',
			'agency_thanks',
			'meta_author',
			'meta_designer',
			'meta_developer',
			'meta_copyright',
			'meta_owner',
			'meta_publisher',
			'meta_manage',
			'meta_power',
			'meta_acknowledgment',
			'footer_custom_class',
		);

		foreach ( $text_keys as $key ) {
			$clean[ $key ] = sanitize_text_field( (string) ( $input[ $key ] ?? '' ) );
		}

		// URLs and email addresses.
		$clean['freelancer_website'] = Tokens::sanitize_url( $input['freelancer_website'] ?? '' );
		$clean['agency_website']     = Tokens::sanitize_url( $input['agency_website'] ?? '' );
		$clean['freelancer_email']   = sanitize_email( (string) ( $input['freelancer_email'] ?? '' ) );
		$clean['agency_contact']     = sanitize_email( (string) ( $input['agency_contact'] ?? '' ) );

		// Credits.
		foreach ( array( 'agency_credits', 'freelancer_credits' ) as $key ) {
			$clean[ $key ] = self::sanitize_credits( $input[ $key ] ?? array() );
		}

		// Footer text. footer_link_text keeps its limited HTML subset, so it
		// goes through the same allow-list the front end uses rather than
		// sanitize_text_field(), which would strip the tags on save.
		$clean['footer_link_text'] = wp_kses(
			(string) ( $input['footer_link_text'] ?? $defaults['footer_link_text'] ),
			array(
				'strong' => array(),
				'em'     => array(),
				'b'      => array(),
				'i'      => array(),
				'u'      => array(),
				'span'   => array( 'class' => true ),
				'div'    => array( 'class' => true ),
			)
		);

		$clean['footer_link_url'] = Tokens::sanitize_url( $input['footer_link_url'] ?? $defaults['footer_link_url'] );

		// sanitize_hex_color() returns null for anything malformed, which
		// would otherwise be stored and then printed into an inline style.
		$text_color                 = sanitize_hex_color( (string) ( $input['footer_text_color'] ?? '' ) );
		$clean['footer_text_color'] = ( null === $text_color || '' === $text_color )
			? $defaults['footer_text_color']
			: $text_color;

		// Background is optional: empty means no background is emitted, so it
		// must stay empty rather than falling back to a colour.
		$bg_color                 = sanitize_hex_color( (string) ( $input['footer_bg_color'] ?? '' ) );
		$clean['footer_bg_color'] = ( null === $bg_color ) ? '' : $bg_color;

		// Fixed-choice settings. footer_font_size matters most: it is
		// interpolated into an inline style attribute, so free text must never
		// reach it.
		foreach ( array( 'footer_font_size', 'footer_placement_options', 'footer_style_mode', 'footer_alignment' ) as $key ) {
			$clean[ $key ] = self::sanitize_choice( $input[ $key ] ?? null, $key );
		}

		return $clean;
	}

	/**
	 * Sanitise a fixed-choice setting against its allow-list.
	 *
	 * @param mixed  $value Raw incoming value.
	 * @param string $key   Setting key, used to look up permitted values.
	 * @return string A permitted value, or the setting's default.
	 */
	private static function sanitize_choice( $value, $key ) {
		$allowed = Helper::get_allowed_values();
		$default = Helper::get_default( $key );

		if ( ! isset( $allowed[ $key ] ) ) {
			return sanitize_text_field( (string) $value );
		}

		$value = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';

		return in_array( $value, $allowed[ $key ], true ) ? $value : $default;
	}

	/**
	 * Sanitise the credits repeater.
	 *
	 * Rebuilt and reindexed from scratch, so posted array keys can never
	 * become stored keys. A row with nothing in it at all is dropped; a
	 * part-filled row is kept, because losing a half-typed row on save is
	 * worse than storing one that happens to output nothing.
	 *
	 * @param mixed $raw Posted or imported credits.
	 * @return array[]
	 */
	private static function sanitize_credits( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$clean = array();
		$max   = Helper::max_credits();

		foreach ( $raw as $row ) {
			if ( count( $clean ) >= $max ) {
				break;
			}

			if ( ! is_array( $row ) ) {
				continue;
			}

			$role = sanitize_text_field( (string) ( $row['role'] ?? '' ) );
			$name = sanitize_text_field( (string) ( $row['name'] ?? '' ) );
			$url  = Tokens::sanitize_url( $row['url'] ?? '' );

			if ( '' === $role && '' === $name && '' === $url ) {
				continue;
			}

			$clean[] = array(
				'role' => $role,
				'name' => $name,
				'url'  => $url,
			);
		}

		return $clean;
	}

	/**
	 * Per-user transient key for a pending notice.
	 *
	 * Scoped to the current user so a second administrator browsing any admin
	 * screen cannot consume a notice meant for whoever ran the import.
	 *
	 * @return string
	 */
	private static function notice_key() {
		return self::NOTICE_TRANSIENT . '_' . get_current_user_id();
	}

	/**
	 * Download every setting as a JSON file.
	 *
	 * @return void
	 */
	public static function handle_export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to export these settings.', 'acknowledgify' ), 403 );
		}

		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
			wp_die( esc_html__( 'Invalid request method.', 'acknowledgify' ), 405 );
		}

		if ( ! isset( $_GET[ self::NONCE_NAME ] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET[ self::NONCE_NAME ] ) ), self::NONCE_ACTION ) ) {
			wp_die( esc_html__( 'Security check failed. Reload the settings page and try again.', 'acknowledgify' ), 403 );
		}

		$settings = get_option( ACKNOWLEDGIFY_OPTION, array() );

		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		// Stamp the schema version so a file exported today can still be
		// imported after a future schema change.
		$settings['_schema_version'] = ACKNOWLEDGIFY_SCHEMA_VERSION;

		// Encode once. Measuring one encoder's output while echoing another's
		// produces a wrong Content-Length whenever the two differ in byte
		// length, which truncates the download.
		$json = wp_json_encode( $settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		if ( false === $json ) {
			wp_die( esc_html__( 'These settings could not be encoded for export.', 'acknowledgify' ) );
		}

		if ( ob_get_length() ) {
			ob_end_clean();
		}

		$filename = 'acknowledgify-settings-' . gmdate( 'Y-m-d' ) . '.json';

		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . strlen( $json ) );
		nocache_headers();

		// Already JSON-encoded; escaping would corrupt it.
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $json;
		exit;
	}

	/**
	 * Replace every setting from an uploaded JSON file.
	 *
	 * Every failure path returns the same JSON shape, a data.message string
	 * alongside an accurate HTTP status, so the client can report the real
	 * reason instead of guessing.
	 *
	 * @return void
	 */
	public static function handle_import() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to import settings.', 'acknowledgify' ) ), 403 );
		}

		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			wp_send_json_error( array( 'message' => __( 'Invalid request method.', 'acknowledgify' ) ), 405 );
		}

		if ( ! isset( $_POST[ self::NONCE_NAME ] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), self::NONCE_ACTION ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Reload the settings page and try again.', 'acknowledgify' ) ), 403 );
		}

		/*
		 * Read the payload once. It is a JSON document, so it cannot be passed
		 * through a string sanitiser before decoding without corrupting the
		 * serialisation format itself. The decoded values are sanitised per
		 * field by sanitize_settings() below, which also applies the key
		 * allow-list.
		 */
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON payload; sanitised per field after decoding.
		$raw = isset( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : '';

		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			wp_send_json_error( array( 'message' => __( 'No settings were sent.', 'acknowledgify' ) ), 400 );
		}

		// A settings export is a few kilobytes. Refuse anything absurd rather
		// than handing it to json_decode().
		if ( strlen( $raw ) > 256 * KB_IN_BYTES ) {
			wp_send_json_error( array( 'message' => __( 'That file is too large to be an Acknowledgify export.', 'acknowledgify' ) ), 413 );
		}

		$decoded = json_decode( $raw, true );

		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
			wp_send_json_error( array( 'message' => __( 'That file is not valid JSON. Export it again from the other site.', 'acknowledgify' ) ), 400 );
		}

		if ( isset( $decoded['_schema_version'] ) && (int) $decoded['_schema_version'] > ACKNOWLEDGIFY_SCHEMA_VERSION ) {
			wp_send_json_error( array( 'message' => __( 'This export needs a newer version of Acknowledgify.', 'acknowledgify' ) ), 400 );
		}

		$sanitized = self::sanitize_settings( $decoded );

		// A file with none of our keys in it is not an Acknowledgify export.
		$recognised = array_intersect( array_keys( $decoded ), array_merge( array_keys( Helper::get_defaults() ), array( 'credits', 'agency_design', 'agency_development', 'agency_seo', 'agency_hosting' ) ) );

		if ( empty( $recognised ) ) {
			wp_send_json_error( array( 'message' => __( 'No Acknowledgify settings were found in that file.', 'acknowledgify' ) ), 400 );
		}

		update_option( ACKNOWLEDGIFY_OPTION, $sanitized );
		Helper::flush_cache();

		// update_option() also returns false for unchanged settings, so compare
		// the actual stored value instead of treating that return as failure.
		if ( get_option( ACKNOWLEDGIFY_OPTION, array() ) !== $sanitized ) {
			wp_send_json_error( array( 'message' => __( 'Settings could not be saved. Please try again.', 'acknowledgify' ) ), 500 );
		}

		$count = count( $recognised );

		set_transient(
			self::notice_key(),
			array(
				'type'    => 'success',
				'message' => sprintf(
					/* translators: %d is the number of settings imported. */
					_n(
						'Settings imported. %d setting was applied.',
						'Settings imported. %d settings were applied.',
						$count,
						'acknowledgify'
					),
					$count
				),
			),
			MINUTE_IN_SECONDS
		);

		wp_send_json_success( array( 'message' => __( 'Settings imported.', 'acknowledgify' ) ) );
	}

	/**
	 * Render a pending notice after an import reloads the page.
	 *
	 * @return void
	 */
	public static function render_admin_notices() {
		$notice = get_transient( self::notice_key() );

		if ( empty( $notice['message'] ) ) {
			return;
		}

		delete_transient( self::notice_key() );

		$class = ( isset( $notice['type'] ) && 'success' === $notice['type'] )
			? 'notice notice-success is-dismissible'
			: 'notice notice-error is-dismissible';

		printf(
			'<div class="%1$s"><p>%2$s</p></div>',
			esc_attr( $class ),
			esc_html( $notice['message'] )
		);
	}
}
