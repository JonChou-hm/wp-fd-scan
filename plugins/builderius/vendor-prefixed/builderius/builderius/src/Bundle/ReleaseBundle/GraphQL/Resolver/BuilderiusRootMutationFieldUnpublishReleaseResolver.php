<?php

namespace Builderius\Bundle\ReleaseBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\ReleaseBundle\Factory\BuilderiusReleaseFromPostFactory;
use Builderius\Bundle\ReleaseBundle\Registration\BulderiusReleasePostType;
use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Exception;
use WP_Error;

class BuilderiusRootMutationFieldUnpublishReleaseResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'unpublishRelease';
    protected array $typeNames = ['BuilderiusRootMutation'];

    public function __construct(
        private BuilderiusReleaseFromPostFactory $releaseFromPostFactory,
        private EventDispatcherInterface $eventDispatcher
    ) {
    }

    /**
     * @throws Exception
     */
    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): array
    {
        return $this->process($args);
    }

    /**
     * @throws Exception
     */
    public function process($args): array
    {
        $postToBeUnPublished = get_post((int)$args['id']);
        if (empty($postToBeUnPublished) || empty($postToBeUnPublished->ID) ||
            BulderiusReleasePostType::POST_TYPE !== $postToBeUnPublished->post_type) {
            throw new Exception('Invalid Release ID.', 400);
        }
        if ($postToBeUnPublished->post_status == 'draft') {
            throw new Exception('Release is not published', 400);
        }
        $this->eventDispatcher->dispatch(
            new PostContainingEvent($postToBeUnPublished),
            'builderius_release_before_unpublish'
        );
        $this->eventDispatcher->dispatch(
            new PostContainingEvent($postToBeUnPublished),
            'builderius_deliverable_before_unpublish'
        );

        $postToBeUnPublished->post_status = 'draft';
        $unpublishedPostId = wp_update_post($postToBeUnPublished);
        if ($unpublishedPostId instanceof WP_Error) {
            throw new Exception($unpublishedPostId->get_error_message(), 400);
        }

        $unPublishedPost = get_post((int)$unpublishedPostId);
        $this->eventDispatcher->dispatch(
            new PostContainingEvent($unPublishedPost),
            'builderius_release_unpublished'
        );
        $this->eventDispatcher->dispatch(
            new PostContainingEvent($unPublishedPost),
            'builderius_deliverable_unpublished'
        );

        $release = $this->releaseFromPostFactory->createRelease($unPublishedPost);

        return ['release' => $release];
    }
}