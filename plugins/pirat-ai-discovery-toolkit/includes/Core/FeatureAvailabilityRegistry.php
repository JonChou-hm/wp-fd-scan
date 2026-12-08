<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Core;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Edition-neutral availability probes for optional feature implementations.
 * Registration must not execute the feature; probes are evaluated only when queried.
 */
final class FeatureAvailabilityRegistry
{
    /** @var array<string,array<string,callable>> */
    private static array $providers = [];

    /** @var array<string,list<string>> */
    private static array $providerFeatures = [];

    /**
     * @param array<mixed> $features
     */
    public static function register(string $providerId, array $features, callable $probe): void
    {
        $providerId = trim($providerId);
        if ($providerId === '' || !preg_match('/^[a-z0-9._-]+$/', $providerId)) {
            throw new \InvalidArgumentException('Feature provider ID is invalid.');
        }
        if ($features === []) {
            throw new \InvalidArgumentException('Feature provider must declare at least one feature.');
        }

        $normalized = [];
        foreach ($features as $feature) {
            if (!is_string($feature) || !preg_match('/^[a-z0-9_]+$/', $feature)) {
                throw new \InvalidArgumentException('Feature ID is invalid.');
            }
            if (isset($normalized[$feature])) {
                throw new \InvalidArgumentException('Feature provider contains a duplicate feature.');
            }
            $normalized[$feature] = true;
        }

        foreach (self::$providerFeatures[$providerId] ?? [] as $oldFeature) {
            unset(self::$providers[$oldFeature][$providerId]);
            if ((self::$providers[$oldFeature] ?? []) === []) {
                unset(self::$providers[$oldFeature]);
            }
        }

        $featureIds = array_keys($normalized);
        foreach ($featureIds as $feature) {
            self::$providers[$feature][$providerId] = $probe;
        }
        self::$providerFeatures[$providerId] = $featureIds;
    }

    public static function available(string $feature): bool
    {
        foreach (self::$providers[$feature] ?? [] as $probe) {
            if ($probe($feature) === true) {
                return true;
            }
        }
        return false;
    }

    /** @return list<string> */
    public static function provider_ids(string $feature): array
    {
        return array_keys(self::$providers[$feature] ?? []);
    }
}
