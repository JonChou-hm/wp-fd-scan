<?php
/**
 * Jetpack Adapter
 *
 * Adapter layer between JSPC and Jetpack Social.
 *
 * @package JetpackSocialPostCustomizer
 * @since 3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Integrations;

use JetpackSocialPostCustomizer\Services\MessageBuilder;
use JetpackSocialPostCustomizer\Services\Logger;

defined('ABSPATH') || exit;

/**
 * Jetpack Adapter.
 */
final class JetpackAdapter
{
    /**
     * Message builder.
     *
     * @var MessageBuilder
     */
    private MessageBuilder $builder;
    private ?Logger $logger;

    /**
     * Constructor.
     *
     * @param MessageBuilder $builder Message builder.
     */
    public function __construct(MessageBuilder $builder, ?Logger $logger = null)
    {
        $this->builder = $builder;
        $this->logger = $logger;
    }

    /**
     * Build a social message for a post.
     *
     * @param int $postId Post ID.
     *
     * @return string
     */
    public function buildMessage(int $postId): string
    {
        return $this->builder->build($postId);
    }

    /**
     * Build and persist the custom Facebook message for Jetpack Publicize.
     *
     * Jetpack Publicize uses the _wpas_mess post meta as the message
     * submitted instead of the post title. The write occurs from the
     * publicize_save_meta phase, immediately before Publicize processes
     * the post.
     *
     * @param int $postId Post ID.
     *
     * @return bool True when the message was saved or already matched.
     */
    public function updateMessage(int $postId, string $source = 'unknown'): bool
    {
        $message = $this->buildMessage($postId);
        $current = (string) get_post_meta($postId, '_wpas_mess', true);
        $generatedHashtags = $this->extractHashtags($message);
        $currentHashtags = $this->extractHashtags($current);

        $this->logger?->info('Jetpack message update attempt', array(
            'post_id' => $postId,
            'source' => sanitize_key(str_replace(':', '_', $source)),
            'generated_length' => strlen($message),
            'current_length' => strlen($current),
            'generated_hashtag_count' => count($generatedHashtags),
            'current_hashtag_count' => count($currentHashtags),
            'generated_hashtags' => $generatedHashtags,
            'current_hashtags' => $currentHashtags,
            'current_matches_generated' => $current === $message,
        ));

        if ('' === trim($message)) {
            $this->logger?->error('Jetpack message empty', array('post_id' => $postId));
            return false;
        }

        if ($current === $message) {
            $this->logger?->info('Jetpack message unchanged', array(
                'post_id' => $postId,
                'source' => sanitize_key(str_replace(':', '_', $source)),
                'message_length' => strlen($message),
                'hashtag_count' => count($generatedHashtags),
                'hashtags' => $generatedHashtags,
            ));
            return true;
        }

        $updated = false !== update_post_meta(
            $postId,
            '_wpas_mess',
            wp_slash($message)
        );
        $saved = (string) get_post_meta($postId, '_wpas_mess', true);
        $verified = $saved === $message;
        $this->logger?->log($updated && $verified ? 'info' : 'error', $updated && $verified ? 'Jetpack message saved and verified' : 'Jetpack message save verification failed', array(
            'post_id' => $postId,
            'source' => sanitize_key(str_replace(':', '_', $source)),
            'updated' => $updated,
            'saved_matches_generated' => $verified,
            'generated_length' => strlen($message),
            'saved_length' => strlen($saved),
            'generated_hashtag_count' => count($generatedHashtags),
            'saved_hashtag_count' => count($this->extractHashtags($saved)),
            'generated_hashtags' => $generatedHashtags,
            'saved_hashtags' => $this->extractHashtags($saved),
        ));
        return $updated && $verified;
    }


    /**
     * Extract hashtag tokens without storing the full social message in logs.
     *
     * @param string $message Social message.
     * @return array<int, string>
     */
    private function extractHashtags(string $message): array
    {
        preg_match_all('/(?<![\p{L}\p{N}_])#[^\s#]+/u', $message, $matches);
        return isset($matches[0]) ? array_values(array_unique($matches[0])) : array();
    }

    /**
     * Determine whether Jetpack is available.
     *
     * @return bool
     */
    public function available(): bool
    {
        return class_exists(
            '\Automattic\Jetpack\Connection\Manager'
        );
    }

    /**
     * Return current integration version.
     *
     * @return string
     */
    public function version(): string
    {
        if (defined('JETPACK__VERSION')) {
            return (string) JETPACK__VERSION;
        }

        return '';
    }

    /**
     * Determine whether integration is enabled.
     *
     * @return bool
     */
    public function enabled(): bool
    {
        return $this->available();
    }
}
