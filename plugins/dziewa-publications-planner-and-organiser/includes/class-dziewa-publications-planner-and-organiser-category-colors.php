<?php
/**
 * Kolory kategorii ustawiasz w kokpicie: Wpisy → Kategorie → edytuj kategorię.
 * Pole „Kolor w kalendarzu publikacji”: picker WordPressa, paleta szybkiego wyboru,
 * checkbox przywracania domyślnej palety (bez własnego HEX). Bez własnego koloru
 * stosowany jest kolor z palety wg ID kategorii.
 *
 * @package DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Category_Colors {

	public const META_KEY = 'dpc_color';

	/**
	 * Ustalone kolory — używane w palecie w formularzu i gdy użytkownik nie wybierze własnego.
	 */
	public const PRESET_HEX = array(
		'#2271b1',
		'#d63638',
		'#00a32a',
		'#9b51e0',
		'#b95c00',
		'#1e3a5f',
		'#0f766e',
		'#a16207',
		'#be185d',
		'#1e40af',
		'#64748b',
		'#16a34a',
	);

	private function __construct() {
		$this->register_meta();
		add_action( 'category_add_form_fields', array( $this, 'form_add' ) );
		add_action( 'category_edit_form_fields', array( $this, 'form_edit' ) );
		add_action( 'created_category', array( $this, 'save_term' ) );
		add_action( 'edited_category', array( $this, 'save_term' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'manage_edit-category_columns', array( $this, 'list_columns' ) );
		add_action( 'manage_category_custom_column', array( $this, 'render_list_column' ), 10, 3 );
	}

	public static function instance() {
		static $inst = null;
		if ( null === $inst ) {
			$inst = new self();
		}
		return $inst;
	}

	/**
	 * @return void
	 */
	public function register_meta() {
		register_term_meta(
			'category',
			self::META_KEY,
			array(
				'type'         => 'string',
				'description'  => 'Publication calendar category color (HEX).',
				'single'       => true,
				'show_in_rest' => true,
				'default'      => '',
				'auth_callback' => function () {
					return current_user_can( 'manage_categories' );
				},
				'sanitize_callback' => static function ( $v ) {
					$v = is_string( $v ) ? trim( $v ) : '';
					return sanitize_hex_color( $v ) ? $v : '';
				},
			)
		);
	}

	/**
	 * Zwraca zapisany kolor (może być pusty).
	 *
	 * @param int $term_id ID kategorii.
	 * @return string HEX lub pusty.
	 */
	public static function get_stored( $term_id ) {
		$v = get_term_meta( (int) $term_id, self::META_KEY, true );
		$v = is_string( $v ) ? trim( $v ) : '';
		return $v && self::is_valid_hex( $v ) ? $v : '';
	}

	/**
	 * Kolor do wyświetlenia: z meta lub z palety wg ID kategorii.
	 *
	 * @param int $term_id ID kategorii.
	 * @return string HEX
	 */
	public static function get_display( $term_id ) {
		$stored = self::get_stored( $term_id );
		if ( '' !== $stored ) {
			return $stored;
		}
		$palette = self::PRESET_HEX;
		$idx     = (int) $term_id > 0 ? ( ( (int) $term_id - 1 ) % count( $palette ) ) : 0;
		return $palette[ $idx ];
	}

	/**
	 * Kolor tekstu (jasny / ciemny) do tła tła odznaki.
	 *
	 * @param string $bg_hex Tło w HEX.
	 * @return string #000 lub #fff
	 */
	public static function pick_text( $bg_hex ) {
		$bg_hex = ltrim( $bg_hex, '#' );
		if ( strlen( $bg_hex ) !== 6 || ! ctype_xdigit( $bg_hex ) ) {
			return '#1d2327';
		}
		$r   = hexdec( substr( $bg_hex, 0, 2 ) );
		$g   = hexdec( substr( $bg_hex, 2, 2 ) );
		$b   = hexdec( substr( $bg_hex, 4, 2 ) );
		$y   = 0.299 * $r + 0.587 * $g + 0.114 * $b;
		$out = ( $y > 186 ) ? '#0f1419' : '#ffffff';
		/**
		 * Filtr: korekta koloru tekstu na tle kategorii.
		 *
		 * @param string $out   Wartość #0f1419 / #ffffff.
		 * @param string $bg_hex Sześciocyfrowe tło.
		 */
		return (string) apply_filters( 'DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_category_pill_text_color', $out, $bg_hex );
	}

	/**
	 * @param string $c Kolor.
	 * @return bool
	 */
	public static function is_valid_hex( $c ) {
		$c = is_string( $c ) ? trim( $c ) : '';
		return (bool) sanitize_hex_color( $c );
	}

	/**
	 * @return void
	 * @param string $hook Suffix.
	 */
	public function enqueue( $hook ) {
		$on_cat = in_array( $hook, array( 'edit-tags.php', 'term.php' ), true );
		$is_cat = 'category' === (string) ( isset( $_GET['taxonomy'] ) ? $_GET['taxonomy'] : '' ); // phpcs:ignore WordPress.Security
		if ( ! $on_cat || ! $is_cat || ! current_user_can( 'manage_categories' ) ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		wp_add_inline_style(
			'wp-color-picker',
			'.dpc-term-list-swatch{display:inline-flex;align-items:center;gap:6px;text-decoration:none;}' .
			'.dpc-term-list-swatch__dot{display:inline-block;width:22px;height:22px;border-radius:4px;border:1px solid #c3c4c7;flex-shrink:0;}' .
			'.dpc-term-list-swatch__hex{font-size:11px;color:#646970;font-weight:400;}'
		);
		wp_enqueue_script(
			'dziewa-publications-planner-and-organiser-term-color',
			DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_URL . 'admin/term-color.js',
			array( 'wp-color-picker', 'jquery' ),
			is_readable( DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'admin/term-color.js' ) ? (string) filemtime( DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'admin/term-color.js' ) : DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_VERSION,
			true
		);
	}

	/**
	 * Kolumna na liście kategorii: podgląd koloru i link do edycji.
	 *
	 * @param string[] $columns Kolumny.
	 * @return string[]
	 */
	public function list_columns( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'slug' === $key ) {
				$new['dpc_calendar_color'] = __('Calendar color', 'dziewa-publications-planner-and-organiser');
			}
		}
		if ( ! isset( $new['dpc_calendar_color'] ) ) {
			$new['dpc_calendar_color'] = __('Calendar color', 'dziewa-publications-planner-and-organiser');
		}
		return $new;
	}

	/**
	 * @param string $unused Pierwszy argument (kompatybilność WP).
	 * @param string $column_name Nazwa kolumny.
	 * @param int    $term_id ID terminu.
	 * @return void
	 */
	public function render_list_column( $unused, $column_name, $term_id ) {
		if ( 'dpc_calendar_color' !== $column_name ) {
			return;
		}
		$tid = (int) $term_id;
		if ( $tid < 1 ) {
			return;
		}
		$hex  = self::get_display( $tid );
		$link = get_edit_term_link( $tid, 'category' );
		if ( ! is_string( $link ) || '' === $link ) {
			echo '<span aria-hidden="true">—</span>';
			return;
		}
		printf(
			'<a class="dpc-term-list-swatch" href="%s" title="%s"><span class="dpc-term-list-swatch__dot" style="background:%s;"></span><code class="dpc-term-list-swatch__hex">%s</code></a>',
			esc_url( $link ),
			esc_attr( __('Edit the category — set the color in "Publication calendar color"', 'dziewa-publications-planner-and-organiser') ),
			esc_attr( $hex ),
			esc_html( $hex )
		);
	}

	/**
	 * @return void
	 */
	public function form_add() {
		$this->render_picker( null );
	}

	/**
	 * @param WP_Term $term Kategoria.
	 * @return void
	 */
	public function form_edit( $term ) {
		$this->render_picker( $term );
	}

	/**
	 * @param WP_Term|null $term Null przy dodawaniu.
	 * @return void
	 */
	private function render_picker( $term ) {
		wp_nonce_field( 'dpc_save_cat_color', 'dpc_cat_color_nonce' );
		$val  = ( $term instanceof WP_Term ) ? self::get_stored( (int) $term->term_id ) : '';
		$def  = ( $term instanceof WP_Term ) ? self::get_display( (int) $term->term_id ) : self::PRESET_HEX[0];
		$help = __('Choose the color for category buttons and bars in the publication calendar. You can enter a HEX value, use the picker, or click a swatch. Check "Restore..." to use the automatic palette color again (based on category ID).', 'dziewa-publications-planner-and-organiser');
		?>
		<?php
		if ( $term instanceof WP_Term ) {
			?>
		<tr class="form-field dpc-color-field">
			<th scope="row"><label for="dpc-color"><?php echo esc_html( __('Publication calendar color', 'dziewa-publications-planner-and-organiser') ); ?></label></th>
			<td>
				<?php
				$this->print_inputs( (string) $val, (string) $def );
				echo '<p class="description">' . esc_html( $help ) . '</p>';
				?>
				<p><label><input type="checkbox" name="dpc_color_reset" value="1" /> <?php echo esc_html( __('Restore color from the default palette (remove any custom color saved earlier)', 'dziewa-publications-planner-and-organiser') ); ?></label></p>
			</td>
		</tr>
		<?php
		} else {
			?>
		<div class="form-field dpc-color-field">
			<label for="dpc-color"><?php echo esc_html( __('Publication calendar color', 'dziewa-publications-planner-and-organiser') ); ?></label>
			<?php
			$this->print_inputs( (string) $val, (string) $def );
			echo '<p class="description">' . esc_html( $help ) . '</p>'; // phpcs:ignore WordPress.Security
			?>
		</div>
			<?php
		}
	}

	/**
	 * @param string $val  Zapisany.
	 * @param string $def  Podgląd domyślny.
	 * @return void
	 */
	private function print_inputs( $val, $def ) {
		?>
		<div class="dpc-color-wrap" data-default-palette="<?php echo esc_attr( wp_json_encode( self::PRESET_HEX ) ); ?>">
			<input name="dpc_color" type="text" id="dpc-color" class="dpc-color-input" value="<?php echo esc_attr( $val ? $val : $def ); ?>" data-default-color="<?php echo esc_attr( $def ); ?>"/>
		</div>
		<p class="dpc-preset-hint" style="margin:8px 0 4px;font-weight:600;"><?php echo esc_html( __('Quick pick:', 'dziewa-publications-planner-and-organiser') ); ?></p>
		<div class="dpc-preset-swatch" style="display:flex;flex-wrap:wrap;gap:6px;">
		<?php
		foreach ( self::PRESET_HEX as $h ) {
			$preset_label = sprintf(
				/* translators: %s: Hex color code (e.g. #2271b1). */
				__('Palette: %s', 'dziewa-publications-planner-and-organiser'),
				$h
			);
			?>
			<button type="button" class="dpc-preset" data-hex="<?php echo esc_attr( $h ); ?>"
				aria-label="<?php echo esc_attr( $preset_label ); ?>"
				style="width:1.4rem;height:1.4rem;border-radius:2px;border:1px solid #c3c4c7;cursor:pointer;padding:0;background:<?php echo esc_attr( $h ); ?>;"></button>
			<?php
		}
		?>
		</div>
		<?php
	}

	/**
	 * @param int $term_id ID kategorii.
	 * @return void
	 */
	public function save_term( $term_id ) {
		if ( ! current_user_can( 'manage_categories' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST['dpc_cat_color_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['dpc_cat_color_nonce'] ) ), 'dpc_save_cat_color' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$reset_raw = isset( $_POST['dpc_color_reset'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['dpc_color_reset'] ) ) : '';
		if ( '' !== $reset_raw && '1' === $reset_raw ) {
			delete_term_meta( (int) $term_id, self::META_KEY );
			return;
		}
		$raw = '';
		if ( isset( $_POST['dpc_color'] ) ) {
			$raw = sanitize_text_field( wp_unslash( (string) $_POST['dpc_color'] ) );
		}
		$raw = trim( $raw );
		if ( '' === $raw || ! self::is_valid_hex( $raw ) ) {
			delete_term_meta( (int) $term_id, self::META_KEY );
			return;
		}
		update_term_meta( (int) $term_id, self::META_KEY, sanitize_hex_color( $raw ) );
	}
}
