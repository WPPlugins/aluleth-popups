<?php
/**
 * Plugin Name:       Aluleth Popups
 * Description:       Popups, slide-ins and bars that open at the right moment, stay fast and work with a keyboard. Exit intent, scroll, targeting and statistics included, with nothing locked.
 * Version:           0.2.4
 * Requires at least: 7.0
 * Requires PHP:      7.4
 * Author:            Aluleth
 * Author URI:        https://profiles.wordpress.org/aluleth/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       aluleth-popups
 * Domain Path:       /languages
 *
 * @package Aluleth\Popups
 */

defined( 'ABSPATH' ) || exit;

// The copy of Aluleth Popups inside Aluleth Popups Pro already runs in this
// request (the plugin is being activated next to it): nothing more to load.
if ( defined( 'ALULETH_POPUPS_VERSION' ) ) {
	return;
}

define( 'ALULETH_POPUPS_VERSION', '0.2.4' );
define( 'ALULETH_POPUPS_FILE', __FILE__ );
define( 'ALULETH_POPUPS_DIR', __DIR__ );
define( 'ALULETH_POPUPS_CORE_MIN', '0.18.0' );

require_once __DIR__ . '/core/loader.php';

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'Aluleth\\Popups\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( $prefix ) );
		$file     = ALULETH_POPUPS_DIR . '/includes/class-' . strtolower( str_replace( '_', '-', $relative ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

/**
 * Starts the plugin once the core is loaded.
 *
 * @return void
 */
function aluleth_popups_boot() {
	if ( ! function_exists( 'aluleth_core' ) || ! aluleth_core()->at_least( ALULETH_POPUPS_CORE_MIN ) ) {
		add_action( 'admin_notices', 'aluleth_popups_core_notice' );
		return;
	}
	\Aluleth\Popups\Plugin::instance()->boot();
}
add_action( 'plugins_loaded', 'aluleth_popups_boot', 10 );

/**
 * Notice shown when another Aluleth plugin ships an older core (Plugins screen only).
 *
 * @return void
 */
function aluleth_popups_core_notice() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! current_user_can( 'activate_plugins' ) || ! $screen || ! in_array( $screen->id, array( 'plugins', 'plugins-network' ), true ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>' . esc_html__( 'Aluleth Popups needs a newer version of your other Aluleth plugins. Please update them.', 'aluleth-popups' ) . '</p></div>';
}

/**
 * Activation: tables.
 *
 * @return void
 */
function aluleth_popups_activate() {
	aluleth_core_elect();
	if ( ! function_exists( 'aluleth_core' ) ) {
		return;
	}
	\Aluleth\Core\Installer::install();
	\Aluleth\Popups\Installer::install();
}
register_activation_hook( __FILE__, 'aluleth_popups_activate' );

/**
 * Deactivation: no data is deleted.
 *
 * @return void
 */
function aluleth_popups_deactivate() {
	require_once __DIR__ . '/core/uninstall.php';
	aluleth_core_deactivate( __DIR__ );
}
register_deactivation_hook( __FILE__, 'aluleth_popups_deactivate' );
