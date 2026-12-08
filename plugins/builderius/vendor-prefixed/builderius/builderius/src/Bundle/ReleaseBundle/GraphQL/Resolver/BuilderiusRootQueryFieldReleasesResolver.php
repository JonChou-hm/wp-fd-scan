<?php

namespace Builderius\Bundle\ReleaseBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\ReleaseBundle\Factory\BuilderiusReleaseFromPostFactory;
use Builderius\Bundle\ReleaseBundle\Registration\BulderiusReleasePostType;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

class BuilderiusRootQueryFieldReleasesResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'releases';
    protected array $typeNames = ['BuilderiusRootQuery'];

    public function __construct(
        private \WP_Query $wpQuery,
        private BuilderiusReleaseFromPostFactory $releaseFromPostFactory
    ) {
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $queryArgs = [
            'post_type' => BulderiusReleasePostType::POST_TYPE,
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
            $releases[] = $this->releaseFromPostFactory->createRelease($post);
        }

        return $releases;
    }
}