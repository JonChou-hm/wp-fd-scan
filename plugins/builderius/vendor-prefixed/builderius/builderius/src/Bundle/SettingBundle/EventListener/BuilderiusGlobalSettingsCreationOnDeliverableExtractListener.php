<?php

namespace Builderius\Bundle\SettingBundle\EventListener;

use Builderius\Bundle\DeliverableBundle\Event\DeliverableContainingEvent;
use Builderius\Bundle\GraphQLBundle\Executor\BuilderiusEntitiesGraphQLQueriesExecutorInterface;
use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;
use Builderius\Bundle\TemplateBundle\Converter\Version\BuilderiusTemplateConfigVersionConverterInterface;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchPostType;
use Exception;

class BuilderiusGlobalSettingsCreationOnDeliverableExtractListener
{
    public function __construct(
        private BuilderiusEntitiesGraphQLQueriesExecutorInterface $graphQLQueriesExecutor,
        private BuilderiusTemplateConfigVersionConverterInterface $configVersionConverter
    ) {
    }

    /**
     * @noinspection PhpUnused
     * @throws Exception
     */
    public function onDeliverableExtraction(DeliverableContainingEvent $event): void
    {
        $deliverable = $event->getDeliverable();
        foreach ($deliverable->getSubModules('global_settings_set') as $dsm) {
            $this->createGlobalSettingsSetPost($dsm->getTechnology(), $dsm->getContentConfig());
        }
    }

    /**
     * @throws Exception
     */
    private function createGlobalSettingsSetPost(string $technology, array $config): void
    {
        $currUserId = apply_filters('builderius_get_current_user', wp_get_current_user())->ID;
        $time = current_time('mysql');
        $globalSettingsSetArguments = [
            'post_name' => $technology,
            'post_type' => BuilderiusGlobalSettingsSetPostType::POST_TYPE,
            'post_author' => $currUserId,
            'post_date' => $time,
            'post_date_gmt' => get_gmt_from_date($time),
        ];
        $globalSettingsSetPostId = wp_insert_post(wp_slash($globalSettingsSetArguments), true);
        if (!is_wp_error($globalSettingsSetPostId)) {
            $branchArguments = [
                'post_name' => 'master',
                'post_parent' => $globalSettingsSetPostId,
                'post_type' => BuilderiusBranchPostType::POST_TYPE,
                'post_author' => $currUserId,
                'post_date' => $time,
                'post_date_gmt' => get_gmt_from_date($time),
            ];
            $branchId = wp_insert_post(wp_slash($branchArguments), true);
            if (!is_wp_error($branchId)) {
                $config = $this->configVersionConverter->convert($config);
                $serializedConfig = json_encode($config, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_IGNORE);
                $serializedConfig = str_replace('\\', '\\\\', $serializedConfig);
                $serializedConfig = str_replace('"', '\\"', $serializedConfig);

                $mutations[] =
                    [
                        'name' => 'createCommit',
                        'query' => 'mutation {
                                            createCommit(input: {
                                                branch_id: ' . $branchId . ', 
                                                serialized_content_config: "' . $serializedConfig . '", 
                                                description: "Revision"
                                                }) {
                                                    commit {
                                                        id
                                                    }
                                                }
                                            }'
                    ];
                $result = $this->graphQLQueriesExecutor->execute($mutations);
                // Surface a validation rejection instead of silently leaving
                // the global settings set without a commit.
                $errors = $result['createCommit']['errors'] ?? [];
                if (!empty($errors)) {
                    error_log(sprintf(
                        'Builderius deliverable extraction: global settings commit for branch %d was rejected — %s',
                        $branchId,
                        implode('; ', array_map('strval', (array)$errors))
                    ));
                    do_action(
                        'builderius_deliverable_extraction_rejected',
                        __('The global settings could not be imported', 'builderius')
                    );
                }
            }
        }
    }
}