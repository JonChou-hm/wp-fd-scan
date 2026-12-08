<?php
/**
 * Coin names, networks and icons. Cryptoway sends the symbol and network as one string
 * (USDTBEP20, USDTTRC20), which is split into a coin and a network for display.
 *
 * @package CryptowayPayments
 */

namespace CryptowayPayment;

defined( 'ABSPATH' ) || exit;

class Coins {

    /** Symbol => [name, colour]. */
    private const KNOWN = [
        'BTC'   => [ 'Bitcoin',      '#F7931A' ],
        'ETH'   => [ 'Ethereum',     '#627EEA' ],
        'USDT'  => [ 'Tether',       '#009393' ],
        'USDC'  => [ 'USD Coin',     '#2775CA' ],
        'BNB'   => [ 'BNB',          '#F0B90B' ],
        'LTC'   => [ 'Litecoin',     '#3F6CB0' ],
        'TON'   => [ 'Gram',         '#34AAF2' ],
        'TRX'   => [ 'TRON',         '#EB0029' ],
        'SOL'   => [ 'Solana',       '#7B4DDB' ],
        'XRP'   => [ 'XRP',          '#23292F' ],
        'DOGE'  => [ 'Dogecoin',     '#C2A633' ],
        'MATIC' => [ 'Polygon',      '#8247E5' ],
        'POL'   => [ 'Polygon',      '#6C00F6' ],
        'DAI'   => [ 'Dai',          '#F5AC37' ],
        'BCH'   => [ 'Bitcoin Cash', '#0AC18E' ],
        'ADA'   => [ 'Cardano',      '#0033AD' ],
        'DOT'   => [ 'Polkadot',     '#E6007A' ],
        'AVAX'  => [ 'Avalanche',    '#E84142' ],
        'XMR'   => [ 'Monero',       '#FF6600' ],
        'SHIB'  => [ 'Shiba Inu',    '#F00500' ],
        'BUSD'  => [ 'Binance USD',  '#F0B90B' ],
        'TUSD'  => [ 'TrueUSD',      '#1A5AFF' ],
        'FRAX'  => [ 'Frax',         '#0E0E0E' ],
    ];

    /** Networks a coin may arrive on, longest first so that BEP2 does not match the end of BEP20. */
    private const NETWORKS = [
        'ERC20', 'TRC20', 'BEP20', 'BEP2', 'POLYGON', 'ARBITRUM', 'ARBTM', 'OPTIMISM',
        'AVAXC', 'MATIC', 'BASE', 'SOL', 'TON', 'BSC', 'ETH', 'TRX',
    ];

    /** Display names of the networks. */
    private const NETWORK_LABELS = [
        'ERC20'    => 'ERC-20',
        'TRC20'    => 'TRC-20',
        'BEP20'    => 'BEP-20',
        'BEP2'     => 'BEP-2',
        'POLYGON'  => 'Polygon',
        'ARBITRUM' => 'Arbitrum',
        // Cryptoway's own suffix for Arbitrum is ARBTM, not ARBITRUM.
        'ARBTM'    => 'Arbitrum',
        'OPTIMISM' => 'Optimism',
        'AVAXC'    => 'Avalanche C',
        'MATIC'    => 'Polygon',
        'BASE'     => 'Base',
        'SOL'      => 'Solana',
        'TON'      => 'TON',
        'BSC'      => 'BNB Chain',
        'ETH'      => 'Ethereum',
        'TRX'      => 'TRON',
    ];

    /**
     * Tickers shown instead of the symbol id. Cryptoway's TON is the coin now named Gram
     * (GRAM). Display only: the id stored, sent and matched stays as Cryptoway sends it.
     */
    private const DISPLAY_TICKERS = [
        'TON' => 'GRAM',
    ];

    /** USD-pegged stablecoins, longest first: their amounts are shown in cents. */
    private const USD_STABLE = [ 'FDUSD', 'PYUSD', 'USDT', 'USDC', 'USDE', 'TUSD', 'DAI' ];

    /** Circle colour for an unknown coin. */
    private const FALLBACK = '#6f6f6a';

    public static function normalise( string $symbol ): string {
        return strtoupper( trim( $symbol ) );
    }

    /**
     * Splits the symbol into a coin and a network: USDTBEP20 -> USDT + BEP20.
     *
     * @return array{coin:string,network:string}
     */
    public static function split( string $symbol ): array {
        $symbol = self::normalise( $symbol );

        if ( isset( self::KNOWN[ $symbol ] ) ) {
            return [ 'coin' => $symbol, 'network' => '' ];
        }

        foreach ( self::NETWORKS as $network ) {
            if ( ! str_ends_with( $symbol, $network ) ) {
                continue;
            }

            $coin = substr( $symbol, 0, -strlen( $network ) );
            $coin = rtrim( $coin, '-_. ' );

            if ( '' !== $coin && isset( self::KNOWN[ $coin ] ) ) {
                return [ 'coin' => $coin, 'network' => $network ];
            }
        }

        return [ 'coin' => $symbol, 'network' => '' ];
    }

    /**
     * Coin and network as order notes name them. Like split(), but a USD stablecoin the
     * checkout list does not name (FDUSDBEP20) is split too, and so is any other coin on a
     * token standard (USDDTRC20).
     *
     * @return array{coin:string,network:string}
     */
    private static function note_parts( string $symbol ): array {
        $parts = self::split( $symbol );

        if ( '' !== $parts['network'] || in_array( $parts['coin'], self::USD_STABLE, true ) ) {
            return $parts;
        }

        foreach ( self::USD_STABLE as $coin ) {
            if ( ! str_starts_with( $parts['coin'], $coin ) ) {
                continue;
            }

            $network = ltrim( substr( $parts['coin'], strlen( $coin ) ), '-_. ' );

            if ( in_array( $network, self::NETWORKS, true ) ) {
                return [ 'coin' => $coin, 'network' => $network ];
            }
        }

        foreach ( [ 'ERC20', 'TRC20', 'BEP20' ] as $network ) {
            $coin = rtrim( substr( $parts['coin'], 0, -strlen( $network ) ), '-_. ' );

            if ( str_ends_with( $parts['coin'], $network ) && 1 === preg_match( '/^[A-Z][A-Z0-9]+$/', $coin ) ) {
                return [ 'coin' => $coin, 'network' => $network ];
            }
        }

        return $parts;
    }

