<?php

namespace Builderius\Bundle\ACFBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\AbstractLocalVarsAwareResolver;

abstract class AbstractACFValueResolver extends AbstractLocalVarsAwareResolver
{
    protected bool $isOption = false;

    protected bool $isMultiple = false;

    public function isOption(): bool
    {
        return $this->isOption;
    }

    public function setIsOption(bool $isOption): AbstractACFValueResolver
    {
        $this->isOption = $isOption;

        return $this;
    }

    public function isMultiple(): bool
    {
        return $this->isMultiple;
    }

    public function setIsMultiple(bool $isMultiple): AbstractACFValueResolver
    {
        $this->isMultiple = $isMultiple;

        return $this;
    }

    protected function getOwnerId(mixed $objectValue): string
    {
        if ($this->isOption) {
            return 'option';
        } elseif ($objectValue instanceof \WP_User) {
            return sprintf('user_%d', $objectValue->ID);
        } elseif ($objectValue instanceof \WP_Term) {
            return sprintf('term_%d', $objectValue->term_id);
        } elseif ($objectValue instanceof \WP_Comment) {
            return sprintf('comment_%d', $objectValue->comment_ID);
        } elseif ($objectValue instanceof \WP_Post) {
            return sprintf('post_%d', $objectValue->ID);
        }

        return $objectValue->ID;
    }
}