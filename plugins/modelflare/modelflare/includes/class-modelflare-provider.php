<?php
/**
 * Modelflare provider for the WordPress AI Client.
 *
 * @package Modelflare
 */

namespace Modelflare;

use RuntimeException;
use WordPress\AiClient\Providers\ApiBasedImplementation\AbstractApiProvider;
use WordPress\AiClient\Providers\ApiBasedImplementation\ListModelsApiBasedProviderAvailability;
use WordPress\AiClient\Providers\Contracts\ModelMetadataDirectoryInterface;
use WordPress\AiClient\Providers\Contracts\ProviderAvailabilityInterface;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Http\Enums\RequestAuthenticationMethod;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;

defined( 'ABSPATH' ) || exit;

class ModelflareProvider extends AbstractApiProvider {

	protected static function baseUrl(): string {
		return modelflare_base_url();
	}

	protected static function createModel( ModelMetadata $model_metadata, ProviderMetadata $provider_metadata ): ModelInterface {
		foreach ( $model_metadata->getSupportedCapabilities() as $capability ) {
			if ( $capability->isTextGeneration() ) {
				return new ModelflareTextGenerationModel( $model_metadata, $provider_metadata );
			}
		}
		throw new RuntimeException( 'The selected Modelflare model does not support text generation.' );
	}

	protected static function createProviderMetadata(): ProviderMetadata {
		return new ProviderMetadata(
			'modelflare',
			'Modelflare',
			ProviderTypeEnum::cloud(),
			'https://modelflare.dev/keys',
			RequestAuthenticationMethod::apiKey(),
			__( 'One Smart API Key for every model available to your Modelflare account.', 'modelflare' ),
			plugin_dir_path( MODELFLARE_PLUGIN_FILE ) . 'assets/logo.png'
		);
	}

	protected static function createProviderAvailability(): ProviderAvailabilityInterface {
		return new ListModelsApiBasedProviderAvailability( static::modelMetadataDirectory() );
	}

	protected static function createModelMetadataDirectory(): ModelMetadataDirectoryInterface {
		return new ModelflareModelMetadataDirectory();
	}
}
