<?php
/**
 * Global psr/log 3.0 as bundled unscoped by newer plugins. Union types, so
 * PHP 8+ only.
 */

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
