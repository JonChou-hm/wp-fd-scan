<?php
/**
 * The Cryptoway mark, embedded as SVG so it renders regardless of file permissions.
 * Path data copied unchanged from the official files (cryptoway.com/brand/logos); the brand
 * book forbids redrawing the logo, so do not edit the paths by hand.
 *
 * @package CryptowayPayment
 */

namespace CryptowayPayment;

defined( 'ABSPATH' ) || exit;

class Brand {

    /** Brand colours. */
    public const INK        = '#0E0E0E';
    public const GREEN      = '#14B95D';
    public const GREEN_LIT  = '#20EC7B';
    public const GREEN_DEEP = '#116D3A';

    /** Mark colour in the dashboard menu. */
    public const MENU = '#a7aaad';

    /** Official mark: the CW outline and the green wedge, drawn in a 33 x 19 box. */
    private const OUTLINE = 'M15.5501 2.73408C15.6927 2.57664 15.6812 2.33271 15.5181 2.19658C14.1699 1.07135 12.5327 0.341998 10.789 0.0941397C8.91825 -0.171792 7.0107 0.128744 5.3123 0.957C3.61391 1.78526 2.20254 3.10326 1.26016 4.74108C0.317782 6.37891 -0.112403 8.26147 0.0250681 10.1461C0.162539 12.0306 0.861363 13.8308 2.03144 15.3146C3.20152 16.7983 4.78922 17.8975 6.58983 18.4706C8.39044 19.0436 10.0103 18.9524 12.1338 18.5295C13.3062 18.2961 17.133 15.4109 19.402 13.5558C19.5507 13.4342 19.7655 13.4403 19.907 13.5702L25.2258 18.4516C25.4152 18.6254 25.7185 18.5682 25.8314 18.3373L32.8137 4.06979C32.9628 3.76517 32.6733 3.43071 32.3505 3.53449L26.0307 5.56584C25.7025 5.67133 25.6681 6.12197 25.9764 6.27612L27.0951 6.8355C27.2858 6.93086 27.3626 7.16314 27.2663 7.35336L24.7641 12.294C24.6458 12.5275 24.334 12.5773 24.1489 12.3922L19.9058 8.14916C19.7663 8.00961 19.5438 7.9983 19.3908 8.12298L13.5834 12.8561C13.5834 12.8561 11.9943 14.2822 10.9701 14.5843C9.94591 14.8864 8.8547 14.8748 7.83717 14.551C6.81964 14.2272 5.92243 13.606 5.26121 12.7676C4.59999 11.9291 4.20508 10.9118 4.1274 9.84681C4.04971 8.78182 4.29281 7.71798 4.82535 6.79244C5.3579 5.8669 6.15547 5.12209 7.11524 4.65404C8.07501 4.18599 9.15297 4.01615 10.2102 4.16643C11.1401 4.29862 12.0164 4.67315 12.7525 5.24937C12.9198 5.38032 13.1622 5.36955 13.3049 5.21212L15.5501 2.73408Z';
    private const WEDGE   = 'M11.5736 6.31167C11.7183 6.31167 11.8507 6.39281 11.9164 6.52168L14.1685 10.9409C14.2508 11.1023 14.2093 11.2992 14.0689 11.4137L13.0919 12.2102L13.0718 12.2271L13.0548 12.2423C13.0535 12.2434 13.052 12.2444 13.0507 12.2456C13.0486 12.2475 13.045 12.2508 13.0401 12.2551C13.0303 12.2638 13.0151 12.2775 12.9948 12.2952C12.9538 12.3309 12.8926 12.3838 12.8158 12.4483C12.6615 12.5777 12.4461 12.7525 12.2031 12.9349C12.0432 13.0549 11.8846 13.1672 11.7328 13.2681C11.5471 13.3917 11.2992 13.3177 11.2001 13.1179L8.09914 6.8673C7.97228 6.6116 8.1583 6.31167 8.44373 6.31167H11.5736Z';

    /** The mark on the official light tile, as in the app icon. */
    public static function mark(): string {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 80 80" fill="none">'
            . '<defs>'
            . '<linearGradient id="cwTile" x1="-7" y1="-4.5" x2="128" y2="138.5" gradientUnits="userSpaceOnUse">'
            . '<stop stop-color="#FFFFFF"/><stop offset="1" stop-color="#DEDEDE"/></linearGradient>'
            . '<linearGradient id="cwWedge" x1="12.3764" y1="6.31156" x2="9.72177" y2="13.8109" gradientUnits="userSpaceOnUse">'
            . '<stop stop-color="' . self::GREEN_LIT . '"/>'
            . '<stop offset=".439" stop-color="' . self::GREEN . '"/>'
            . '<stop offset="1" stop-color="' . self::GREEN_DEEP . '"/></linearGradient>'
            . '</defs>'
            . '<rect width="80" height="80" rx="18" fill="url(#cwTile)"/>'
            . '<g transform="translate(8 21.58) scale(1.93939)">'
            . '<path d="' . self::OUTLINE . '" fill="' . self::INK . '"/>'
            . '<path d="' . self::WEDGE . '" fill="url(#cwWedge)"/></g></svg>';
    }

    /** Single-colour mark with no tile, for the dashboard menu; centred in a square box. */
    public static function glyph( string $fill = self::MENU ): string {
        $fill = self::safe_colour( $fill );

        return '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 -7 33 33" fill="none">'
            . '<path d="' . self::OUTLINE . '" fill="' . $fill . '"/>'
            . '<path d="' . self::WEDGE . '" fill="' . $fill . '"/></svg>';
    }

    /** The mark as a data: URI. */
    public static function data_uri(): string {
        return 'data:image/svg+xml;base64,' . base64_encode( self::mark() );
    }

    /** Same as data_uri(). */
    public static function light_uri(): string {
        return self::data_uri();
    }

    /** Wordmark SVG (mark and the word "cryptoway"); $on_dark gives light lettering. */
    public static function wordmark( bool $on_dark = false ): string {
        return $on_dark ? Wordmark::LIGHT : Wordmark::DARK;
    }

    /** The wordmark as a data: URI. */
    public static function wordmark_uri( bool $on_dark = false ): string {
        return 'data:image/svg+xml;base64,' . base64_encode( self::wordmark( $on_dark ) );
    }

    /** Wordmark display size; the source is 1296 x 240. */
    public const WORDMARK_W = 135;
    public const WORDMARK_H = 25;

    /** The single-colour mark as a data: URI. */
    public static function glyph_uri( string $fill = self::MENU ): string {
        return 'data:image/svg+xml;base64,' . base64_encode( self::glyph( $fill ) );
    }

    private static function safe_colour( string $colour ): string {
        return preg_match( '/^#[0-9a-fA-F]{3,8}$/', $colour ) ? $colour : self::MENU;
    }
}
