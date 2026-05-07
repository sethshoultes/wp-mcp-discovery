<?php
/**
 * Plugin Name:       WP MCP Discovery
 * Plugin URI:        https://github.com/sethshoultes/wp-mcp-discovery
 * Description:       Make any WordPress site agent-discoverable via MCP. One toggle ships /.well-known/mcp.json, a public MCP endpoint, llms.txt, and public-safe formatters for any post type.
 * Version:           0.1.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Seth Shoultes
 * Author URI:        https://sethshoultes.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-mcp-discovery
 *
 * @package WP_MCP_Discovery
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WP_MCP_DISCOVERY_VERSION', '0.1.0' );
define( 'WP_MCP_DISCOVERY_PLUGIN_FILE', __FILE__ );
define( 'WP_MCP_DISCOVERY_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WP_MCP_DISCOVERY_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WP_MCP_DISCOVERY_OPTION_KEY', 'wp_mcp_discovery_settings' );

require_once WP_MCP_DISCOVERY_PLUGIN_DIR . 'includes/class-settings.php';
require_once WP_MCP_DISCOVERY_PLUGIN_DIR . 'includes/class-rate-limiter.php';
require_once WP_MCP_DISCOVERY_PLUGIN_DIR . 'includes/class-formatter.php';
require_once WP_MCP_DISCOVERY_PLUGIN_DIR . 'includes/class-tool-registry.php';
require_once WP_MCP_DISCOVERY_PLUGIN_DIR . 'includes/class-mcp-server.php';
require_once WP_MCP_DISCOVERY_PLUGIN_DIR . 'includes/class-rest-controller.php';
require_once WP_MCP_DISCOVERY_PLUGIN_DIR . 'includes/class-discovery-file.php';
require_once WP_MCP_DISCOVERY_PLUGIN_DIR . 'includes/class-llms-txt.php';
require_once WP_MCP_DISCOVERY_PLUGIN_DIR . 'includes/class-meta-box.php';
require_once WP_MCP_DISCOVERY_PLUGIN_DIR . 'includes/class-settings-page.php';

add_action(
	'plugins_loaded',
	static function () {
		WP_MCP_Discovery\Settings::init();
		WP_MCP_Discovery\Tool_Registry::init();
		WP_MCP_Discovery\REST_Controller::init();
		WP_MCP_Discovery\Discovery_File::init();
		WP_MCP_Discovery\LLMs_Txt::init();
		WP_MCP_Discovery\Meta_Box::init();
		WP_MCP_Discovery\Settings_Page::init();
	}
);

register_activation_hook(
	__FILE__,
	static function () {
		// Default: discovery is OFF. Site owner opts in.
		if ( false === get_option( WP_MCP_DISCOVERY_OPTION_KEY, false ) ) {
			update_option(
				WP_MCP_DISCOVERY_OPTION_KEY,
				array(
					'enabled'         => false,
					'enabled_post_types' => array(),
					'rate_limit_per_hour' => 60,
				)
			);
		}
		flush_rewrite_rules();
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		flush_rewrite_rules();
	}
);
