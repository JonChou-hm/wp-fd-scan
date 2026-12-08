<?php

namespace Builderius\Bundle\GraphQLBundle\Config;

class GraphQLEnumTypeConfig extends AbstractGraphQLTypeConfig implements GraphQLEnumTypeConfigInterface
{
    const VALUES_FIELD = 'values';

    /**
     * @inheritDoc
     */
    public function getValues(): array
    {
        return $this->get(self::VALUES_FIELD, []);
    }

    /**
     * @inheritDoc
     */
    public function setValues(array $values): static
    {
        foreach ($values as $value) {
            $this->addValue($value);
        }

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function addValue(GraphQLEnumValueConfigInterface $value): static
    {
        $values = $this->getValues();
        $values[$value->getName()] = $value;
        $this->set(self::VALUES_FIELD, $values);

        return $this;
    }
}