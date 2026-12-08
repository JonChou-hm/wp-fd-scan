<?php

namespace Builderius\Bundle\ReleaseBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\ReleaseBundle\Factory\BuilderiusReleaseFromPostFactory;
use Builderius\Bundle\ReleaseBundle\Registration\BulderiusReleasePostType;
use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

class BuilderiusRootMutationFieldPublishReleaseResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'publishRelease';
    protected array $typeNames = ['BuilderiusRootMutation'];

    public function __construct(
        private \WP_Query $wpQuery,
        private BuilderiusReleaseFromPostFactory $releaseFromPostFactory,
        private EventDispatcherInterface $eventDispatcher,
        private BuilderiusRootMutationFieldUnpublishReleaseResolver $releaseUnpublishMutation
    ) {
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        return $this->process($args);
    }

    public function process(array $args): array
    {
        $postToBePublished = get_post((int)$args['id']);
        if (empty($postToBePublished) || empty($postToBePublished->ID) ||
            BulderiusReleasePostType::POST_TYPE !== $postToBePublished->post_type) {
            throw new \Exception('Invalid Release ID.', 400);
        }
        if (in_array($postToBePublished->post_status, ['publish', 'future'])) {
            throw new \Exception('Release is already published', 400);
        }

        // Skip WP's revision change-detection loop for the duration of the publish flow.
        // That loop calls normalize_whitespace($post->$field) for every key returned by
        // _wp_post_revision_fields (default: post_title, post_content, post_excerpt plus
        // 'footnotes' registered by WP core). Imported/legacy content can have post meta
        // (e.g. 'footnotes') stored as an array instead of a string, which fatals inside
        // trim(). Returning false tells WP to skip the comparison and always save a
        // revision — fine during publish.
        $skipRevisionCheck = static fn() => false;
        add_filter('wp_save_post_revision_check_for_changes', $skipRevisionCheck);

        try {
            $this->eventDispatcher->dispatch(
                new PostContainingEvent($postToBePublished),
                'builderius_release_before_publish'
            );
            $this->eventDispatcher->dispatch(
                new PostContainingEvent($postToBePublished),
                'builderius_deliverable_before_publish'
            );
            $publishedBeforePosts = $this->wpQuery->query([
                'post_type' => BulderiusReleasePostType::POST_TYPE,
                'post_status' => ['publish', 'future'],
                'posts_per_page' => -1,
                'no_found_rows' => true,
            ]);
            $postToBePublished->post_status = 'publish';
            $publishedPostId = wp_update_post($postToBePublished);
            if ($publishedPostId instanceof \WP_Error) {
                throw new \Exception($publishedPostId->get_error_message(), 400);
            }
            foreach ($publishedBeforePosts as $publishedBeforePost) {
                $this->releaseUnpublishMutation->process(['id' => $publishedBeforePost->ID]);
            }

            $publishedPost = get_post((int)$publishedPostId);
            $this->eventDispatcher->dispatch(
                new PostContainingEvent($publishedPost),
                'builderius_release_published'
            );
            $this->eventDispatcher->dispatch(
                new PostContainingEvent($publishedPost),
                'builderius_deliverable_published'
            );

            $release = $this->releaseFromPostFactory->createRelease($publishedPost);
        } finally {
            remove_filter('wp_save_post_revision_check_for_changes', $skipRevisionCheck);
        }

        return ['release' => $release];
    }
}