<?php
/**
 * Importa los ajustes del plugin anterior ("Blog con IA" / "Blog IA con Gemini").
 *
 * @package Approvia
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Migración de datos.
 */
class Approvia_Migration {

	/**
	 * Opción que guarda la versión de datos.
	 */
	const DB_OPTION = 'approvia_db_version';

	/**
	 * Ejecuta la migración una sola vez.
	 */
	public static function maybe_run() {
		if ( get_option( self::DB_OPTION ) ) {
			return;
		}
		self::run();
	}

	/**
	 * Copia las opciones antiguas (bia_*) y renombra los metadatos de las entradas.
	 * Los datos antiguos no se borran: el plugin anterior sigue funcionando hasta que se desactive.
	 */
	public static function run() {
		global $wpdb;

		if ( false === get_option( Approvia_Settings::OPTION ) ) {
			$map = array(
				'bia_settings'        => 'approvia_settings',
				'bia_log'             => 'approvia_log',
				'bia_topic_index'     => 'approvia_topic_index',
				'bia_settings_backup' => 'approvia_settings_backup',
				'bia_used_stock'      => 'approvia_used_stock',
			);
			$imported = false;
			foreach ( $map as $old => $new ) {
				$value = get_option( $old, null );
				if ( null !== $value && false === get_option( $new ) ) {
					// Sin pasar por el saneado: los datos ya estaban saneados.
					remove_all_filters( 'sanitize_option_' . $new );
					add_option( $new, $value, '', false );
					$imported = true;
				}
			}

			if ( $imported ) {
				// Copia (no mueve) los metadatos para que los enlaces de aprobación pendientes sigan funcionando.
				$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->prepare(
						"INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value)
						SELECT post_id, CONCAT(%s, SUBSTRING(meta_key, 6)), meta_value FROM {$wpdb->postmeta}
						WHERE meta_key LIKE %s",
						'_approvia_',
						$wpdb->esc_like( '_bia_' ) . '%'
					)
				);
				if ( function_exists( 'wp_cache_flush_group' ) ) {
					wp_cache_flush_group( 'post_meta' );
				}
			}
		}

		update_option( self::DB_OPTION, APPROVIA_VERSION, false );
	}
}
