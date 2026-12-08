<?php

namespace Builderius\Bundle\TemplateBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicant;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Factory\BuilderiusTemplateFromPostFactory;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplate;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateInterface;
use Builderius\Bundle\TemplateBundle\Provider\Applicant\BuilderiusTemplateApplicantsProviderInterface;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTechnologyTaxonomy;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTypeTaxonomy;
use Builderius\Bundle\BuilderBundle\Hook\BuilderiusRedirectHandlerHook;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

class BuilderiusTemplateApplicantsResolver implements GraphQLFieldResolverInterface
{
    public function __construct(
        private \WP_Query $wpQuery,
        private BuilderiusTemplateApplicantsProviderInterface $applicantsProvider,
        private BuilderiusTemplateFromPostFactory $builderiusTemplateFromPostFactory,
        private BuilderiusRuntimeObjectCache $cache
    ) {
    }

    public function getTypeNames(): array
    {
        return ['BuilderiusTemplate'];
    }

    public function getFieldName(): string
    {
        return 'applicants';
    }

    public function getSortOrder(): int
    {
        return 10;
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        return true;
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        /** @var BuilderiusTemplateInterface $template */
        $template = $objectValue;
        if ($template) {
            $id = $template->getId();
            $data = $this->cache->get('builderius_template_applicants' .  $id);
            if (false === $data) {
                $data = [];
                $type = $template->getType();
                $technology = $template->getTechnology();
                $sortOrder = $template->getSortOrder();

                $applicants = $this->applicantsProvider->getApplicants($template->getApplyRulesConfig());
                if (!empty($applicants)) {
                    $sameTypeTemplatePostsWithHigherPriority = [];
                    $higherPriorityTypeTemplatePosts = [];
                    $query = [
                        'post_type' => BuilderiusTemplatePostType::POST_TYPE,
                        'post_status' => ['publish', 'future'],
                        'post__not_in' => [$id],
                        'posts_per_page' => -1,
                        'no_found_rows' => true,
                        'tax_query' => [
                            'relation' => 'AND',
                            [
                                'taxonomy' => BuilderiusTemplateTypeTaxonomy::NAME,
                                'field' => 'slug',
                                'terms' => [$type],
                                'operator' => 'IN'
                            ],
                            [
                                'taxonomy' => BuilderiusTemplateTechnologyTaxonomy::NAME,
                                'field' => 'slug',
                                'terms' => [$technology],
                                'operator' => 'IN'
                            ]
                        ]
                    ];
                    if ($template->getType() !== 'hook') {
                        $sameTypeQuery = $query;
                        $sameTypeQuery['meta_key'] = BuilderiusTemplate::SORT_ORDER_FIELD;
                        $sameTypeQuery['meta_value_num'] = $sortOrder;
                        $sameTypeQuery['meta_compare'] = '<=';
                        $sameTypeTemplatePostsWithHigherPriority = $this->wpQuery->query($sameTypeQuery);
                    }
                    if (in_array($template->getType(), ['hook', 'regular'])) {
                        $priorityTypeQuery = $query;
                        $priorityTypeQuery['tax_query'][0]['terms'] = ['hook', 'regular'];
                        $priorityTypeQuery['tax_query'][0]['operator'] = 'NOT IN';
                        $higherPriorityTypeTemplatePosts = $this->wpQuery->query($priorityTypeQuery);
                    }
                    $templatePostsWithHigherPriority = array_merge(
                        $sameTypeTemplatePostsWithHigherPriority,
                        $higherPriorityTypeTemplatePosts
                    );
                    $post_ids = [];

                    foreach ($templatePostsWithHigherPriority as $post) {
                        if (!in_array($post->ID, $post_ids)) {
                            $post_ids[] = $post->ID;
                        }
                    }
                    // Build notice map for higher priority type templates (add notice)
                    $higherPriorityTypeNoticesMap = [];
                    if (!empty($higherPriorityTypeTemplatePosts)) {
                        foreach ($higherPriorityTypeTemplatePosts as $templatePostWithHigherPriority) {
                            $templateWithHigherPriority = $this->builderiusTemplateFromPostFactory
                                ->createTemplate($templatePostWithHigherPriority);
                            if (
                                !in_array($templateWithHigherPriority->getType(), ['hook', 'regular']) &&
                                in_array($template->getType(), ['hook', 'regular'])
                            ) {
                                try {
                                    $higherPriorityTypeApplicants = $this->applicantsProvider
                                        ->getApplicants($templateWithHigherPriority->getApplyRulesConfig());
                                    
                                    foreach ($higherPriorityTypeApplicants as $higherPriorityTypeApplicant) {
                                        $url = $higherPriorityTypeApplicant->getUrl();
                                        
                                        // Store the template for each URL
                                        if (!isset($higherPriorityTypeNoticesMap[$url])) {
                                            $higherPriorityTypeNoticesMap[$url] = $templateWithHigherPriority;
                                        }
                                    }
                                } catch (\Exception) {
                                    continue;
                                }
                            }
                        }
                    }

                    // Build notice map for same type templates with higher priority (add notice)
                    $sameTypeNoticesMap = [];
                    if (!empty($sameTypeTemplatePostsWithHigherPriority)) {
                        foreach ($sameTypeTemplatePostsWithHigherPriority as $templatePostWithHigherPriority) {
                            $templateWithHigherPriority = $this->builderiusTemplateFromPostFactory
                                ->createTemplate($templatePostWithHigherPriority);
                            if (
                                $template->getType() === $templateWithHigherPriority->getType() &&
                                (
                                    $templateWithHigherPriority->getSortOrder() < $sortOrder ||
                                    (
                                        $templateWithHigherPriority->getSortOrder() == $sortOrder &&
                                        $templateWithHigherPriority->getId() < $template->getId()
                                    )
                                )
                            ) {
                                try {
                                    $higherPriorityApplicants = $this->applicantsProvider
                                        ->getApplicants($templateWithHigherPriority->getApplyRulesConfig());
                                    
                                    foreach ($higherPriorityApplicants as $higherPriorityApplicant) {
                                        $url = $higherPriorityApplicant->getUrl();
                                        
                                        // Store the highest priority template for each URL (lowest sort_order wins)
                                        if (!isset($sameTypeNoticesMap[$url]) || 
                                            $templateWithHigherPriority->getSortOrder() < $sameTypeNoticesMap[$url]['sortOrder'] ||
                                            ($templateWithHigherPriority->getSortOrder() == $sameTypeNoticesMap[$url]['sortOrder'] && 
                                             $templateWithHigherPriority->getId() < $sameTypeNoticesMap[$url]['id'])) {
                                            
                                            $sameTypeNoticesMap[$url] = [
                                                'template' => $templateWithHigherPriority,
                                                'sortOrder' => $templateWithHigherPriority->getSortOrder(),
                                                'id' => $templateWithHigherPriority->getId()
                                            ];
                                        }
                                    }
                                } catch (\Exception) {
                                    continue;
                                }
                            }
                        }
                    }

                    // Add applicants with notices for both same type and higher priority type templates
                    foreach ($applicants as $k => $applicant) {
                        $notices = $applicant->getNotices();
                        $applicantUrl = $applicant->getUrl();
                        
                        // Add notice for same type templates with higher priority
                        if (isset($sameTypeNoticesMap[$applicantUrl])) {
                            $higherPriorityTemplate = $sameTypeNoticesMap[$applicantUrl]['template'];
                            $notice = sprintf(
                                __('There is a template with higher priority "%s" which applies to this page. In builder mode you can edit the current template with "%s - %s", but on frontend the template "%s" will be applied.', 'builderius'),
                                $higherPriorityTemplate->getTitle(),
                                $applicant->getLabel(),
                                $applicant->getUrl(),
                                $higherPriorityTemplate->getTitle()
                            );
                            $notices[] = $notice;
                        }
                        
                        // Add notice for higher priority type templates
                        if (isset($higherPriorityTypeNoticesMap[$applicantUrl])) {
                            $higherPriorityTypeTemplate = $higherPriorityTypeNoticesMap[$applicantUrl];
                            $notice = sprintf(
                                __('There is a template with higher priority "%s" which applies to this page. In builder mode you can edit the current template with "%s - %s", but on frontend the template "%s" will be applied.', 'builderius'),
                                $higherPriorityTypeTemplate->getTitle(),
                                $applicant->getLabel(),
                                $applicant->getUrl(),
                                $higherPriorityTypeTemplate->getTitle()
                            );
                            $notices[] = $notice;
                        }
                        
                        // Add notice if redirect was detected for this URL
                        /*if (BuilderiusRedirectHandlerHook::wasRedirectDetected($applicantUrl)) {
                            $notice = __('Redirect detected for this page - the redirect was blocked to maintain builder mode functionality.', 'builderius');
                            $notices[] = $notice;
                        }*/
                        
                        $data[] = [
                            'name' => $k,
                            BuilderiusTemplateApplicant::LABEL_FIELD => __($applicant->getLabel(), 'builderius'),
                            BuilderiusTemplateApplicant::URL_FIELD => $applicant->getUrl(),
                            BuilderiusTemplateApplicant::CATEGORY_FIELD => __($applicant->getCategory(), 'builderius'),
                            BuilderiusTemplateApplicant::SORT_ORDER_FIELD => $applicant->getSortOrder(),
                            BuilderiusTemplateApplicant::NOTICES_FIELD => $notices
                        ];
                    }
                }
                $this->cache->set('builderius_template_applicants' .  $id, $data);
            }
            if (isset($args['limit'])) {
                return array_slice($data, 0, $args['limit']);
            }

            return $data;
        }

        return [];
    }
}