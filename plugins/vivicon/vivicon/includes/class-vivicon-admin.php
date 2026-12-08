<?php
/**
 * Admin: settings page, sanitization and assets.
 *
 * @package Vivicon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings page controller.
 */
final class Vivicon_Admin {

	/**
	 * Admin page hook suffix.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Registers admin hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( VIVICON_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Adds the top-level menu.
	 */
	public static function menu() {
		self::$hook = add_menu_page(
			__( 'Vivicon', 'vivicon' ),
			__( 'Vivicon', 'vivicon' ),
			'manage_options',
			'vivicon',
			array( __CLASS__, 'render' ),
			'dashicons-star-filled',
			81
		);
	}

	/**
	 * Adds a "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=vivicon' ) ), esc_html__( 'Settings', 'vivicon' ) )
		);
		return $links;
	}

	/**
	 * Registers the option with the Settings API.
	 */
	public static function register() {
		register_setting(
			'vivicon',
			Vivicon::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => Vivicon::defaults(),
			)
		);
	}

	/**
	 * Sanitizes all settings.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = array();

		foreach ( array( 'enabled', 'reduced_motion', 'disable_mobile', 'scroll_replay' ) as $key ) {
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}
		$out['breakpoint'] = isset( $input['breakpoint'] ) ? min( 2000, max( 320, absint( $input['breakpoint'] ) ) ) : 767;

		$presets    = Vivicon::presets();
		$animations = Vivicon::animations();
		$triggers   = Vivicon::triggers();
		$rules      = isset( $input['rules'] ) && is_array( $input['rules'] ) ? array_values( $input['rules'] ) : array();

		$out['rules'] = array();
		foreach ( array_slice( $rules, 0, Vivicon::MAX_RULES ) as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}
			$target    = isset( $rule['target'] ) ? sanitize_key( $rule['target'] ) : '';
			$animation = isset( $rule['animation'] ) ? sanitize_key( $rule['animation'] ) : '';
			$trigger   = isset( $rule['trigger'] ) ? sanitize_key( $rule['trigger'] ) : '';

			if ( 'custom' !== $target && ! isset( $presets[ $target ] ) ) {
				$target = 'all_icons';
			}

			$out['rules'][] = array(
				'on'        => empty( $rule['on'] ) ? 0 : 1,
				'target'    => $target,
				'selector'  => self::sanitize_selector( isset( $rule['selector'] ) ? $rule['selector'] : '' ),
				'trigger'   => isset( $triggers[ $trigger ] ) ? $trigger : 'card',
				'animation' => isset( $animations[ $animation ] ) ? $animation : 'wiggle',
				'duration'  => isset( $rule['duration'] ) ? min( 10000, max( 100, absint( $rule['duration'] ) ) ) : 800,
				'delay'     => isset( $rule['delay'] ) ? min( 10000, max( 0, (int) $rule['delay'] ) ) : 0,
				'interval'  => isset( $rule['interval'] ) ? min( 60, max( 1, absint( $rule['interval'] ) ) ) : 4,
			);
		}

		return $out;
	}

	/**
	 * Sanitizes a CSS selector (keeps combinators such as ">" and "~").
	 *
	 * @param mixed $selector Raw selector.
	 * @return string
	 */
	private static function sanitize_selector( $selector ) {
		$selector = sanitize_text_field( (string) $selector );
		$selector = str_replace( array( '{', '}', ';', '<' ), '', $selector );
		return substr( trim( $selector ), 0, 500 );
	}

	/**
	 * Loads assets on the plugin page only.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		if ( $hook !== self::$hook ) {
			return;
		}

		wp_enqueue_style( 'vivicon', VIVICON_URL . 'assets/css/vivicon.css', array(), VIVICON_VERSION );
		wp_enqueue_style( 'vivicon-admin', VIVICON_URL . 'assets/css/admin.css', array( 'vivicon' ), VIVICON_VERSION );

		wp_enqueue_script( 'vivicon', VIVICON_URL . 'assets/js/vivicon.js', array(), VIVICON_VERSION, true );
		$config = array(
			'admin'      => true,
			'animations' => wp_list_pluck( Vivicon::animations(), 2 ),
			'entrances'  => Vivicon::entrances(),
			'icons'      => 'svg',
		);
		wp_add_inline_script( 'vivicon', 'window.viviconConfig = ' . wp_json_encode( $config ) . ';', 'before' );

		wp_enqueue_script( 'vivicon-admin', VIVICON_URL . 'assets/js/admin.js', array( 'vivicon' ), VIVICON_VERSION, true );
		wp_localize_script(
			'vivicon-admin',
			'viviconAdmin',
			array(
				'durations' => wp_list_pluck( Vivicon::animations(), 2 ),
				'i18n'      => array(
					'copied'   => __( 'Copied!', 'vivicon' ),
					'copy'     => __( 'Copy', 'vivicon' ),
					'invalid'  => __( 'This is not a valid CSS selector.', 'vivicon' ),
					'required' => __( 'Enter a CSS selector, e.g. .my-icon', 'vivicon' ),
					'unsaved'  => __( 'Unsaved changes', 'vivicon' ),
					'magnetic' => __( 'Move your mouse over the preview', 'vivicon' ),
				),
			)
		);
	}

	/**
	 * Demo icon used for previews.
	 *
	 * @return string
	 */
	public static function demo_icon() {
		return '<svg class="vvc-demo-svg" viewBox="0 0 24 24" width="26" height="26" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 2.5l2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17.4l-5.9 3.1 1.2-6.5-4.8-4.6 6.6-.9z"/></svg>';
	}

	/**
	 * Allowed tags for the demo icon.
	 *
	 * @return array
	 */
	private static function svg_kses() {
		return array(
			'svg'  => array(
				'class'       => true,
				'viewbox'     => true,
				'width'       => true,
				'height'      => true,
				'aria-hidden' => true,
				'focusable'   => true,
			),
			'path' => array(
				'fill' => true,
				'd'    => true,
			),
		);
	}

	/**
	 * Outputs <option> tags for the target select.
	 *
	 * @param string $current Selected value.
	 */
	private static function target_options( $current ) {
		$groups = array();
		foreach ( Vivicon::presets() as $key => $preset ) {
			$groups[ $preset[1] ][ $key ] = $preset[0];
		}
		foreach ( $groups as $group => $items ) {
			echo '<optgroup label="' . esc_attr( $group ) . '">';
			foreach ( $items as $key => $label ) {
				echo '<option value="' . esc_attr( $key ) . '"' . selected( $current, $key, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</optgroup>';
		}
		echo '<optgroup label="' . esc_attr__( 'Advanced', 'vivicon' ) . '">';
		echo '<option value="custom"' . selected( $current, 'custom', false ) . '>' . esc_html__( 'Custom CSS selector…', 'vivicon' ) . '</option>';
		echo '</optgroup>';
	}

	/**
	 * Outputs <option> tags for the animation select.
	 *
	 * @param string $current Selected value.
	 */
	private static function animation_options( $current ) {
		$groups = array();
		foreach ( Vivicon::animations() as $key => $animation ) {
			$groups[ $animation[1] ][ $key ] = $animation[0];
		}
		foreach ( $groups as $group => $items ) {
			echo '<optgroup label="' . esc_attr( $group ) . '">';
			foreach ( $items as $key => $label ) {
				echo '<option value="' . esc_attr( $key ) . '"' . selected( $current, $key, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</optgroup>';
		}
	}

	/**
	 * Outputs <option> tags for the trigger select.
	 *
	 * @param string $current Selected value.
	 */
	private static function trigger_options( $current ) {
		foreach ( Vivicon::triggers() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $current, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
	}

	/**
	 * Renders one rule row.
	 *
	 * @param string|int $index Row index (or "__i__" for the template).
	 * @param array      $rule  Rule data.
	 */
	private static function rule_row( $index, $rule ) {
		$rule = wp_parse_args( $rule, Vivicon::default_rule() );
		$name = Vivicon::OPTION . '[rules][' . $index . ']';
		$id   = 'vvc-rule-' . $index;
		?>
		<div class="vvc-rule<?php echo empty( $rule['on'] ) ? ' is-off' : ''; ?>">
			<div class="vvc-rule__toggle">
				<label class="vvc-switch" title="<?php esc_attr_e( 'Enable or disable this rule', 'vivicon' ); ?>">
					<input type="checkbox" class="vvc-on" name="<?php echo esc_attr( $name ); ?>[on]" value="1" <?php checked( ! empty( $rule['on'] ) ); ?>>
					<span class="vvc-switch__ui" aria-hidden="true"></span>
					<span class="screen-reader-text"><?php esc_html_e( 'Rule enabled', 'vivicon' ); ?></span>
				</label>
			</div>

			<div class="vvc-field vvc-field--target">
				<label for="<?php echo esc_attr( $id ); ?>-target"><?php esc_html_e( 'Animate', 'vivicon' ); ?></label>
				<select id="<?php echo esc_attr( $id ); ?>-target" class="vvc-target" name="<?php echo esc_attr( $name ); ?>[target]">
					<?php self::target_options( $rule['target'] ); ?>
				</select>
				<input type="text" class="vvc-selector<?php echo 'custom' === $rule['target'] ? '' : ' is-hidden'; ?>" name="<?php echo esc_attr( $name ); ?>[selector]" value="<?php echo esc_attr( $rule['selector'] ); ?>" placeholder=".my-icon, .site-footer svg" aria-label="<?php esc_attr_e( 'Custom CSS selector', 'vivicon' ); ?>" spellcheck="false" autocomplete="off">
				<span class="vvc-selector-msg" role="status"></span>
			</div>

			<div class="vvc-field vvc-f-trigger">
				<label for="<?php echo esc_attr( $id ); ?>-trigger"><?php esc_html_e( 'When', 'vivicon' ); ?></label>
				<select id="<?php echo esc_attr( $id ); ?>-trigger" class="vvc-trigger" name="<?php echo esc_attr( $name ); ?>[trigger]">
					<?php self::trigger_options( $rule['trigger'] ); ?>
				</select>
			</div>

			<div class="vvc-field vvc-f-anim">
				<label for="<?php echo esc_attr( $id ); ?>-animation"><?php esc_html_e( 'Animation', 'vivicon' ); ?></label>
				<select id="<?php echo esc_attr( $id ); ?>-animation" class="vvc-anim" name="<?php echo esc_attr( $name ); ?>[animation]">
					<?php self::animation_options( $rule['animation'] ); ?>
				</select>
			</div>

			<div class="vvc-field vvc-field--num vvc-f-dur">
				<label for="<?php echo esc_attr( $id ); ?>-duration"><?php esc_html_e( 'Duration', 'vivicon' ); ?></label>
				<span class="vvc-unit" data-unit="ms"><input id="<?php echo esc_attr( $id ); ?>-duration" class="vvc-dur" type="number" min="100" max="10000" step="50" name="<?php echo esc_attr( $name ); ?>[duration]" value="<?php echo esc_attr( $rule['duration'] ); ?>"></span>
			</div>

			<div class="vvc-field vvc-field--num vvc-f-delay">
				<label for="<?php echo esc_attr( $id ); ?>-delay"><?php esc_html_e( 'Delay', 'vivicon' ); ?></label>
				<span class="vvc-unit" data-unit="ms"><input id="<?php echo esc_attr( $id ); ?>-delay" type="number" min="0" max="10000" step="50" name="<?php echo esc_attr( $name ); ?>[delay]" value="<?php echo esc_attr( $rule['delay'] ); ?>"></span>
			</div>

			<div class="vvc-field vvc-field--num vvc-field--interval<?php echo 'every' === $rule['trigger'] ? '' : ' is-hidden'; ?>">
				<label for="<?php echo esc_attr( $id ); ?>-interval"><?php esc_html_e( 'Every', 'vivicon' ); ?></label>
				<span class="vvc-unit" data-unit="s"><input id="<?php echo esc_attr( $id ); ?>-interval" type="number" min="1" max="60" step="1" name="<?php echo esc_attr( $name ); ?>[interval]" value="<?php echo esc_attr( $rule['interval'] ); ?>"></span>
			</div>

			<div class="vvc-rule__preview">
				<button type="button" class="vvc-stage vvc-play-preview" title="<?php esc_attr_e( 'Preview animation', 'vivicon' ); ?>">
					<span class="vvc-demo"><?php echo wp_kses( self::demo_icon(), self::svg_kses() ); ?></span>
					<span class="screen-reader-text"><?php esc_html_e( 'Preview animation', 'vivicon' ); ?></span>
				</button>
			</div>

			<div class="vvc-rule__actions">
				<button type="button" class="vvc-icon-btn vvc-up" title="<?php esc_attr_e( 'Move up', 'vivicon' ); ?>"><span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Move up', 'vivicon' ); ?></span></button>
				<button type="button" class="vvc-icon-btn vvc-down" title="<?php esc_attr_e( 'Move down', 'vivicon' ); ?>"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Move down', 'vivicon' ); ?></span></button>
				<button type="button" class="vvc-icon-btn vvc-remove" title="<?php esc_attr_e( 'Delete rule', 'vivicon' ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Delete rule', 'vivicon' ); ?></span></button>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders a toggle setting.
	 *
	 * @param string $key         Option key.
	 * @param string $label       Label.
	 * @param string $description Description.
	 * @param array  $options     Current options.
	 */
	private static function toggle_setting( $key, $label, $description, $options ) {
		$id = 'vvc-set-' . $key;
		?>
		<div class="vvc-setting">
			<div class="vvc-setting__text">
				<label for="<?php echo esc_attr( $id ); ?>" class="vvc-setting__label"><?php echo esc_html( $label ); ?></label>
				<p><?php echo esc_html( $description ); ?></p>
			</div>
			<label class="vvc-switch">
				<input id="<?php echo esc_attr( $id ); ?>" type="checkbox" name="<?php echo esc_attr( Vivicon::OPTION . '[' . $key . ']' ); ?>" value="1" <?php checked( ! empty( $options[ $key ] ) ); ?>>
				<span class="vvc-switch__ui" aria-hidden="true"></span>
			</label>
		</div>
		<?php
	}

	/**
	 * Renders the settings page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$options = Vivicon::get_options();
		$rules   = $options['rules'];
		?>
		<div class="wrap vvc-admin">
			<h1 class="screen-reader-text"><?php esc_html_e( 'Vivicon', 'vivicon' ); ?></h1>
			<?php settings_errors(); ?>

			<form method="post" action="options.php" class="vvc-form">
				<?php settings_fields( 'vivicon' ); ?>

				<header class="vvc-header">
					<div class="vvc-brand">
						<span class="vvc-logo" aria-hidden="true"><?php echo wp_kses( self::demo_icon(), self::svg_kses() ); ?></span>
						<div>
							<p class="vvc-brand__name"><?php esc_html_e( 'Vivicon', 'vivicon' ); ?> <span class="vvc-badge"><?php echo esc_html( VIVICON_VERSION ); ?></span></p>
							<p class="vvc-brand__tag"><?php esc_html_e( 'Icon & button animations for any page builder', 'vivicon' ); ?></p>
						</div>
					</div>
					<label class="vvc-master">
						<span><?php esc_html_e( 'Animations', 'vivicon' ); ?></span>
						<span class="vvc-switch">
							<input type="checkbox" name="<?php echo esc_attr( Vivicon::OPTION ); ?>[enabled]" value="1" <?php checked( ! empty( $options['enabled'] ) ); ?>>
							<span class="vvc-switch__ui" aria-hidden="true"></span>
						</span>
					</label>
				</header>

				<nav class="vvc-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Vivicon sections', 'vivicon' ); ?>">
					<button type="button" class="vvc-tab is-active" role="tab" aria-selected="true" data-tab="rules"><span class="dashicons dashicons-admin-settings" aria-hidden="true"></span><?php esc_html_e( 'Animation Rules', 'vivicon' ); ?></button>
					<button type="button" class="vvc-tab" role="tab" aria-selected="false" data-tab="builder"><span class="dashicons dashicons-editor-code" aria-hidden="true"></span><?php esc_html_e( 'Class Builder', 'vivicon' ); ?></button>
					<button type="button" class="vvc-tab" role="tab" aria-selected="false" data-tab="gallery"><span class="dashicons dashicons-format-gallery" aria-hidden="true"></span><?php esc_html_e( 'Gallery', 'vivicon' ); ?></button>
					<button type="button" class="vvc-tab" role="tab" aria-selected="false" data-tab="settings"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span><?php esc_html_e( 'Settings', 'vivicon' ); ?></button>
					<button type="button" class="vvc-tab" role="tab" aria-selected="false" data-tab="help"><span class="dashicons dashicons-editor-help" aria-hidden="true"></span><?php esc_html_e( 'Help', 'vivicon' ); ?></button>
				</nav>

				<?php /* ---------------- Rules ---------------- */ ?>
				<section class="vvc-panel is-active" data-panel="rules" role="tabpanel">
					<div class="vvc-card">
						<div class="vvc-card__head">
							<div>
								<h2><?php esc_html_e( 'Animation rules', 'vivicon' ); ?></h2>
								<p><?php esc_html_e( 'Each rule animates matching elements across your whole site — no need to edit pages one by one. If an element matches more than one rule, the first rule wins.', 'vivicon' ); ?></p>
							</div>
							<button type="button" class="button vvc-btn vvc-add"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Add rule', 'vivicon' ); ?></button>
						</div>

						<div class="vvc-rules" data-next="<?php echo esc_attr( count( $rules ) ); ?>">
							<?php
							foreach ( array_values( $rules ) as $i => $rule ) {
								self::rule_row( $i, $rule );
							}
							?>
						</div>
						<p class="vvc-empty<?php echo empty( $rules ) ? '' : ' is-hidden'; ?>"><?php esc_html_e( 'No rules yet. Click "Add rule" to animate your first icons.', 'vivicon' ); ?></p>
					</div>
					<template id="vvc-rule-template"><?php self::rule_row( '__i__', Vivicon::default_rule() ); ?></template>
				</section>

				<?php /* ---------------- Class builder ---------------- */ ?>
				<section class="vvc-panel" data-panel="builder" role="tabpanel" hidden>
					<div class="vvc-card">
						<div class="vvc-card__head">
							<div>
								<h2><?php esc_html_e( 'Class builder', 'vivicon' ); ?></h2>
								<p><?php esc_html_e( 'Animate one specific element: build a class, copy it, then paste it into the "CSS Classes" field of any widget, block or module in your page builder.', 'vivicon' ); ?></p>
							</div>
						</div>
						<div class="vvc-builder">
							<div class="vvc-builder__form">
								<div class="vvc-field">
									<label for="vvc-b-trigger"><?php esc_html_e( 'When', 'vivicon' ); ?></label>
									<select id="vvc-b-trigger" class="vvc-b-trigger"><?php self::trigger_options( 'hover' ); ?></select>
								</div>
								<div class="vvc-field">
									<label for="vvc-b-anim"><?php esc_html_e( 'Animation', 'vivicon' ); ?></label>
									<select id="vvc-b-anim" class="vvc-b-anim"><?php self::animation_options( 'wiggle' ); ?></select>
								</div>
								<div class="vvc-field vvc-field--num">
									<label for="vvc-b-dur"><?php esc_html_e( 'Duration', 'vivicon' ); ?></label>
									<span class="vvc-unit" data-unit="ms"><input id="vvc-b-dur" class="vvc-b-dur" type="number" min="100" max="10000" step="50" value="800"></span>
								</div>
								<div class="vvc-field vvc-field--num">
									<label for="vvc-b-delay"><?php esc_html_e( 'Delay', 'vivicon' ); ?></label>
									<span class="vvc-unit" data-unit="ms"><input id="vvc-b-delay" class="vvc-b-delay" type="number" min="0" max="10000" step="50" value="0"></span>
								</div>
								<div class="vvc-field vvc-field--num vvc-b-int-wrap is-hidden">
									<label for="vvc-b-int"><?php esc_html_e( 'Every', 'vivicon' ); ?></label>
									<span class="vvc-unit" data-unit="s"><input id="vvc-b-int" class="vvc-b-int" type="number" min="1" max="60" step="1" value="4"></span>
								</div>
								<label class="vvc-check">
									<input type="checkbox" class="vvc-b-icons">
									<span><?php esc_html_e( 'Animate only the icons inside the widget (not the whole widget)', 'vivicon' ); ?></span>
								</label>
							</div>
							<div class="vvc-builder__out">
								<button type="button" class="vvc-stage vvc-stage--lg vvc-b-preview" title="<?php esc_attr_e( 'Preview animation', 'vivicon' ); ?>">
									<span class="vvc-demo"><?php echo wp_kses( self::demo_icon(), self::svg_kses() ); ?></span>
									<span class="screen-reader-text"><?php esc_html_e( 'Preview animation', 'vivicon' ); ?></span>
								</button>
								<div class="vvc-code">
									<span class="vvc-code__label"><?php esc_html_e( 'CSS classes', 'vivicon' ); ?></span>
									<code class="vvc-b-class"></code>
									<button type="button" class="button vvc-copy" data-copy=".vvc-b-class"><?php esc_html_e( 'Copy', 'vivicon' ); ?></button>
								</div>
								<div class="vvc-code">
									<span class="vvc-code__label"><?php esc_html_e( 'Shortcode', 'vivicon' ); ?></span>
									<code class="vvc-b-short"></code>
									<button type="button" class="button vvc-copy" data-copy=".vvc-b-short"><?php esc_html_e( 'Copy', 'vivicon' ); ?></button>
								</div>
							</div>
						</div>
					</div>
				</section>

				<?php /* ---------------- Gallery ---------------- */ ?>
				<section class="vvc-panel" data-panel="gallery" role="tabpanel" hidden>
					<div class="vvc-card">
						<div class="vvc-card__head">
							<div>
								<h2><?php esc_html_e( 'Animation gallery', 'vivicon' ); ?></h2>
								<p><?php esc_html_e( 'Hover or click any tile to preview. All animations are pure CSS, GPU-friendly and free.', 'vivicon' ); ?></p>
							</div>
						</div>
						<?php
						$gallery = array();
						foreach ( Vivicon::animations() as $key => $animation ) {
							$gallery[ $animation[1] ][ $key ] = $animation;
						}
						foreach ( $gallery as $group => $items ) :
							?>
							<h3 class="vvc-gallery__group"><?php echo esc_html( $group ); ?></h3>
							<div class="vvc-gallery">
								<?php foreach ( $items as $key => $animation ) : ?>
									<button type="button" class="vvc-tile" data-anim="<?php echo esc_attr( $key ); ?>">
										<span class="vvc-stage"><span class="vvc-demo"><?php echo wp_kses( self::demo_icon(), self::svg_kses() ); ?></span></span>
										<span class="vvc-tile__name"><?php echo esc_html( $animation[0] ); ?></span>
										<code><?php echo esc_html( $key ); ?></code>
									</button>
								<?php endforeach; ?>
							</div>
						<?php endforeach; ?>
					</div>
				</section>

				<?php /* ---------------- Settings ---------------- */ ?>
				<section class="vvc-panel" data-panel="settings" role="tabpanel" hidden>
					<div class="vvc-card">
						<div class="vvc-card__head">
							<div>
								<h2><?php esc_html_e( 'Settings', 'vivicon' ); ?></h2>
								<p><?php esc_html_e( 'Global behaviour for every animation on your site.', 'vivicon' ); ?></p>
							</div>
						</div>
						<?php
						self::toggle_setting( 'reduced_motion', __( 'Respect "reduce motion" preference', 'vivicon' ), __( 'Visitors who turned on reduced motion in their operating system see no animations. Recommended for accessibility.', 'vivicon' ), $options );
						self::toggle_setting( 'scroll_replay', __( 'Replay scroll animations', 'vivicon' ), __( 'Play "Scroll into view" animations every time an element re-enters the screen, not just the first time.', 'vivicon' ), $options );
						self::toggle_setting( 'disable_mobile', __( 'Disable on mobile', 'vivicon' ), __( 'Turn off all animations on small screens.', 'vivicon' ), $options );
						?>
						<div class="vvc-setting">
							<div class="vvc-setting__text">
								<label for="vvc-set-breakpoint" class="vvc-setting__label"><?php esc_html_e( 'Mobile breakpoint', 'vivicon' ); ?></label>
								<p><?php esc_html_e( 'Screens this wide or narrower count as mobile.', 'vivicon' ); ?></p>
							</div>
							<span class="vvc-unit" data-unit="px"><input id="vvc-set-breakpoint" type="number" min="320" max="2000" step="1" name="<?php echo esc_attr( Vivicon::OPTION ); ?>[breakpoint]" value="<?php echo esc_attr( $options['breakpoint'] ); ?>"></span>
						</div>
					</div>
				</section>

				<?php /* ---------------- Help ---------------- */ ?>
				<section class="vvc-panel" data-panel="help" role="tabpanel" hidden>
					<div class="vvc-help">
						<div class="vvc-card">
							<h2><?php esc_html_e( 'Quick start', 'vivicon' ); ?></h2>
							<ol class="vvc-steps">
								<li><?php esc_html_e( 'Open the Animation Rules tab. A ready-made rule already wiggles every icon when its card is hovered.', 'vivicon' ); ?></li>
								<li><?php esc_html_e( 'Pick what to animate, when it should play and which animation to use. Click the star to preview.', 'vivicon' ); ?></li>
								<li><?php esc_html_e( 'Save changes and view your site. That\'s it!', 'vivicon' ); ?></li>
							</ol>
						</div>
						<div class="vvc-card">
							<h2><?php esc_html_e( 'Animate one element only', 'vivicon' ); ?></h2>
							<p><?php esc_html_e( 'Copy a class from the Class Builder and paste it into the class field of your builder:', 'vivicon' ); ?></p>
							<ul class="vvc-list">
								<li><strong>Elementor:</strong> <?php esc_html_e( 'Advanced → CSS Classes', 'vivicon' ); ?></li>
								<li><strong>Gutenberg:</strong> <?php esc_html_e( 'Block settings → Advanced → Additional CSS class(es)', 'vivicon' ); ?></li>
								<li><strong>Divi:</strong> <?php esc_html_e( 'Advanced → CSS ID & Classes → CSS Class', 'vivicon' ); ?></li>
								<li><strong>Beaver Builder:</strong> <?php esc_html_e( 'Advanced → HTML Element → Class', 'vivicon' ); ?></li>
								<li><strong>Bricks / Oxygen:</strong> <?php esc_html_e( 'Add the class to the element\'s CSS classes / selectors', 'vivicon' ); ?></li>
							</ul>
							<p><?php esc_html_e( 'Add vvc-icons to animate only the icons inside that widget.', 'vivicon' ); ?></p>
						</div>
						<div class="vvc-card">
							<h2><?php esc_html_e( 'Class reference', 'vivicon' ); ?></h2>
							<table class="vvc-ref">
								<tbody>
									<tr><td><code>vvc-{when}-{animation}</code></td><td><?php esc_html_e( 'Main class, e.g. vvc-hover-wiggle or vvc-scroll-fade-in-up', 'vivicon' ); ?></td></tr>
									<tr><td><code>{when}</code></td><td>hover, card, scroll, load, click, every, loop</td></tr>
									<tr><td><code>vvc-dur-600</code></td><td><?php esc_html_e( 'Duration in milliseconds', 'vivicon' ); ?></td></tr>
									<tr><td><code>vvc-delay-200</code></td><td><?php esc_html_e( 'Delay in milliseconds', 'vivicon' ); ?></td></tr>
									<tr><td><code>vvc-int-5</code></td><td><?php esc_html_e( 'Seconds between plays for "every"', 'vivicon' ); ?></td></tr>
									<tr><td><code>vvc-icons</code></td><td><?php esc_html_e( 'Animate icons inside the element instead of the element', 'vivicon' ); ?></td></tr>
								</tbody>
							</table>
						</div>
						<div class="vvc-card">
							<h2><?php esc_html_e( 'Shortcode', 'vivicon' ); ?></h2>
							<p><code>[vivicon animation="tada" trigger="hover"]<?php esc_html_e( 'Your content', 'vivicon' ); ?>[/vivicon]</code></p>
							<p><?php esc_html_e( 'Attributes: animation, trigger, duration, delay, interval, icons="yes", tag="div".', 'vivicon' ); ?></p>
							<h2><?php esc_html_e( 'Tips', 'vivicon' ); ?></h2>
							<ul class="vvc-list">
								<li><?php esc_html_e( 'Line draw works on SVG icons (e.g. Elementor\'s inline SVG icons). Font icons fall back to Spring pop.', 'vivicon' ); ?></li>
								<li><?php esc_html_e( 'Use "Every few seconds" with Pulse or Wiggle on a call-to-action button to draw attention without being noisy.', 'vivicon' ); ?></li>
								<li><?php esc_html_e( 'Developers can call Vivicon.scan() after injecting content, or add presets with the vivicon_target_presets filter.', 'vivicon' ); ?></li>
							</ul>
						</div>
					</div>
				</section>

				<footer class="vvc-savebar">
					<span class="vvc-dirty is-hidden"><?php esc_html_e( 'Unsaved changes', 'vivicon' ); ?></span>
					<?php submit_button( __( 'Save changes', 'vivicon' ), 'primary vvc-save', 'submit', false ); ?>
				</footer>
			</form>
		</div>
		<?php
	}
}
