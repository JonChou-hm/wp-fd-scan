<?php
/**
 * Post Preview Link
 *
 * Adds a Jetpack Social Preview link to the WordPress post editor.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Admin;

use JetpackSocialPostCustomizer\Contracts\HookableInterface;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Post Preview Link.
 */
final class PostPreviewLink implements HookableInterface {

    private const CAPABILITY = 'manage_options';

    public function register(): void {
        add_action(
            'post_submitbox_misc_actions',
            array( $this, 'renderLink' )
        );
    }

    /**
     * @param WP_Post $post Current post.
     * @return void
     */
    public function renderLink( WP_Post $post ): void {
        if ( ! current_user_can( self::CAPABILITY ) || $post->ID < 1 ) {
            return;
        }

        $previewUrl = add_query_arg(
            array(
                'page' => 'jspc-preview',
                'post' => $post->ID,
            ),
            admin_url( 'admin.php' )
        );
        ?>
        <div class="misc-pub-section jspc-post-preview">
            <a
                class="button button-secondary"
                href="<?php echo esc_url( $previewUrl ); ?>"
            >
                <?php
                esc_html_e(
                    'Generate Preview',
                    'social-post-customizer-for-jetpack-social'
                );
                ?>
            </a>
        </div>
        <?php
    }
}
