<?php
/**
 * Loads the plugin's .env file into $_ENV. Development only: neither file is shipped.
 *
 * @link https://code.iseard.media/michael/kudos-donations
 *
 * @copyright 2026 Iseard Media
 */

declare( strict_types=1 );

$kudos_env_file = \dirname( __DIR__ ) . '/.env';
if ( is_readable( $kudos_env_file ) ) {
	foreach ( (array) file( $kudos_env_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $kudos_env_line ) {
		$kudos_env_line = trim( $kudos_env_line );
		if ( '' === $kudos_env_line || '#' === $kudos_env_line[0] || false === strpos( $kudos_env_line, '=' ) ) {
			continue;
		}
		[ $kudos_env_name, $kudos_env_value ] = array_map( 'trim', explode( '=', $kudos_env_line, 2 ) );
		$kudos_env_value                      = trim( $kudos_env_value, '"\'' );
		// Real environment variables win, as with symfony/dotenv.
		if ( ! isset( $_ENV[ $kudos_env_name ] ) ) {
			$_ENV[ $kudos_env_name ] = $kudos_env_value;
		}
	}
}
unset( $kudos_env_file, $kudos_env_line, $kudos_env_name, $kudos_env_value );
