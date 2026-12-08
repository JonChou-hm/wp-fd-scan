<?php
/**
 * Template: Geography Report
 *
 * Expected $data keys:
 *   range, from, to, range_label, base_url
 *   geo_available (bool), has_city_db (bool), db_updated (string)
 *   country_only (bool)  owner records visitors' country only
 *   countries (array)  rows with flag pre-attached
 *   country_count (int), geo_coverage (int)
 *   cities (array)  rows with flag pre-attached
 *   continents (array)  rows with emoji pre-attached
 *   chart (array), cont_chart (array)
 *   map_data_json (string), map_names_json (string)
 *   top_country_label (string), top_continent_label (string)
 *   country_total_views (int), country_max_views (int)
 *   cont_total (int), cont_max (int)
 *   city_total (int), city_max (int)
 *   daily_chart (array)  multi-line chart — one line per top-5 country
 *   daily_empty (bool)
 *
 * Override: copy to {theme}/greenorb-statistics/geography/report.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.
?>
<div class="wrap greenorb-wrap">
    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'] ?? [], 'Geography' ); ?>
        <div>
            <h1>🌍 Geography</h1>
            <p class="greenorb-subtitle">Where your visitors come from — <?php echo esc_html( $data['range_label'] ); ?></p>
        </div>
        <?php if ( $data['geo_available'] ) : ?>
        <button type="button" id="greenorb-customize-btn" class="greenorb-customize-btn" aria-expanded="false" aria-controls="greenorb-layout-drawer">
            ⚙ Customize Layout
        </button>
        <?php endif; ?>
    </div>

    <?php if ( ! $data['geo_available'] ) : ?>
        <div class="greenorb-panel">
            <p>
                Geography tracking is not yet configured.
                Go to <a href="<?php echo esc_url( admin_url( 'admin.php?page=greenorb-settings' ) ); ?>">Settings &amp; Privacy → Geography Settings</a>
                to download a geolocation database and start tracking visitor locations.
            </p>
        </div>
    <?php else : ?>

        <?php GreenOrbStatistics_Layout_Helper::render_drawer( $data['layout_order'], $data['layout_registry'], $data['layout_hidden'], $data['layout_widths'] ); ?>

        <?php GreenOrbStatistics_Reports_Module::render_date_picker( $data['range'], $data['from'], $data['to'], $data['base_url'] ); ?>

        <?php
        foreach ( $data['layout_visible_rows'] as $greenorb_row ) :
            if ( $greenorb_row['type'] !== 'full' ) : ?>
            <div class="greenorb-panel-row greenorb-panel-row--<?php echo esc_attr( $greenorb_row['type'] ); ?>">
            <?php endif;
            foreach ( $greenorb_row['panels'] as $panel_id ) :
                switch ( $panel_id ) :

                case 'stat_cards': ?>
                <?php
                $greenorb_delta_countries = $data['country_count'] - $data['comp_country_count'];
                $greenorb_delta_coverage  = $data['geo_coverage']  - $data['comp_geo_coverage'];
                ?>
                <div class="greenorb-cards">
                    <div class="greenorb-card">
                        <div class="greenorb-card-label">🌍 Countries</div>
                        <div class="greenorb-card-value"><?php echo number_format( $data['country_count'] ); ?></div>
                        <?php if ( $greenorb_delta_countries !== 0 ) : ?>
                        <div class="greenorb-card-trend <?php echo $greenorb_delta_countries > 0 ? 'greenorb-trend--positive' : 'greenorb-trend--negative'; ?>">
                            <?php echo $greenorb_delta_countries > 0 ? '↑' : '↓'; ?> <?php echo esc_html( abs( $greenorb_delta_countries ) ); ?> vs prev. period
                        </div>
                        <?php endif; ?>
                        <div class="greenorb-card-sub">in this period</div>
                    </div>
                    <div class="greenorb-card">
                        <div class="greenorb-card-label">📍 Top Country</div>
                        <div class="greenorb-card-value greenorb-card-value--text"><?php echo esc_html( $data['top_country_label'] ); ?></div>
                        <?php if ( $data['comp_top_country'] && $data['comp_top_country'] !== $data['top_country_name'] ) : ?>
                        <div class="greenorb-card-trend greenorb-trend--neutral">was <?php echo esc_html( $data['comp_top_country'] ); ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="greenorb-card">
                        <div class="greenorb-card-label">🗺 Top Continent</div>
                        <div class="greenorb-card-value greenorb-card-value--text"><?php echo esc_html( $data['top_continent_label'] ); ?></div>
                        <?php if ( $data['comp_top_continent'] && $data['comp_top_continent'] !== $data['top_continent_name'] ) : ?>
                        <div class="greenorb-card-trend greenorb-trend--neutral">was <?php echo esc_html( $data['comp_top_continent'] ); ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="greenorb-card">
                        <div class="greenorb-card-label">📊 Geo Coverage</div>
                        <div class="greenorb-card-value"><?php echo esc_html( $data['geo_coverage'] ); ?>%</div>
                        <?php if ( $greenorb_delta_coverage !== 0 ) : ?>
                        <div class="greenorb-card-trend <?php echo $greenorb_delta_coverage > 0 ? 'greenorb-trend--positive' : 'greenorb-trend--negative'; ?>">
                            <?php echo $greenorb_delta_coverage > 0 ? '↑' : '↓'; ?> <?php echo esc_html( abs( $greenorb_delta_coverage ) ); ?> pts vs prev. period
                        </div>
                        <?php endif; ?>
                        <div class="greenorb-card-sub">of visits have location data</div>
                        <?php if ( $data['visits_no_geo'] > 0 ) : ?>
                        <div class="greenorb-card-sub"><?php echo number_format( $data['visits_no_geo'] ); ?> visits unresolved</div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php break;

                case 'world_map': ?>
                <?php if ( empty( $data['countries'] ) ) : ?>
                <div class="greenorb-panel">
                    <p class="greenorb-empty">
                        No geography data for this period.
                        The database was installed on <?php echo esc_html( $data['db_updated'] ); ?> —
                        geography data is only available for visits recorded after that date.
                    </p>
                </div>
                <?php else : ?>
                <div class="greenorb-panel">
                    <div class="greenorb-panel-header">
                        <h2>🗺 Visitor World Map</h2>
                        <p class="greenorb-panel-desc">Darker shading = more views. Hover a country for views and unique visitors.</p>
                    </div>
                    <div id="greenorb-world-map" class="greenorb-world-map"></div>
                    <div class="greenorb-map-legend">
                        <span class="greenorb-map-legend__label">0</span>
                        <span class="greenorb-map-legend__bar"></span>
                        <span class="greenorb-map-legend__label"><?php echo esc_html( number_format_i18n( (int) $data['country_max_views'] ) ); ?></span>
                    </div>
                    <?php
                    // The map payload is already JSON-encoded upstream; decode so
                    // data() can re-encode it as part of one object rather than
                    // splicing three raw blobs into a script tag.
                    GreenOrbStatistics_Inline_Script::data( 'geoMap', array(
                        'views'    => json_decode( $data['map_data_json'], true ),
                        'visitors' => json_decode( $data['map_visitors_json'], true ),
                        'names'    => json_decode( $data['map_names_json'], true ),
                    ) );
                    GreenOrbStatistics_Inline_Script::add( <<<'JS'
var cfg         = ( window.greenorbStatisticsInline || {} ).geoMap || {};
var rawViews    = cfg.views    || {};
var rawVisitors = cfg.visitors || {};
var rawNames    = cfg.names    || {};

/* Brand gradient endpoints (Tailwind blue-200 → blue-900). */
var SHADE_MIN = '#bfdbfe';
var SHADE_MAX = '#1e3a8a';

