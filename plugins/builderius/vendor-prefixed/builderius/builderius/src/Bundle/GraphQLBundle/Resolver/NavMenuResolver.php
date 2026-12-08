<?php


namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class NavMenuResolver extends AbstractLocalVarsAwareResolver
{
    protected string $fieldName = 'nav_menu';

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): ?\WP_Term
    {
        $args = $this->processArguments($args, $info->path);

        try{
            $navMenuObject = wp_get_nav_menu_object($args['value']);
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
}