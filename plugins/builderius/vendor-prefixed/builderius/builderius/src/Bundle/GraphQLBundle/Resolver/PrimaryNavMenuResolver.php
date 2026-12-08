<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class PrimaryNavMenuResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'primary_nav_menu';

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): ?\WP_Term
    {
        // Get the menu locations array
        $menu_locations = get_nav_menu_locations();

        if (isset($menu_locations['primary'])) {
            try{
                $navMenuObject = wp_get_nav_menu_object($menu_locations['primary']);
                if ( false === $navMenuObject) {
                    return null;
                }
                $parent = $navMenuObject->parent;
                if ($parent != 0) {
                    $navMenuObject->parent = wp_get_nav_menu_object($parent);
                } else {
                    $navMenuObject->parent = (object)[];
                }

                return $navMenuObject;
            } catch (\Exception) {
                return null;
            }
        }

        return null;
    }
}