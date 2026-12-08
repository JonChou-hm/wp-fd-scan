<?php

namespace Builderius\Bundle\TemplateBundle\Applicant\Provider;

use Builderius\Bundle\TemplateBundle\Applicant\Provider\Filter\ApplicantFilterInterface;
use Builderius\Bundle\TemplateBundle\Applicant\Provider\Filter\GlobalApplicantFilterInterface;
use Builderius\Bundle\TemplateBundle\Applicant\Provider\Filter\WPQueryArgumentFilterInterface;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

abstract class AbstractBuilderiusTemplateApplicantsProvider implements BuilderiusTemplateLocationApplicantsProviderInterface
{
    /**
     * @var WPQueryArgumentFilterInterface[]
     */
    private array $wpQueryFilters = [];
    
    /**
     * @var ApplicantFilterInterface[]
     */
    private array $applicantFilters = [];
    
    /**
     * @var GlobalApplicantFilterInterface[]
     */
    private array $globalApplicantFilters = [];

    /**
     * @var EventDispatcherInterface|null
     */
    protected ?EventDispatcherInterface $eventDispatcher = null;

    /**
     * Collect all filters through Tagged Iterator
     */
    public function __construct(\Traversable $filters)
    {
        foreach ($filters as $filter) {
            if ($filter instanceof WPQueryArgumentFilterInterface) {
                $this->wpQueryFilters[$filter->getConditionName()] = $filter;
            } elseif ($filter instanceof GlobalApplicantFilterInterface) {
                $this->globalApplicantFilters[] = $filter;
            } elseif ($filter instanceof ApplicantFilterInterface) {
                $this->applicantFilters[$filter->getConditionName()] = $filter;
            }
        }
    }

    /**
     * Set event dispatcher
     */
    public function setEventDispatcher(EventDispatcherInterface $eventDispatcher): self
    {
        $this->eventDispatcher = $eventDispatcher;
        
        return $this;
    }

    /**
     * Abstract method that subclasses must implement to provide base applicants
     */
    abstract protected function getBaseApplicants(string $location, array $conditions = []): array;

    /**
     * Template method that applies filters to base applicants
     */
    public function getApplicants(string $location, array $conditions = []): array
    {
        // Get base applicants from subclass
        $applicants = $this->getBaseApplicants($location, $conditions);

        // Apply condition-specific applicant filters
        if (!empty($conditions)) {
            $this->applyApplicantFilters($applicants, $conditions);
        }

        // Apply global applicant filters
        $this->applyGlobalApplicantFilters($applicants, $conditions);

        return $applicants;
    }

    /**
     * Apply WP_Query filters to modify query arguments
     */
    protected function applyConditionsToQueryArgs(array $conditions, array &$query_args): void
    {
        // If this is a top-level conditions object with 'rules' key, extract the rules array
        if (isset($conditions['rules']) && !isset($conditions['name'])) {
            $this->applyConditionsToQueryArgs($conditions['rules'], $query_args);
            return;
        }
        
        // If this is already an array of condition objects, iterate through them
        foreach ($conditions as $condition) {
            if (isset($condition['rules'])) {
                $this->applyConditionsToQueryArgs($condition['rules'], $query_args);
            } elseif (isset($condition['name'])) {
                $this->applySingleCondition($condition, $query_args);
            }
        }
    }

    /**
     * Apply a single condition to WP_Query arguments
     */
    protected function applySingleCondition(array $condition, array &$query_args): void
    {
        $name = $condition['name'];
        if (isset($this->wpQueryFilters[$name])) {
            $this->wpQueryFilters[$name]->applyToQueryArgs($query_args, $condition);
        }
    }

    private function applyApplicantFilters(array &$applicants, array $conditions): void
    {
        if (!empty($conditions)) {
            $this->processConditionGroup($conditions, $applicants);
        }
    }

    private function processConditionGroup(array $conditionGroup, array &$applicants): void
    {
        $rules = $conditionGroup['rules'] ?? [];
        if (empty($rules)) {
            return;
        }

        $logic = strtolower($conditionGroup['condition'] ?? 'and');
        
        if ($logic === 'or') {
            // For OR logic, collect results from each rule/group separately
            $originalApplicants = $applicants;
            $orResults = [];
            
            foreach ($rules as $rule) {
                // Start with original set for each OR branch
                $branchApplicants = $originalApplicants;
                
                if (isset($rule['rules'])) {
                    // Nested group
                    $this->processConditionGroup($rule, $branchApplicants);
                } elseif (isset($rule['name'])) {
                    // Single condition
                    $this->applySingleApplicantCondition($rule, $branchApplicants);
                }
                
                // Merge results (union for OR)
                foreach ($branchApplicants as $key => $applicant) {
                    $orResults[$key] = $applicant;
                }
            }
            
            $applicants = $orResults;
        } else {
            // For AND logic, apply filters sequentially
            foreach ($rules as $rule) {
                if (isset($rule['rules'])) {
                    // Nested group
                    $this->processConditionGroup($rule, $applicants);
                } elseif (isset($rule['name'])) {
                    // Single condition
                    $this->applySingleApplicantCondition($rule, $applicants);
                }
                
                // Early exit if no applicants left
                if (empty($applicants)) {
                    break;
                }
            }
        }
    }

    private function applySingleApplicantCondition(array $condition, array &$applicants): void
    {
        $name = $condition['name'];
        if (isset($this->applicantFilters[$name])) {
            $this->applicantFilters[$name]->filterApplicants($applicants, $condition);
        }
    }

    private function applyGlobalApplicantFilters(array &$applicants, array $conditions): void
    {
        foreach ($this->globalApplicantFilters as $filter) {
            $filter->filterApplicants($applicants, $conditions);
        }
    }
}