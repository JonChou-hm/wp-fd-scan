<?php

namespace Builderius\Bundle\ReleaseBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\ReleaseBundle\Registration\BulderiusReleasePostType;
use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

class BuilderiusRootMutationFieldDeleteReleaseResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'deleteRelease';
    protected array $typeNames = ['BuilderiusRootMutation'];

    public function __construct(
        protected EventDispatcherInterface $eventDispatcher
    ) {
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): array
    {
        return $this->process($args);
    }

    public function process(array $args): array
    {
        $postToBeDeleted = get_post((int)$args['id']);
        if (empty($postToBeDeleted) || empty($postToBeDeleted->ID) ||
            BulderiusReleasePostType::POST_TYPE !== $postToBeDeleted->post_type) {
            throw new \Exception('Invalid Release ID.', 400);
        }
        if (in_array($postToBeDeleted->post_status, ['publish', 'future'])) {
            throw new \Exception('Published release can\'t be deleted', 400);
        }
        $this->eventDispatcher->dispatch(
            new PostContainingEvent($postToBeDeleted),
            'builderius_release_before_delete'
        );
        $this->eventDispatcher->dispatch(
            new PostContainingEvent($postToBeDeleted),
            'builderius_deliverable_before_delete'
        );

        $id = $postToBeDeleted->ID;
        // wp_delete_post() returns WP_Post|false|null, never a WP_Error, so the
        // old instanceof check could not fire and a false return reached
        // PostContainingEvent's non-nullable \WP_Post as a TypeError — with the
        // row already deleted. Dispatch the post we already hold.
        $deletedPost = wp_delete_post($id, true);
        if (!$deletedPost) {
            throw new \Exception('Failed to delete release.', 400);
        }

        $this->eventDispatcher->dispatch(
            new PostContainingEvent($postToBeDeleted),
            'builderius_release_deleted'
        );
        $this->eventDispatcher->dispatch(
            new PostContainingEvent($postToBeDeleted),
            'builderius_deliverable_deleted'
        );

        return ['result' => true, 'message' => 'Release was deleted successfully.'];
    }
}