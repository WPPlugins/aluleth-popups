<?php
/**
 * Aluleth Popups main class.
 *
 * @package Aluleth\Popups
 */

namespace Aluleth\Popups;

use Aluleth\Core\Admin as Core_Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin into WordPress.
 */
final class Plugin {

	/**
	 * Post type that stores popups.
	 */
	const POST_TYPE = 'aluleth_popup';

	/**
	 * Single instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Returns the instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hooks everything.
	 *
	 * @return void
	 */
	public function boot() {
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'init', array( $this, 'maybe_upgrade' ), 5 );
		add_action( 'init', array( $this, 'register_assets' ) );
		add_filter( 'aluleth/access/areas', array( $this, 'access_areas' ) );
		add_filter( 'aluleth/settings/uninstall', array( $this, 'uninstall_choice' ) );
		add_filter( 'aluleth/event/label', array( $this, 'event_label' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( ALULETH_POPUPS_FILE ), array( $this, 'action_links' ) );
		Front::register();
		Stats::register();
		if ( is_admin() ) {
			Admin::register();
			Editor::register();
		}
	}

	/**
	 * Updates the table when the plugin was updated.
	 *
	 * @return void
	 */
	public function maybe_upgrade() {
		if ( get_option( 'aluleth_popups_db_version' ) !== Installer::DB_VERSION ) {
			Installer::install();
		}
	}

	/**
	 * Registers the popups post type (managed on the plugin's own screens).
	 *
	 * @return void
	 */
	public function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Popups', 'aluleth-popups' ),
					'singular_name' => __( 'Popup', 'aluleth-popups' ),
				),
				'public'          => false,
				'show_ui'         => false,
				'show_in_rest'    => false,
				'rewrite'         => false,
				'query_var'       => false,
				'supports'        => array( 'title' ),
				'capability_type' => array( 'aluleth_popup', 'aluleth_popups' ),
				'map_meta_cap'    => true,
			)
		);
	}

	/**
	 * Registers the front-end assets (enqueued only when a popup can open).
	 *
	 * @return void
	 */
	public function register_assets() {
		$url = plugins_url( 'assets/', ALULETH_POPUPS_FILE );
		wp_register_style( 'aluleth-popups', $url . 'popups.css', array(), ALULETH_POPUPS_VERSION );
		wp_register_script(
			'aluleth-popups',
			$url . 'popups.js',
			array(),
			ALULETH_POPUPS_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Access area of Aluleth Popups (Aluleth › Settings › Access). By default
	 * editors create and edit popups, like forms.
	 *
	 * @param array $areas Areas.
	 * @return array
	 */
	public function access_areas( $areas ) {
		$areas = (array) $areas;
		$mine  = array(
			'popups' => array(
				'label'   => __( 'Create and edit popups', 'aluleth-popups' ),
				'default' => array( 'editor' ),
			),
		);
		// After the forms areas when Aluleth Forms is there, before contacts and settings.
		$out = array();
		foreach ( $areas as $id => $area ) {
			if ( in_array( $id, array( 'contacts', 'settings' ), true ) && $mine ) {
				$out  = $out + $mine;
				$mine = array();
			}
			$out[ $id ] = $area;
		}
		return $out + $mine;
	}

	/**
	 * "Delete on uninstall" choice in Aluleth › Settings.
	 *
	 * @param array $choices Choices.
	 * @return array
	 */
	public function uninstall_choice( $choices ) {
		$choices['popups'] = array(
			'option' => 'aluleth_popups_delete_data',
			'label'  => __( 'Aluleth Popups: popups and statistics', 'aluleth-popups' ),
			'help'   => __( 'Deleted with the plugin.', 'aluleth-popups' ),
		);
		return $choices;
	}

	/**
	 * Links under the plugin's name on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		if ( current_user_can( Core_Admin::cap( 'popups' ) ) ) {
			array_unshift( $links, '<a href="' . esc_url( Admin::url() ) . '">' . esc_html__( 'Popups', 'aluleth-popups' ) . '</a>' );
		}
		return $links;
	}

	/**
	 * Translated label of the popup events in contact timelines.
	 *
	 * @param string $label Label.
	 * @param object $event Event.
	 * @return string
	 */
	public function event_label( $label, $event ) {
		if ( 'popup.converted' === $event->type ) {
			$name = is_array( $event->data ) && ! empty( $event->data['popup'] ) ? $event->data['popup'] : '';
			/* translators: %s: popup name. */
			return $name ? sprintf( __( 'Signed up from the popup "%s"', 'aluleth-popups' ), $name ) : __( 'Signed up from a popup', 'aluleth-popups' );
		}
		return $label;
	}
}
