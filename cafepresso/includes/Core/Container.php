<?php
/**
 * Minimal service container.
 *
 * Deliberately not a full PSR-11 implementation: the product needs singletons,
 * lazy factories and a place to look services up by interface name. Nothing more.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hold services; resolve lazily; cache instances.
 */
final class Container {

	/**
	 * Factories keyed by id.
	 *
	 * @var array<string,callable>
	 */
	private $factories = array();

	/**
	 * Resolved shared instances.
	 *
	 * @var array<string,object>
	 */
	private $instances = array();

	/**
	 * Registers a lazy factory.
	 *
	 * @param string   $id      Service id (class name or interface name).
	 * @param callable $factory Receives the container, returns the service.
	 * @return void
	 */
	public function factory( string $id, callable $factory ): void {
		$this->factories[ $id ] = $factory;
	}

	/**
	 * Registers an already built instance.
	 *
	 * @param string $id       Service id.
	 * @param object $instance Service instance.
	 * @return void
	 */
	public function set( string $id, $instance ): void {
		$this->instances[ $id ] = $instance;
	}

	/**
	 * Whether the service can be resolved.
	 *
	 * @param string $id Service id.
	 * @return bool
	 */
	public function has( string $id ): bool {
		return isset( $this->instances[ $id ] ) || isset( $this->factories[ $id ] );
	}

	/**
	 * Resolves a service. Returns null instead of throwing so that a partially
	 * broken install (e.g. WooCommerce missing) degrades instead of dying.
	 *
	 * @param string $id Service id.
	 * @return object|null
	 */
	public function get( string $id ): ?object {
		if ( isset( $this->instances[ $id ] ) ) {
			return $this->instances[ $id ];
		}

		if ( ! isset( $this->factories[ $id ] ) ) {
			return null;
		}

		$service                  = ( $this->factories[ $id ] )( $this );
		$this->instances[ $id ]   = $service;
		unset( $this->factories[ $id ] );

		return $service;
	}

	/**
	 * All resolved ids, for diagnostics.
	 *
	 * @return string[]
	 */
	public function resolved(): array {
		return array_keys( $this->instances );
	}
}
