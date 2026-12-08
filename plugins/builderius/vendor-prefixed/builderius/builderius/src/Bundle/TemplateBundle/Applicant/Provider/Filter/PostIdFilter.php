<?php

namespace Builderius\Bundle\TemplateBundle\Applicant\Provider\Filter;

class PostIdFilter implements WPQueryArgumentFilterInterface
{
    public function __construct(private string $conditionName)
    {
    }

    public function applyToQueryArgs(array &$queryArgs, array $condition): void
    {
        $value = $condition['value'] ?? '';
        $operator = $condition['operator'] ?? 'equals';

        if (empty($value)) {
            return;
        }

        switch ($operator) {
            case 'equals':
                $queryArgs['p'] = intval($value);
                break;

            case 'not_equals':
                $queryArgs['post__not_in'] = $queryArgs['post__not_in'] ?? [];
                $queryArgs['post__not_in'][] = intval($value);
                break;

            case 'greater_than':
                // Use custom hook for post_id_greater_than
                $queryArgs['post_id_greater_than'] = intval($value);
                break;

            case 'less_than':
                // Use custom hook for post_id_less_than
                $queryArgs['post_id_less_than'] = intval($value);
                break;

            case 'in_array':
                $ids = array_map('intval', array_map('trim', explode(',', $value)));
                $queryArgs['post__in'] = array_merge($queryArgs['post__in'] ?? [], $ids);
                break;
        }
    }

    public function getConditionName(): string
    {
        return $this->conditionName;
    }
}
