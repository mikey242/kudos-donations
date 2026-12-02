<?php
/**
 * Global psr/container 2.0 as bundled unscoped by newer plugins. Declared
 * return types: implementations must declare them too.
 */

namespace Psr\Container {
	interface ContainerInterface {
		public function get( string $id );
		public function has( string $id ): bool;
	}
	interface ContainerExceptionInterface extends \Throwable {}
	interface NotFoundExceptionInterface extends ContainerExceptionInterface {}
}
