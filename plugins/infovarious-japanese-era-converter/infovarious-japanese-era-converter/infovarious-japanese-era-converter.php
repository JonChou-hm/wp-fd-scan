<?php
/**
 * Plugin Name:       Infovarious Japanese Era Converter
 * Description:       Shortcodes that show today's date, or any date or year from 1868 onward, in the Japanese era calendar (Reiwa, Heisei, Showa, Taisho, Meiji), and a Gregorian-to-Japanese-era reference table.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            infovarious
 * Author URI:        https://infovarious.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       infovarious-japanese-era-converter
 *
 * @package Infovarious_Japanese_Era_Converter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'IVERA_OPTION', 'ivera_legacy_shortcodes' );

/**
 * Eras, newest first: key => name, start date (Y, n, j).
 *
 * @return array
 */
function ivera_eras() {
	return array(
		'reiwa'  => array( '令和', 2019, 5, 1 ),
		'heisei' => array( '平成', 1989, 1, 8 ),
		'showa'  => array( '昭和', 1926, 12, 25 ),
		'taisho' => array( '大正', 1912, 7, 30 ),
		'meiji'  => array( '明治', 1868, 10, 23 ),
	);
}

/**
 * Era year number: eras count whole calendar years, so the number changes on 1 January.
 * Returns null if the date is before the start of the era.
 *
 * @param string $key Era key.
 * @param int    $y   Year.
 * @param int    $m   Month.
 * @param int    $d   Day.
 * @return int|null
 */
function ivera_era_year( $key, $y, $m, $d ) {
	$eras = ivera_eras();
	if ( ! isset( $eras[ $key ] ) ) {
		return null;
	}
	list( , $sy, $sm, $sd ) = $eras[ $key ];
	if ( ( $y * 10000 + $m * 100 + $d ) < ( $sy * 10000 + $sm * 100 + $sd ) ) {
		return null;
	}
	return $y - $sy + 1;
}

/**
 * Era in force on a date.
 *
 * @param int $y Year.
 * @param int $m Month.
 * @param int $d Day.
 * @return string|null Era key.
 */
function ivera_era_for_date( $y, $m, $d ) {
	foreach ( array_keys( ivera_eras() ) as $key ) {
		if ( null !== ivera_era_year( $key, $y, $m, $d ) ) {
			return $key;
		}
	}
	return null;
}

/**
 * Era name plus year, e.g. 令和8年.
 *
 * @param string $key    Era key.
 * @param int    $number Era year.
 * @param bool   $gannen Show 元年 for year 1.
 * @return string
 */
function ivera_label( $key, $number, $gannen ) {
	$eras = ivera_eras();
	return $eras[ $key ][0] . ( ( $gannen && 1 === $number ) ? '元年' : $number . '年' );
}

/**
 * Parses "YYYY-MM-DD" (or with slashes). Empty means today in the site's time zone.
 *
 * @param string $date Text.
 * @return array|null array( y, m, d ).
 */
function ivera_parse_date( $date ) {
	$date = trim( (string) $date );
	if ( '' === $date || 'today' === $date ) {
		return array( (int) wp_date( 'Y' ), (int) wp_date( 'n' ), (int) wp_date( 'j' ) );
	}
	if ( ! preg_match( '#^(\d{4})[-/](\d{1,2})[-/](\d{1,2})$#', $date, $match ) ) {
		return null;
	}
	if ( ! checkdate( (int) $match[2], (int) $match[3], (int) $match[1] ) ) {
		return null;
	}
	return array( (int) $match[1], (int) $match[2], (int) $match[3] );
}

/**
 * Wraps the text. With align="center" it is a centred block.
 *
 * @param string $text  Text.
 * @param string $align Alignment.
 * @param bool   $legacy Use the style of the old functions.php shortcodes.
 * @return string
 */
function ivera_wrap( $text, $align, $legacy = false ) {
	if ( $legacy ) {
		return '<div style="text-align:center; font-size:20px; line-height:1.8;">' . esc_html( $text ) . '</div>';
	}
	if ( 'center' === $align ) {
		return '<div class="ivera-era" style="text-align:center;">' . esc_html( $text ) . '</div>';
	}
	return '<span class="ivera-era">' . esc_html( $text ) . '</span>';
}

/**
 * Shared renderer.
 *
 * @param array $args era, date, year, format, gannen, align, legacy.
 * @return string
 */
