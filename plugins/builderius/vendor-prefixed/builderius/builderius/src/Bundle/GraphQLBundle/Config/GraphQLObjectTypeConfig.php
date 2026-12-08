<?php

namespace Builderius\Bundle\GraphQLBundle\Config;

class GraphQLObjectTypeConfig extends AbstractGraphQLTypeConfig implements GraphQLObjectTypeConfigInterface
{
    const FIELDS_FIELD = 'fields';
    const INTERFACES_FIELD = 'interfaces';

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
    public function setFields(array $fields): GraphQLObjectTypeConfigInterface
    {
        foreach ($fields as $field) {
            $this->addField($field);
        }

        return $this;
    }

    public function addField(GraphQLFieldConfigInterface $field): GraphQLObjectTypeConfigInterface
    {
        $fields = $this->getFields();
        $fields[$field->getName()] = $field;
        $this->set(self::FIELDS_FIELD, $fields);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getInterfaces(): array
    {
        return $this->get(self::INTERFACES_FIELD, []);
    }

    /**
     * @inheritDoc
     */
    public function setInterfaces(array $interfaces): GraphQLObjectTypeConfigInterface
    {
        foreach ($interfaces as $interface) {
            $this->addInterface($interface);
        }

        return $this;
    }

    public function addInterface(GraphQLInterfaceTypeConfigInterface $interface): GraphQLObjectTypeConfigInterface
    {
        $interfaces = $this->getInterfaces();
        $interfaces[$interface->getName()] = $interface;
        $this->set(self::INTERFACES_FIELD, $interfaces);

        return $this;
    }
}