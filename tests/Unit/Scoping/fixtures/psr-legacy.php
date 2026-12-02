<?php
/**
 * Global psr/container 1.0 and psr/log 1.0 interfaces, as bundled unscoped by
 * older plugins. Untyped parameters: implementations may not narrow them.
 */

namespace Psr\Container {
	interface ContainerInterface {
		public function get( $id );
		public function has( $id );
	}
	interface ContainerExceptionInterface {}
	interface NotFoundExceptionInterface extends ContainerExceptionInterface {}
}

namespace Psr\Log {
	interface LoggerInterface {
		public function emergency( $message, array $context = array() );
		public function alert( $message, array $context = array() );
		public function critical( $message, array $context = array() );
		public function error( $message, array $context = array() );
		public function warning( $message, array $context = array() );
		public function notice( $message, array $context = array() );
		public function info( $message, array $context = array() );
		public function debug( $message, array $context = array() );
		public function log( $level, $message, array $context = array() );
	}
	interface LoggerAwareInterface {
		public function setLogger( LoggerInterface $logger );
	}
}
