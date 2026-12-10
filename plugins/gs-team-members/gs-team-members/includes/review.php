<?php
namespace GSTEAM;

/**
 * Protect direct access
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Asks for a WordPress.org review on the GS Team screens, once the plugin has
 * been in use for a while and has team members in it. Any answer hides it for good, for
 * every user on the site.
 */
class Review {

    const WAIT       = 7 * DAY_IN_SECONDS;
    const NONCE      = 'gs_team_review_prompt';
    const REVIEW_URL = 'https://wordpress.org/support/plugin/gs-team-members/reviews/#new-post';

    public function __construct() {
        add_action( 'admin_init', [ $this, 'start_timer' ] );
        add_action( 'wp_ajax_gs_team_review_prompt', [ $this, 'dismiss' ] );
    }

    public function start_timer() {
        if ( ! get_option( 'gsteam_active_time' ) ) add_option( 'gsteam_active_time', time() );
    }

    private function should_show() {

        if ( ! current_user_can( 'manage_options' ) || get_option( 'gsteam_review_dismiss' ) ) return false;

        $now = time();

        if ( $now - (int) get_option( 'gsteam_active_time', $now ) < self::WAIT ) return false;

        return ! empty( wp_count_posts( 'gs_team' )->publish );
    }

    /**
     * Called by Hooks::disable_admin_notices(), which clears every other notice on these screens.
     */
    public function render() {

        if ( ! $this->should_show() ) return;

        ?>
        <div class="notice inline gs-team-review">
            <div class="gs-team-review__text">
                <strong><?php esc_html_e( 'Enjoying GS Team Members?', 'gsteam' ); ?></strong>
                <span><?php esc_html_e( 'A quick rating on WordPress.org helps other people find the plugin and helps us keep improving it.', 'gsteam' ); ?></span>
            </div>
            <div class="gs-team-review__actions">
                <a class="button button-primary" href="<?php echo esc_url( self::REVIEW_URL ); ?>" target="_blank" rel="noopener noreferrer" data-review-dismiss><?php esc_html_e( 'Leave a Review', 'gsteam' ); ?></a>
                <button type="button" class="button-link" data-review-dismiss><?php esc_html_e( 'Maybe Later', 'gsteam' ); ?></button>
                <button type="button" class="button-link" data-review-dismiss><?php esc_html_e( 'Already Did', 'gsteam' ); ?></button>
            </div>
        </div>

        <style>
            .gs-team-review.notice { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px 24px; box-sizing: border-box; margin: 16px 20px 8px 0; padding: 12px 16px; background: #fff; border: 1px solid #d9dcf8; border-left: 4px solid #5e6be5; border-radius: 6px; }
            .gs-team-review__text { flex: 1 1 320px; font-size: 13px; line-height: 1.5; }
            .gs-team-review__text strong { display: block; font-size: 14px; }
            .gs-team-review__actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
            .gs-team-review .gs-team-review__actions .button,
            .gs-team-review .gs-team-review__actions .button-link { display: inline-flex; align-items: center; min-height: 36px; margin: 0; padding: 0 16px; border: 1px solid transparent; border-radius: 9px; font-size: 13px; font-weight: 600; line-height: 1; text-decoration: none; box-shadow: none; cursor: pointer; transition: color .15s ease, background .15s ease, border-color .15s ease; }
            .gs-team-review .gs-team-review__actions .button-primary { color: #fff; background: #5e6be5; border-color: #5e6be5; }
            .gs-team-review .gs-team-review__actions .button-primary:hover { color: #fff; background: #4b57d1; border-color: #4b57d1; }
            .gs-team-review .gs-team-review__actions .button-link { color: #50575e; background: #f6f7f7; border-color: #e5e5e5; }
            .gs-team-review .gs-team-review__actions .button-link:hover { color: #5e6be5; background: #f1f2fd; border-color: #d9dcf8; }
            .gs-team-review .gs-team-review__actions .button:focus,
            .gs-team-review .gs-team-review__actions .button-link:focus { box-shadow: none; outline: none; }
            .gs-team-review .gs-team-review__actions .button:focus-visible,
            .gs-team-review .gs-team-review__actions .button-link:focus-visible { outline: 2px solid #5e6be5; outline-offset: 2px; }
        </style>

        <script>
            document.querySelectorAll( '.gs-team-review [data-review-dismiss]' ).forEach( function( item ) {
                item.addEventListener( 'click', function() {
                    fetch( <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, {
                        method: 'POST',
                        credentials: 'same-origin',
                        keepalive: true,
                        body: new URLSearchParams( {
                            action: 'gs_team_review_prompt',
                            _ajax_nonce: <?php echo wp_json_encode( wp_create_nonce( self::NONCE ) ); ?>
                        } )
                    } );
                    item.closest( '.gs-team-review' ).remove();
                } );
            } );
        </script>
        <?php
    }

    public function dismiss() {

        check_ajax_referer( self::NONCE );

        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( null, 403 );

        update_option( 'gsteam_review_dismiss', 1 );

        wp_send_json_success();
    }

}
