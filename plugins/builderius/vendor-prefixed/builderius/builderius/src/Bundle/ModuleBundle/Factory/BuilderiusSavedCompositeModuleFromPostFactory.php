<?php

namespace Builderius\Bundle\ModuleBundle\Factory;

use Builderius\Bundle\ModuleBundle\Model\BuilderiusCompositeModule;
use Builderius\Bundle\ModuleBundle\Model\BuilderiusModule;
use Builderius\Bundle\ModuleBundle\Model\BuilderiusSavedCompositeModule;
use Builderius\Bundle\TemplateBundle\Helper\ContentConfigHelper;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTechnologyTaxonomy;

class BuilderiusSavedCompositeModuleFromPostFactory
{
    public static function createSavedCompositeModule(\WP_Post $post): BuilderiusSavedCompositeModule
    {
        $icon = get_post_meta(
            $post->ID,
            BuilderiusModule::ICON_FIELD,
            true
        );
        $category = get_post_meta(
            $post->ID,
            BuilderiusModule::CATEGORY_FIELD,
            true
        );
        $tags = json_decode(
            get_post_meta(
                $post->ID,
                BuilderiusModule::TAGS_FIELD,
                true
            ),
            true
        );
        $savedCompositeModule = new BuilderiusSavedCompositeModule([
            BuilderiusSavedCompositeModule::ID_FIELD => $post->ID,
            BuilderiusModule::NAME_FIELD => str_replace(' ', '', $post->post_title) . 'SavedComposite',
            BuilderiusModule::LABEL_FIELD => $post->post_title,
            BuilderiusModule::CATEGORY_FIELD => !empty($category)? $category : 'custom',
            BuilderiusModule::ICON_FIELD => !empty($icon) ? $icon : null,
            BuilderiusCompositeModule::CONFIG_FIELD =>
                ContentConfigHelper::formatConfig(
                    json_decode(
                        get_post_meta(
                            $post->ID,
                            BuilderiusCompositeModule::CONFIG_FIELD,
                            true
                        ),
                        true
                    )
                ),
            BuilderiusModule::TAGS_FIELD => is_array($tags) ? $tags : []

        ]);
        $technologies = wp_get_post_terms($post->ID, BuilderiusTemplateTechnologyTaxonomy::NAME);
        if (!empty($technologies)) {
            /** @var \WP_Term $technology */
            foreach ($technologies as $technology) {
                $savedCompositeModule->addTechnology($technology->name);
            }
        }

        return $savedCompositeModule;
    }
}