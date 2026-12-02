<?php
/**
 * Global psr/container 2.0 and psr/log 3.0 interfaces, as bundled unscoped by
 * newer plugins. Declared return types: implementations must declare them too.
 */

namespace Psr\Container {
	interface ContainerInterface {
		public function get( string $id );
		public function has( string $id ): bool;
	}
	interface ContainerExceptionInterface extends \Throwable {}
	interface NotFoundExceptionInterface extends ContainerExceptionInterface {}
}

namespace Psr\Log {
	interface LoggerInterface {
		public function emergency( string|\Stringable $message, array $context = array() ): void;
		public function alert( string|\Stringable $message, array $context = array() ): void;
		public function critical( string|\Stringable $message, array $context = array() ): void;
		public function error( string|\Stringable $message, array $context = array() ): void;
		public function warning( string|\Stringable $message, array $context = array() ): void;
		public function notice( string|\Stringable $message, array $context = array() ): void;
		public function info( string|\Stringable $message, array $context = array() ): void;
		public function debug( string|\Stringable $message, array $context = array() ): void;
		public function log( $level, string|\Stringable $message, array $context = array() ): void;
	}
	interface LoggerAwareInterface {
		public function setLogger( LoggerInterface $logger ): void;
	}
}
