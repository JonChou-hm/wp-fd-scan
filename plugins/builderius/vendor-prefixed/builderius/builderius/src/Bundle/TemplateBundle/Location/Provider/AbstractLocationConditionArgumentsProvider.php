<?php

namespace Builderius\Bundle\TemplateBundle\Location\Provider;

abstract class AbstractLocationConditionArgumentsProvider implements LocationConditionArgumentsProviderInterface
{
    protected function sort (array $results): array
    {
        usort ($results, function ($a, $b) {
            if ($a['value'] < $b['value']) {
                return -1;
            } elseif ($a['value'] > $b['value']) {
                return 1;
            }

            return 0;
        });

        return $results;
    }
}