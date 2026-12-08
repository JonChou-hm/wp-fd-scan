<?php

namespace Builderius\Bundle\ModuleBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\ModuleBundle\Registration\BuilderiusSavedCompositeModulePostType;
use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

class BuilderiusRootMutationFieldDeleteSavedCompositeModuleResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'deleteSavedCompositeModule';
    protected array $typeNames = ['BuilderiusRootMutation'];

    public function __construct(
        protected EventDispatcherInterface $eventDispatcher
    ) {
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $postToBeDeleted = get_post((int)$args['id']);
        if (empty($postToBeDeleted) || empty($postToBeDeleted->ID) ||
            BuilderiusSavedCompositeModulePostType::POST_TYPE !== $postToBeDeleted->post_type) {
            throw new \Exception('Invalid Builderius Composite Module ID.', 400);
        }
        $this->eventDispatcher->dispatch(
            new PostContainingEvent($postToBeDeleted),
            'builderius_saved_composite_module_before_delete'
        );

        $id = $postToBeDeleted->ID;
        // wp_delete_post() returns WP_Post|false|null, never a WP_Error, so the
        // old instanceof check was unreachable and a false return reached
        // PostContainingEvent's non-nullable \WP_Post as a TypeError, after the
        // row had already gone. Dispatch the post we already hold.
        $deletedPost = wp_delete_post($id, true);
        if (!$deletedPost) {
            throw new \Exception('Failed to delete composite module.', 400);
        }

        $this->eventDispatcher->dispatch(
            new PostContainingEvent($postToBeDeleted),
            'builderius_saved_composite_module_deleted'
        );

        return new \ArrayObject(['result' => true, 'message' => 'Composite Module was deleted successfully.']);
    }
}