/* Parse "#rrggbb" → [r,g,b]. */
function hexToRgb( hex ) {
    var n = parseInt( hex.slice( 1 ), 16 );
    return [ ( n >> 16 ) & 255, ( n >> 8 ) & 255, n & 255 ];
}

/* Linear mix between two RGB triplets at t ∈ [0,1]. */
function mix( a, b, t ) {
    return [
        Math.round( a[0] + ( b[0] - a[0] ) * t ),
        Math.round( a[1] + ( b[1] - a[1] ) * t ),
        Math.round( a[2] + ( b[2] - a[2] ) * t )
    ];
}

/* Square-root response curve so smaller values are still visible. */
function shadeFor( ratio, lo, hi ) {
    var c = mix( lo, hi, Math.sqrt( Math.max( 0, Math.min( 1, ratio ) ) ) );
    return 'rgb(' + c[0] + ',' + c[1] + ',' + c[2] + ')';
}

function buildPayload() {
    var lo       = hexToRgb( SHADE_MIN );
    var hi       = hexToRgb( SHADE_MAX );
    var peak     = 1;
    var k;

    for ( k in rawViews ) {
        if ( rawViews[ k ] > peak ) peak = rawViews[ k ];
    }

    var shades = {};
    var views  = {};
    var people = {};
    var names  = {};

    for ( k in rawViews ) {
        var iso = k.toLowerCase();
        var n   = Number( rawViews[ k ] ) || 0;
        shades[ iso ] = shadeFor( n / peak, lo, hi );
        views[ iso ]  = n;
        people[ iso ] = Number( rawVisitors[ k ] ) || 0;
        names[ iso ]  = rawNames[ k ] || k;
    }

    return { shades: shades, views: views, people: people, names: names };
}

