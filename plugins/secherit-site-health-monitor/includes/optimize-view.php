<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/**
 * Optimize page. Shared by Free (audit + Premium preview) and Premium (one-click actions).
 *
 * Expects: $sp (plugin instance), $stats (array with latency).
 */
( static function ( $sp, $latency ) {
    $can = method_exists( $sp, 'can_optimize' ) && $sp->can_optimize();
    $items = Secherit_SitePilot_Optimizer::items( $latency );
    $open = Secherit_SitePilot_Optimizer::open_items( $latency );
    $auto = array_filter( $open, static function ( $i ) { return 'advice' !== $i['type']; } );
    $done = count( array_filter( $items, static function ( $i ) { return in_array( $i['status'], array( 'done', 'ok' ), true ); } ) );
    $groups = array(
        'speed' => array( __( 'Speed', 'secherit-site-health-monitor' ), 'dashicons-performance', __( 'Make pages load faster for your visitors.', 'secherit-site-health-monitor' ) ),
        'database' => array( __( 'Database', 'secherit-site-health-monitor' ), 'dashicons-database', __( 'Remove clutter that slows down every page view.', 'secherit-site-health-monitor' ) ),
        'security' => array( __( 'Security', 'secherit-site-health-monitor' ), 'dashicons-lock', __( 'Close common doors that hackers use.', 'secherit-site-health-monitor' ) ),
    );
    $impact = array( 'high' => __( 'High impact', 'secherit-site-health-monitor' ), 'medium' => __( 'Medium impact', 'secherit-site-health-monitor' ), 'low' => __( 'Small gain', 'secherit-site-health-monitor' ) );
    $upgrade = Secherit_SitePilot::UPGRADE_URL . ( false === strpos( Secherit_SitePilot::UPGRADE_URL, '?' ) ? '?' : '&' ) . 'utm_source=plugin&utm_medium=optimize&utm_campaign=free';
    $form = static function ( $op, $label, $class = 'sp-btn sp-btn--primary sp-btn--small', $confirm = '' ) {
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="sp-opt__form"' . ( $confirm ? ' onsubmit="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ');"' : '' ) . '>';
        echo '<input type="hidden" name="action" value="sitepilot_optimize"><input type="hidden" name="op" value="' . esc_attr( $op ) . '">';
        wp_nonce_field( 'sitepilot_optimize' );
        echo '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
    };
    $message = get_transient( 'sitepilot_optimize_notice_' . get_current_user_id() );
    if ( $message ) { delete_transient( 'sitepilot_optimize_notice_' . get_current_user_id() ); }
    ?>
    <section class="sp-page-heading"><div><span class="sp-kicker"><?php esc_html_e( 'PERFORMANCE & SECURITY', 'secherit-site-health-monitor' ); ?></span><h1><?php esc_html_e( 'Optimize your website', 'secherit-site-health-monitor' ); ?></h1><p><?php esc_html_e( 'Every improvement is explained before anything changes. Settings can be undone at any time.', 'secherit-site-health-monitor' ); ?></p></div></section>
    <?php if ( $message ) : ?><div class="sp-alert" role="status"><?php echo esc_html( $message ); ?></div><?php endif; ?>
    <section class="sp-opt-hero">
        <div class="sp-opt-hero__score"><strong><?php echo (int) $done; ?>/<?php echo (int) count( $items ); ?></strong><span><?php esc_html_e( 'optimized', 'secherit-site-health-monitor' ); ?></span></div>
        <div class="sp-opt-hero__text">
            <?php if ( $open ) : ?>
                <h2><?php echo esc_html( sprintf( /* translators: %s, %d and numbered placeholders are counts, sizes or milliseconds. */ _n( 'We found %d way to make your website faster and safer', 'We found %d ways to make your website faster and safer', count( $open ), 'secherit-site-health-monitor' ), count( $open ) ) ); ?></h2>
                <p><?php echo $can ? esc_html__( 'Click Optimize everything and we take care of it. Nothing is changed without showing you what it does first.', 'secherit-site-health-monitor' ) : esc_html__( 'With Premium, one click applies every safe improvement for you. No code, no technical knowledge needed.', 'secherit-site-health-monitor' ); ?></p>
            <?php else : ?>
                <h2><?php esc_html_e( 'Your website is fully optimized', 'secherit-site-health-monitor' ); ?></h2>
                <p><?php esc_html_e( 'Nothing left to improve right now. We check again every time you open this page.', 'secherit-site-health-monitor' ); ?></p>
            <?php endif; ?>
            <?php if ( null !== $latency ) : ?><p class="sp-opt-hero__metric"><?php echo esc_html( sprintf( /* translators: %s, %d and numbered placeholders are counts, sizes or milliseconds. */ __( 'Average server response: %d ms', 'secherit-site-health-monitor' ), (int) $latency ) ); ?> · <?php echo $latency > 800 ? esc_html__( 'slow, aim for under 600 ms', 'secherit-site-health-monitor' ) : ( $latency > 600 ? esc_html__( 'acceptable', 'secherit-site-health-monitor' ) : esc_html__( 'fast', 'secherit-site-health-monitor' ) ); ?></p><?php endif; ?>
        </div>
        <div class="sp-opt-hero__action">
            <?php if ( $can && $auto ) : $form( 'all', __( 'Optimize everything', 'secherit-site-health-monitor' ), 'sp-btn sp-btn--primary', __( 'Apply all improvements now? Cleanups permanently delete revisions, spam and old trash. Settings can be undone.', 'secherit-site-health-monitor' ) );
            elseif ( ! $can && $auto ) : ?><a class="sp-btn sp-btn--primary" href="<?php echo esc_url( $upgrade ); ?>"><span class="dashicons dashicons-star-filled"></span> <?php esc_html_e( 'Optimize with Premium', 'secherit-site-health-monitor' ); ?></a><?php endif; ?>
        </div>
    </section>
    <?php foreach ( $groups as $group => $g ) : $rows = array_filter( $items, static function ( $i ) use ( $group ) { return $group === $i['group']; } ); if ( ! $rows ) { continue; } ?>
    <section class="sp-panel sp-opt-group">
        <div class="sp-panel__head"><div><h3><span class="dashicons <?php echo esc_attr( $g[1] ); ?>"></span> <?php echo esc_html( $g[0] ); ?></h3><p><?php echo esc_html( $g[2] ); ?></p></div></div>
        <?php foreach ( $rows as $i ) : $todo = 'todo' === $i['status'] && ( ! isset( $i['count'] ) || $i['count'] > 0 ); ?>
        <div class="sp-opt <?php echo $todo ? 'is-todo' : 'is-done'; ?>">
            <span class="sp-opt__icon"><span class="dashicons <?php echo $todo ? 'dashicons-lightbulb' : 'dashicons-yes'; ?>"></span></span>
            <div class="sp-opt__body">
                <div class="sp-opt__title"><strong><?php echo esc_html( $i['title'] ); ?></strong>
                    <?php if ( $todo ) : ?><span class="sp-opt__badge sp-opt__badge--<?php echo esc_attr( $i['impact'] ); ?>"><?php echo esc_html( $impact[ $i['impact'] ] ); ?></span><?php else : ?><span class="sp-opt__badge sp-opt__badge--done"><?php echo 'done' === $i['status'] ? esc_html__( 'Optimized', 'secherit-site-health-monitor' ) : esc_html__( 'All good', 'secherit-site-health-monitor' ); ?></span><?php endif; ?>
                </div>
                <p class="sp-opt__found"><?php echo esc_html( $i['found'] ); ?></p>
                <?php if ( $todo || 'done' === $i['status'] ) : ?>
                <p class="sp-opt__does"><span><?php echo 'advice' === $i['type'] ? esc_html__( 'Recommended:', 'secherit-site-health-monitor' ) : esc_html__( 'What Optimize does:', 'secherit-site-health-monitor' ); ?></span> <?php echo esc_html( $i['does'] ); ?></p>
                <p class="sp-opt__note"><?php
                    if ( 'toggle' === $i['type'] ) { esc_html_e( 'Safe: you can undo this with one click.', 'secherit-site-health-monitor' ); }
                    elseif ( 'tables' === $i['id'] ) { esc_html_e( 'Safe maintenance. Nothing is deleted. Runs at most once a month.', 'secherit-site-health-monitor' ); }
                    elseif ( 'cleanup' === $i['type'] ) { esc_html_e( 'One-time cleanup. Deleted items cannot be restored, so make sure you have a recent backup.', 'secherit-site-health-monitor' ); }
                    else { esc_html_e( 'Needs a decision from you, so we never do this automatically.', 'secherit-site-health-monitor' ); }
                ?></p>
                <?php endif; ?>
            </div>
            <div class="sp-opt__action">
                <?php if ( 'advice' === $i['type'] && $todo && ! empty( $i['url'] ) ) : ?>
                    <a class="sp-btn sp-btn--outline sp-btn--small" href="<?php echo esc_url( $i['url'] ); ?>"><?php echo esc_html( $i['label'] ); ?></a>
                <?php elseif ( $todo && $can ) :
                    $form( $i['id'], __( 'Optimize', 'secherit-site-health-monitor' ), 'sp-btn sp-btn--primary sp-btn--small', 'cleanup' === $i['type'] && 'tables' !== $i['id'] ? __( 'This permanently deletes the items described. Continue?', 'secherit-site-health-monitor' ) : '' );
                elseif ( $todo ) : ?>
                    <a class="sp-btn sp-btn--outline sp-btn--small" href="<?php echo esc_url( $upgrade ); ?>"><span class="dashicons dashicons-lock"></span> <?php esc_html_e( 'Premium', 'secherit-site-health-monitor' ); ?></a>
                <?php elseif ( 'done' === $i['status'] && 'toggle' === $i['type'] && $can ) :
                    $form( 'undo_' . $i['id'], __( 'Undo', 'secherit-site-health-monitor' ), 'sp-btn sp-btn--subtle sp-btn--small' );
                endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </section>
    <?php endforeach; ?>
    <p class="sp-subdued"><?php esc_html_e( 'After optimizing, run checks again from the Overview to measure the new response time.', 'secherit-site-health-monitor' ); ?></p>
    <?php
} )( $sp, $stats['latency'] ?? null );
