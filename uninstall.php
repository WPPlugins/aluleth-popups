<?php
/**
 * Uninstall. Nothing is deleted unless the site owner asked for it in
 * Aluleth › Settings:
 * - "Aluleth Popups": popups, statistics and the plugin's options;
 * - shared data (contacts, consents, connections, send log): only when no
 *   other Aluleth plugin is left on the site.
 *
 * @package Aluleth\Popups
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/core/uninstall.php';

/**
 * Whether the popups stay because the complete Aluleth Popups Pro, which
 * includes this plugin, is still installed (only when this plugin is deleted on
 * its own, not when Aluleth Popups Pro deletes its included copy).
 *
 * @return bool
 */
function aluleth_popups_uninstall_kept() {
	return 'free' !== basename( __DIR__ ) && is_readable( WP_PLUGIN_DIR . '/aluleth-popups-pro/free/includes/class-plugin.php' );
}

/**
 * Cleans the current site.
 *
 * @return void
 */
function aluleth_popups_uninstall_site() {
	global $wpdb;
	// Aluleth Popups Pro (complete copy) includes this plugin and keeps using the popups.
	if ( get_option( 'aluleth_popups_delete_data' ) && ! aluleth_popups_uninstall_kept() ) {
		$ids = get_posts(
			array(
				'post_type'      => 'aluleth_popup',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}
		// Current name, and the name used before 0.2.0.
		foreach ( array( 'aluleth_popup_stats', 'alp_stats' ) as $aluleth_popups_table ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $aluleth_popups_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
		}
		delete_post_meta_by_key( '_aluleth_popup_signup' );
		delete_option( 'aluleth_popups_db_version' );
		delete_option( 'aluleth_popups_since' );
		delete_option( 'aluleth_popups_delete_data' );
	}
	aluleth_core_uninstall( __DIR__ );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $aluleth_popups_site ) {
		switch_to_blog( $aluleth_popups_site );
		aluleth_popups_uninstall_site();
		restore_current_blog();
	}
} else {
	aluleth_popups_uninstall_site();
}
