<?php

namespace Builderius\Bundle\TemplateBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Bundle\TemplateBundle\Factory\BuilderiusTemplateFromPostFactory;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateInterface;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\VCSBundle\Model\AbstractBuilderiusVCSOwner;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Exception;
use WP_Query;

class BuilderiusRootQueryFieldTemplateResolver implements GraphQLFieldResolverInterface
{
    public function __construct(
        private WP_Query $wpQuery,
        private BuilderiusTemplateFromPostFactory $templateFromPostFactory
    ) {
    }

    public function getTypeNames(): array
    {
        return ['BuilderiusRootQuery'];
    }

    public function getFieldName(): string
    {
        return 'template';
    }

    public function getSortOrder(): int
    {
        return 10;
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        return true;
    }

    /**
     * @throws Exception
     */
    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): BuilderiusTemplateInterface
    {
        $posts = $this->wpQuery->query([
            'p' => $args[AbstractBuilderiusVCSOwner::ID_FIELD],
            'post_type' => BuilderiusTemplatePostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => 1,
            'no_found_rows' => true,
        ]);
        if (empty($posts)) {
            throw new Exception('There is no Builderius Template with provided ID', 400);
        }
        $post = reset($posts);

        return $this->templateFromPostFactory->createTemplate($post);
    }
}