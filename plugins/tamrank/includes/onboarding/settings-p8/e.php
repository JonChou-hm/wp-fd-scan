<?php
/** TamRank settings takeover, P8e: crawl cleanup (1.3.16). */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once dirname( __DIR__, 2 ) . '/class-tamrank-crawl-cleanup.php';

add_action( 'tamrank_settings_register', array( 'TamRank_Settings_P8e', 'register_settings' ) );
add_action( 'tamrank_settings_technical_cards', array( 'TamRank_Settings_P8e', 'render_card' ) );

final class TamRank_Settings_P8e {

    const OPTION = TamRank_Crawl_Cleanup::OPTION;

    /** tamrank_settings_register: the option in the form's group. @return void */
    public static function register_settings() {
        register_setting( 'tam_rank_settings', self::OPTION, array(
            'type'              => 'array',
            'sanitize_callback' => array( __CLASS__, 'sanitize_form' ),
            'default'           => array(),
        ) );
    }

    /** Sanitizer; a form without this card keeps what is stored. @param mixed $input @return array */
    public static function sanitize_form( $input ) {
        if ( ! is_array( $input ) ) {
            $stored = get_option( self::OPTION, array() );
            return is_array( $stored ) ? $stored : array();
        }

        return TamRank_Crawl_Cleanup::sanitize_settings( $input );
    }

    /** The card and the takeover, loaded on first use. @return string */
    private static function impl() {
        require_once __DIR__ . '/e-impl.php';
        return 'TamRank_Settings_P8e_Impl';
    }

    /** tamrank_settings_technical_cards. @return void */
    public static function render_card() {
        $c = self::impl();
        $c::render_card();
    }

    /** @param array $seo @param string $plugin @return array */
    public static function read_seo( array $seo, $plugin ) {
        $c = self::impl();
        return $c::read_seo( $seo, $plugin );
    }

    /** @param array $plan @param array $seo @param string $plugin @return array */
    public static function plan_seo( array $plan, array $seo, $plugin ) {
        $c = self::impl();
        return $c::plan_seo( $plan, $seo, $plugin );
    }

    /** @param string $label @param string $key @param array $details @return string */
    public static function seo_item_label( $label, $key, array $details ) {
        if ( 'crawl_cleanup' !== $key ) {
            return $label;
        }
        $c = self::impl();
        return $c::seo_item_label( $label, $key, $details );
    }

    /** @param array $labels @return array */
    public static function skip_labels( array $labels ) {
        $c = self::impl();
        return $c::skip_labels( $labels );
    }
}
