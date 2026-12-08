<?php

namespace Builderius\Bundle\TemplateBundle\Provider\Applicant;

use Builderius\Bundle\TemplateBundle\Applicant\Provider\BuilderiusTemplateLocationApplicantsProviderInterface;
use Builderius\Bundle\TemplateBundle\Hook\AbstractTemplateApplicantsCacheUpdateHook;

class BuilderiusTemplateApplicantsProvider implements BuilderiusTemplateApplicantsProviderInterface
{
    const CACHE_KEY = 'builderius_template_applicants';

    public function __construct(
        private BuilderiusTemplateLocationApplicantsProviderInterface $applicantsProvider
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getApplicants(?array $applyRulesConfig = null): array
    {
        try {
            $serializedConfig = md5(serialize($applyRulesConfig));
            $cachedApplicants = wp_cache_get(self::CACHE_KEY);
            if (false === $cachedApplicants || !isset($cachedApplicants[$serializedConfig])) {
                if (false === $cachedApplicants) {
                    $cachedApplicants = [];
                }
                $applicants = [];
                if (empty($applyRulesConfig)) {
                    return $applicants;
                }
                $location = $applyRulesConfig['location'] ?? null;
                // A template saved with no real location (e.g. an empty array
                // from an API caller) has no applicants — without this guard the
                // string-typed provider below throws a TypeError, which is an
                // \Error the catch clause never saw, killing the whole builder
                // boot localization.
                if (!is_string($location) || $location === '') {
                    return [];
                }
                $conditions = $applyRulesConfig['conditions'] ?? [];
                // Same guard as location: the providers below type-hint
                // `array $conditions` — a malformed config (string/null/object)
                // must degrade to "no conditions", not a TypeError.
                if (!is_array($conditions)) {
                    $conditions = [];
                }

                $cachedApplicants[$serializedConfig] = $this->applicantsProvider->getApplicants($location, $conditions);
                uasort($cachedApplicants[$serializedConfig], [AbstractTemplateApplicantsCacheUpdateHook::class, 'sortApplicants']);
                wp_cache_set(self::CACHE_KEY, $cachedApplicants);
            }

            return $cachedApplicants[$serializedConfig];
        } catch (\Throwable) {
            // \Throwable, not \Exception: TypeErrors from malformed rule
            // configs must degrade to "no applicants", never a fatal.
            return [];
        }
    }
}