<?php

namespace Builderius\Bundle\SavedFragmentBundle\Registration;

use Builderius\Swoop\Bundle\TaxonomyBundle\Model\AbstractTaxonomy;

class BuilderiusSavedFragmentCategoryTaxonomy extends AbstractTaxonomy
{
    const NAME = 'builderius_saved_fr_category';

    public function getName(): string
    {
        return self::NAME;
    }

    public function getObjectType(): array|string
    {
        return BuilderiusSavedFragmentPostType::POST_TYPE;
    }

    public function getArguments(): array
    {
        return [
            'hierarchical' => false,
            'show_ui' => false,
            'show_in_nav_menus' => false,
            'show_admin_column' => false,
            'show_in_rest' => false,
            'public' => false,
        ];
    }
}
