<?php
/**
 * [mevabiwd 1="WORD" correct="#6aaa64" present="#c9b458" absent="#787c7e"]
 *
 * @package MevabiDWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Mevabi_DWP_Shortcode {

	public function __construct() {
		add_shortcode( 'mevabiwd', array( $this, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
	}

	/* -----------------------------------------------------------------
	 * Assets
	 * -------------------------------------------------------------- */
	public function register_assets() {
		wp_register_style(
			'mevabi-dwp-game',
			MEVABI_DWP_URL . 'assets/css/game.css',
			array(),
			MEVABI_DWP_VERSION
		);
		wp_register_script(
			'mevabi-dwp-game',
			MEVABI_DWP_URL . 'assets/js/game.js',
			array(),
			MEVABI_DWP_VERSION,
			true
		);
	}

	/* -----------------------------------------------------------------
	 * Render
	 * -------------------------------------------------------------- */
	public function render( $atts ) {
		$atts = shortcode_atts(
			array(
				'1'       => '',
				'correct' => '#6aaa64',
				'present' => '#c9b458',
				'absent'  => '#787c7e',
			),
			$atts,
			'mevabiwd'
		);

		$word = strtoupper( preg_replace( '/[^A-Za-zÀ-ÖØ-öø-ÿ]/', '', sanitize_text_field( $atts['1'] ) ) );

		if ( empty( $word ) || mb_strlen( $word ) > MEVABI_DWP_MAX_LETTERS ) {
			return '<p class="mevabi-dwp-error">' . esc_html__( 'Mevabi Daily Word Puzzle: invalid or missing word (max 5 letters).', 'mevabi-daily-word-puzzle' ) . '</p>';
		}

		$correct = sanitize_hex_color( $atts['correct'] ) ?: '#6aaa64';
		$present = sanitize_hex_color( $atts['present'] ) ?: '#c9b458';
		$absent  = sanitize_hex_color( $atts['absent'] )  ?: '#787c7e';

		wp_enqueue_style( 'mevabi-dwp-game' );
		wp_enqueue_script( 'mevabi-dwp-game' );

		return $this->build_html( 'mevabi-dwp-' . wp_unique_id(), $word, $correct, $present, $absent );
	}

	/* -----------------------------------------------------------------
	 * Build HTML
	 * -------------------------------------------------------------- */
	public function build_html( $uid, $word, $correct, $present, $absent ) {
		$word_len = mb_strlen( $word );
		$tries    = MEVABI_DWP_MAX_TRIES;

		ob_start();
		?>
		<div
			id="<?php echo esc_attr( $uid ); ?>"
			class="mevabi-dwp-wrap"
			data-word="<?php echo esc_attr( $word ); ?>"
			data-len="<?php echo absint( $word_len ); ?>"
			data-tries="<?php echo absint( $tries ); ?>"
			data-correct="<?php echo esc_attr( $correct ); ?>"
			data-present="<?php echo esc_attr( $present ); ?>"
			data-absent="<?php echo esc_attr( $absent ); ?>"
			aria-label="<?php esc_attr_e( 'Daily Word Puzzle Game', 'mevabi-daily-word-puzzle' ); ?>"
			role="application"
		>
			<!-- Board -->
			<div class="mevabi-board" aria-live="polite" aria-atomic="false">
				<?php for ( $r = 0; $r < $tries; $r++ ) : ?>
				<div class="mevabi-row" data-row="<?php echo absint( $r ); ?>">
					<?php for ( $c = 0; $c < $word_len; $c++ ) : ?>
					<div class="mevabi-tile" data-row="<?php echo absint( $r ); ?>" data-col="<?php echo absint( $c ); ?>" aria-label="" role="img"></div>
					<?php endfor; ?>
				</div>
				<?php endfor; ?>
			</div>

			<!-- Message -->
			<div class="mevabi-message" aria-live="assertive" aria-atomic="true"></div>

			<!-- Keyboard -->
			<div class="mevabi-keyboard" role="group" aria-label="<?php esc_attr_e( 'On-screen keyboard', 'mevabi-daily-word-puzzle' ); ?>">
				<?php
				$rows = array(
					array(
						array( 'label' => 'Q', 'key' => 'Q' ),
						array( 'label' => 'W', 'key' => 'W' ),
						array( 'label' => 'E', 'key' => 'E' ),
						array( 'label' => 'R', 'key' => 'R' ),
						array( 'label' => 'T', 'key' => 'T' ),
						array( 'label' => 'Y', 'key' => 'Y' ),
						array( 'label' => 'U', 'key' => 'U' ),
						array( 'label' => 'I', 'key' => 'I' ),
						array( 'label' => 'O', 'key' => 'O' ),
						array( 'label' => 'P', 'key' => 'P' ),
					),
					array(
						array( 'label' => 'A', 'key' => 'A' ),
						array( 'label' => 'S', 'key' => 'S' ),
						array( 'label' => 'D', 'key' => 'D' ),
						array( 'label' => 'F', 'key' => 'F' ),
						array( 'label' => 'G', 'key' => 'G' ),
						array( 'label' => 'H', 'key' => 'H' ),
						array( 'label' => 'J', 'key' => 'J' ),
						array( 'label' => 'K', 'key' => 'K' ),
						array( 'label' => 'L', 'key' => 'L' ),
					),
					array(
						array( 'label' => '↵ Enter', 'key' => 'Enter',     'class' => 'mevabi-key-enter' ),
						array( 'label' => 'Z',       'key' => 'Z' ),
						array( 'label' => 'X',       'key' => 'X' ),
						array( 'label' => 'C',       'key' => 'C' ),
						array( 'label' => 'V',       'key' => 'V' ),
						array( 'label' => 'B',       'key' => 'B' ),
						array( 'label' => 'N',       'key' => 'N' ),
						array( 'label' => 'M',       'key' => 'M' ),
						array( 'label' => '⌫',       'key' => 'Backspace', 'class' => 'mevabi-key-backspace' ),
					),
				);
				foreach ( $rows as $row ) :
				?>
				<div class="mevabi-kb-row">
					<?php foreach ( $row as $k ) :
						$extra_class = isset( $k['class'] ) ? ' ' . $k['class'] : '';
					?>
					<button
						class="mevabi-key<?php echo esc_attr( $extra_class ); ?>"
						data-key="<?php echo esc_attr( $k['key'] ); ?>"
						aria-label="<?php echo esc_attr( $k['key'] ); ?>"
						type="button"
					><?php echo esc_html( $k['label'] ); ?></button>
					<?php endforeach; ?>
				</div>
				<?php endforeach; ?>
			</div>

			<!-- Reset -->
			<div class="mevabi-actions">
				<button class="mevabi-reset" type="button">
					<?php esc_html_e( 'Play again', 'mevabi-daily-word-puzzle' ); ?>
				</button>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}
}