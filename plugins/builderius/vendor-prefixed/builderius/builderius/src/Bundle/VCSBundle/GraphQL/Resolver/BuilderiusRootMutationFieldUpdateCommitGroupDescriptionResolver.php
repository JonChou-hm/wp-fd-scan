<?php

namespace Builderius\Bundle\VCSBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusCommitPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusVCSTagTaxonomy;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Exception;
use WP_Query;

class BuilderiusRootMutationFieldUpdateCommitGroupDescriptionResolver implements GraphQLFieldResolverInterface
{
    public function __construct(
        private WP_Query $wpQuery,
        private BuilderiusRuntimeObjectCache $cache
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

    public function getFieldName(): string
    {
        return 'updateCommitGroupDescription';
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        return true;
    }

    /**
     * @throws Exception
     */
    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): array
    {
        $input = $args['input'];
        $tag = $input['tag'];
        $description = sanitize_text_field($input['description']);

        // The group title lives on the term itself: commits are SHARED between
        // groups (a group references every entity's current commit), so writing
        // the title into commit excerpts would leak it into other groups.
        $term = get_term_by('slug', $tag, BuilderiusVCSTagTaxonomy::NAME);
        if (!$term || is_wp_error($term)) {
            throw new Exception('No commit group found with the provided tag.', 400);
        }

        $updated = wp_update_term($term->term_id, BuilderiusVCSTagTaxonomy::NAME, [
            'description' => $description,
        ]);
        if (is_wp_error($updated)) {
            throw new Exception($updated->get_error_message(), 500);
        }

        return [
            'tag' => $tag,
            'description' => $description,
        ];
    }
}