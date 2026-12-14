<?php
/**
 * Plugin Name:       gptagent.ai — AI Chatbot & Voice Assistant for WooCommerce
 * Plugin URI:        https://gptagent.ai/blog/add-ai-chat-to-wordpress-website/?utm_source=wordpress&utm_medium=plugin
 * Description:       Adds the gptagent AI agent chat widget to your site. Visitors write or speak to the agent; it answers and asks your team when it does not know.
 * Version:           1.5.2
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            gptagent
 * Author URI:        https://gptagent.ai/?utm_source=wordpress&utm_medium=plugin
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       gptagent-ai-agent
 * Domain Path:       /languages
 *
 * @package GptagentAiAgent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'GPTAGENT_AI_AGENT_VERSION', '1.5.2' );
define( 'GPTAGENT_AI_AGENT_OPTION', 'gptagent_ai_agent_settings' );
define( 'GPTAGENT_AI_AGENT_IDENTITY_OPTION', 'gptagent_ai_agent_identity_secret' );
define( 'GPTAGENT_AI_AGENT_WIDGET_URL', 'https://widget.gptagent.ai/widget.js' );
// Chat server for the signed plugin → gptagent channel (site instructions).
define( 'GPTAGENT_AI_AGENT_API_URL', 'https://widget.gptagent.ai' );
define( 'GPTAGENT_AI_AGENT_SIGNUP_URL', 'https://gptagent.ai/?utm_source=wordpress&utm_medium=plugin' );

/**
 * Loads the bundled translations (languages/, e.g. ru_RU). Translations from
 * translate.wordpress.org, when present, take priority over these files.
 */
function gptagent_ai_agent_load_textdomain() {
	load_plugin_textdomain( 'gptagent-ai-agent', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'gptagent_ai_agent_load_textdomain' );

require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/frontend.php';
require_once __DIR__ . '/includes/instructions.php';
require_once __DIR__ . '/includes/abilities.php';

// Agent actions on the site (Abilities API, WordPress 6.9+). The REST route
// and the post types exist on every request; the route answers "disabled"
// until the owner turns the layer and an action on.
add_action( 'init', 'gptagent_ai_agent_register_post_types' );
add_action( 'init', 'gptagent_ai_agent_abilities_schedule' );
add_action( 'rest_api_init', 'gptagent_ai_agent_register_run_route' );
add_filter( 'rest_request_after_callbacks', 'gptagent_ai_agent_run_error_shape', 10, 3 );
add_action( 'wp_abilities_api_categories_init', 'gptagent_ai_agent_register_ability_category' );
add_action( 'wp_abilities_api_init', 'gptagent_ai_agent_register_abilities' );
add_action( GPTAGENT_AI_AGENT_ABILITIES_CRON, 'gptagent_ai_agent_abilities_cron' );

/**
 * Removes the daily job when the plugin is deactivated.
 */
function gptagent_ai_agent_deactivate() {
	wp_clear_scheduled_hook( 'gptagent_ai_agent_abilities_daily_sync' );
}
register_deactivation_hook( __FILE__, 'gptagent_ai_agent_deactivate' );

if ( is_admin() ) {
	add_action( 'admin_menu', 'gptagent_ai_agent_add_settings_page' );
	add_action( 'admin_init', 'gptagent_ai_agent_register_settings' );
	add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'gptagent_ai_agent_action_links' );
	add_action( 'admin_post_' . GPTAGENT_AI_AGENT_INSTRUCTIONS_ACTION, 'gptagent_ai_agent_handle_save_instructions' );
	add_action( 'admin_enqueue_scripts', 'gptagent_ai_agent_admin_scripts' );
} else {
	add_action( 'wp_enqueue_scripts', 'gptagent_ai_agent_enqueue_widget' );
	add_filter( 'script_loader_tag', 'gptagent_ai_agent_script_tag', 10, 2 );
	add_action( 'send_headers', 'gptagent_ai_agent_identity_nocache' );
}
