<?php

namespace Builderius\Bundle\TemplateBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

class BuilderiusRootMutationFieldDeleteTemplateResolver  implements GraphQLFieldResolverInterface
{
    public function __construct(
        private EventDispatcherInterface $eventDispatcher
    ) {
    }

    public function getTypeNames(): array
    {
        return ['BuilderiusRootMutation'];
    }

    public function getSortOrder(): int
    {
        return 10;
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        return true;
    }

    public function getFieldName(): string
    {
        return 'deleteTemplate';
    }

    /**
     * @throws \Exception
     */
    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): \ArrayObject
    {
        $postToBeDeleted = BuilderiusTemplatePostType::requireTemplatePost($args['id'] ?? null);
        $this->eventDispatcher->dispatch(
            new PostContainingEvent($postToBeDeleted),
            'builderius_template_before_delete'
        );

        $id = $postToBeDeleted->ID;
        // PERMANENT deletion (not trash). The before_delete_post cascade decides
        // the fate of the VCS graph: entities referenced by commit groups are
        // DETACHED (identity stashed on the groups, branches/commits kept) and
        // remain restorable via checkout; unreferenced ones are fully destroyed.
        $deletedPost = wp_delete_post($id, true);
        if (!$deletedPost) {
            throw new \Exception('Failed to delete template.', 400);
        }

        $this->eventDispatcher->dispatch(
            new PostContainingEvent($postToBeDeleted),
            'builderius_template_deleted'
        );

        return new \ArrayObject(['result' => true, 'message' => 'Template was deleted successfully.']);
    }
}