function ivera_render( $args ) {
	$date = null;
	if ( '' !== (string) $args['year'] ) {
		if ( ! preg_match( '/^\d{4}$/', (string) $args['year'] ) ) {
			return '';
		}
		// A year only: use 31 December, so a year with an era change shows the newer era.
		$date = array( (int) $args['year'], 12, 31 );
	} else {
		$date = ivera_parse_date( $args['date'] );
	}
	if ( null === $date ) {
		return '';
	}
	list( $y, $m, $d ) = $date;

	$key = sanitize_key( $args['era'] );
	if ( '' === $key || 'auto' === $key ) {
		$key = ivera_era_for_date( $y, $m, $d );
	}
	if ( null === $key ) {
		return '';
	}
	$number = ivera_era_year( $key, $y, $m, $d );
	if ( null === $number ) {
		return '';
	}

	$text = ivera_label( $key, $number, $args['gannen'] );
	if ( 'full' === $args['format'] ) {
		$text .= $m . '月' . $d . '日';
	}
	return ivera_wrap( $text, $args['align'], $args['legacy'] );
}

/**
 * Truthy attribute.
 *
 * @param mixed $value Attribute.
 * @return bool
 */
function ivera_yes( $value ) {
	return in_array( strtolower( (string) $value ), array( '1', 'yes', 'true', 'on' ), true );
}

/**
 * [ivera_era date="2026-11-23" year="1985" era="auto|reiwa|heisei|showa|taisho|meiji" format="year|full" gannen="yes" align="center"]
 *
 * @param array $atts Attributes.
 * @return string
 */
function ivera_shortcode_era( $atts ) {
	$atts = shortcode_atts(
		array(
			'date'   => '',
			'year'   => '',
			'era'    => 'auto',
			'format' => 'year',
			'gannen' => 'no',
			'align'  => '',
		),
		$atts,
		'ivera_era'
	);
	return ivera_render(
		array(
			'date'   => $atts['date'],
			'year'   => $atts['year'],
			'era'    => $atts['era'],
			'format' => 'full' === $atts['format'] ? 'full' : 'year',
			'gannen' => ivera_yes( $atts['gannen'] ),
			'align'  => $atts['align'],
			'legacy' => false,
		)
	);
}

/**
 * Old shortcodes of the functions.php version: today's date, centred.
 *
 * @param array  $atts    Attributes (unused).
 * @param string $content Content (unused).
 * @param string $tag     Shortcode tag.
 * @return string
 */
function ivera_shortcode_legacy( $atts, $content = null, $tag = '' ) {
	$era = 'auto';
	foreach ( array( 'showa', 'heisei', 'reiwa' ) as $name ) {
		if ( 0 === strpos( $tag, $name . '_' ) ) {
			$era = $name;
		}
	}
	return ivera_render(
		array(
			'date'   => '',
			'year'   => '',
			'era'    => $era,
			'format' => '_full' === substr( $tag, -5 ) ? 'full' : 'year',
			'gannen' => false,
			'align'  => 'center',
			'legacy' => true,
		)
	);
}

/**
 * [ivera_table from="1926" to="2026" order="asc|desc" age="yes" eto="yes"]
 *
 * @param array $atts Attributes.
 * @return string
 */
