<?php

namespace Builderius\Bundle\ModuleBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\ModuleBundle\Registration\BuilderiusSavedCompositeModulePostType;
use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTechnologyTaxonomy;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

class BuilderiusRootMutationFieldDeleteAllSavedCompositeModulesResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'deleteAllSavedCompositeModules';
    protected array $typeNames = ['BuilderiusRootMutation'];

    public function __construct(
        protected EventDispatcherInterface $eventDispatcher,
        protected \WP_Query $wpQuery
    ) {
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $queryArgs = [
            'post_type' => BuilderiusSavedCompositeModulePostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
        ];
        if (isset($args['technology'])) {
            $queryArgs['tax_query'][] = [
                'taxonomy' => BuilderiusTemplateTechnologyTaxonomy::NAME,
                'field' => 'slug',
                'include_children' => false,
                'terms' => [$args['technology']]
            ];
        }
        $posts = $this->wpQuery->query($queryArgs);
        foreach ($posts as $postToBeDeleted) {
            $this->eventDispatcher->dispatch(
                new PostContainingEvent($postToBeDeleted),
                'builderius_saved_composite_module_before_delete'
            );

            $id = $postToBeDeleted->ID;
            // wp_delete_post() returns WP_Post|false|null, never a WP_Error, so
            // the old instanceof check was unreachable and a false return
            // reached PostContainingEvent's non-nullable \WP_Post as a
            // TypeError. Worse here than elsewhere: this runs in a loop, so one
            // failure abandoned the rest of the batch part-deleted. Dispatch the
            // post we already hold.
            $deletedPost = wp_delete_post($id, true);
            if (!$deletedPost) {
                throw new \Exception(sprintf('Failed to delete composite module %d.', $id), 400);
            }

            $this->eventDispatcher->dispatch(
                new PostContainingEvent($postToBeDeleted),
                'builderius_saved_composite_module_deleted'
            );
        }

        return new \ArrayObject(['result' => true, 'message' => 'All Composite Modules were deleted successfully.']);
    }
}