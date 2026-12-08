<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Builderius\Symfony\Component\PropertyAccess\PropertyAccess;
use Builderius\Symfony\Component\PropertyAccess\PropertyAccessorInterface;

class DefaultFieldResolver
{
    private static ?PropertyAccessorInterface $propertyAccessor = null;

    /**
     * The accessor every object field is read through.
     *
     * Configured so that an UNREADABLE property answers null instead of
     * throwing. The array branch in resolve() has always behaved that way -
     * isset() and move on - and an object had no reason to differ. It did: a
     * magic property whose __isset() says no is "not readable" to the accessor,
     * which threw NoSuchPropertyException from inside field resolution.
     * graphql-php caught that, recorded an error and answered null for the
     * field - so the resolved value was the same either way and only the noise
     * differed.
     *
     * WP_User is the case that made it visible. display_name, first_name,
     * last_name and user_email are all served by __get, and __isset() answers
     * for them only once the user exists, so EVERY logged-out render of a query
     * selecting them reported four errors for the plain fact that a visitor who
     * is not signed in has no name. On my.builderius.io's cabinet that was eight
     * errors per anonymous page view.
     *
     * Built once and kept: the builder walks reflection to work out how each
     * property is read, and this runs for every field of every query.
     */
    private static function propertyAccessor(): PropertyAccessorInterface
    {
        return self::$propertyAccessor ??= PropertyAccess::createPropertyAccessorBuilder()
            ->disableExceptionOnInvalidPropertyPath()
            ->getPropertyAccessor();
    }

    public static function resolve($objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $fieldName = $info->fieldName;
        $property = null;
        if (is_array($objectValue) || $objectValue instanceof \ArrayAccess) {
            if (isset($objectValue[$fieldName])) {
                $property = $objectValue[$fieldName];
            }
        } elseif (is_object($objectValue)) {
            $property = self::propertyAccessor()->getValue($objectValue, $fieldName);
        }
        return $property instanceof \Closure ? $property($objectValue, $args, $context, $info) : $property;
    }
}