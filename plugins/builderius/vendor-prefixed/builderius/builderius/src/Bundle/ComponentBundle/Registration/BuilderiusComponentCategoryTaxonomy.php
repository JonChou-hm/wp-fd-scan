<?php

namespace Builderius\Bundle\ComponentBundle\Registration;

use Builderius\Swoop\Bundle\TaxonomyBundle\Model\AbstractTaxonomy;

/**
 * A component's categories (the Components panel's groups): any number per component.
 * Built-in and Custom always exist; the user adds their own. A term's label, sort order
 * and default flag are term meta, as for saved fragment categories.
 */
class BuilderiusComponentCategoryTaxonomy extends AbstractTaxonomy
{
    const NAME = 'builderius_component_category';

    public function getName(): string
    {
        return self::NAME;
    }

    public function getObjectType(): array|string
    {
        return BuilderiusComponentPostType::POST_TYPE;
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
