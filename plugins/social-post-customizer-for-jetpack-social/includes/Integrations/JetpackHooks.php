<?php
/**
 * Jetpack Hooks
 *
 * Registers Jetpack Social integration hooks.
 *
 * @package JetpackSocialPostCustomizer
 * @since 3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Integrations;

defined('ABSPATH') || exit;

/**
 * Jetpack integration hooks.
 */
final class JetpackHooks
{
    /**
     * Jetpack availability detector.
     *
     * @var JetpackDetector
     */
    private JetpackDetector $detector;

    /**
     * Jetpack adapter.
     *
     * @var JetpackAdapter
     */
    private JetpackAdapter $adapter;

    /**
     * Constructor.
     *
     * @param JetpackDetector $detector Jetpack detector.
     * @param JetpackAdapter  $adapter  Jetpack adapter.
     */
    public function __construct(
        JetpackDetector $detector,
        JetpackAdapter $adapter
    ) {
        $this->detector = $detector;
        $this->adapter  = $adapter;
    }

    /**
     * Register Jetpack integration hooks.
     *
     * The message must be changed during Jetpack's Publicize save-meta
     * phase, before Jetpack processes the post for sharing.
     *
     * @return void
     */
    public function register(): void
    {
        do_action('jspc_register_jetpack_hooks', $this);

        add_action(
            'publicize_save_meta',
            [$this, 'updateMessage'],
            99,
            4
        );

        // Gutenberg/REST assigns taxonomy terms after the initial post insert.
        // Rebuild only after the REST controller has finished assigning terms.
        add_action(
            'rest_after_insert_post',
            [$this, 'afterRestInsert'],
            99,
            3
        );

        /*
         * publicize_save_meta remains the final pre-share synchronization.
         * rest_after_insert_post is an earlier, post-taxonomy synchronization
         * for the block editor, not a replacement for Jetpack's share hook.
         */
    }

    /**
     * Legacy compatibility placeholder.
     *
     * @param string $message Existing message.
     *
     * @return string
     */
    public function filterMessage(string $message): string
    {
        return $message;
    }


    /**
     * Synchronize the message after the REST API has assigned post terms.
     *
     * @param \WP_Post         $post     Inserted or updated post.
     * @param \WP_REST_Request $request  REST request.
     * @param bool             $creating Whether the post is being created.
     * @return void
     */
    public function afterRestInsert($post, $request, bool $creating): void
    {
        unset($request, $creating);

        if (!$post instanceof \WP_Post || 'post' !== $post->post_type) {
            return;
        }

        if (!in_array($post->post_status, ['publish', 'future'], true)) {
            return;
        }

        if (!$this->detector->isCompatible()) {
            return;
        }

        $this->adapter->updateMessage((int) $post->ID, 'rest_after_insert_post');
    }

    /**
     * Update the Jetpack Social message during Publicize's save-meta phase.
     *
     * Jetpack documents publicize_save_meta as firing immediately before
     * Publicize processes the post, after its post metadata has been written.
     *
     * @param bool        $submitPost  Whether the post should be publicized.
     * @param int         $postId      Post ID.
     * @param string      $serviceName Service name.
     * @param mixed       $connection  Connection data.
     *
     * @return void
     */
    public function updateMessage(
        bool $submitPost,
        int $postId,
        string $serviceName,
        $connection
    ): void {
        unset($connection);

        if (!$submitPost) {
            return;
        }

        // This plugin customizes Facebook posts only.
        if ('facebook' !== $serviceName) {
            return;
        }

        if (!$this->detector->isCompatible()) {
            return;
        }

        $this->adapter->updateMessage($postId, 'publicize_save_meta_' . $serviceName);
    }
}
