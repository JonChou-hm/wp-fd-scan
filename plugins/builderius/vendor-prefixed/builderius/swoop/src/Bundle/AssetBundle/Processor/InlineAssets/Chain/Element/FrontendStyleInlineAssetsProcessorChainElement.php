<?php

namespace Builderius\Swoop\Bundle\AssetBundle\Processor\InlineAssets\Chain\Element;

use Builderius\Swoop\Bundle\AssetBundle\Model\InlineAssetInterface;
class FrontendStyleInlineAssetsProcessorChainElement extends AbstractInlineAssetsProcessorChainElement
{
    protected ?string $assetRegistrationFunction = 'wp_head';
    protected ?string $registrationFunction = 'wp_enqueue_scripts';
    public function isApplicable(string $assetType): bool
    {
        return 'style' === $assetType;
    }
    public function enqueueDependency(InlineAssetInterface $asset): void
    {
        if (!empty($asset->getDependencies())) {
            $wp_styles = wp_styles();
            foreach ($asset->getDependencies() as $dependency) {
                if (in_array($dependency, array_keys($wp_styles->registered))) {
                    $wp_styles->enqueue($dependency);
                }
            }
        }
    }
    public function registerAsset(InlineAssetInterface $asset): void
    {
        echo $this->getFinalContent($asset);
    }
    protected function getFinalContent(InlineAssetInterface $asset): string
    {
        $htmlAttributes = '';
        if (!empty($asset->getAssetData())) {
            $groupedData = [];
            foreach ($asset->getAssetData() as $dataItem) {
                $groupedData[$dataItem->getGroup()][$dataItem->getKey()] = $dataItem->getValue();
            }
            if (isset($groupedData['htmlAttributes'])) {
                $htmlAttributes = $this->generateHtmlAttributes($groupedData['htmlAttributes']);
            }
        }
        return sprintf('<style%s%s%s>%s</style>', $asset->getTagType() ? sprintf(' type="%s"', $asset->getTagType()) : '', $asset->getId() ? sprintf(' id="%s"', $asset->getId()) : '', $htmlAttributes === '' ? '' : sprintf(' %s', $htmlAttributes), self::neutraliseStyleClose((string) $asset->getContent()));
    }
    /**
     * Stop a stylesheet from ending its own <style> element.
     *
     * Between <style> and </style> the HTML parser is not reading CSS — it is
     * watching for the closing tag. The first `</style` ANYWHERE, including
     * inside a string or a comment, ends the element and everything after it
     * becomes markup:
     *
     *     content: "</style><img src=x onerror=alert(1)>"
     *
     * The escape is CSS's own: a backslash before the `/` is ignored by the
     * tokenizer and inside strings, so the declaration still means what it
     * said, while the HTML parser no longer sees a closing tag. Matching is
     * case-insensitive because the HTML parser's is.
     *
     * This sits at the point of printing on purpose. An inline style asset can
     * be registered by any consumer of this bundle, from any source — an
     * imported page, a CSS editor, a plugin building one by hand — and a guard
     * further upstream only covers whoever remembered to call it.
     *
     * AdminStyleInlineAssetsProcessorChainElement extends this class and does
     * not override getFinalContent(), so it is covered too.
     *
     * NOT done for the <script> twin. `<\/` inside JS is only valid within a
     * string literal; in a regex or bare code it is a syntax error, so that one
     * needs its own escape and its own thought rather than this one copied.
     */
    protected static function neutraliseStyleClose(string $css): string
    {
        return (string) preg_replace('~</(?=style)~i', '<\/', $css);
    }
}
