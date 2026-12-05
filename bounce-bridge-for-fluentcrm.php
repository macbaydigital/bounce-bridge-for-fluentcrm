<?php
/**
 * Plugin Name:       Bounce Bridge for FluentCRM
 * Plugin URI:        https://github.com/macbaydigital/bounce-bridge-for-fluentcrm
 * Description:       Receives bounce and complaint webhooks from your email provider (Emailit today, others later) and updates the matching contact's status in FluentCRM. Events are filtered by sending domain, so several sites can share one provider account safely.
 * Version:           0.3.7
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Requires Plugins:  fluent-crm
 * Author:            Macbay Digital
 * Author URI:        https://macbay.digital
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bounce-bridge-for-fluentcrm
 *
 * @package BounceBridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BBFC_VERSION', '0.3.7' );
define( 'BBFC_FILE', __FILE__ );
define( 'BBFC_DIR', plugin_dir_path( __FILE__ ) );

require_once BBFC_DIR . 'includes/class-util.php';
require_once BBFC_DIR . 'includes/class-settings.php';
require_once BBFC_DIR . 'includes/class-log.php';
require_once BBFC_DIR . 'includes/class-contact-updater.php';
require_once BBFC_DIR . 'includes/class-event-processor.php';
require_once BBFC_DIR . 'includes/class-rest-controller.php';
// Absent in the WordPress.org build, which must not update itself from elsewhere.
if ( file_exists( BBFC_DIR . 'includes/class-updater.php' ) ) {
	require_once BBFC_DIR . 'includes/class-updater.php';
}
require_once BBFC_DIR . 'includes/class-admin.php';
require_once BBFC_DIR . 'includes/class-plugin.php';
require_once BBFC_DIR . 'includes/providers/interface-provider.php';
require_once BBFC_DIR . 'includes/providers/class-providers.php';
require_once BBFC_DIR . 'includes/providers/class-provider-emailit.php';

register_activation_hook( __FILE__, array( 'BBFC_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'BBFC_Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'BBFC_Plugin', 'boot' ) );
