<?php
/**
 * Plugin Name:       Approvia – AI Blog Posts with Email Approval
 * Plugin URI:        https://github.com/vegasmadrid/Blog-IA
 * Description:       Writes an SEO-optimised blog post every day with the AI you choose (free options included), adds a featured image (free AI image or free stock photo) and emails it to you: one click approves and publishes it.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Javier Vegas Serrano
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       approvia
 * Domain Path:       /languages
 *
 * @package Approvia
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'APPROVIA_VERSION', '1.0.0' );
define( 'APPROVIA_FILE', __FILE__ );
define( 'APPROVIA_DIR', plugin_dir_path( __FILE__ ) );
define( 'APPROVIA_URL', plugin_dir_url( __FILE__ ) );

require_once APPROVIA_DIR . 'includes/class-approvia-settings.php';
require_once APPROVIA_DIR . 'includes/class-approvia-logger.php';
require_once APPROVIA_DIR . 'includes/class-approvia-gemini-client.php';
require_once APPROVIA_DIR . 'includes/class-approvia-ai.php';
require_once APPROVIA_DIR . 'includes/class-approvia-seo.php';
require_once APPROVIA_DIR . 'includes/class-approvia-image.php';
require_once APPROVIA_DIR . 'includes/class-approvia-generator.php';
require_once APPROVIA_DIR . 'includes/class-approvia-site-analyzer.php';
require_once APPROVIA_DIR . 'includes/class-approvia-review.php';
require_once APPROVIA_DIR . 'includes/class-approvia-cron.php';
require_once APPROVIA_DIR . 'includes/class-approvia-admin.php';
require_once APPROVIA_DIR . 'includes/class-approvia-migration.php';

register_activation_hook(
	__FILE__,
	static function () {
		Approvia_Migration::run();
		Approvia_Cron::activate();
	}
);
register_deactivation_hook( __FILE__, array( 'Approvia_Cron', 'deactivate' ) );

add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'approvia', false, dirname( plugin_basename( APPROVIA_FILE ) ) . '/languages' );

		Approvia_Migration::maybe_run();
		Approvia_Cron::init();
		Approvia_Review::init();
		Approvia_SEO::init();

		if ( is_admin() ) {
			Approvia_Admin::init();
		}
	}
);
