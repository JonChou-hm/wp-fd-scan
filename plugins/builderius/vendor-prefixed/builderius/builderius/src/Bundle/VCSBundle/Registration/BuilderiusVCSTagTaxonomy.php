<?php

namespace Builderius\Bundle\VCSBundle\Registration;

use Builderius\Swoop\Bundle\TaxonomyBundle\Model\AbstractTaxonomy;

class BuilderiusVCSTagTaxonomy extends AbstractTaxonomy
{
    const NAME = 'builderius_vcs_tag';

    public function getName(): string
    {
        return self::NAME;
    }

    public function getObjectType(): string
    {
        return BuilderiusCommitPostType::POST_TYPE;
    }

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
