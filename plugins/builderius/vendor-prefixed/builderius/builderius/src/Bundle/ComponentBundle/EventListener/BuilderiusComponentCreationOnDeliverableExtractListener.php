<?php

namespace Builderius\Bundle\ComponentBundle\EventListener;

use Builderius\Bundle\ComponentBundle\Helper\ComponentCategoryHelper;
use Builderius\Bundle\ComponentBundle\Helper\ComponentNameHelper;
use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentPostType;
use Builderius\Bundle\DeliverableBundle\Event\DeliverableContainingEvent;
use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTechnologyTaxonomy;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommit;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusCommitPostType;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

class BuilderiusComponentCreationOnDeliverableExtractListener
{
    public function __construct(
        private EventDispatcherInterface $eventDispatcher,
        private \Builderius\Bundle\TemplateBundle\Checker\ContentConfig\BuilderiusTemplateContentConfigCheckerInterface $configChecker
    ) {
    }

    public function onDeliverableExtraction(DeliverableContainingEvent $event): void
    {
        $deliverable = $event->getDeliverable();
        foreach ($deliverable->getSubModules('component') as $dsm) {
            $this->createComponentPost(
                $dsm->getName(),
                $dsm->getTechnology(),
                $dsm->getContentConfig(),
                (array)($dsm->getAttributes() ?? [])
            );
        }
    }

    /**
     * @param string $title the sub-module's name is the component's title
     * @param array $attributes name, categories, description (releases made before these
     *     were stored have none: the name then comes from the title, as it always did)
     */
    private function createComponentPost(string $title, string $technology, array $config, array $attributes = []): void
    {
        // Unlike the template/global-settings extraction listeners (which write
        // through the createCommit mutation and inherit its validation), this
        // listener inserts the commit post DIRECTLY — validate the release's
        // component config the same way before creating anything, so a corrupt
        // package can't plant an invalid entity. Skipping the component beats
        // creating an empty one.
        try {
            $this->configChecker->check($config);
            if (!is_array($config['modules'] ?? null) || !is_array($config['indexes'] ?? null)) {
                throw new \Exception('"modules" and "indexes" are required for a component config.');
            }
        } catch (\Exception $e) {
            error_log(sprintf(
                'Builderius deliverable extraction: skipping component "%s" — content config is not valid. %s',
                $title,
                $e->getMessage()
            ));
            return;
        }
        $currUserId = apply_filters('builderius_get_current_user', wp_get_current_user())->ID;
        $time = current_time('mysql');
        $componentArguments = [
            // the stored name keeps the component's identity even when it differs from the
            // title (renamed, duplicated): every instance refers to it by name
            'post_name' => ComponentNameHelper::sanitizeComponentName(
                !empty($attributes['name']) ? (string)$attributes['name'] : $title
            ),
            'post_title' => $title,
            'post_excerpt' => (string)($attributes['description'] ?? ''),
            'post_type' => BuilderiusComponentPostType::POST_TYPE,
            'post_author' => $currUserId,
            'post_date' => $time,
            'post_date_gmt' => get_gmt_from_date($time),
        ];
        $componentPostId = wp_insert_post(wp_slash($componentArguments), true);
        if (!is_wp_error($componentPostId)) {
            wp_set_object_terms($componentPostId, $technology, BuilderiusTemplateTechnologyTaxonomy::NAME);
            // categories that do not exist on this site are created, with the release's label
            // (releases made before labels were kept: the label made from the name)
            ComponentCategoryHelper::setCategories(
                (int)$componentPostId,
                ComponentCategoryHelper::entries(
                    array_map(static fn($c) => sanitize_title((string)$c), (array)($attributes['categories'] ?? [])),
                    (array)($attributes[ComponentCategoryHelper::LABELS_ATTRIBUTE] ?? [])
                ),
                (string)($attributes['name'] ?? '')
            );
            $branchArguments = [
                'post_name' => 'master',
                'post_parent' => $componentPostId,
                'post_type' => BuilderiusBranchPostType::POST_TYPE,
                'post_author' => $currUserId,
                'post_date' => $time,
                'post_date_gmt' => get_gmt_from_date($time),
            ];
            $branchPostId = wp_insert_post(wp_slash($branchArguments), true);
            if (!is_wp_error($branchPostId)) {
                $commitArguments = [
                    'post_name' => bin2hex(random_bytes(10)),
                    'post_parent' => $branchPostId,
                    'post_type' => BuilderiusCommitPostType::POST_TYPE,
                    'post_author' => $currUserId,
                    'post_date' => $time,
                    'post_date_gmt' => get_gmt_from_date($time),
                    'post_status' => 'draft'
                ];
                $commitPostId = wp_insert_post(wp_slash($commitArguments), true);
                if (!is_wp_error($commitPostId)) {
                    update_post_meta(
                        $commitPostId,
                        BuilderiusCommit::CONTENT_CONFIG_FIELD,
                        wp_slash(json_encode($config))
                    );
                    $this->eventDispatcher->dispatch(
                        new PostContainingEvent(get_post($commitPostId)),
                        'builderius_commit_created'
                    );
                }
            }
        }
    }
}