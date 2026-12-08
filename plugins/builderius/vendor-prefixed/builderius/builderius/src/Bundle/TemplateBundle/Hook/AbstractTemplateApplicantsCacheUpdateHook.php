<?php

namespace Builderius\Bundle\TemplateBundle\Hook;

use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicant;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplate;
use Builderius\Bundle\TemplateBundle\Provider\Applicant\BuilderiusTemplateChangeSetApplicantsProviderInterface;
use Builderius\Bundle\TemplateBundle\Provider\TemplateType\BuilderiusTemplateTypesProviderInterface;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTechnologyTaxonomy;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTypeTaxonomy;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;
use Builderius\Bundle\TemplateBundle\Version\ConfigVersions;
use WP_Query;

abstract class AbstractTemplateApplicantsCacheUpdateHook extends AbstractAction
{
    private ?array $applyRules = null;

    protected WP_Query $wpQuery;

    protected BuilderiusTemplateTypesProviderInterface $templateTypesProvider;

    protected ConfigVersions $configVersions;

    protected BuilderiusTemplateChangeSetApplicantsProviderInterface $changeSetApplicantsProvider;

    public function setWpQuery(WP_Query $wpQuery): static
    {
        $this->wpQuery = $wpQuery;

        return $this;
    }

    public function setTemplateTypesProvider(BuilderiusTemplateTypesProviderInterface $templateTypesProvider): static
    {
        $this->templateTypesProvider = $templateTypesProvider;

        return $this;
    }

    public function setConfigVersions(ConfigVersions $configVersions): static
    {
        $this->configVersions = $configVersions;

        return $this;
    }

    public function setChangeSetApplicantsProvider(
        BuilderiusTemplateChangeSetApplicantsProviderInterface $changeSetApplicantsProvider
    ): static
    {
        $this->changeSetApplicantsProvider = $changeSetApplicantsProvider;

        return $this;
    }

    protected function getApplyRules(): ?array
    {
        if ($this->applyRules === null) {
            $types = [];
            foreach ($this->templateTypesProvider->getTypes() as $type) {
                $types[] = $type->getName();
            }
            $technologies = [];
            foreach ($this->templateTypesProvider->getTechnologies() as $technology) {
                $technologies[] = $technology->getName();
            }
            $templatePosts = $this->wpQuery->query([
                'post_type' => BuilderiusTemplatePostType::POST_TYPE,
                'post_status' => get_post_stati(),
                'posts_per_page' => -1,
                'no_found_rows' => true,
                'tax_query' => [
                    'relation' => 'AND',
                    [
                        'taxonomy' => BuilderiusTemplateTypeTaxonomy::NAME,
                        'field' => 'slug',
                        'terms' => $types,
                        'operator' => 'IN'
                    ],
                    [
                        'taxonomy' => BuilderiusTemplateTechnologyTaxonomy::NAME,
                        'field' => 'slug',
                        'terms' => $technologies,
                        'operator' => 'IN'
                    ]
                ]
            ]);
            $data = [];
            foreach ($templatePosts as $templatePost) {
                $applyRulesConfig = json_decode(get_post_meta($templatePost->ID, BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD, true), true);
                // Exactly the installed versions, not "these or later" as everywhere else.
                if ($this->configVersions->isSatisfied($applyRulesConfig['version'] ?? null, true)) {
                    $data[md5(serialize($applyRulesConfig))] = $applyRulesConfig;
                }
            }

            $this->applyRules = $data;
        }

        return $this->applyRules;
    }

    /**
     * @param BuilderiusTemplateApplicant $a
     * @param BuilderiusTemplateApplicant $b
     * @return int
     */
    public static function sortApplicants(BuilderiusTemplateApplicant $a, BuilderiusTemplateApplicant $b): int
    {
        $aLabel = $a->getLabel();
        $bLabel = $b->getLabel();
        if ($a->getLabel() == $b->getLabel()) {
            return 0;
        }

        return ($aLabel < $bLabel) ? -1 : 1;
    }
}