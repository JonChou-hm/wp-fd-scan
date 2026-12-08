<?php

namespace Builderius\Bundle\TemplateBundle\Applicant\Provider;

use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicantChangeSetInterface;

class CompositeBuilderiusTemplateLocationApplicantsProvider implements BuilderiusTemplateLocationApplicantsProviderInterface
{
    /**
     * @var BuilderiusTemplateLocationApplicantsProviderInterface[]
     */
    private array $providers = [];

    public function addProvider(BuilderiusTemplateLocationApplicantsProviderInterface $provider): static
    {
        $this->providers[] = $provider;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getApplicants(string $location, array $conditions = []): array
    {
        // Check if we have root-level OR conditions
        if (!empty($conditions) && 
            isset($conditions['condition']) && 
            strtolower($conditions['condition']) === 'or' &&
            !empty($conditions['rules'])) {
            
            // For OR conditions, process each rule separately and combine results
            $orResults = [];
            
            foreach ($conditions['rules'] as $rule) {
                // Each rule might be a group with its own rules or a single condition
                $singleRuleConditions = [];
                
                if (isset($rule['rules'])) {
                    // It's already a group, use it as is but ensure it's AND logic
                    $singleRuleConditions = $rule;
                    // Force AND logic to prevent double OR processing
                    $singleRuleConditions['condition'] = 'and';
                } else {
                    // It's a single condition, wrap it
                    $singleRuleConditions = [
                        'condition' => 'and',
                        'rules' => [$rule]
                    ];
                }
                
                // Get applicants for this single rule from all providers
                $ruleApplicants = [];
                foreach ($this->providers as $provider) {
                    if ($provider->isApplicable($location, $singleRuleConditions)) {
                        $providerApplicants = $provider->getApplicants($location, $singleRuleConditions);
                        foreach ($providerApplicants as $k => $applicant) {
                            if (!in_array($applicant, $ruleApplicants)) {
                                $ruleApplicants[$k] = $applicant;
                            }
                        }
                    }
                }
                
                // Only merge if we got some results (not all applicants)
                if (!empty($ruleApplicants)) {
                    foreach ($ruleApplicants as $k => $applicant) {
                        if (!in_array($applicant, $orResults)) {
                            $orResults[$k] = $applicant;
                        }
                    }
                }
            }
            
            return $orResults;
        }
        
        // Default behavior for non-OR or nested conditions
        $applicants = [];
        foreach ($this->providers as $provider) {
            if ($provider->isApplicable($location, $conditions)) {
                foreach ($provider->getApplicants($location, $conditions) as $k => $applicant) {
                    if (!in_array($applicant, $applicants)) {
                        $applicants[$k] = $applicant;
                    }
                }
            }
        }

        return $applicants;
    }

    /**
     * @inheritDoc
     */
    public function getChangeSetApplicants(
        BuilderiusTemplateApplicantChangeSetInterface $changeset,
        string $location, array $conditions = []
    ): array {
        // Check if we have root-level OR conditions (same logic as getApplicants)
        if (!empty($conditions) && 
            isset($conditions['condition']) && 
            strtolower($conditions['condition']) === 'or' &&
            !empty($conditions['rules'])) {
            
            // For OR conditions, process each rule separately and combine results
            $orResults = [];
            
            foreach ($conditions['rules'] as $rule) {
                // Each rule might be a group with its own rules or a single condition
                $singleRuleConditions = [];
                
                if (isset($rule['rules'])) {
                    // It's already a group, use it as is but ensure it's AND logic
                    $singleRuleConditions = $rule;
                    // Force AND logic to prevent double OR processing
                    $singleRuleConditions['condition'] = 'and';
                } else {
                    // It's a single condition, wrap it
                    $singleRuleConditions = [
                        'condition' => 'and',
                        'rules' => [$rule]
                    ];
                }
                
                // Get applicants for this single rule from all providers
                $ruleApplicants = [];
                foreach ($this->providers as $provider) {
                    if ($provider->isApplicable($location, $singleRuleConditions)) {
                        foreach ($provider->getChangesetApplicants($changeset, $location, $singleRuleConditions) as $k => $applicant) {
                            if (!in_array($applicant, $ruleApplicants)) {
                                $ruleApplicants[$k] = $applicant;
                            }
                        }
                    }
                }
                
                // Merge with OR results (union)
                foreach ($ruleApplicants as $k => $applicant) {
                    if (!in_array($applicant, $orResults)) {
                        $orResults[$k] = $applicant;
                    }
                }
            }
            
            return $orResults;
        }
        
        // Default behavior for non-OR or nested conditions
        $applicants = [];
        foreach ($this->providers as $provider) {
            if ($provider->isApplicable($location, $conditions)) {
                foreach ($provider->getChangesetApplicants($changeset, $location, $conditions) as $k => $applicant) {
                    if (!in_array($applicant, $applicants)) {
                        $applicants[$k] = $applicant;
                    }
                }
            }
        }

        return $applicants;
    }

    /**
     * @inheritDoc
     */
    public function isApplicable(string $location, array $conditions = []): bool
    {
        return true;
    }
}