<?php

namespace Builderius\Bundle\ReleaseBundle\Registration;

use Builderius\Swoop\Bundle\TaxonomyBundle\Model\AbstractTaxonomy;

class BuilderiusReleaseTagTaxonomy extends AbstractTaxonomy
{
    const NAME = 'builderius_release_tag';

    /**
     * @inheritDoc
     */
    public function getName(): string
    {
        return self::NAME;
    }

    /**
     * @inheritDoc
     */
    public function getObjectType(): array|string
    {
        return BulderiusReleasePostType::POST_TYPE;
    }

    /**
     * @inheritDoc
     */
    public function getArguments(): array
    {
        return [
            'hierarchical' => false,
            'show_ui' => false,
            'show_in_nav_menus' => false,
            'show_admin_column' => false,
            'show_in_rest' => false,
            'query_var' => is_admin(),
            'rewrite' => false,
            'public' => false,
        ];
    }
}
