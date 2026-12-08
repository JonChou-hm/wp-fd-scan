<?php

namespace Builderius\Bundle\ImportExportBundle\Validation;

use Builderius\Bundle\TemplateBundle\Converter\ConfigToHierarchicalConfigConverter;

class ImageReferenceValidator
{
    /**
     * Validate image references across all sub_modules of a release.
     *
     * @return array<array{template: string, module: string, setting: string, url: string}>
     */
    public function validateRelease(array $subModules): array
    {
        $uploadDir = wp_get_upload_dir();
        $baseUrl = $uploadDir['baseurl'];
        $baseDir = $uploadDir['basedir'];
        $warnings = [];

        foreach ($subModules as $subModule) {
            $templateName = $subModule['name'] ?? '';
            $config = is_array($subModule['content_config']) ? $subModule['content_config'] : [];
            $warnings = array_merge(
                $warnings,
                $this->validateContentConfig($config, $templateName, $baseUrl, $baseDir)
            );
        }

        return $warnings;
    }

    /**
     * Validate image references in a single content_config.
     *
     * @return array<array{template: string, module: string, setting: string, url: string}>
     */
    public function validateContentConfig(
        array $config,
        string $templateName = '',
        string $baseUrl = '',
        string $baseDir = ''
    ): array {
        if ($baseUrl === '') {
            $uploadDir = wp_get_upload_dir();
            $baseUrl = $uploadDir['baseurl'];
            $baseDir = $uploadDir['basedir'];
        }

        $warnings = [];
        $checked = [];

        $modules = $config[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY] ?? [];
        foreach ($modules as $moduleId => $modConf) {
            foreach ($modConf['settings'] ?? [] as $settConf) {
                $this->collectWarnings($settConf, $baseUrl, $baseDir, $templateName, $moduleId, $checked, $warnings);
            }
        }

        if (isset($config['template']['settings']) && is_array($config['template']['settings'])) {
            foreach ($config['template']['settings'] as $settConf) {
                $this->collectWarnings($settConf, $baseUrl, $baseDir, $templateName, '__template__', $checked, $warnings);
            }
        }

        return $warnings;
    }

    private function collectWarnings(
        array $settConf,
        string $baseUrl,
        string $baseDir,
        string $templateName,
        string $moduleId,
        array &$checked,
        array &$warnings
    ): void {
        $urls = $this->extractImageUrls($settConf, $baseUrl);
        foreach ($urls as $url) {
            if (!isset($checked[$url])) {
                $checked[$url] = $this->fileExistsForUrl($url, $baseUrl, $baseDir);
            }
            if (!$checked[$url]) {
                $warnings[] = [
                    'template' => $templateName,
                    'module' => $moduleId,
                    'setting' => $settConf['name'],
                    'url' => $url,
                ];
            }
        }
    }

    /**
     * Extract all image URLs from a module setting that reference the uploads directory.
     *
     * Mirrors the URL extraction logic of each ImportExport attachment converter.
     *
     * @return string[]
     */
    private function extractImageUrls(array $settConf, string $baseUrl): array
    {
        $urls = [];
        $name = $settConf['name'] ?? '';
        $value = $settConf['value'] ?? null;

        if ($value === null) {
            return $urls;
        }

        switch ($name) {
            case 'src':
                if (isset($value['a1']) && is_string($value['a1']) && str_contains($value['a1'], $baseUrl)) {
                    $urls[] = $value['a1'];
                }
                break;

            case 'backgroundImage':
                if (is_array($value)) {
                    foreach ($value as $brkpConf) {
                        if (!is_array($brkpConf)) {
                            continue;
                        }
                        foreach ($brkpConf as $psdConf) {
                            if (!is_array($psdConf) || !isset($psdConf['i1']) || !is_array($psdConf['i1'])) {
                                continue;
                            }
                            foreach ($psdConf['i1'] as $settItm) {
                                if (isset($settItm['b1']) && $settItm['b1'] === 'image'
                                    && isset($settItm['a1']) && is_string($settItm['a1'])
                                    && str_contains($settItm['a1'], $baseUrl)
                                ) {
                                    $urls[] = $settItm['a1'];
                                }
                            }
                        }
                    }
                }
                break;

            case 'css':
                if (is_string($value)) {
                    $escapedBaseUrl = preg_quote($baseUrl, '/');
                    if (preg_match_all('/url\(["\']?(' . $escapedBaseUrl . '[^\s)"\']*)/', $value, $matches)) {
                        $urls = array_merge($urls, $matches[1]);
                    }
                }
                break;

            case 'cssVars':
            case 'modCssVars':
                if (is_array($value)) {
                    foreach ($value as $brkpConf) {
                        if (!is_array($brkpConf)) {
                            continue;
                        }
                        foreach ($brkpConf as $psdConf) {
                            if (!is_array($psdConf) || !isset($psdConf['i1']) || !is_array($psdConf['i1'])) {
                                continue;
                            }
                            foreach ($psdConf['i1'] as $settItm) {
                                if (isset($settItm['a1']) && in_array($settItm['a1'], ['image', 'any-value'], true)
                                    && isset($settItm['b2']) && is_string($settItm['b2'])
                                    && str_contains($settItm['b2'], $baseUrl)
                                ) {
                                    $urls[] = $settItm['b2'];
                                }
                            }
                        }
                    }
                }
                break;

            case 'dataVars':
                $items = [];
                if (isset($value['i1']) && is_array($value['i1'])) {
                    $items = $value['i1'];
                } elseif (is_array($value) && !isset($value['i1'])) {
                    $items = $value;
                }
                foreach ($items as $settItm) {
                    if (isset($settItm['a1']) && in_array($settItm['a1'], ['string', 'expression'], true)
                        && isset($settItm['c1']) && is_string($settItm['c1'])
                        && str_contains($settItm['c1'], $baseUrl)
                    ) {
                        $urls[] = $settItm['c1'];
                    }
                }
                break;

            case 'htmlAttribute':
                if (isset($value['i1']) && is_array($value['i1'])) {
                    foreach ($value['i1'] as $settItm) {
                        if (isset($settItm['b1']) && is_string($settItm['b1'])
                            && str_contains($settItm['b1'], $baseUrl)
                        ) {
                            $urls[] = $settItm['b1'];
                        }
                    }
                } elseif (is_array($value) && !isset($value['i1'])) {
                    foreach ($value as $settItm) {
                        if (isset($settItm['value']) && is_string($settItm['value'])
                            && str_contains($settItm['value'], $baseUrl)
                        ) {
                            $urls[] = $settItm['value'];
                        }
                    }
                }
                break;

            case 'listStyle':
                if (is_array($value)) {
                    foreach ($value as $brkpConf) {
                        if (!is_array($brkpConf)) {
                            continue;
                        }
                        foreach ($brkpConf as $psdConf) {
                            if (isset($psdConf['c1']) && is_string($psdConf['c1'])
                                && str_contains($psdConf['c1'], $baseUrl)
                            ) {
                                $urls[] = $psdConf['c1'];
                            }
                        }
                    }
                }
                break;
        }

        return $urls;
    }

    /**
     * Convert an upload URL to a filesystem path and check if the file exists.
     */
    private function fileExistsForUrl(string $url, string $baseUrl, string $baseDir): bool
    {
        $filePath = str_replace($baseUrl, $baseDir, $url);

        return file_exists($filePath);
    }
}
