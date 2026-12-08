<?php

namespace Builderius\Bundle\StarterBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\StarterBundle\Factory\BuilderiusStarterFromPostFactory;
use Builderius\Bundle\StarterBundle\Registration\BulderiusStarterPostType;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

class BuilderiusRootQueryFieldStartersResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'starters';
    protected array $typeNames = ['BuilderiusRootQuery'];

    public function __construct(
        private \WP_Query $wpQuery
    ) {
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $queryArgs = [
            'post_type' => BulderiusStarterPostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
        ];
        if (isset($args['status'])) {
            $queryArgs['post_status'] = $args['status'] === 'publish' ? ['publish', 'future'] : $args['status'];
        }
        $posts = $this->wpQuery->query($queryArgs);
        $releases = [];
        foreach ($posts as $post) {
            $releases[] = BuilderiusStarterFromPostFactory::createStarter($post);
        }

        return $releases;
    }
}