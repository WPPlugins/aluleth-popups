<?php
/**
 * Aluleth Popups table.
 *
 * @package Aluleth\Popups
 */

namespace Aluleth\Popups;

defined( 'ABSPATH' ) || exit;

/**
 * Installer.
 */
final class Installer {

	/**
	 * Database version of the popups table.
	 */
	const DB_VERSION = '0.2.0';

	/**
	 * Post meta renamed in 0.2.0: old key => new key.
	 */
	const META_RENAMES = array(
		'_alp_settings' => '_aluleth_popup_settings',
		'_alp_was_live' => '_aluleth_popup_was_live',
		'_alp_signup'   => '_aluleth_popup_signup',
	);

	/**
	 * Full name of the statistics table.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'aluleth_popup_stats';
	}

	/**
	 * Creates or updates the statistics table (one row per popup and per day).
	 * Before 0.2.0 the table was "alp_stats" and the meta keys started with "_alp_".
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$map = array( $wpdb->prefix . 'alp_stats' => self::table() );
		\Aluleth\Core\Installer::rename_tables( $map );
		$charset = $wpdb->get_charset_collate();
		$table   = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
  popup_id bigint(20) unsigned NOT NULL,
  day date NOT NULL,
  views int(10) unsigned NOT NULL DEFAULT 0,
  conversions int(10) unsigned NOT NULL DEFAULT 0,
  closes int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (popup_id,day),
  KEY day (day)
) $charset;"
		);
		\Aluleth\Core\Installer::finish_renames( $map );
		foreach ( self::META_RENAMES as $old => $new ) {
			$wpdb->update( $wpdb->postmeta, array( 'meta_key' => $new ), array( 'meta_key' => $old ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-time rename.
		}
		wp_cache_flush_group( 'post_meta' );
		if ( ! get_option( 'aluleth_popups_since' ) ) {
			update_option( 'aluleth_popups_since', wp_date( 'Y-m-d' ), false );
		}
		update_option( 'aluleth_popups_db_version', self::DB_VERSION, false );
	}
}
