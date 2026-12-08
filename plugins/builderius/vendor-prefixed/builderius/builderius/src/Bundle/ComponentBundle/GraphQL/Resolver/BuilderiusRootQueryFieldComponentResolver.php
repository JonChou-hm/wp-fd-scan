<?php

namespace Builderius\Bundle\ComponentBundle\GraphQL\Resolver;

use Builderius\Bundle\ComponentBundle\Factory\BuilderiusComponentFromPostFactory;
use Builderius\Bundle\ComponentBundle\Model\BuilderiusComponentInterface;
use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentPostType;
use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\VCSBundle\Model\AbstractBuilderiusVCSOwner;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Exception;

class BuilderiusRootQueryFieldComponentResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'component';
    protected array $typeNames = ['BuilderiusRootQuery'];

    public function __construct(
        private \WP_Query $wpQuery,
        private BuilderiusComponentFromPostFactory $componentFromPostFactory
    ) {
    }

    /**
     * @throws Exception
     */
    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): ?BuilderiusComponentInterface
    {
        $posts = $this->wpQuery->query([
            'p' => $args[AbstractBuilderiusVCSOwner::ID_FIELD],
            'post_type' => BuilderiusComponentPostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => 1,
            'no_found_rows' => true,
        ]);
        if (empty($posts)) {
            throw new Exception('There is no Builderius Component with provided ID', 400);
        }
        $post = reset($posts);

        return $this->componentFromPostFactory->createComponent($post);
    }
}