function buildLabel( payload, code, fallbackText ) {
    var iso  = ( code || '' ).toLowerCase();
    var name = payload.names[ iso ] || fallbackText || code;
    var v    = payload.views[ iso ];
    var p    = payload.people[ iso ];
    var rows = ( v !== undefined )
        ? '<dt>Views</dt><dd>' + Number( v ).toLocaleString() + '</dd>'
        + '<dt>Visitors</dt><dd>' + Number( p ).toLocaleString() + '</dd>'
        : '<dt>No data</dt><dd></dd>';
    return '<div class="greenorb-map-tip">'
         + '<div class="greenorb-map-tip__name">' + name + '</div>'
         + '<dl class="greenorb-map-tip__grid">' + rows + '</dl>'
         + '</div>';
}

function initMap() {
    if ( typeof jQuery === 'undefined' || typeof jQuery.fn.vectorMap === 'undefined' ) {
        setTimeout( initMap, 100 );
        return;
    }

    var payload = buildPayload();

    try {
        jQuery( '#greenorb-world-map' ).vectorMap( {
            map: 'world_en',
            backgroundColor: 'transparent',
            borderColor: '#f3f4f6',
            borderOpacity: 0.85,
            borderWidth: 0.5,
            color: '#eef2f6',
            enableZoom: true,
            showTooltip: true,
            selectedColor: '#2271b1',
            hoverColor: '#2271b1',
            hoverOpacity: 0.75,
            colors: payload.shades,
            onLabelShow: function( event, label, code ) {
                label.html( buildLabel( payload, code, label.text() ) );
            }
        } );
    } catch ( e ) {
        setTimeout( initMap, 100 );
    }
}