    /** The ticker a coin id is shown with: GRAM for TON, the id itself otherwise. */
    private static function display_ticker( string $coin ): string {
        return self::DISPLAY_TICKERS[ $coin ] ?? $coin;
    }

    /** The coin for an order note or the order screen: "USDT (BEP20)", "ETH". */
    public static function note_label( string $symbol ): string {
        $parts = self::note_parts( $symbol );
        $coin  = self::display_ticker( $parts['coin'] );

        return '' === $parts['network'] ? $coin : $coin . ' (' . $parts['network'] . ')';
    }

    /** The coin alone, as order notes name it: "USDT" for USDTBEP20, for an amount shown without its network. */
    public static function note_coin( string $symbol ): string {
        return self::display_ticker( self::note_parts( $symbol )['coin'] );
    }

    /** Whether the coin is a USD stablecoin, on any network. */
    public static function is_usd_stable( string $symbol ): bool {
        return in_array( self::note_parts( $symbol )['coin'], self::USD_STABLE, true );
    }

    /** The coin alone, without the network. */
    public static function base( string $symbol ): string {
        return self::split( $symbol )['coin'];
    }

    /** Human-readable network name. Empty when the symbol had no network. */
    public static function network( string $symbol ): string {
        $network = self::split( $symbol )['network'];

        if ( '' === $network ) {
            return '';
        }

        return self::NETWORK_LABELS[ $network ] ?? $network;
    }

    /** Full coin name. For an unknown coin — the symbol itself. */
    public static function name( string $symbol ): string {
        $coin = self::base( $symbol );

        return self::KNOWN[ $coin ][0] ?? $coin;
    }

    /** Name together with the network: "Tether · BEP-20". */
    public static function full_name( string $symbol ): string {
        $network = self::network( $symbol );
        $name    = self::name( $symbol );

        return '' === $network ? $name : $name . ' · ' . $network;
    }

    /** The symbol for display: "USDT BEP-20". */
    public static function label( string $symbol ): string {
        $network = self::network( $symbol );
        $coin    = self::display_ticker( self::base( $symbol ) );

        return '' === $network ? $coin : $coin . ' ' . $network;
    }

    public static function colour( string $symbol ): string {
        $coin = self::base( $symbol );

        return self::KNOWN[ $coin ][1] ?? self::FALLBACK;
    }

    /** Letters on the circle when there is no icon. */
    public static function ticker( string $symbol ): string {
        $coin = self::display_ticker( self::base( $symbol ) );

        if ( '' === $coin ) {
            return '?';
        }

        return mb_substr( $coin, 0, 4 );
    }

    /** Dark or white text on the circle, whichever contrasts more with the coin colour. */
    public static function ink( string $symbol ): string {
        $hex = ltrim( self::colour( $symbol ), '#' );

        if ( 3 === strlen( $hex ) ) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }

        $channels = [];
        foreach ( [ 0, 2, 4 ] as $offset ) {
            $value      = hexdec( substr( $hex, $offset, 2 ) ) / 255;
            $channels[] = $value <= 0.03928 ? $value / 12.92 : pow( ( $value + 0.055 ) / 1.055, 2.4 );
        }

        $luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];

        $with_white = 1.05 / ( $luminance + 0.05 );
        $with_ink   = ( $luminance + 0.05 ) / 0.05;

        return $with_ink > $with_white ? '#0e0e0e' : '#ffffff';
    }

    /** The coin's icon URI, or a lettered circle when it has no icon. */
    public static function icon_uri( string $symbol, int $size = 24 ): string {
        $uri = CoinIcons::uri( self::base( $symbol ) );

        if ( '' !== $uri ) {
            return $uri;
        }

        return 'data:image/svg+xml;base64,' . base64_encode( self::letter_icon( $symbol ) );
    }

    /** Lettered circle for a coin without an icon. */
    private static function letter_icon( string $symbol ): string {
        $ticker = self::ticker( $symbol );

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 64 64">'
                . '<circle cx="32" cy="32" r="32" fill="%s"/>'
                . '<text x="32" y="40" text-anchor="middle" font-family="ui-sans-serif,system-ui,sans-serif"'
                . ' font-size="%s" font-weight="700" fill="%s">%s</text></svg>',
            self::colour( $symbol ),
            mb_strlen( $ticker ) > 3 ? '18' : '22',
            self::ink( $symbol ),
            htmlspecialchars( $ticker, ENT_QUOTES, 'UTF-8' )
        );
    }

    /** The coin list for the checkout. */
    public static function for_checkout( array $symbols ): array {
        $out = [];

        foreach ( $symbols as $symbol ) {
            $symbol = self::normalise( (string) $symbol );

            if ( '' === $symbol ) {
                continue;
            }

            $out[] = [
                'symbol'  => $symbol,
                'name'    => self::name( $symbol ),
                'network' => self::network( $symbol ),
                'colour'  => self::colour( $symbol ),
                'ink'     => self::ink( $symbol ),
                'ticker'  => self::ticker( $symbol ),
                'icon'    => self::icon_uri( $symbol ),
            ];
        }

        return $out;
    }
}
