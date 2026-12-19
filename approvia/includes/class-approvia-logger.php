<?php
/**
 * Registro sencillo de actividad (últimas 50 entradas).
 *
 * @package Approvia
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Guarda un historial corto en la opción `approvia_log`.
 */
class Approvia_Logger {

	const OPTION = 'approvia_log';
	const MAX    = 50;

	/**
	 * Añade una línea al historial.
	 *
	 * @param string $level   info|error.
	 * @param string $message Mensaje.
	 */
	public static function log( $level, $message ) {
		$log = get_option( self::OPTION, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		array_unshift(
			$log,
			array(
				'time'    => time(),
				'level'   => 'error' === $level ? 'error' : 'info',
				'message' => wp_strip_all_tags( (string) $message ),
			)
		);
		update_option( self::OPTION, array_slice( $log, 0, self::MAX ), false );

		if ( 'error' === $level && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( '[Approvia] ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}

	/**
	 * Devuelve el historial.
	 *
	 * @return array
	 */
	public static function entries() {
		$log = get_option( self::OPTION, array() );
		return is_array( $log ) ? $log : array();
	}
}