initMap();
JS );
                    ?>
                </div>
                <?php endif; ?>
                <?php break;

                case 'country_trend': ?>
                <div class="greenorb-panel">
                    <div class="greenorb-panel-header">
                        <h2>📈 Traffic by Country <span class="greenorb-panel-h2__sub">(top 5)</span></h2>
                        <p class="greenorb-panel-desc">Daily page views for your top 5 countries over the selected period.</p>
                    </div>
                    <?php if ( $data['daily_empty'] ) : ?>
                        <p class="greenorb-empty">No traffic data for this period.</p>
                    <?php else : ?>
                        <?php GreenOrbStatistics_Chart_Helper::render_canvas( 'greenorb-geo-daily', $data['daily_chart'], '260px' ); ?>
                    <?php endif; ?>
                </div>
                <?php break;

                case 'all_countries': ?>
                <?php if ( ! empty( $data['countries'] ) ) : ?>
                <div class="greenorb-panel">
                    <div class="greenorb-panel-header">
                        <h2>All Countries (<?php echo count( $data['countries'] ); ?>)</h2>
                        <?php GreenOrbStatistics_Geography_Module::render_export_form( $data['from'], $data['to'] ); ?>
                    </div>
                    <table class="widefat striped greenorb-table greenorb-cs-sortable">
                        <thead>
                            <tr>
                                <th data-sort="none" class="greenorb-col-30">#</th>
                                <th data-sort="text">Country</th>
                                <th data-sort="number">Views</th>
                                <th data-sort="number">Unique Visitors</th>
                                <th data-sort="number">Views/Visitor</th>
                                <th data-sort="percent">% of Total</th>
                                <th data-sort="none" class="greenorb-th-share-25">Share</th>
                                <th data-sort="none"></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ( $data['countries'] as $i => $row ) :
                            $pct = $data['country_total_views'] > 0 ? round( $row->view_count / $data['country_total_views'] * 100, 1 ) : 0;
                            $bar = $data['country_max_views']   > 0 ? round( $row->view_count / $data['country_max_views']   * 100 ) : 0;
                            $vpv = (int) $row->unique_visitors > 0
                                ? number_format( (int) $row->view_count / (int) $row->unique_visitors, 1 )
                                : '—';
                        ?>
                        <tr>
                            <td><?php echo esc_html( $i + 1 ); ?></td>
                            <td>
                                <span class="greenorb-flag-lg"><?php echo esc_html( $row->flag ); ?></span>
                                <?php echo esc_html( GreenOrbStatistics_Geo_Detector::get_country_name( $row->country_code ?? '' ) ); ?>
                                <span class="greenorb-country-code">(<?php echo esc_html( $row->country_code ); ?>)</span>
                            </td>
                            <td><?php echo number_format( (int) $row->view_count ); ?></td>
                            <td><?php echo number_format( (int) $row->unique_visitors ); ?></td>
                            <td><?php echo esc_html( $vpv ); ?></td>
                            <td><?php echo esc_html( $pct ); ?>%</td>
                            <td>
                                <div class="greenorb-ref-bar-track">
                                    <div class="greenorb-country-bar-fill" style="--greenorb-bar-w:<?php echo esc_attr( $bar ); ?>%"></div>
                                </div>
                            </td>
                            <td><a href="<?php echo esc_url( $row->visits_url ); ?>" class="button button-small">Visits →</a></td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
                <?php break;

                case 'continents': ?>
                <?php if ( ! empty( $data['continents'] ) ) : ?>
                <div class="greenorb-panel">
                    <div class="greenorb-panel-header">
                        <h2>By Continent</h2>
                        <p class="greenorb-panel-desc">Continent-level traffic distribution for the selected period.</p>
                    </div>
                    <div class="greenorb-two-col">
                        <div class="greenorb-chart-col--continent">
                            <?php GreenOrbStatistics_Chart_Helper::render_canvas( 'greenorb-continent-chart', $data['cont_chart'], '280px' ); ?>
                        </div>
                        <div>
                            <table class="widefat striped greenorb-table greenorb-cs-sortable">
                                <thead>
                                    <tr>
                                        <th data-sort="text">Continent</th>
                                        <th data-sort="number" class="greenorb-td-center">Views</th>
                                        <th data-sort="number" class="greenorb-td-center">Visitors</th>
                                        <th data-sort="percent" class="greenorb-td-center">%</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ( $data['continents'] as $row ) :
                                    $pct = $data['cont_total'] > 0 ? round( $row->view_count / $data['cont_total'] * 100, 1 ) : 0;
                                    $bar = $data['cont_max']   > 0 ? round( $row->view_count / $data['cont_max']   * 100 ) : 0;
                                ?>
                                <tr>
                                    <td>
                                        <span class="greenorb-flag-md"><?php echo esc_html( $row->emoji ); ?></span>
                                        <?php echo esc_html( $row->continent ); ?>
                                        <div class="greenorb-continent-bar-track">
                                            <div class="greenorb-continent-bar-fill" style="--greenorb-cont-bar-w:<?php echo esc_attr( $bar ); ?>%"></div>
                                        </div>
                                    </td>
                                    <td class="greenorb-td-center--bold"><?php echo number_format( (int) $row->view_count ); ?></td>
                                    <td class="greenorb-td-center"><?php echo number_format( (int) $row->unique_visitors ); ?></td>
                                    <td class="greenorb-td-center-muted"><?php echo esc_html( $pct ); ?>%</td>
                                </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                <?php break;

                case 'cities': ?>
                <?php if ( ! empty( $data['cities'] ) ) : ?>
                <div class="greenorb-panel">
                    <div class="greenorb-panel-header">
                        <h2>Top Cities (<?php echo count( $data['cities'] ); ?>)</h2>
                        <?php if ( ! empty( $data['country_only'] ) ) : ?>
                        <p class="greenorb-empty">Country-only recording is switched on, so newer visits have no town. These cities come from earlier visits.</p>
                        <?php endif; ?>
                    </div>
                    <table class="widefat striped greenorb-table greenorb-cs-sortable">
                        <thead>
                            <tr>
                                <th data-sort="none" class="greenorb-col-30">#</th>
                                <th data-sort="text">City</th>
                                <th data-sort="text">Region</th>
                                <th data-sort="text">Country</th>
                                <th data-sort="number">Views</th>
                                <th data-sort="number">Unique Visitors</th>
                                <th data-sort="percent">% of Total</th>
                                <th data-sort="none" class="greenorb-th-share-20">Share</th>
                                <th data-sort="none"></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ( $data['cities'] as $i => $row ) :
                            $pct = $data['city_total'] > 0 ? round( $row->view_count / $data['city_total'] * 100, 1 ) : 0;
                            $bar = $data['city_max']   > 0 ? round( $row->view_count / $data['city_max']   * 100 ) : 0;
                        ?>
                        <tr>
                            <td><?php echo esc_html( $i + 1 ); ?></td>
                            <td><?php echo esc_html( $row->city_name ?? '—' ); ?></td>
                            <td><?php echo esc_html( $row->region_name ?? '—' ); ?></td>
                            <td>
                                <span class="greenorb-flag-md"><?php echo esc_html( $row->flag ); ?></span>
                                <?php echo esc_html( GreenOrbStatistics_Geo_Detector::get_country_name( $row->country_code ?? '' ) ?: '—' ); ?>
                            </td>
                            <td><?php echo number_format( (int) $row->view_count ); ?></td>
                            <td><?php echo number_format( (int) $row->unique_visitors ); ?></td>
                            <td><?php echo esc_html( $pct ); ?>%</td>
                            <td>
                                <div class="greenorb-ref-bar-track">
                                    <div class="greenorb-city-bar-fill" style="--greenorb-bar-w:<?php echo esc_attr( $bar ); ?>%"></div>
                                </div>
                            </td>
                            <?php if ( ! empty( $row->visits_url ) ) : ?>
                            <td><a href="<?php echo esc_url( $row->visits_url ); ?>" class="button button-small">Visits →</a></td>
                            <?php else : ?>
                            <td></td>
                            <?php endif; ?>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php elseif ( ! empty( $data['country_only'] ) ) : ?>
                <div class="greenorb-panel">
                    <p class="greenorb-empty">City detail is switched off — this site records visitors' country only (<a href="<?php echo esc_url( admin_url( 'admin.php?page=greenorb-settings#greenorb-tab-geography' ) ); ?>">Settings → Geography</a>).</p>
                </div>
                <?php elseif ( $data['has_city_db'] ) : ?>
                <div class="greenorb-panel">
                    <p class="greenorb-empty">No city-level data for this period. City data is recorded for visits made after the GeoLite2-City database was downloaded.</p>
                </div>
                <?php endif; ?>
                <?php break;

            endswitch;
            endforeach;
            if ( $greenorb_row['type'] !== 'full' ) : ?>
            </div>
            <?php endif;
        endforeach; ?>

    <?php endif; ?>

</div>
