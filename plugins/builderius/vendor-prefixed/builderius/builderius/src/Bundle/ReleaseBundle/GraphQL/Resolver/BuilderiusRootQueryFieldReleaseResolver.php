<?php

namespace Builderius\Bundle\ReleaseBundle\GraphQL\Resolver;

use Builderius\Bundle\DeliverableBundle\Model\AbstractBuilderiusDeliverable;
use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\ReleaseBundle\Factory\BuilderiusReleaseFromPostFactory;
use Builderius\Bundle\ReleaseBundle\Model\BuilderiusReleaseInterface;
use Builderius\Bundle\ReleaseBundle\Registration\BulderiusReleasePostType;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Exception;
use WP_Query;

class BuilderiusRootQueryFieldReleaseResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'release';
    protected array $typeNames = ['BuilderiusRootQuery'];

    public function __construct(
        private WP_Query $wpQuery,
        private BuilderiusReleaseFromPostFactory $releaseFromPostFactory
    ) {
    }

    /**
     * @throws Exception
     */
    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): ?BuilderiusReleaseInterface
    {
        $posts = $this->wpQuery->query([
            'p' => $args[AbstractBuilderiusDeliverable::ID_FIELD],
            'post_type' => BulderiusReleasePostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
        ]);
        if (empty($posts)) {
            throw new Exception('There is no Builderius Release with provided ID', 400);
        }
        $post = reset($posts);

        return $this->releaseFromPostFactory->createRelease($post);
    }
}