<?php

namespace Builderius\Bundle\GraphQLBundle\Config;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLTypeResolverInterface;

class GraphQLInterfaceTypeConfig extends AbstractGraphQLTypeConfig implements GraphQLInterfaceTypeConfigInterface
{
    const FIELDS_FIELD = 'fields';
    const TYPE_RESOLVER_FIELD = 'resolveType';

    /**
     * @inheritDoc
     */
    public function getFields(): array
    {
        return $this->get(self::FIELDS_FIELD, []);
    }

    /**
     * @inheritDoc
     */
    public function setFields(array $fields): static
    {
        foreach ($fields as $field) {
            $this->addField($field);
        }

        return $this;
    }

    public function addField(GraphQLFieldConfigInterface $field): static
    {
        $fields = $this->getFields();
        $fields[$field->getName()] = $field;
        $this->set(self::FIELDS_FIELD, $fields);

        return $this;
    }

    public function getTypeResolver(): GraphQLTypeResolverInterface
    {
        return $this->get(self::TYPE_RESOLVER_FIELD);
    }

    public function setTypeResolver(GraphQLTypeResolverInterface $resolver): static
    {
        $this->set(self::TYPE_RESOLVER_FIELD, $resolver);

        return $this;
    }
}