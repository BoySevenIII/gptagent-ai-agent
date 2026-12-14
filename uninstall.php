<?php
/**
 * Removes the plugin settings when the plugin is deleted.
 *
 * @package GptagentAiAgent
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'gptagent_ai_agent_settings' );
delete_option( 'gptagent_ai_agent_identity_secret' );
delete_option( 'gptagent_ai_agent_instructions_text' );
delete_option( 'gptagent_ai_agent_abilities' );
delete_option( 'gptagent_ai_agent_abilities_sync' );
wp_clear_scheduled_hook( 'gptagent_ai_agent_abilities_daily_sync' );
// Saved requests and booking requests (post types gptagent_lead and
// gptagent_booking) stay: they are the site owner's data.
