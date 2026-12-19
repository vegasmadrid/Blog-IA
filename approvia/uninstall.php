<?php
/**
 * Limpieza al desinstalar el plugin.
 *
 * Borra los ajustes y el historial. Las entradas e imágenes generadas se conservan.
 *
 * @package Approvia
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'approvia_settings' );
delete_option( 'approvia_log' );
delete_option( 'approvia_topic_index' );
delete_option( 'approvia_settings_backup' );
delete_option( 'approvia_used_stock' );
delete_option( 'approvia_db_version' );
wp_clear_scheduled_hook( 'approvia_daily_generation' );
wp_clear_scheduled_hook( 'approvia_generate_single' );
delete_post_meta_by_key( '_approvia_review_token' );
delete_post_meta_by_key( '_approvia_review_expires' );
