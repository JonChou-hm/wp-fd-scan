<?php
/**
 * Catalog of shipping services supported by the public API.
 *
 * @package CepCerto
 */

namespace CepCerto\Domain\Shipping;

final class ShippingServiceCatalog {
	/**
	 * @return array<string, ShippingServiceDefinitionInterface>
	 */
	public function all() {
		$definitions = array(
			new ShippingServiceDefinition( 'PAC', 'valor_pac', 'prazo_pac' ),
			new ShippingServiceDefinition( 'SEDEX', 'valor_sedex', 'prazo_sedex' ),
			new ShippingServiceDefinition( 'JADLOG_PACKAGE', 'valor_jadlog_package', 'prazo_jadlog_package' ),
			new ShippingServiceDefinition( 'JADLOG_DOTCOM', 'valor_jadlog_dotcom', 'prazo_jadlog_dotcom' ),
			new ShippingServiceDefinition( 'LOGGI', 'valor_loggi', 'prazo_loggi' ),
		);

		$indexed = array();
		foreach ( $definitions as $definition ) {
			$indexed[ $definition->service() ] = $definition;
		}

		return $indexed;
	}

	/**
	 * @param string $service Public service identifier.
	 * @return ShippingServiceDefinitionInterface|null
	 */
	public function find( $service ) {
		$definitions = $this->all();
		$key         = strtoupper( (string) $service );

		return isset( $definitions[ $key ] ) ? $definitions[ $key ] : null;
	}
}
