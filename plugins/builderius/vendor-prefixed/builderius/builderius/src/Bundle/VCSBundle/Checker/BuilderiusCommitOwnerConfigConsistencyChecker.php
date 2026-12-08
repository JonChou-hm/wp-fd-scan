<?php

namespace Builderius\Bundle\VCSBundle\Checker;

use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentPostType;
use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;

/**
 * Verifies a commit's content config matches the SHAPE its branch owner
 * expects. The generic content-config checker validates structure in
 * isolation — it cannot catch a template-shaped config committed onto a
 * global-settings branch (or vice versa), which would corrupt that entity's
 * history and blank it on restore/preview.
 *
 * Shapes (as produced by the builder's save flow):
 *  - template / component commits: modules + indexes + template
 *  - global settings set commits:  template only (settings-only entity)
 */
class BuilderiusCommitOwnerConfigConsistencyChecker
{
    /**
     * @throws \Exception
     */
    public function check(array $config, \WP_Post $branchPost): void
    {
        $ownerPost = get_post($branchPost->post_parent);
        if (!$ownerPost) {
            // Orphaned branch (deleted-owner stash) — nothing to enforce.
            return;
        }

        $hasModules = is_array($config['modules'] ?? null);
        $hasIndexes = is_array($config['indexes'] ?? null);

        switch ($ownerPost->post_type) {
            case BuilderiusGlobalSettingsSetPostType::POST_TYPE:
                if (array_key_exists('modules', $config) || array_key_exists('indexes', $config)) {
                    throw new \Exception(
                        'Content Config is not valid for a global settings set: it must not contain "modules"/"indexes".',
                        400
                    );
                }
                break;
            case BuilderiusTemplatePostType::POST_TYPE:
            case BuilderiusComponentPostType::POST_TYPE:
                if (!$hasModules || !$hasIndexes) {
                    throw new \Exception(
                        'Content Config is not valid for this entity: "modules" and "indexes" are required.',
                        400
                    );
                }
                break;
        }
    }
}
