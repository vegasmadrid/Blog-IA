<?php
/**
 * Limpieza al desinstalar el plugin.
 *
 * Borra los ajustes y el historial. Las entradas e imágenes generadas se conservan.
 *
 * @package BlogIAGemini
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'bia_settings' );
delete_option( 'bia_log' );
delete_option( 'bia_topic_index' );
delete_option( 'bia_settings_backup' );
delete_option( 'bia_used_stock' );
wp_clear_scheduled_hook( 'bia_daily_generation' );
wp_clear_scheduled_hook( 'bia_generate_single' );
delete_post_meta_by_key( '_bia_review_token' );
delete_post_meta_by_key( '_bia_review_expires' );
