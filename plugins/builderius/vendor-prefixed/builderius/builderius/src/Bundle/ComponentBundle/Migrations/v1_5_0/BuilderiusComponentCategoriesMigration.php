<?php

namespace Builderius\Bundle\ComponentBundle\Migrations\v1_5_0;

use Builderius\Bundle\ComponentBundle\Helper\ComponentCategoryHelper;
use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentCategoryTaxonomy;
use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentPostType;
use Builderius\Swoop\Bundle\MigrationBundle\Migration\Migration;

/**
 * Component categories for existing sites: creates Built-in and Custom, and puts every
 * component that has no category yet into one: the site header and footer into Built-in,
 * everything else into Custom. A component that already has categories is left as it is,
 * so the migration can run again (from 1.5-rc to 1.5) without undoing the user's choices.
 */
class BuilderiusComponentCategoriesMigration implements Migration
{
    public const VERSION = '1.5.0';

    public function up(\wpdb $wpdb)
    {
        if (!taxonomy_exists(BuilderiusComponentCategoryTaxonomy::NAME)) {
            register_taxonomy(
                BuilderiusComponentCategoryTaxonomy::NAME,
                BuilderiusComponentPostType::POST_TYPE,
                (new BuilderiusComponentCategoryTaxonomy())->getArguments()
            );
        }
        ComponentCategoryHelper::ensureDefaultTerms();

        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s",
            BuilderiusComponentPostType::POST_TYPE
        ));
        $assigned = 0;
        foreach ($ids as $id) {
            $id = (int)$id;
            if (!empty(ComponentCategoryHelper::getCategoryNames($id))) {
                continue;
            }
            ComponentCategoryHelper::setCategories($id, []);
            $assigned++;
        }
        if ($assigned) {
            error_log(sprintf('Builderius: %d component(s) put in their default category.', $assigned));
        }
    }
}
