<?php

namespace Builderius\Swoop\Bundle\KernelBundle\Bundle;

use Builderius\Swoop\Bundle\KernelBundle\Container\ContainerAwareInterface;
use Builderius\Symfony\Component\DependencyInjection\ContainerBuilder;
use Builderius\Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
interface BundleInterface extends ContainerAwareInterface
{
    /**
     * Boots the Bundle.
     */
    public function boot();
    /**
     * Shutdowns the Bundle.
     */
    public function shutdown();
    /**
     * Builds the bundle.
     */
    public function build(ContainerBuilder $container);
    /**
     * Returns the container extension that should be implicitly loaded.
     */
    public function getContainerExtension(): ?ExtensionInterface;
    /**
     * Returns the bundle name (the class short name).
     */
    public function getName(): string;
    /**
     * Gets the Bundle namespace.
     */
    public function getNamespace(): string;
    /**
     * Gets the Bundle directory path.
     *
     * The path should always be returned as a Unix path (with /).
     */
    public function getPath(): string;
    /**
     * Gets the Plugin name.
     */
    public function getPluginName(): string;
}
