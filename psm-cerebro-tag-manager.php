<?php
/**
 * Plugin Name: PSM Cerebro: Tag Manager
 * Plugin URI: https://planetsocialmarketing.com/pods-cerebro/
 * Description: GA4 event tags for Google Tag Manager, two ways. Download them as a container file to import, with no Google setup, or press Connect Google and build them in a new workspace after it reads what is live. It never publishes.
 * Version: 1.1.1
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Planet Social Marketing
 * Author URI: https://planetsocialmarketing.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: psm-cerebro-tag-manager
 *
 * @package PSMTagManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* One place the version is written, so nothing that reports it can drift. */
define( 'PSMTM_VERSION', '1.1.1' );
define( 'PSMTM_FILE', __FILE__ );
define( 'PSMTM_DIR', plugin_dir_path( __FILE__ ) );
define( 'PSMTM_URL', plugin_dir_url( __FILE__ ) );

require_once PSMTM_DIR . 'includes/class-psmtm-settings.php';
require_once PSMTM_DIR . 'includes/class-psmtm-recipe.php';
require_once PSMTM_DIR . 'includes/class-psmtm-google.php';
require_once PSMTM_DIR . 'includes/class-psmtm-gtm-api.php';
require_once PSMTM_DIR . 'includes/class-psmtm-loader.php';

PSMTM_Loader::init();
PSMTM_Google::init();

if ( is_admin() ) {
	require_once PSMTM_DIR . 'includes/class-psmtm-admin.php';
	PSMTM_Admin::init();
}
