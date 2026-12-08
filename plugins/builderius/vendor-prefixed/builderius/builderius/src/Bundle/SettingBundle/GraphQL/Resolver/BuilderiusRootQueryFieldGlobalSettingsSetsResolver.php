<?php

namespace Builderius\Bundle\SettingBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\SettingBundle\Factory\BuilderiusGlobalSettingsSetFromPostFactory;
use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

class BuilderiusRootQueryFieldGlobalSettingsSetsResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'global_settings_sets';
    protected array $typeNames = ['BuilderiusRootQuery'];

    public function __construct(
        private \WP_Query $wpQuery,
        private BuilderiusGlobalSettingsSetFromPostFactory $globalSettingsSetFromPostFactory
    ) {
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): array
    {
        $queryArgs = [
            'post_type' => BuilderiusGlobalSettingsSetPostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
        ];
        if (isset($args['technology'])) {
            $queryArgs['name'] = $args['technology'];
        }

        $posts = $this->wpQuery->query($queryArgs);
        $globalSettingsSets = [];
        foreach ($posts as $post) {
            $globalSettingsSets[] = $this->globalSettingsSetFromPostFactory->createGlobalSettingsSet($post);
        }

        return $globalSettingsSets;
    }
}