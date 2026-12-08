<?php

namespace Builderius\Bundle\TemplateBundle\EventListener;

use Builderius\Bundle\DeliverableBundle\Event\DeliverableContainingEvent;
use Builderius\Bundle\GraphQLBundle\Executor\BuilderiusEntitiesGraphQLQueriesExecutorInterface;
use Builderius\Bundle\TemplateBundle\Converter\Version\BuilderiusTemplateConfigVersionConverterInterface;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplate;

class BuilderiusTemplateCreationOnDeliverableExtractListener
{
    public function __construct(
        private BuilderiusEntitiesGraphQLQueriesExecutorInterface $graphQLQueriesExecutor,
        private BuilderiusTemplateConfigVersionConverterInterface $configVersionConverter
    ) {
    }

    /**
     * Known entity types that are NOT page templates.
     */
    private const NON_PAGE_TEMPLATE_ENTITY_TYPES = [
        'page',
        'post',
        'template',
        'component',
        'global_settings_set',
    ];

    /**
     * @throws \Exception
     */
    public function onDeliverableExtraction(DeliverableContainingEvent $event): void
    {
        $deliverable = $event->getDeliverable();
        foreach ($deliverable->getSubModules('page') as $dsm) {
            $attributes = $dsm->getAttributes();
            $this->createPageTemplatePost(
                $dsm->getContentConfig(),
                $attributes[BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD],
            );
        }
        foreach ($deliverable->getSubModules('post') as $dsm) {
            $attributes = $dsm->getAttributes();
            $this->createPageTemplatePost(
                $dsm->getContentConfig(),
                $attributes[BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD],
            );
        }
        // CPT page templates — any entity type that is not a known non-page-template type
        $allDsms = $deliverable->getSubModules();
        foreach ($allDsms as $dsm) {
            if (in_array($dsm->getEntityType(), self::NON_PAGE_TEMPLATE_ENTITY_TYPES, true)) {
                continue;
            }
            $attributes = $dsm->getAttributes();
            $this->createPageTemplatePost(
                $dsm->getContentConfig(),
                $attributes[BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD],
            );
        }
        foreach ($deliverable->getSubModules('template') as $dsm) {
            $attributes = $dsm->getAttributes();
            if (in_array($dsm->getType(), ['regular', 'singular', 'collection', 'other'])) {
                $this->createRegularTemplatePost(
                    $dsm->getName(),
                    $dsm->getTechnology(),
                    $dsm->getContentConfig(),
                    $attributes[BuilderiusTemplate::SORT_ORDER_FIELD],
                    $attributes[BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD],
                );
            } elseif ($dsm->getType() === 'hook') {
                $this->createHookTemplatePost(
                    $dsm->getName(),
                    $dsm->getTechnology(),
                    $dsm->getContentConfig(),
                    $attributes[BuilderiusTemplate::SORT_ORDER_FIELD],
                    $attributes[BuilderiusTemplate::HOOK_FIELD],
                    $attributes[BuilderiusTemplate::HOOK_TYPE_FIELD],
                    $attributes[BuilderiusTemplate::HOOK_ACCEPTED_ARGS_FIELD],
                    $attributes[BuilderiusTemplate::CLEAR_EXISTING_HOOKS_FIELD],
                    $attributes[BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD],
                );
            }
        }
    }

