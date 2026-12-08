<?php

namespace Builderius\Bundle\SavedFragmentBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\SavedFragmentBundle\Registration\BuilderiusSavedFragmentPostType;
use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

class BuilderiusRootMutationFieldDeleteSavedFragmentResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'deleteSavedFragment';
    protected array $typeNames = ['BuilderiusRootMutation'];

    public function __construct(
        private EventDispatcherInterface $eventDispatcher
    ) {
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $postToBeDeleted = get_post((int)$args['id']);
        if (empty($postToBeDeleted) || empty($postToBeDeleted->ID) ||
            BuilderiusSavedFragmentPostType::POST_TYPE !== $postToBeDeleted->post_type) {
            throw new \Exception('Invalid Builderius Saved Fragment ID.', 400);
        }
        $this->eventDispatcher->dispatch(
            new PostContainingEvent($postToBeDeleted),
            'builderius_saved_fragment_before_delete'
        );

        $id = $postToBeDeleted->ID;
        // wp_delete_post() returns WP_Post|false|null and NEVER a WP_Error, so
        // an `instanceof WP_Error` check is unreachable and a false return used
        // to reach PostContainingEvent's non-nullable \WP_Post parameter as a
        // TypeError — after the row was already gone, leaving an orphan the
        // caller was told had failed to delete. Dispatch the post we already
        // hold rather than the return value.
        $deletedPost = wp_delete_post($id, true);
        if (!$deletedPost) {
            throw new \Exception('Failed to delete saved fragment.', 400);
        }

        $this->eventDispatcher->dispatch(
            new PostContainingEvent($postToBeDeleted),
            'builderius_saved_fragment_deleted'
        );

        return new \ArrayObject(['result' => true, 'message' => 'Saved Fragment was deleted successfully.']);
    }
}