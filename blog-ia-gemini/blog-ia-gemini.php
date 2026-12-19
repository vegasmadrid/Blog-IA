<?php
/**
 * Plugin Name:       Blog con IA
 * Description:       Genera entradas de blog diarias optimizadas para SEO con IA (Gemini, Groq, Mistral, OpenRouter, DeepSeek, OpenAI o Claude), con imagen destacada (IA gratis con Cloudflare, Gemini o fotos gratuitas), y las envía por email al administrador para aprobarlas y publicarlas con un clic.
 * Version:           1.5.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Javier Vegas Serrano
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       blog-ia-gemini
 *
 * @package BlogIAGemini
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BIA_VERSION', '1.5.1' );
define( 'BIA_FILE', __FILE__ );
define( 'BIA_DIR', plugin_dir_path( __FILE__ ) );
define( 'BIA_URL', plugin_dir_url( __FILE__ ) );

require_once BIA_DIR . 'includes/class-bia-settings.php';
require_once BIA_DIR . 'includes/class-bia-logger.php';
require_once BIA_DIR . 'includes/class-bia-gemini-client.php';
require_once BIA_DIR . 'includes/class-bia-ai.php';
require_once BIA_DIR . 'includes/class-bia-seo.php';
require_once BIA_DIR . 'includes/class-bia-image.php';
require_once BIA_DIR . 'includes/class-bia-generator.php';
require_once BIA_DIR . 'includes/class-bia-site-analyzer.php';
require_once BIA_DIR . 'includes/class-bia-review.php';
require_once BIA_DIR . 'includes/class-bia-cron.php';
require_once BIA_DIR . 'includes/class-bia-admin.php';

register_activation_hook( __FILE__, array( 'BIA_Cron', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'BIA_Cron', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		load_plugin_textdomain( 'blog-ia-gemini', false, dirname( plugin_basename( BIA_FILE ) ) . '/languages' );

		BIA_Cron::init();
		BIA_Review::init();
		BIA_SEO::init();

		if ( is_admin() ) {
			BIA_Admin::init();
		}
	}
);
