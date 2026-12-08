<?php

namespace Builderius\Bundle\LayoutBundle\Provider;

use Builderius\Bundle\LayoutBundle\Model\BuilderiusLayoutInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;

class StandardBuilderiusLayoutsProvider implements BuilderiusLayoutsProviderInterface
{
    private array $layoutsByTechs = [];

    public function __construct(private BuilderiusRuntimeObjectCache $cache)
    {
    }

    public function addLayout(BuilderiusLayoutInterface $layout): static
    {
        $originalImage = $layout->getImage();
        if (!empty($originalImage) && !str_contains($originalImage, 'base64,')) {
            if (false === file_get_contents($originalImage, 0, null, 0, 1)) {
                $array = explode('wp-content', $originalImage);
                if (isset($array[1])) {
                    $image = sprintf('%s/wp-content%s', get_site_url(), $array[1]);
                    $layout->setImage($image);
                }
            }
        }
        foreach ($layout->getTechnologies() as $technology) {
            if (!isset($this->layoutsByTechs[$technology])) {
                $this->layoutsByTechs[$technology] = [];
            }
            if (!in_array($layout, $this->layoutsByTechs[$technology])) {
                $this->layoutsByTechs[$technology][$layout->getName()] = $layout;
            }
        }

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getLayouts(string $technology): array
    {
        $layouts = $this->cache->get(sprintf('builderius_%s_standard_layouts', $technology));
        if (false === $layouts) {
            if (!isset($this->layoutsByTechs[$technology])) {
                return [];
            }

            $layouts = $this->layoutsByTechs[$technology];
            $this->cache->set(sprintf('builderius_%s_standard_layouts', $technology), $layouts);
        }

        return $layouts;
    }

    public function getLayout(string $name, string $technology): ?BuilderiusLayoutInterface
    {
        if ($this->hasLayout($name, $technology)) {
            return $this->getLayouts($technology)[$name];
        }

        return null;
    }

    public function hasLayout(string $name, string $technology): bool
    {
        return array_key_exists($name, $this->getLayouts($technology));
    }
}
