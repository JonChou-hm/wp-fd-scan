<?php

namespace Builderius\Bundle\ModuleBundle\Model;

use Builderius\Swoop\Bundle\AssetBundle\Model\AssetAwareInterface;
use Builderius\Swoop\Bundle\AssetBundle\Model\AssetInterface;
use Builderius\Swoop\Bundle\AssetBundle\Model\InlineAssetAwareInterface;
use Builderius\Swoop\Bundle\AssetBundle\Model\InlineAssetInterface;
use Exception;

class AssetAwareBuilderiusContainerModuleDecorator extends BuilderiusContainerModuleDecorator implements
    AssetAwareInterface,
    InlineAssetAwareInterface
{
    /**
     * @throws Exception
     */
    public function __construct(BuilderiusModuleInterface $module)
    {
        if (!$module instanceof BuilderiusContainerModuleInterface) {
            throw new Exception(
                sprintf(
                    '%s can decorate only classes which implements %s',
                    self::class,
                    BuilderiusContainerModuleInterface::class
                )
            );
        }
        if (!$module instanceof AssetAwareInterface) {
            throw new Exception(
                sprintf(
                    '%s can decorate only classes which implements %s',
                    self::class,
                    AssetAwareInterface::class
                )
            );
        }
        parent::__construct($module);
    }

    public function hasAssets(): bool
    {
        return $this->module->hasAssets();
    }

    /**
     * @inheritDoc
     */
    public function getAssets(): array
    {
        return $this->module->getAssets();
    }

    public function addAsset(AssetInterface $asset): static
    {
        $this->module->addAsset($asset);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function setAssets(array $assets): static
    {
        $this->module->setAssets($assets);

        return $this;
    }

    public function hasInlineAssets(): bool
    {
        return $this->module->hasInlineAssets();
    }

    /**
     * @inheritDoc
     */
    public function getInlineAssets(): array
    {
        return $this->module->getInlineAssets();
    }

    public function addInlineAsset(InlineAssetInterface $inlineAsset): static
    {
        $this->module->addInlineAsset($inlineAsset);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function setInlineAssets(array $inlineAssets): static
    {
        $this->module->setInlineAssets($inlineAssets);

        return $this;
    }
}