function ivera_shortcode_table( $atts ) {
	$this_year = (int) wp_date( 'Y' );
	$atts      = shortcode_atts(
		array(
			'from'  => '1926',
			'to'    => (string) $this_year,
			'order' => 'asc',
			'age'   => 'no',
			'eto'   => 'no',
		),
		$atts,
		'ivera_table'
	);

	$from = max( 1868, min( 9999, (int) $atts['from'] ) );
	$to   = max( 1868, min( 9999, (int) $atts['to'] ) );
	if ( $to < $from ) {
		$tmp  = $from;
		$from = $to;
		$to   = $tmp;
	}
	$to = min( $to, $from + 399 ); // At most 400 rows.

	$years = range( $from, $to );
	if ( 'desc' === strtolower( $atts['order'] ) ) {
		$years = array_reverse( $years );
	}
	$show_age = ivera_yes( $atts['age'] );
	$show_eto = ivera_yes( $atts['eto'] );
	$eto      = array( '子', '丑', '寅', '卯', '辰', '巳', '午', '未', '申', '酉', '戌', '亥' );

	$html  = '<div class="ivera-table-wrap" style="overflow-x:auto;"><table class="ivera-table" style="width:100%;text-align:center;"><thead><tr>';
	$html .= '<th>' . esc_html__( 'Year (AD)', 'infovarious-japanese-era-converter' ) . '</th>';
	$html .= '<th>' . esc_html__( 'Japanese era', 'infovarious-japanese-era-converter' ) . '</th>';
	if ( $show_eto ) {
		$html .= '<th>' . esc_html__( 'Zodiac', 'infovarious-japanese-era-converter' ) . '</th>';
	}
	if ( $show_age ) {
		$html .= '<th>' . esc_html__( 'Age this year', 'infovarious-japanese-era-converter' ) . '</th>';
	}
	$html .= '</tr></thead><tbody>';

	foreach ( $years as $year ) {
		$names = array();
		// Newer era first; a year with an era change lists both.
		$first = ivera_era_for_date( $year, 12, 31 );
		if ( null !== $first ) {
			$names[] = ivera_label( $first, ivera_era_year( $first, $year, 12, 31 ), true );
		}
		$older = ivera_era_for_date( $year, 1, 1 );
		if ( null !== $older && $older !== $first ) {
			$names[] = ivera_label( $older, ivera_era_year( $older, $year, 1, 1 ), true );
		}
		$class = ( $year === $this_year ) ? ' class="ivera-current" style="font-weight:700;"' : '';
		$html .= '<tr' . $class . '><td>' . esc_html( (string) $year ) . '</td><td>' . esc_html( implode( ' / ', $names ) ) . '</td>';
		if ( $show_eto ) {
			$html .= '<td>' . esc_html( $eto[ ( $year - 4 ) % 12 ] ) . '</td>';
		}
		if ( $show_age ) {
			$age   = $this_year - $year;
			$html .= '<td>' . ( $age >= 0 ? esc_html( (string) $age ) : '' ) . '</td>';
		}
		$html .= '</tr>';
	}
	return $html . '</tbody></table></div>';
}

/**
 * Registers the shortcodes. The short names of the old functions.php version
 * are registered only when the option is switched on.
 */
function ivera_register_shortcodes() {
	add_shortcode( 'ivera_era', 'ivera_shortcode_era' );
	add_shortcode( 'ivera_table', 'ivera_shortcode_table' );
	if ( get_option( IVERA_OPTION ) ) {
		foreach ( array( 'jp_era_year', 'jp_era_full', 'showa_year', 'showa_full', 'heisei_year', 'heisei_full', 'reiwa_year', 'reiwa_full' ) as $tag ) {
			add_shortcode( $tag, 'ivera_shortcode_legacy' );
		}
	}
}
add_action( 'init', 'ivera_register_shortcodes', 20 );

/**
 * Settings page.
 */
function ivera_admin_menu() {
	add_options_page(
		__( 'Japanese Era Converter', 'infovarious-japanese-era-converter' ),
		__( 'Japanese Era Converter', 'infovarious-japanese-era-converter' ),
		'manage_options',
		'infovarious-japanese-era-converter',
		'ivera_settings_page'
	);
}
add_action( 'admin_menu', 'ivera_admin_menu' );

/**
 * Registers the setting.
 */
function ivera_register_settings() {
	register_setting(
		'ivera_settings_group',
		IVERA_OPTION,
		array(
			'type'              => 'boolean',
			'sanitize_callback' => 'ivera_sanitize_flag',
			'default'           => 0,
		)
	);
}
add_action( 'admin_init', 'ivera_register_settings' );

/**
 * Checkbox to 1/0.
 *
 * @param mixed $value Raw.
 * @return int
 */
function ivera_sanitize_flag( $value ) {
	return empty( $value ) ? 0 : 1;
}

/**
 * Renders the settings page.
 */
function ivera_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Japanese Era Converter', 'infovarious-japanese-era-converter' ); ?></h1>
		<p><?php esc_html_e( 'Use [ivera_era] for a date or year and [ivera_table] for a reference table. Examples:', 'infovarious-japanese-era-converter' ); ?></p>
		<p><code>[ivera_era]</code> &nbsp; <code>[ivera_era date="2026-11-23" format="full"]</code> &nbsp; <code>[ivera_era year="1985"]</code> &nbsp; <code>[ivera_era era="showa"]</code> &nbsp; <code>[ivera_table from="1950" to="2030" order="desc" age="yes" eto="yes"]</code></p>
		<form method="post" action="options.php">
			<?php settings_fields( 'ivera_settings_group' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Short names', 'infovarious-japanese-era-converter' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( IVERA_OPTION ); ?>" value="1" <?php checked( get_option( IVERA_OPTION ) ); ?>> <?php esc_html_e( 'Also accept [jp_era_year] [jp_era_full] [showa_year] [showa_full] [heisei_year] [heisei_full] [reiwa_year] [reiwa_full] (for content written before this plugin; they show today, centred)', 'infovarious-japanese-era-converter' ); ?></label>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}