    /**
     * @throws \Exception
     */
    private function createRegularTemplatePost(
        string $name,
        string $technology,
        array $config,
        int $sortOrder,
        array $applyRulesConfig
    ): void {
        $name = str_replace('Template: ', '', $name);
        $name = explode('(tag', $name)[0];
        $serializedApplyRulesConfig = json_encode($applyRulesConfig, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_IGNORE);
        $serializedApplyRulesConfig = str_replace('\\', '\\\\', $serializedApplyRulesConfig);
        $serializedApplyRulesConfig = str_replace('"', '\\"', $serializedApplyRulesConfig);
        $mutations = [];
        $mutations[] = [
            'name' => 'createTemplate',
            'query' => 'mutation{
                        createTemplate(input: {
                            title: "' . $name . '",
                            type: "regular",
                            technology: "' . $technology . '",
                            sort_order: ' . $sortOrder . ',
                            serialized_apply_rules_config: "' . $serializedApplyRulesConfig . '"
                        }){
                            template {
                                id
                                branches {
                                  id
                                }
                            }
                        }
                    }'
        ];
        $result = $this->graphQLQueriesExecutor->execute($mutations);
        // A rejected createTemplate must not abort the whole extraction: every
        // template is deleted up-front, so throwing here permanently loses each
        // one that had not been recreated yet.
        $branchId = $result['createTemplate']['data']['createTemplate']['template']['branches'][0]['id'] ?? null;
        if ($branchId === null) {
            $this->announceRejection(
                sprintf(__('Template "%s" could not be imported', 'builderius'), $name),
                $result['createTemplate']['errors'] ?? []
            );

            return;
        }
        $this->createCommitPost($branchId, $config);
    }

    /**
     * @throws \Exception
     */
    private function createPageTemplatePost(
        array $config,
        array $applyRulesConfig
    ): void {
        $pageId = $this->extractIdFromApplyRulesConfig($applyRulesConfig);
        if ($pageId) {
            $mutations = [];
            $mutations[] = [
                'name' => 'createPageTemplate',
                'query' => 'mutation{
                        createPageTemplate(
                            page_id: ' . $pageId .'
                        ){
                            template {
                                id
                                branches {
                                  id
                                }
                            }
                        }
                    }'
            ];
            $result = $this->graphQLQueriesExecutor->execute($mutations);
            $branchId = $result['createPageTemplate']['data']['createPageTemplate']['template']['branches'][0]['id'] ?? null;
            if ($branchId) {
                $this->createCommitPost($branchId, $config);
            }
        }
    }

    /**
     * @throws \Exception
     */
    private function createHookTemplatePost(
        string $name,
        string $technology,
        array  $config,
        int    $hookPriority,
        string $hookName,
        string $hookType,
        int    $hookAccArgs,
        bool   $clearExistingHooks,
        array  $applyRulesConfig
    ): void
    {
        $name = str_replace('Template: ', '', $name);
        $name = explode('(tag', $name)[0];
        $serializedApplyRulesConfig = json_encode($applyRulesConfig, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_IGNORE);
        $serializedApplyRulesConfig = str_replace('\\', '\\\\', $serializedApplyRulesConfig);
        $serializedApplyRulesConfig = str_replace('"', '\\"', $serializedApplyRulesConfig);
        $mutations = [];
        $mutations[] = [
            'name' => 'createTemplate',
            'query' => 'mutation{
                        createTemplate(input: {
                            title: "' . $name . '",
                            type: "hook",
                            technology: "' . $technology . '",
                            sort_order: ' . $hookPriority . ',
                            hook: "' . $hookName . '",
                            hook_type: ' . $hookType . ',
                            hook_accepted_args: ' . $hookAccArgs . ',
                            clear_existing_hooks: ' . ($clearExistingHooks ? 'true' : 'false') . ',
                            serialized_apply_rules_config: "' . $serializedApplyRulesConfig . '"
                        }){
                            template {
                                id
                                branches {
                                  id
                                }
                            }
                        }
                    }'
        ];
        $result = $this->graphQLQueriesExecutor->execute($mutations);
        // A rejected createTemplate must not abort the whole extraction: every
        // template is deleted up-front, so throwing here permanently loses each
        // one that had not been recreated yet.
        $branchId = $result['createTemplate']['data']['createTemplate']['template']['branches'][0]['id'] ?? null;
        if ($branchId === null) {
            $this->announceRejection(
                sprintf(__('Template "%s" could not be imported', 'builderius'), $name),
                $result['createTemplate']['errors'] ?? []
            );

            return;
        }
        $this->createCommitPost($branchId, $config);
    }

    /**
     * @throws \Exception
     */
    private function createCommitPost(int $branchId, array $config): void
    {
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
        // The createCommit mutation validates the config (structure + owner
        // shape) — a rejection here means the release carried a corrupt
        // template config. The extraction continues (aborting midway would
        // leave a worse partial state), but never silently.
        $errors = $result['createCommit']['errors'] ?? [];
        if (!empty($errors)) {
            error_log(sprintf(
                'Builderius deliverable extraction: commit for branch %d was rejected — %s',
                $branchId,
                implode('; ', array_map('strval', (array)$errors))
            ));
        }
    }

    private function extractIdFromApplyRulesConfig(array $applyRulesConfig): ?int
    {
        if (!isset($applyRulesConfig['conditions']) || !is_array($applyRulesConfig['conditions'])) {
            return null;
        }
        $conditions = $applyRulesConfig['conditions'];

        return $this->extractIdFromConditions($conditions['rules'] ?? []);
    }
    private function extractIdFromConditions(array $rules): ?int
    {
        foreach ($rules as $rule) {
            if (isset($rule['name'], $rule['value']) && $rule['name'] === 'post_id') {
                return (int)$rule['value'];
            }

            if (isset($rule['rules']) && is_array($rule['rules'])) {
                $id = $this->extractIdFromConditions($rule['rules']);
                if ($id !== null) {
                    return $id;
                }
            }
        }

        return null;
    }

    /**
     * A rejected entity is skipped, not fatal — every template is deleted before the release
     * is extracted, so throwing here would lose the ones not yet recreated. But skipping
     * silently told the user the import worked while a template was missing, which is how a
     * broken release reached production unnoticed. The batch job listens for this and puts
     * it in front of them.
     *
     * @param list<string> $errors
     */
    private function announceRejection(string $summary, array $errors): void
    {
        $detail = $errors ? ': ' . implode('; ', array_map('strval', $errors)) : '';

        error_log('Builderius deliverable extraction: ' . $summary . $detail);

        do_action('builderius_deliverable_extraction_rejected', $summary . $detail);
    }
}