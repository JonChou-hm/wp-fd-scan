<?php

namespace Builderius\Bundle\StarterBundle\GraphQL\Resolver;

use Builderius\Bundle\DeliverableBundle\Model\AbstractBuilderiusDeliverable;
use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\StarterBundle\Factory\BuilderiusStarterFromPostFactory;
use Builderius\Bundle\StarterBundle\Model\BuilderiusStarterInterface;
use Builderius\Bundle\StarterBundle\Registration\BulderiusStarterPostType;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

class BuilderiusRootQueryFieldStarterResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'starter';
    protected array $typeNames = ['BuilderiusRootQuery'];

    public function __construct(
        private \WP_Query $wpQuery
    ) {
    }

    /**
     * @throws \Exception
     */
    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): ?BuilderiusStarterInterface
    {
        $posts = $this->wpQuery->query([
            'p' => $args[AbstractBuilderiusDeliverable::ID_FIELD],
            'post_type' => BulderiusStarterPostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
        ]);
        if (empty($posts)) {
            throw new \Exception('There is no Builderius Starter with provided ID', 400);
        }
        $post = reset($posts);

        return BuilderiusStarterFromPostFactory::createStarter($post);
    }
}