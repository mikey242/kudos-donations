<?php
/**
 * Global psr/container 1.0 as bundled unscoped by older plugins. Untyped
 * parameters: implementations may not narrow them.
 */

namespace Psr\Container {
	interface ContainerInterface {
		public function get( $id );
		public function has( $id );
	}
	interface ContainerExceptionInterface {}
	interface NotFoundExceptionInterface extends ContainerExceptionInterface {}
}
