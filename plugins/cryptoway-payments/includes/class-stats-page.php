<?php
/**
 * Statistics screen: KPI tiles and charts, drawn as inline SVG with no external libraries.
 *
 * @package CryptowayPayment
 */

namespace CryptowayPayment;

defined( 'ABSPATH' ) || exit;

class StatsPage {

    /** Column chart geometry. */
    private const W = 1120;
    private const H = 250;
    private const PAD_L = 60;
    private const PAD_R = 16;
    private const PAD_T = 26;
    private const PAD_B = 30;

    public static function render(): void {

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'You do not have permission to view this page.', 'cryptoway-payments' ) );
        }

        [ $from, $to ] = self::resolve_period();

        if ( isset( $_GET['refresh'] ) ) {
            check_admin_referer( 'cryptoway_refresh_stats' );
            Stats::flush_cache();
        }

        $data = Stats::collect( $from, $to );
        ?>
        <div class="wrap cryptoway-stats">

            <div class="cw-head">
                <img class="cw-head__logo" src="<?php echo esc_attr( Brand::light_uri() ); ?>"
                     width="34" height="34" alt="" aria-hidden="true">
                <div class="cw-head__text">
                    <h1><?php esc_html_e( 'Cryptoway', 'cryptoway-payments' ); ?></h1>
                    <p><?php esc_html_e( 'Cryptocurrency payments in your store', 'cryptoway-payments' ); ?></p>
                </div>
                <div class="cw-head__actions">
                    <span class="cw-theme">
                        <span class="cw-theme__ico is-on" data-cw-sun aria-hidden="true"><?php echo self::icon_sun(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                        <button type="button" class="cw-switch" role="switch" aria-checked="false"
                                data-cw-theme-toggle
                                aria-label="<?php esc_attr_e( 'Dark theme', 'cryptoway-payments' ); ?>"></button>
                        <span class="cw-theme__ico" data-cw-moon aria-hidden="true"><?php echo self::icon_moon(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                    </span>
                    <a class="cw-btn cw-btn--icon" title="<?php esc_attr_e( 'Recount', 'cryptoway-payments' ); ?>"
                       aria-label="<?php esc_attr_e( 'Recount', 'cryptoway-payments' ); ?>"
                       href="<?php echo esc_url( wp_nonce_url( self::url( $from, $to, [ 'refresh' => 1 ] ), 'cryptoway_refresh_stats' ) ); ?>">
                        <?php echo self::icon_refresh(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </a>
                </div>
            </div>
            <hr class="wp-header-end">

            <div class="cw-toolbar">
                <?php self::render_period_filter( $from, $to ); ?>
                <a class="cw-btn cw-btn--cta cw-btn--export" href="<?php echo esc_url( wp_nonce_url( self::url( $from, $to, [ 'cryptoway_export' => 1 ] ), 'cryptoway_export' ) ); ?>">
                    <?php esc_html_e( 'Export CSV', 'cryptoway-payments' ); ?>
                </a>
            </div>

            <?php if ( 0 === $data['created'] ) : ?>
                <div class="cw-empty">
                    <p><strong><?php esc_html_e( 'No payments in the selected period.', 'cryptoway-payments' ); ?></strong></p>
                    <p><?php esc_html_e( 'Statistics appear after the first order paid with cryptocurrency.', 'cryptoway-payments' ); ?></p>
                </div>
            <?php else : ?>

                <?php self::render_kpi( $data ); ?>

                <div class="cw-row cw-row--main">
                    <div class="cw-card cw-card--chart">
                        <h2><?php echo esc_html( self::chart_title( $data['step'] ) ); ?></h2>
                        <p class="cw-sub">
                            <?php
                            printf(
                                /* translators: %s - currency code */
                                esc_html__( 'Confirmed payments, %s. Hover a column to see the exact value.', 'cryptoway-payments' ),
                                esc_html( $data['currency'] )
                            );
                            ?>
                        </p>
                        <?php self::render_column_chart( $data ); ?>
                        <details class="cw-table-view">
                            <summary><?php esc_html_e( 'Show as a table', 'cryptoway-payments' ); ?></summary>
                            <?php self::render_series_table( $data ); ?>
                        </details>
                    </div>

                    <div class="cw-card">
                        <h2><?php esc_html_e( 'Payments by outcome', 'cryptoway-payments' ); ?></h2>
                        <p class="cw-sub"><?php esc_html_e( 'How many payments ended up in each state.', 'cryptoway-payments' ); ?></p>
                        <?php self::render_status_donut( $data['by_status'] ); ?>
                    </div>
                </div>

                <div class="cw-row cw-row--lists">
                    <div class="cw-card">
                        <h2><?php esc_html_e( 'Coins', 'cryptoway-payments' ); ?></h2>
                        <p class="cw-sub"><?php esc_html_e( 'Turnover by the cryptocurrencies used for payment.', 'cryptoway-payments' ); ?></p>
                        <?php self::render_symbol_bars( $data ); ?>
                    </div>

                    <div class="cw-card">
                        <h2><?php esc_html_e( 'Recent payments', 'cryptoway-payments' ); ?></h2>
                        <p class="cw-sub"><?php esc_html_e( 'The latest orders paid with cryptocurrency.', 'cryptoway-payments' ); ?></p>
                        <?php self::render_recent( $data ); ?>
                    </div>
                </div>

                <?php if ( $data['mixed_currency'] ) : ?>
                    <p class="cw-note">
                        <?php esc_html_e( 'The period contains orders in different currencies — the amounts are added up without conversion.', 'cryptoway-payments' ); ?>
                    </p>
                <?php endif; ?>

            <?php endif; ?>

            <div id="cw-tooltip" class="cw-tooltip" hidden></div>
        </div>
        <?php
    }

    /**
     * Period bounds from the request: a preset or explicit date-times.
     *
     * @return array{0:int,1:int}
     */
    private static function resolve_period(): array {

        $tz = Stats::timezone();

        // Rounded to the minute, so repeated loads share one cache key.
        $now = intdiv( time(), MINUTE_IN_SECONDS ) * MINUTE_IN_SECONDS;

        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $raw_from = isset( $_GET['from'] ) && is_string( $_GET['from'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['from'] ) ) : '';
        $raw_to   = isset( $_GET['to'] ) && is_string( $_GET['to'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['to'] ) ) : '';
        $preset   = isset( $_GET['range'] ) ? absint( $_GET['range'] ) : 0;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $from = self::parse_local( $raw_from, $tz );
        $to   = self::parse_local( $raw_to, $tz );

        if ( null !== $from && null !== $to ) {
            return $to > $from ? [ $from, $to ] : [ $to, $from ];
        }

        $days = in_array( $preset, Stats::RANGES, true ) ? $preset : 30;

        return [ $now - $days * DAY_IN_SECONDS, $now ];
    }

    /** "2026-08-19T14:30" in the site's local time -> unix time. */
    private static function parse_local( string $value, \DateTimeZone $tz ): ?int {

        $value = trim( $value );

        if ( '' === $value ) {
            return null;
        }

        // datetime-local gives a value with no seconds and no timezone.
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2})?)?$/', $value ) ) {
            return null;
        }

        if ( ! str_contains( $value, 'T' ) && ! str_contains( $value, ' ' ) ) {
            $value .= 'T00:00';
        }

        try {
            $moment = new \DateTimeImmutable( str_replace( 'T', ' ', $value ), $tz );
        } catch ( \Exception $e ) {
            return null;
        }

        return $moment->getTimestamp();
    }

    private static function to_local_input( int $timestamp ): string {
        return ( new \DateTimeImmutable( '@' . $timestamp ) )
            ->setTimezone( Stats::timezone() )
            ->format( 'Y-m-d\TH:i' );
    }

    private static function url( int $from, int $to, array $extra = [] ): string {
        return add_query_arg(
            array_merge(
                [
                    'page' => Admin::PAGE_SLUG,
                    'from' => self::to_local_input( $from ),
                    'to'   => self::to_local_input( $to ),
                ],
                $extra
            ),
            admin_url( 'admin.php' )
        );
    }

    private static function chart_title( string $step ): string {
        return match ( $step ) {
            Stats::STEP_HOUR => __( 'Turnover by hour', 'cryptoway-payments' ),
            Stats::STEP_WEEK => __( 'Turnover by week', 'cryptoway-payments' ),
            default          => __( 'Turnover by day', 'cryptoway-payments' ),
        };
    }

    private static function render_period_filter( int $from, int $to ): void {

        $tz  = Stats::timezone();
        $now = intdiv( time(), MINUTE_IN_SECONDS ) * MINUTE_IN_SECONDS;

        $today = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( $tz )->setTime( 0, 0 );

        $presets = [
            [
                'label' => __( 'Today', 'cryptoway-payments' ),
                'from'  => $today->getTimestamp(),
                'to'    => $now,
            ],
            [
                'label' => __( 'Yesterday', 'cryptoway-payments' ),
                'from'  => $today->modify( '-1 day' )->getTimestamp(),
                'to'    => $today->getTimestamp() - 1,
            ],
        ];

        foreach ( Stats::RANGES as $days ) {
            $presets[] = [
                /* translators: %d - number of days */
                'label' => sprintf( _n( '%d day', '%d days', $days, 'cryptoway-payments' ), $days ),
                'from'  => $now - $days * DAY_IN_SECONDS,
                'to'    => $now,
            ];
        }

        $presets[] = [
            'label' => __( 'This month', 'cryptoway-payments' ),
            'from'  => $today->modify( 'first day of this month' )->getTimestamp(),
            'to'    => $now,
        ];

        ?>
        <form class="cw-period" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>"
              data-cw-period>
            <input type="hidden" name="page" value="<?php echo esc_attr( Admin::PAGE_SLUG ); ?>">
            <input type="hidden" name="from" value="<?php echo esc_attr( self::to_local_input( $from ) ); ?>" data-cw-from>
            <input type="hidden" name="to" value="<?php echo esc_attr( self::to_local_input( $to ) ); ?>" data-cw-to>

            <button type="button" class="cw-period__field" data-cw-period-open
                    aria-expanded="false" aria-haspopup="dialog">
                <span class="cw-period__ico" aria-hidden="true"><?php echo self::icon_calendar(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                <span class="cw-period__value" data-cw-period-text><?php
                    echo esc_html( wp_date( 'd.m.Y', $from ) . ' — ' . wp_date( 'd.m.Y', $to ) );
                ?></span>
                <span class="cw-period__chev" aria-hidden="true"><?php echo self::icon_chevron(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
            </button>

            <div class="cw-pop" hidden data-cw-period-pop role="dialog"
                 aria-label="<?php esc_attr_e( 'Choose a period', 'cryptoway-payments' ); ?>">
                <div class="cw-pop__head">
                    <b><?php esc_html_e( 'Choose a period', 'cryptoway-payments' ); ?></b>
                    <button type="button" class="cw-pop__close" data-cw-period-close
                            aria-label="<?php esc_attr_e( 'Close', 'cryptoway-payments' ); ?>">&#10005;</button>
                </div>

                <div class="cw-ends">
                    <button type="button" class="cw-end is-on" data-cw-end="from">
                        <span><?php esc_html_e( 'Start', 'cryptoway-payments' ); ?></span>
                        <b data-cw-end-text><?php echo esc_html( wp_date( 'd.m.Y', $from ) ); ?></b>
                    </button>
                    <button type="button" class="cw-end" data-cw-end="to">
                        <span><?php esc_html_e( 'End', 'cryptoway-payments' ); ?></span>
                        <b data-cw-end-text><?php echo esc_html( wp_date( 'd.m.Y', $to ) ); ?></b>
                    </button>
                </div>

                <div class="cw-mon">
                    <b data-cw-month></b>
                    <span class="cw-mon__nav">
                        <button type="button" data-cw-prev
                                aria-label="<?php esc_attr_e( 'Previous month', 'cryptoway-payments' ); ?>">&#8249;</button>
                        <button type="button" data-cw-next
                                aria-label="<?php esc_attr_e( 'Next month', 'cryptoway-payments' ); ?>">&#8250;</button>
                    </span>
                </div>

                <div class="cw-grid7" data-cw-days></div>

                <button type="submit" class="cw-pop__apply"><?php esc_html_e( 'Apply', 'cryptoway-payments' ); ?></button>
            </div>

            <span class="cw-period__hint">
                <?php
                printf(
                    /* translators: %s - granularity of the chart step */
                    esc_html__( 'step %s, times are in the site timezone', 'cryptoway-payments' ),
                    esc_html( self::step_label( Stats::step_for( $from, $to ) ) )
                );
                ?>
            </span>
        </form>
        <?php
    }

    /** An interface icon as inline SVG: nothing is loaded from outside and it stays sharp. */
    private static function svg( string $body, int $size = 15, float $width = 1.6 ): string {
        return sprintf(
            '<svg viewBox="0 0 16 16" width="%1$d" height="%1$d" fill="none" stroke="currentColor"'
            . ' stroke-width="%2$s" stroke-linecap="round" stroke-linejoin="round"'
            . ' aria-hidden="true" focusable="false">%3$s</svg>',
            $size,
            (string) $width,
            $body
        );
    }

    private static function icon_calendar(): string {
        return self::svg( '<rect x="2" y="3.2" width="12" height="10.5" rx="2"/>'
            . '<path d="M2 6.6h12M5.4 1.8v2.4M10.6 1.8v2.4"/>', 15, 1.5 );
    }

    private static function icon_chevron(): string {
        return self::svg( '<path d="m4 6.5 4 4 4-4"/>', 14, 1.7 );
    }

    private static function icon_sun(): string {
        return self::svg( '<circle cx="8" cy="8" r="3.2"/>'
            . '<path d="M8 1.4v1.6M8 13v1.6M1.4 8h1.6M13 8h1.6M3.3 3.3l1.1 1.1'
            . 'M11.6 11.6l1.1 1.1M12.7 3.3l-1.1 1.1M4.4 11.6l-1.1 1.1"/>', 14 );
    }

    private static function icon_moon(): string {
        return self::svg( '<path d="M13.4 9.6A5.8 5.8 0 0 1 6.4 2.6a5.8 5.8 0 1 0 7 7Z"/>', 14 );
    }

    private static function icon_refresh(): string {
        return self::svg( '<path d="M13.6 8a5.6 5.6 0 1 1-1.7-4"/><path d="M13.4 1.6v3h-3"/>', 15 );
    }

    private static function step_label( string $step ): string {
        return match ( $step ) {
            Stats::STEP_HOUR => __( 'hour', 'cryptoway-payments' ),
            Stats::STEP_WEEK => __( 'week', 'cryptoway-payments' ),
            default          => __( 'day', 'cryptoway-payments' ),
        };
    }

    private static function render_kpi( array $d ): void {

        $steps = array_values( $d['series'] );

        $volumes = array_map( static fn( array $x ): float => (float) $x['volume'], $steps );
        $counts  = array_map( static fn( array $x ): float => (float) $x['count'], $steps );
        $rates   = array_map(
            static fn( array $x ): float => ( (int) ( $x['created'] ?? 0 ) ) > 0
                ? (float) $x['count'] / (int) $x['created']
                : 0.0,
            $steps
        );
        $checks  = array_map(
            static fn( array $x ): float => ( (int) $x['count'] ) > 0
                ? (float) $x['volume'] / (int) $x['count']
                : 0.0,
            $steps
        );

        $tiles = [
            [
                'label' => __( 'Turnover', 'cryptoway-payments' ),
                'mark'  => 'money',
                'value' => self::money_compact( $d['volume'], $d['currency'] ),
                'delta' => self::delta( $d['volume'], $d['volume_prev'] ),
                'spark' => $volumes,
                'hint'  => null,
            ],
            [
                'label' => __( 'Payments', 'cryptoway-payments' ),
                'mark'  => 'count',
                'value' => number_format_i18n( $d['executed'] ),
                'delta' => self::delta( $d['executed'], $d['executed_prev'] ),
                'spark' => $counts,
                'hint'  => null,
            ],
            [
                'label' => __( 'Conversion', 'cryptoway-payments' ),
                'mark'  => 'rate',
                'value' => number_format_i18n( $d['conversion'] * 100, 1 ) . '%',
                'delta' => self::delta( $d['conversion'], $d['conversion_prev'], true ),
                'spark' => $rates,
                'hint'  => sprintf(
                    /* translators: 1: executed count, 2: created count */
                    __( '%1$s of %2$s payments completed', 'cryptoway-payments' ),
                    number_format_i18n( $d['executed'] ),
                    number_format_i18n( $d['created'] )
                ),
            ],
            [
                'label' => __( 'Average order', 'cryptoway-payments' ),
                'mark'  => 'avg',
                'value' => self::money_compact( $d['avg'], $d['currency'] ),
                'delta' => self::delta( $d['avg'], $d['avg_prev'] ),
                'spark' => $checks,
                'hint'  => null,
            ],
        ];

        echo '<div class="cw-kpi">';
        foreach ( $tiles as $tile ) {

            printf(
                '<div class="cw-tile"%s>',
                $tile['hint'] ? ' title="' . esc_attr( $tile['hint'] ) . '"' : ''
            );

            echo '<div class="cw-tile__top">';
            printf(
                '<span class="cw-tile__mark cw-tile__mark--%s" aria-hidden="true">%s</span>',
                esc_attr( $tile['mark'] ),
                self::tile_mark( $tile['mark'] ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            );
            echo '<span class="cw-tile__label">' . esc_html( $tile['label'] ) . '</span>';
            if ( $tile['delta'] ) {
                printf(
                    '<span class="cw-pill cw-pill--%s" title="%s">%s</span>',
                    esc_attr( $tile['delta']['dir'] ),
                    esc_attr( $tile['delta']['title'] ),
                    esc_html( $tile['delta']['text'] )
                );
            }
            echo '</div>';

            echo '<div class="cw-tile__bottom">';
            echo '<div class="cw-tile__value">' . esc_html( $tile['value'] ) . '</div>';
            echo self::spark( $tile['spark'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo '</div>';

            echo '</div>';
        }
        echo '</div>';
    }

    /**
     * Sparkline for a tile. Not drawn for fewer than three points or a flat series:
     * a straight line would suggest the data is flat.
     *
     * @param float[] $values
     */
    private static function spark( array $values ): string {

        $values = array_values( $values );
        $count  = count( $values );

        if ( $count < 3 ) {
            return '';
        }

        $low  = min( $values );
        $high = max( $values );

        if ( $high <= 0.0 || $high - $low <= 0.0 ) {
            return '';
        }

        $width  = 62.0;
        $height = 20.0;
        $range  = $high - $low;

        $points = [];
        foreach ( $values as $i => $value ) {
            $x        = $width * $i / ( $count - 1 );
            $y        = $height - 2 - ( $height - 4 ) * ( $value - $low ) / $range;
            $points[] = round( $x, 2 ) . ',' . round( $y, 2 );
        }

        $area = 'M 0 ' . $height . ' L ' . implode( ' L ', array_map(
            static fn( string $pair ): string => str_replace( ',', ' ', $pair ),
            $points
        ) ) . ' L ' . $width . ' ' . $height . ' Z';

        return sprintf(
            '<svg class="cw-spark" viewBox="0 0 %1$s %2$s" width="%1$s" height="%2$s"'
            . ' aria-hidden="true" focusable="false">'
            . '<path class="cw-spark__area" d="%3$s"/>'
            . '<polyline class="cw-spark__line" points="%4$s"/></svg>',
            esc_attr( (string) $width ),
            esc_attr( (string) $height ),
            esc_attr( $area ),
            esc_attr( implode( ' ', $points ) )
        );
    }

    private static function delta( float $now, float $prev, bool $is_share = false ): ?array {

        if ( $is_share ) {
            $title = sprintf(
                /* translators: 1: value in the previous period, 2: value now, both percentages */
                __( 'was %1$s, now %2$s — compared with the previous period of the same length', 'cryptoway-payments' ),
                number_format_i18n( $prev * 100, 1 ) . '%',
                number_format_i18n( $now * 100, 1 ) . '%'
            );
        } else {
            $title = __( 'compared with the previous period of the same length', 'cryptoway-payments' );
        }

        // Nothing to compare against: no pill.
        if ( $prev <= 0.0 ) {
            return null;
        }

        // Shares are compared by percent change like the other tiles; the exact values
        // are in the tooltip.
        $diff    = ( $now - $prev ) / $prev * 100;
        $rounded = round( $diff );
        $text    = number_format_i18n( $rounded ) . '%';

        if ( $rounded > 0 ) {
            $text = '+' . $text;
        }

        // A zero change gets no sign.
        if ( 0.0 === (float) $rounded ) {
            return [ 'dir' => 'flat', 'text' => __( 'no change', 'cryptoway-payments' ), 'title' => $title ];
        }

        return [ 'dir' => $diff > 0 ? 'up' : 'down', 'text' => $text, 'title' => $title ];
    }

    private static function render_column_chart( array $d ): void {

        $series = $d['series'];
        $step   = $d['step'];
        $keys   = array_keys( $series );
        $count  = count( $keys );

        if ( 0 === $count ) {
            echo '<p class="cw-sub">' . esc_html__( 'No data for the chart.', 'cryptoway-payments' ) . '</p>';
            return;
        }

        $values = array_map( static fn( array $x ): float => (float) $x['volume'], array_values( $series ) );

        $max  = max( $values );
        $nice = self::nice_max( $max );

        $plot_w = self::W - self::PAD_L - self::PAD_R;
        $plot_h = self::H - self::PAD_T - self::PAD_B;
        $base_y = self::PAD_T + $plot_h;

        $band  = $plot_w / max( 1, $count );

        $label_step = (int) max( 1, ceil( $count / 12 ) );
        $last_index = $count - 1;
        $label_last = ( $last_index % $label_step ) === 0 || ( $last_index % $label_step ) >= (int) ceil( $label_step * 0.6 );

        $max_index = array_search( $max, $values, true );

        ?>
        <svg class="cw-chart" viewBox="0 0 <?php echo esc_attr( (string) self::W ); ?> <?php echo esc_attr( (string) self::H ); ?>"
             role="img" preserveAspectRatio="xMidYMid meet"
             aria-label="<?php echo esc_attr( self::chart_title( $step ) ); ?>">

            <?php
            // Gradients use chart coordinates, so the whole area and line share one colour scale.
            printf(
                '<defs>'
                . '<linearGradient id="cw-area-fill" gradientUnits="userSpaceOnUse"'
                . ' x1="0" y1="%1$s" x2="0" y2="%2$s">'
                . '<stop offset="0" class="cw-stop-fade"/>'
                . '<stop offset="1" class="cw-stop-3"/></linearGradient>'
                . '<linearGradient id="cw-line-fill" gradientUnits="userSpaceOnUse"'
                . ' x1="%3$s" y1="0" x2="%4$s" y2="0">'
                . '<stop offset="0" class="cw-stop-1"/>'
                . '<stop offset="1" class="cw-stop-3"/></linearGradient>'
                . '</defs>',
                esc_attr( (string) $base_y ),
                esc_attr( (string) self::PAD_T ),
                esc_attr( (string) self::PAD_L ),
                esc_attr( (string) ( self::W - self::PAD_R ) )
            );
            ?>
            <?php
            for ( $i = 0; $i <= 4; $i++ ) {
                $value = $nice / 4 * $i;
                $y     = $base_y - ( $plot_h / 4 * $i );
                printf(
                    '<line x1="%1$s" y1="%2$s" x2="%3$s" y2="%2$s" class="cw-grid"/>',
                    esc_attr( (string) self::PAD_L ),
                    esc_attr( (string) round( $y, 2 ) ),
                    esc_attr( (string) ( self::W - self::PAD_R ) )
                );
                printf(
                    '<text x="%s" y="%s" class="cw-axis cw-axis--y">%s</text>',
                    esc_attr( (string) ( self::PAD_L - 10 ) ),
                    esc_attr( (string) round( $y + 4, 2 ) ),
                    esc_html( self::compact_number( $value ) )
                );
            }

            printf(
                '<line x1="%1$s" y1="%2$s" x2="%3$s" y2="%2$s" class="cw-baseline"/>',
                esc_attr( (string) self::PAD_L ),
                esc_attr( (string) $base_y ),
                esc_attr( (string) ( self::W - self::PAD_R ) )
            );

            // Points first: the path is built whole before tooltips and labels are added.
            $points = [];
            $index  = 0;

            foreach ( $series as $point ) {
                $value = (float) $point['volume'];
                $x     = self::PAD_L + $band * $index + $band / 2;
                $y     = $base_y - ( $nice > 0 ? $value / $nice * $plot_h : 0.0 );

                $points[] = [
                    'x'      => round( $x, 2 ),
                    'y'      => round( $y, 2 ),
                    'value'  => $value,
                    'orders' => (int) $point['count'],
                    'ts'     => (int) $point['ts'],
                ];

                $index++;
            }

            $line = self::smooth_path( $points );

            if ( '' !== $line ) {
                $area = $line
                    . ' L ' . $points[ count( $points ) - 1 ]['x'] . ' ' . $base_y
                    . ' L ' . $points[0]['x'] . ' ' . $base_y . ' Z';

                echo '<path class="cw-area" d="' . esc_attr( $area ) . '"/>';
                echo '<path class="cw-line" d="' . esc_attr( $line ) . '"/>';
            }

            foreach ( $points as $i => $point ) {

                $tip = sprintf(
                    /* translators: 1: period label, 2: amount, 3: payments count */
                    __( '%1$s — %2$s, payments: %3$s', 'cryptoway-payments' ),
                    self::point_title( $point['ts'], $step ),
                    self::money( $point['value'], $d['currency'] ),
                    number_format_i18n( $point['orders'] )
                );

                printf(
                    '<rect class="cw-hit" x="%s" y="%s" width="%s" height="%s" data-tip="%s"/>',
                    esc_attr( (string) round( self::PAD_L + $band * $i, 2 ) ),
                    esc_attr( (string) self::PAD_T ),
                    esc_attr( (string) round( $band, 2 ) ),
                    esc_attr( (string) $plot_h ),
                    esc_attr( $tip )
                );

                if ( 0 === $i % $label_step || ( $i === $last_index && $label_last ) ) {
                    printf(
                        '<text x="%s" y="%s" class="cw-axis cw-axis--x">%s</text>',
                        esc_attr( (string) $point['x'] ),
                        esc_attr( (string) ( $base_y + 18 ) ),
                        esc_html( self::point_label( $point['ts'], $step ) )
                    );
                }

                if ( $i === $max_index && $point['value'] > 0 ) {
                    printf(
                        '<circle class="cw-peak-dot" cx="%s" cy="%s" r="5"/>',
                        esc_attr( (string) $point['x'] ),
                        esc_attr( (string) $point['y'] )
                    );
                    printf(
                        '<text x="%s" y="%s" class="cw-value">%s</text>',
                        esc_attr( (string) $point['x'] ),
                        esc_attr( (string) round( $point['y'] - 14, 2 ) ),
                        esc_html( self::compact_number( $point['value'] ) )
                    );
                }
            }

            ?>
        </svg>
        <?php
    }

    /**
     * A smooth line through the points with Fritsch-Carlson monotone slopes: unlike ordinary
     * smoothing it never overshoots, so between two points the line stays within their values.
     *
     * @param array<int,array{x:float,y:float}> $points
     */
    private static function smooth_path( array $points ): string {

        $count = count( $points );

        if ( $count < 2 ) {
            return '';
        }

        // Slope of each segment.
        $secant = [];
        for ( $i = 0; $i < $count - 1; $i++ ) {
            $dx       = $points[ $i + 1 ]['x'] - $points[ $i ]['x'];
            $secant[] = $dx > 0 ? ( $points[ $i + 1 ]['y'] - $points[ $i ]['y'] ) / $dx : 0.0;
        }

        // Slope at a point: the average of its segments, or zero at a turn.
        $slope = [ $secant[0] ];
        for ( $i = 1; $i < $count - 1; $i++ ) {
            $slope[] = $secant[ $i - 1 ] * $secant[ $i ] <= 0
                ? 0.0
                : ( $secant[ $i - 1 ] + $secant[ $i ] ) / 2;
        }
        $slope[] = $secant[ $count - 2 ];

        // Fritsch-Carlson limit on the tangent length, otherwise a bump appears.
        for ( $i = 0; $i < $count - 1; $i++ ) {
            if ( 0.0 === $secant[ $i ] ) {
                $slope[ $i ]       = 0.0;
                $slope[ $i + 1 ]   = 0.0;
                continue;
            }

            $a = $slope[ $i ] / $secant[ $i ];
            $b = $slope[ $i + 1 ] / $secant[ $i ];
            $h = sqrt( $a * $a + $b * $b );

            if ( $h > 3 ) {
                $slope[ $i ]     = 3 / $h * $a * $secant[ $i ];
                $slope[ $i + 1 ] = 3 / $h * $b * $secant[ $i ];
            }
        }

        $path = 'M ' . $points[0]['x'] . ' ' . $points[0]['y'];

        for ( $i = 0; $i < $count - 1; $i++ ) {
            $dx = ( $points[ $i + 1 ]['x'] - $points[ $i ]['x'] ) / 3;

            $path .= sprintf(
                ' C %s %s %s %s %s %s',
                round( $points[ $i ]['x'] + $dx, 2 ),
                round( $points[ $i ]['y'] + $dx * $slope[ $i ], 2 ),
                round( $points[ $i + 1 ]['x'] - $dx, 2 ),
                round( $points[ $i + 1 ]['y'] - $dx * $slope[ $i + 1 ], 2 ),
                $points[ $i + 1 ]['x'],
                $points[ $i + 1 ]['y']
            );
        }

        return $path;
    }

    /** Short label under a point. */
    private static function point_label( int $ts, string $step ): string {
        return match ( $step ) {
            Stats::STEP_HOUR => wp_date( 'H:i', $ts ),
            default          => wp_date( 'd.m', $ts ),
        };
    }

    /** Full point label for the tooltip and the table. */
    private static function point_title( int $ts, string $step ): string {
        return match ( $step ) {
            Stats::STEP_HOUR => wp_date( 'j F, H:i', $ts ),
            Stats::STEP_WEEK => sprintf(
                /* translators: 1: week start, 2: week end */
                __( 'week %1$s — %2$s', 'cryptoway-payments' ),
                wp_date( 'd.m', $ts ),
                wp_date( 'd.m', $ts + 6 * DAY_IN_SECONDS )
            ),
            default          => wp_date( 'j F Y', $ts ),
        };
    }

    /**
     * Metric mark: wallet, bars, arrow, receipt. All in one brand colour, since colour on
     * this page stands for payment outcomes.
     */
    private static function tile_mark( string $kind ): string {
        $paths = [
            'money' => '<rect x="2.2" y="4.2" width="11.6" height="7.6" rx="2"/><path d="M11 8h.01"/>',
            'count' => '<path d="M2.8 13h10.4M4.6 13V8.2m3.4 4.8V3.6m3.4 9.4V6.4"/>',
            'rate'  => '<path d="M2.8 11.4 6.4 7.6l2.6 2.4 4.2-4.6"/><path d="M13.2 8.6V5.4H10"/>',
            'avg'   => '<path d="M3.4 13.4V3.4a.6.6 0 0 1 .9-.5l1.4.8 1.4-.8 1.4.8 1.4-.8 1.4.8 1.4-.8a.6.6 0 0 1 .9.5v10"/>'
                     . '<path d="M6 6.6h4M6 9.4h4"/>',
        ];

        return '<svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" '
            . 'stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" focusable="false">'
            . ( $paths[ $kind ] ?? $paths['count'] ) . '</svg>';
    }

    /** Payment outcomes as a ring with a labelled legend. */
    private static function render_status_donut( array $by_status ): void {

        if ( ! $by_status ) {
            echo '<p class="cw-sub">' . esc_html__( 'No data.', 'cryptoway-payments' ) . '</p>';
            return;
        }

        $rows  = [];
        $total = 0;
        foreach ( $by_status as $status => $count ) {
            $meta    = Stats::status_meta( (string) $status );
            $count   = (int) $count;
            $total  += $count;
            $rows[]  = [
                'label' => $meta['label'],
                'icon'  => $meta['icon'],
                'role'  => $meta['role'],
                'count' => $count,
            ];
        }

        if ( $total <= 0 ) {
            echo '<p class="cw-sub">' . esc_html__( 'No data.', 'cryptoway-payments' ) . '</p>';
            return;
        }

        usort( $rows, static fn( $a, $b ) => $b['count'] <=> $a['count'] );

        $shares = self::shares( array_column( $rows, 'count' ), $total );
        foreach ( $rows as $i => $row ) {
            $rows[ $i ]['share'] = $shares[ $i ];
        }

        $paid  = 0;
        foreach ( $rows as $row ) {
            if ( 'good' === $row['role'] ) {
                $paid += $row['count'];
            }
        }

        // Circumference at r = 52: the arcs are dash segments of one circle.
        $circumference = 2 * M_PI * 52;
        $offset        = 0.0;

        echo '<div class="cw-donut">';
        echo '<div class="cw-donut__figure">';
        echo '<svg viewBox="0 0 140 140" role="img" aria-label="'
            . esc_attr__( 'Share of payments by outcome', 'cryptoway-payments' ) . '">';
        echo '<circle class="cw-donut__track" cx="70" cy="70" r="52"/>';

        foreach ( $rows as $row ) {
            $share = $row['count'] / $total;
            $len   = max( 0.0, $share * $circumference - 2 ); // 2px gap between arcs
            printf(
                '<circle class="cw-donut__arc cw-donut__arc--%1$s" cx="70" cy="70" r="52"'
                . ' stroke-dasharray="%2$s %3$s" stroke-dashoffset="%4$s"><title>%5$s</title></circle>',
                esc_attr( $row['role'] ),
                esc_attr( (string) round( $len, 2 ) ),
                esc_attr( (string) round( $circumference - $len, 2 ) ),
                esc_attr( (string) round( -$offset, 2 ) ),
                esc_html( sprintf(
                    /* translators: 1: outcome, 2: number of payments */
                    __( '%1$s — %2$s', 'cryptoway-payments' ),
                    $row['label'],
                    number_format_i18n( $row['count'] )
                ) )
            );
            $offset += $share * $circumference;
        }

        $paid_share = 0.0;
        foreach ( $rows as $row ) {
            if ( 'good' === $row['role'] ) {
                $paid_share += $row['share'];
            }
        }

        printf(
            '<text class="cw-donut__big" x="70" y="70">%s</text>',
            esc_html( number_format_i18n( $paid_share, 1 ) . '%' )
        );
        printf(
            '<text class="cw-donut__small" x="70" y="86">%s</text>',
            esc_html__( 'paid', 'cryptoway-payments' )
        );
        echo '</svg>';
        echo '</div>';

        echo '<ul class="cw-legend">';
        foreach ( $rows as $row ) {
            printf(
                '<li><span class="cw-dot cw-dot--%1$s" aria-hidden="true"></span>'
                . '<span class="cw-legend__label">%2$s</span>'
                . '<span class="cw-legend__share">%3$s</span>'
                . '<span class="cw-legend__value">%4$s</span></li>',
                esc_attr( $row['role'] ),
                esc_html( $row['label'] ),
                esc_html( number_format_i18n( $row['share'], 1 ) . '%' ),
                esc_html( number_format_i18n( $row['count'] ) )
            );
        }
        echo '</ul>';
        echo '</div>';

        printf(
            '<p class="cw-donut__total">%s</p>',
            esc_html( sprintf(
                /* translators: 1: number of payments, 2: number of paid ones */
                __( '%1$s payments in this period, %2$s of them paid', 'cryptoway-payments' ),
                number_format_i18n( $total ),
                number_format_i18n( $paid )
            ) )
        );
    }

    private static function render_symbol_bars( array $d ): void {

        if ( ! $d['by_symbol'] ) {
            echo '<p class="cw-sub">'
                . esc_html__( 'The coin is recorded when money arrives. Data appears after the first payment.', 'cryptoway-payments' )
                . '</p>';
            return;
        }

        $total = 0.0;
        foreach ( $d['by_symbol'] as $info ) {
            $total += (float) $info['volume'];
        }

        // Eight rows, as many as the payments table beside it. Cryptoway takes eleven coins on
        // nineteen networks, so the coins that do not fit are summed into a last row instead of
        // being dropped: the rows still add up to the card's total.
        $limit = 8;
        $shown = $d['by_symbol'];
        $rest  = [];

        if ( count( $shown ) > $limit ) {
            $shown = array_slice( $d['by_symbol'], 0, $limit - 1, true );
            $rest  = array_slice( $d['by_symbol'], $limit - 1, null, true );
        }

        $rest_volume = 0.0;
        $rest_count  = 0;
        foreach ( $rest as $info ) {
            $rest_volume += (float) $info['volume'];
            $rest_count  += (int) ( $info['count'] ?? 0 );
        }

        $max = $rest_volume;
        foreach ( $shown as $info ) {
            $max = max( $max, (float) $info['volume'] );
        }
        if ( $max <= 0 ) {
            $max = 1.0;
        }

        // Shares over all coins, so they add up to a hundred.
        $cents  = array_map(
            static fn( $info ) => (int) round( (float) $info['volume'] * 100 ),
            array_values( $d['by_symbol'] )
        );
        $shares = self::shares( $cents, (int) round( $total * 100 ) );
        $shares = array_combine( array_keys( $d['by_symbol'] ), $shares );

        $rows = [];
        foreach ( $shown as $symbol => $info ) {
            $rows[] = [
                'mark'   => self::coin_mark( (string) $symbol ),
                'name'   => Coins::name( (string) $symbol ),
                'ticker' => Coins::label( (string) $symbol ),
                'volume' => (float) $info['volume'],
                'count'  => (int) ( $info['count'] ?? 0 ),
                'share'  => (float) ( $shares[ $symbol ] ?? 0 ),
            ];
        }

        if ( [] !== $rest ) {
            $rest_share = 0.0;
            foreach ( array_keys( $rest ) as $symbol ) {
                $rest_share += (float) ( $shares[ $symbol ] ?? 0 );
            }

            $rows[] = [
                'mark'   => self::rest_mark( count( $rest ) ),
                'name'   => __( 'Other coins', 'cryptoway-payments' ),
                'ticker' => sprintf(
                    /* translators: %s - how many coins this one row sums up */
                    _n( '%s coin', '%s coins', count( $rest ), 'cryptoway-payments' ),
                    number_format_i18n( count( $rest ) )
                ),
                'volume' => $rest_volume,
                'count'  => $rest_count,
                'share'  => $rest_share,
            ];
        }

        echo '<ol class="cw-coins">';
        foreach ( $rows as $row ) {
            $volume = (float) $row['volume'];
            $count  = (int) $row['count'];

            echo '<li class="cw-coins__row">';
            echo $row['mark']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

            echo '<span class="cw-coins__body">';
            echo '<span class="cw-coins__head">';
            printf(
                '<span class="cw-coins__name">%s<span class="cw-coins__ticker">%s</span></span>',
                esc_html( $row['name'] ),
                esc_html( $row['ticker'] )
            );
            printf(
                '<span class="cw-coins__value">%s</span>',
                esc_html( self::money_compact( $volume, $d['currency'] ) )
            );
            echo '</span>';
            // One brand gradient for every bar, painted across the full track and clipped
            // on the right, so only the length shows the value.
            printf(
                '<span class="cw-bars__track"><span class="cw-bars__fill" style="--cw-rest:%s%%"></span></span>',
                esc_attr( (string) round( 100 - $volume / $max * 100, 2 ) )
            );
            printf(
                '<span class="cw-coins__meta">%s</span>',
                esc_html( sprintf(
                    /* translators: 1: number of payments, 2: share of turnover */
                    _n( '%1$s payment · %2$s of turnover', '%1$s payments · %2$s of turnover', $count, 'cryptoway-payments' ),
                    number_format_i18n( $count ),
                    number_format_i18n( $row['share'], 1 ) . '%'
                ) )
            );
            echo '</span>';
            echo '</li>';
        }
        echo '</ol>';
    }

    /** Circle for the row that sums the coins that did not fit. */
    private static function rest_mark( int $coins ): string {
        $svg = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 64 64">'
                . '<circle cx="32" cy="32" r="32" fill="#6f6f6a"/>'
                . '<text x="32" y="40" text-anchor="middle" font-family="ui-sans-serif,system-ui,sans-serif"'
                . ' font-size="%s" font-weight="700" fill="#ffffff">+%d</text></svg>',
            $coins > 9 ? '19' : '22',
            $coins
        );

        return sprintf(
            '<img class="cw-coin-mark" src="data:image/svg+xml;base64,%s" width="34" height="34" alt="">',
            base64_encode( $svg )
        );
    }

    /**
     * Percentage shares that add up to exactly a hundred: round down to tenths, then give
     * the remainder to the largest dropped fractions.
     *
     * @param int[] $counts
     * @return float[]
     */
    private static function shares( array $counts, int $total ): array {
        if ( $total <= 0 ) {
            return array_fill( 0, count( $counts ), 0.0 );
        }

        $shares     = [];
        $remainders = [];
        $tenths     = 0;

        foreach ( $counts as $i => $count ) {
            $exact        = $count / $total * 1000;   // tenths of a percent
            $floor        = (int) floor( $exact );
            $shares[ $i ] = $floor;
            $remainders[] = [ 'i' => $i, 'rest' => $exact - $floor ];
            $tenths      += $floor;
        }

        usort( $remainders, static fn( $a, $b ) => $b['rest'] <=> $a['rest'] );

        for ( $left = 1000 - $tenths; $left > 0; $left-- ) {
            $shares[ $remainders[ ( $left - 1 ) % count( $remainders ) ]['i'] ]++;
        }

        return array_map( static fn( $tenth ) => (float) $tenth / 10, $shares );
    }

    /** Coin icon image. */
    private static function coin_mark( string $symbol, bool $small = false ): string {
        $size = $small ? 22 : 34;

        return sprintf(
            '<img class="cw-coin-mark%1$s" src="%2$s" width="%3$d" height="%3$d" alt="" title="%4$s">',
            $small ? ' cw-coin-mark--sm' : '',
            esc_attr( Coins::icon_uri( $symbol, $size ) ),
            $size,
            esc_attr( Coins::full_name( $symbol ) )
        );
    }

    private static function render_series_table( array $d ): void {
        echo '<div class="cw-table-wrap"><table class="cw-table"><thead><tr>';
        echo '<th>' . esc_html__( 'Period', 'cryptoway-payments' ) . '</th>';
        echo '<th>' . esc_html__( 'Turnover', 'cryptoway-payments' ) . '</th>';
        echo '<th>' . esc_html__( 'Payments', 'cryptoway-payments' ) . '</th>';
        echo '</tr></thead><tbody>';

        foreach ( $d['series'] as $point ) {
            printf(
                '<tr><td>%s</td><td class="cw-num">%s</td><td class="cw-num">%s</td></tr>',
                esc_html( self::point_title( (int) $point['ts'], $d['step'] ) ),
                esc_html( self::money( (float) $point['volume'], $d['currency'] ) ),
                esc_html( number_format_i18n( (int) $point['count'] ) )
            );
        }

        echo '</tbody></table></div>';
    }

    private static function render_recent( array $d ): void {

        if ( ! $d['recent'] ) {
            echo '<p class="cw-sub">' . esc_html__( 'No payments in this period.', 'cryptoway-payments' ) . '</p>';
            return;
        }

        // The invoice id is a tooltip on the order number rather than its own column.
        echo '<div class="cw-table-wrap"><table class="cw-table"><thead><tr>';
        foreach ( [
            __( 'Order', 'cryptoway-payments' ),
            __( 'Date', 'cryptoway-payments' ),
            __( 'Amount', 'cryptoway-payments' ),
            __( 'Payment status', 'cryptoway-payments' ),
            __( 'Coin', 'cryptoway-payments' ),
        ] as $heading ) {
            printf( '<th>%s</th>', esc_html( $heading ) );
        }
        echo '</tr></thead><tbody>';

        // Eight rows, to line up with the card beside it; the full list is in the orders and the export.
        foreach ( array_slice( $d['recent'], 0, 8 ) as $row ) {
            $meta   = Stats::status_meta( $row['status'] );
            $symbol = (string) $row['symbol'];

            echo '<tr>';
            printf(
                '<td><a class="cw-table__order" href="%s" title="%s">#%s</a></td>',
                esc_url( $row['edit_url'] ),
                esc_attr( sprintf(
                    /* translators: %s - invoice identifier at Cryptoway */
                    __( 'Invoice %s', 'cryptoway-payments' ),
                    $row['invoice_id']
                ) ),
                esc_html( $row['number'] )
            );
            printf( '<td class="cw-dim">%s</td>', esc_html( $row['date'] ) );
            printf( '<td class="cw-num">%s</td>', esc_html( self::money( (float) $row['total'], $row['currency'] ) ) );
            printf(
                '<td><span class="cw-status cw-status--%s">%s</span></td>',
                esc_attr( $meta['role'] ),
                esc_html( $meta['label'] )
            );

            if ( '' !== $symbol ) {
                printf(
                    '<td><span class="cw-table__coin">%s%s</span></td>',
                    self::coin_mark( $symbol, true ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    esc_html( Coins::label( $symbol ) )
                );
            } else {
                echo '<td>—</td>';
            }

            echo '</tr>';
        }

        echo '</tbody></table></div>';
    }

    private static function money( float $value, string $currency ): string {
        return html_entity_decode(
            wp_strip_all_tags( wc_price( $value, [ 'currency' => $currency ] ) ),
            ENT_QUOTES,
            'UTF-8'
        );
    }

    private static function money_compact( float $value, string $currency ): string {

        if ( abs( $value ) < 1000 ) {
            return self::money( $value, $currency );
        }

        $symbol = html_entity_decode( get_woocommerce_currency_symbol( $currency ), ENT_QUOTES, 'UTF-8' );

        // The store's price format ('%1$s%2$s', '%2$s&nbsp;%1$s', ...) places the symbol.
        $format = function_exists( 'get_woocommerce_price_format' )
            ? get_woocommerce_price_format()
            : '%1$s%2$s';

        return html_entity_decode(
            sprintf( $format, $symbol, self::compact_number( $value ) ),
            ENT_QUOTES,
            'UTF-8'
        );
    }

    private static function compact_number( float $value ): string {
        if ( abs( $value ) >= 1000000 ) {
            return self::trim_zero( number_format_i18n( $value / 1000000, 1 ) ) . 'M';
        }
        if ( abs( $value ) >= 1000 ) {
            return self::trim_zero( number_format_i18n( $value / 1000, 1 ) ) . 'K';
        }
        return number_format_i18n( $value, abs( $value ) < 10 && 0.0 !== fmod( $value, 1.0 ) ? 2 : 0 );
    }

    /** "1.0K" reads worse than "1K". */
    private static function trim_zero( string $number ): string {
        return (string) preg_replace( '/[.,]0$/u', '', $number );
    }

    /** A round top for the scale: 1, 2, 4 or 5 at a suitable order of magnitude. */
    private static function nice_max( float $max ): float {
        if ( $max <= 0 ) {
            return 1.0;
        }

        $exp  = floor( log10( $max ) );
        $base = 10 ** $exp;
        $norm = $max / $base;

        $step = match ( true ) {
            $norm <= 1.0 => 1.0,
            $norm <= 2.0 => 2.0,
            $norm <= 4.0 => 4.0,
            $norm <= 5.0 => 5.0,
            default      => 10.0,
        };

        return $step * $base;
    }
}
