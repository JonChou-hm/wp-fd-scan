<?php

namespace Builderius\Bundle\TemplateBundle\Converter\Version\v1_3_1;

use Builderius\Bundle\TemplateBundle\Converter\Version\BuilderiusTemplateConfigVersionConverterInterface;
use Builderius\Bundle\TemplateBundle\Converter\Version\BuilderiusTemplateConfigVersionOrderedConverterInterface;

class BuilderiusTemplateConfigDataVarsConverter implements BuilderiusTemplateConfigVersionConverterInterface,
    BuilderiusTemplateConfigVersionOrderedConverterInterface
{
    public function getVersion(): ?string
    {
        return '1.3.1';
    }

    public function getOrder(): int
    {
        return 10;
    }

    public function convert(array $config, ?string $ownerPostType = null): array
    {
        if (isset($config['template']['settings']) && is_array($config['template']['settings'])) {
            foreach ($config['template']['settings'] as $i => $settingConfig) {
                if (isset($settingConfig['name']) && $settingConfig['name'] === 'dataVars'
                    && isset($settingConfig['value']) && is_array($settingConfig['value'])) {
                    foreach ($settingConfig['value'] as $j => $dataVar) {
                        if (isset($dataVar['a1']) && $dataVar['a1'] === 'graphQLQuery'
                            && isset($dataVar['b1']) && $dataVar['b1'] === 'wp'
                            && isset($dataVar['c1']) && is_string($dataVar['c1'])) {
                            $config['template']['settings'][$i]['value'][$j]['c1'] =
                                str_replace('post_link: guid', 'post_link: permalink', $dataVar['c1']);
                        }
                    }
                }
            }
        }

        return $config;
    }
}
