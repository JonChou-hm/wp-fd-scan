<?php

namespace Builderius\Bundle\MetaBoxBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\AbstractLocalVarsAwareResolver;

abstract class AbstractMetaBoxValueResolver extends AbstractLocalVarsAwareResolver
{
    protected bool $isOption = false;
    protected bool $isMultiple = false;

    public function isOption(): bool
    {
        return $this->isOption;
    }

    public function setIsOption(bool $isOption): AbstractMetaBoxValueResolver
    {
        $this->isOption = $isOption;

        return $this;
    }

    public function isMultiple(): bool
    {
        return $this->isMultiple;
    }

    public function setIsMultiple(bool $isMultiple): AbstractMetaBoxValueResolver
    {
        $this->isMultiple = $isMultiple;

        return $this;
    }
    protected function getOwnerId(mixed $objectValue, array $args): string
    {
        if ($this->isOption) {
            return $args['option_name'];
        } elseif ($objectValue instanceof \WP_User) {
            return $objectValue->ID;
        } elseif ($objectValue instanceof \WP_Term) {
            return $objectValue->term_id;
        } elseif ($objectValue instanceof \WP_Post) {
            return $objectValue->ID;
        }

        return $objectValue->ID;
    }

    protected function getOwnerType(mixed $objectValue): string
    {
        if ($this->isOption) {
            return 'setting';
        } elseif ($objectValue instanceof \WP_User) {
            return 'user';
        } elseif ($objectValue instanceof \WP_Term) {
            return 'term';
        } elseif ($objectValue instanceof \WP_Post) {
            return 'post';
        }

        return 'post';
    }
}