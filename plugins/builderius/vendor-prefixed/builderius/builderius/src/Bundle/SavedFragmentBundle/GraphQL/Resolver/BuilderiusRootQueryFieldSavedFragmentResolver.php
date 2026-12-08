<?php

namespace Builderius\Bundle\SavedFragmentBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\SavedFragmentBundle\Factory\BuilderiusSavedFragmentFromPostFactory;
use Builderius\Bundle\SavedFragmentBundle\Model\BuilderiusSavedFragment;
use Builderius\Bundle\SavedFragmentBundle\Registration\BuilderiusSavedFragmentPostType;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

class BuilderiusRootQueryFieldSavedFragmentResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'saved_fragment';
    protected array $typeNames = ['BuilderiusRootQuery'];

    public function __construct(private \WP_Query $wpQuery)
    {
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $posts = $this->wpQuery->query([
            'p' => $args[BuilderiusSavedFragment::ID_FIELD],
            'post_type' => BuilderiusSavedFragmentPostType::POST_TYPE,
            'posts_per_page' => 1,
            'no_found_rows' => true,
            'post_status' => get_post_stati(),
        ]);
        if (empty($posts)) {
            throw new \Exception('There is no Builderius Saved Fragment with provided ID', 400);
        }
        $post = reset($posts);

        return BuilderiusSavedFragmentFromPostFactory::createSavedFragment($post);
    }
}