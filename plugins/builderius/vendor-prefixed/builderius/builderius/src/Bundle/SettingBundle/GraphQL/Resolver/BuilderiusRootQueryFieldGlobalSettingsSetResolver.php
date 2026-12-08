<?php

namespace Builderius\Bundle\SettingBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\SettingBundle\Factory\BuilderiusGlobalSettingsSetFromPostFactory;
use Builderius\Bundle\SettingBundle\Model\BuilderiusGlobalSettingsSetInterface;
use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;
use Builderius\Bundle\VCSBundle\Model\AbstractBuilderiusVCSOwner;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Exception;

class BuilderiusRootQueryFieldGlobalSettingsSetResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'global_settings_set';
    protected array $typeNames = ['BuilderiusRootQuery'];

    public function __construct(
        private \WP_Query $wpQuery,
        private BuilderiusGlobalSettingsSetFromPostFactory $globalSettingsSetFromPostFactory
    ) {
    }

    /**
     * @throws Exception
     */
    public function resolve(
        mixed $objectValue,
        array $args,
        $context,
        ResolveInfo $info
    ): ?BuilderiusGlobalSettingsSetInterface {
        $posts = $this->wpQuery->query([
            'p' => $args[AbstractBuilderiusVCSOwner::ID_FIELD],
            'post_type' => BuilderiusGlobalSettingsSetPostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => 1,
            'no_found_rows' => true,
        ]);
        if (empty($posts)) {
            throw new Exception('There is no Builderius GlobalSettings Set with provided ID', 400);
        }
        $post = reset($posts);

        return $this->globalSettingsSetFromPostFactory->createGlobalSettingsSet($post);
    }
}