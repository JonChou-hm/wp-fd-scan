<?php

namespace Builderius\Bundle\SavedFragmentBundle\GraphQL\Resolver;

use Builderius\Bundle\CategoryBundle\Factory\BuilderiusCategoryFromTermFactory;
use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\SavedFragmentBundle\Registration\BuilderiusSavedFragmentCategoryTaxonomy;
use Builderius\Bundle\TemplateBundle\Event\ObjectContainingEvent;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

class BuilderiusRootMutationFieldDeleteSavedFragmentCategoryResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'deleteCategory';
    protected array $typeNames = ['BuilderiusRootMutation'];

    public function __construct(
        private EventDispatcherInterface $eventDispatcher
    ) {
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        // `id`, not `input.id`. The schema declares deleteCategory(id: Int!) and
        // has no `input` argument at all, so reading one here always yielded
        // null: get_term_by('term_id', 0) found nothing, isApplicable returned
        // false, and the mutation resolved to null with no error — reporting
        // success while deleting nothing. resolve() below always used $args['id'].
        $existingTerm = get_term_by(
            'term_id',
            (int)($args['id'] ?? 0),
            BuilderiusSavedFragmentCategoryTaxonomy::NAME
        );
        if (!$existingTerm) {
            return false;
        } else {
            return true;
        }
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $termToBeDeleted = get_term_by(
            'term_id',
            (int)$args['id'],
            BuilderiusSavedFragmentCategoryTaxonomy::NAME
        );
        if (!$termToBeDeleted) {
            throw new \Exception('Invalid Builderius Category ID.', 400);
        }
        $existingCategory = BuilderiusCategoryFromTermFactory::createCategory($termToBeDeleted);
        $existingCategory->setGroups(['saved_fragment']);
        $this->eventDispatcher->dispatch(
            new ObjectContainingEvent($existingCategory),
            'builderius_category_before_delete'
        );

        $deletedTerm = wp_delete_term(
            $termToBeDeleted->term_id,
            BuilderiusSavedFragmentCategoryTaxonomy::NAME
        );
        if ($deletedTerm instanceof \WP_Error) {
            throw new \Exception($deletedTerm->get_error_message(), 400);
        }

        return new \ArrayObject(['result' => true, 'message' => 'Category was deleted successfully.']);
    }
}