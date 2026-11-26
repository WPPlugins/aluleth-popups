<?php
/**
 * Aluleth › Popups: the list of popups with their numbers, and the actions
 * on a popup (create, turn on or off, duplicate, delete, move).
 *
 * @package Aluleth\Popups
 */

namespace Aluleth\Popups;

use Aluleth\Core\Admin as Core_Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Admin.
 */
final class Admin {

	/**
	 * Admin page slug.
	 */
	const PAGE = 'aluleth-popups';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_aluleth_popups_new', array( __CLASS__, 'create' ) );
		add_action( 'admin_post_aluleth_popups_toggle', array( __CLASS__, 'toggle' ) );
		add_action( 'admin_post_aluleth_popups_duplicate', array( __CLASS__, 'duplicate' ) );
		add_action( 'admin_post_aluleth_popups_delete', array( __CLASS__, 'delete' ) );
		add_action( 'admin_post_aluleth_popups_move', array( __CLASS__, 'move' ) );
	}

	/**
	 * URL of the popups screen.
	 *
	 * @param array $args Query arguments.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Adds Aluleth › Popups.
	 *
	 * @return void
	 */
	public static function menu() {
		add_submenu_page( Core_Admin::MENU, __( 'Popups', 'aluleth-popups' ), __( 'Popups', 'aluleth-popups' ), Core_Admin::cap( 'popups' ), self::PAGE, array( __CLASS__, 'page' ) );
	}

	/**
	 * Styles and script of the popups screens.
	 *
	 * @param string $hook Screen hook.
	 * @return void
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		$url = plugins_url( 'assets/', ALULETH_POPUPS_FILE );
		wp_enqueue_style( 'aluleth-popups', $url . 'popups.css', array(), ALULETH_POPUPS_VERSION );
		wp_enqueue_style( 'aluleth-popups-admin', $url . 'admin.css', array( 'aluleth-popups' ), ALULETH_POPUPS_VERSION );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks the screen.
		if ( isset( $_GET['popup'] ) ) {
			if ( wp_style_is( 'aluleth-forms', 'registered' ) ) {
				wp_enqueue_style( 'aluleth-forms' );
			}
			wp_enqueue_media();
			wp_enqueue_script( 'aluleth-popups-admin', $url . 'admin.js', array(), ALULETH_POPUPS_VERSION, true );
			wp_localize_script(
				'aluleth-popups-admin',
				'alulethPopupsAdmin',
				array(
					'ajax'  => admin_url( 'admin-ajax.php' ),
					'nonce' => wp_create_nonce( 'aluleth_popups_preview' ),
					'i18n'  => array(
						'pick'   => __( 'Choose an image', 'aluleth-popups' ),
						'use'    => __( 'Use this image', 'aluleth-popups' ),
						'remove' => __( 'Remove the rule', 'aluleth-popups' ),
					),
				)
			);
		}
	}

	/**
	 * The popups screen: list, new popup, editor or delete confirmation.
	 *
	 * @return void
	 */
	public static function page() {
		if ( ! current_user_can( Core_Admin::cap( 'popups' ) ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage popups.', 'aluleth-popups' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only screens.
		$view  = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		$popup = isset( $_GET['popup'] ) ? absint( $_GET['popup'] ) : 0;
		// phpcs:enable
		if ( '' !== $view && has_action( 'aluleth_popups/view_' . $view ) ) {
			/**
			 * Prints a screen added by an add-on (?page=aluleth-popups&view=…).
			 *
			 * @param int $popup Popup id from the address, or 0.
			 */
			do_action( 'aluleth_popups/view_' . $view, $popup );
			return;
		}
		if ( 'new' === $view ) {
			Editor::gallery();
			return;
		}
		if ( 'delete' === $view && $popup ) {
			self::confirm_delete( $popup );
			return;
		}
		if ( $popup ) {
			Editor::render( $popup );
			return;
		}
		self::listing();
	}

	/**
	 * Period chosen on the list (7, 30 or 365 days).
	 *
	 * @return int
	 */
	private static function period() {
		$days = isset( $_GET['period'] ) ? absint( $_GET['period'] ) : 30; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return in_array( $days, array( 7, 30, 365 ), true ) ? $days : 30;
	}

	/**
	 * Notice after an action.
	 *
	 * @return void
	 */
	public static function notice() {
		$done     = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$messages = array(
			'on'        => __( 'The popup is live.', 'aluleth-popups' ),
			'off'       => __( 'The popup is paused. Visitors no longer see it.', 'aluleth-popups' ),
			'copied'    => __( 'Copy made. It is a draft until you publish it.', 'aluleth-popups' ),
			'deleted'   => __( 'Popup deleted.', 'aluleth-popups' ),
			'saved'     => __( 'Saved.', 'aluleth-popups' ),
			'published' => __( 'Published: the popup is live on your site.', 'aluleth-popups' ),
			'draft'     => __( 'Saved as a draft. Visitors don\'t see it.', 'aluleth-popups' ),
		);
		if ( isset( $messages[ $done ] ) ) {
			echo '<div class="notice notice-success is-dismissible alp-notice"><p>' . esc_html( $messages[ $done ] ) . '</p></div>';
		}
	}

	/**
	 * The list of popups with their numbers.
	 *
	 * @return void
	 */
	private static function listing() {
		$days   = self::period();
		$since  = wp_date( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		$all    = Popups::all();
		$stats  = Stats::per_popup( $since );
		$totals = Stats::totals( $since );
		$counts = array_fill_keys( array( 'live', 'scheduled', 'ended', 'paused', 'draft' ), 0 );
		$states = array();
		foreach ( $all as $popup ) {
			$states[ $popup['id'] ] = Popups::state( $popup );
			++$counts[ $states[ $popup['id'] ] ];
		}

		echo '<div class="wrap al-wrap alp-admin">';
		echo '<div class="alp-top"><div><h1 class="al-title">' . esc_html__( 'Popups', 'aluleth-popups' ) . '</h1>';
		$bits = array();
		/* translators: %s: number of popups. */
		$bits[] = sprintf( _n( '%s live', '%s live', $counts['live'], 'aluleth-popups' ), number_format_i18n( $counts['live'] ) );
		if ( $counts['scheduled'] ) {
			/* translators: %s: number of popups. */
			$bits[] = sprintf( _n( '%s scheduled', '%s scheduled', $counts['scheduled'], 'aluleth-popups' ), number_format_i18n( $counts['scheduled'] ) );
		}
		if ( $counts['paused'] + $counts['draft'] ) {
			/* translators: %s: number of popups. */
			$bits[] = sprintf( _n( '%s not live', '%s not live', $counts['paused'] + $counts['draft'], 'aluleth-popups' ), number_format_i18n( $counts['paused'] + $counts['draft'] ) );
		}
		/* translators: %d: number of days. */
		$bits[] = sprintf( _n( 'last %d day', 'last %d days', $days, 'aluleth-popups' ), $days );
		echo '<p class="alp-sub">' . esc_html( implode( ' · ', $bits ) ) . '</p></div>';
		echo '<div class="alp-top-actions"><nav class="al-seg" aria-label="' . esc_attr__( 'Period', 'aluleth-popups' ) . '">';
		foreach ( array(
			7   => __( '7 days', 'aluleth-popups' ),
			30  => __( '30 days', 'aluleth-popups' ),
			365 => __( '12 months', 'aluleth-popups' ),
		) as $d => $label ) {
			echo '<a href="' . esc_url( self::url( array( 'period' => $d ) ) ) . '"' . ( $d === $days ? ' class="is-on" aria-current="true"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</nav><a class="al-button al-button--accent alp-new" href="' . esc_url( self::url( array( 'view' => 'new' ) ) ) . '">' . esc_html__( 'New popup', 'aluleth-popups' ) . '</a></div></div>';
		self::notice();

		if ( ! $all ) {
			echo '<div class="alp-empty"><h2>' . esc_html__( 'Your first popup', 'aluleth-popups' ) . '</h2><p>' . esc_html__( 'Pick a design to start. You choose when it opens and who sees it in the next steps; nothing goes live before you publish.', 'aluleth-popups' ) . '</p>';
			Editor::designs();
			echo '</div></div>';
			return;
		}

		$kpis = array(
			array( __( 'Shown', 'aluleth-popups' ), number_format_i18n( $totals['views'] ), __( 'times a popup opened', 'aluleth-popups' ) ),
			array( __( 'Sign-ups and clicks', 'aluleth-popups' ), number_format_i18n( $totals['conversions'] ), __( 'forms sent and buttons clicked', 'aluleth-popups' ) ),
			array( __( 'Conversion rate', 'aluleth-popups' ), Stats::rate( $totals['views'], $totals['conversions'] ), __( 'shown → signed up or clicked', 'aluleth-popups' ) ),
			array( __( 'Closed', 'aluleth-popups' ), number_format_i18n( $totals['closes'] ), __( 'closed without acting', 'aluleth-popups' ) ),
		);
		echo '<div class="alp-kpis">';
		foreach ( $kpis as $kpi ) {
			echo '<div class="alp-kpi"><span class="alp-kpi-label">' . esc_html( $kpi[0] ) . '</span><strong>' . esc_html( $kpi[1] ) . '</strong><span class="alp-kpi-note">' . esc_html( $kpi[2] ) . '</span></div>';
		}
		echo '</div>';

		echo '<div class="alp-layout"><section class="alp-list al-card"><div class="alp-list-head"><h2>' . esc_html__( 'Your popups', 'aluleth-popups' ) . '</h2><span class="al-muted">' . esc_html__( 'When several popups can open at the same moment, the first one in this list wins.', 'aluleth-popups' ) . '</span></div>';
		echo '<div class="alp-table-scroll"><table class="alp-table"><thead><tr><th scope="col">' . esc_html__( 'Popup', 'aluleth-popups' ) . '</th><th scope="col">' . esc_html__( 'Opens', 'aluleth-popups' ) . '</th><th scope="col">' . esc_html__( 'Status', 'aluleth-popups' ) . '</th><th scope="col" class="num">' . esc_html__( 'Shown', 'aluleth-popups' ) . '</th><th scope="col" class="num">' . esc_html__( 'Sign-ups and clicks', 'aluleth-popups' ) . '</th><th scope="col" class="num">' . esc_html__( 'Rate', 'aluleth-popups' ) . '</th><th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'aluleth-popups' ) . '</span></th></tr></thead><tbody>';
		$last = count( $all ) - 1;
		foreach ( $all as $i => $popup ) {
			$s     = $popup['settings'];
			$state = $states[ $popup['id'] ];
			$row   = isset( $stats[ $popup['id'] ] ) ? $stats[ $popup['id'] ] : array(
				'views'       => 0,
				'conversions' => 0,
				'closes'      => 0,
			);
			$edit  = self::url( array( 'popup' => $popup['id'] ) );
			echo '<tr><td><div class="alp-name"><span class="alp-thumb alp-thumb--' . esc_attr( $s['type'] ) . ' alp-thumb-' . esc_attr( $s['position'] ) . '" aria-hidden="true"><span></span></span><span><a class="alp-name-link" href="' . esc_url( $edit ) . '">' . esc_html( $popup['title'] ) . '</a><span class="alp-type">' . esc_html( Popups::type_label( $s['type'], $s['position'] ) ) . '</span></span></div></td>';
			echo '<td><span class="alp-when">' . esc_html( Checks::when_text( $s ) ) . '</span><span class="alp-where">' . esc_html( ucfirst( Checks::who_text( $s ) ) ) . '</span></td>';
			echo '<td><span class="alp-state alp-state--' . esc_attr( $state ) . '">' . esc_html( Popups::state_label( $state ) ) . '</span></td>';
			echo '<td class="num">' . esc_html( number_format_i18n( $row['views'] ) ) . '</td><td class="num">' . esc_html( number_format_i18n( $row['conversions'] ) ) . '</td><td class="num"><strong>' . esc_html( Stats::rate( $row['views'], $row['conversions'] ) ) . '</strong></td>';
			echo '<td class="alp-row-actions">';
			echo '<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'aluleth-popups' ) . '</a>';
			self::post_button( 'aluleth_popups_toggle', $popup['id'], 'publish' === $popup['status'] ? __( 'Pause', 'aluleth-popups' ) : __( 'Publish', 'aluleth-popups' ) );
			self::post_button( 'aluleth_popups_duplicate', $popup['id'], __( 'Duplicate', 'aluleth-popups' ) );
			echo '<a class="alp-delete" href="' . esc_url(
				self::url(
					array(
						'view'  => 'delete',
						'popup' => $popup['id'],
					)
				)
			) . '">' . esc_html__( 'Delete', 'aluleth-popups' ) . '</a>';
			/**
			 * Prints more links in a popup's row of the list.
			 *
			 * @param array $popup Popup.
			 */
			do_action( 'aluleth_popups/row_actions', $popup );
			echo '<span class="alp-move">';
			/* translators: %s: popup name. */
			self::post_button( 'aluleth_popups_move', $popup['id'], '↑', array( 'dir' => 'up' ), sprintf( __( 'Move "%s" up', 'aluleth-popups' ), $popup['title'] ), 0 === $i );
			/* translators: %s: popup name. */
			self::post_button( 'aluleth_popups_move', $popup['id'], '↓', array( 'dir' => 'down' ), sprintf( __( 'Move "%s" down', 'aluleth-popups' ), $popup['title'] ), $last === $i );
			echo '</span></td></tr>';
		}
		echo '</tbody></table></div></section>';

		echo '<aside class="alp-side">';
		self::site_checks( $all, $states );
		echo '<section class="al-card alp-starts"><h2>' . esc_html__( 'Start from a design', 'aluleth-popups' ) . '</h2>';
		Editor::designs( 4 );
		echo '<p><a href="' . esc_url( self::url( array( 'view' => 'new' ) ) ) . '">' . esc_html__( 'See all designs', 'aluleth-popups' ) . '</a></p></section>';
		echo '</aside></div></div>';
	}

	/**
	 * A small form posting an action on a popup.
	 *
	 * @param string $action   admin-post action.
	 * @param int    $id       Popup id.
	 * @param string $label    Button text.
	 * @param array  $extra    Extra fields.
	 * @param string $aria     Accessible label.
	 * @param bool   $disabled Disabled.
	 * @return void
	 */
	private static function post_button( $action, $id, $label, array $extra = array(), $aria = '', $disabled = false ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="alp-inline-form"><input type="hidden" name="action" value="' . esc_attr( $action ) . '"><input type="hidden" name="popup" value="' . esc_attr( $id ) . '">';
		foreach ( $extra as $key => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
		}
		wp_nonce_field( $action . '_' . $id );
		echo '<button type="submit" class="alp-link-button"' . ( $aria ? ' aria-label="' . esc_attr( $aria ) . '"' : '' ) . ( $disabled ? ' disabled' : '' ) . '>' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * "Site checks": speed, keyboard, Google on phones, problems.
	 *
	 * @param array[]  $all    Popups.
	 * @param string[] $states States by id.
	 * @return void
	 */
	private static function site_checks( array $all, array $states ) {
		$js  = (int) @filesize( ALULETH_POPUPS_DIR . '/assets/popups.js' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$css = (int) @filesize( ALULETH_POPUPS_DIR . '/assets/popups.css' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		echo '<section class="al-card alp-checks"><h2>' . esc_html__( 'Site checks', 'aluleth-popups' ) . '</h2><ul>';
		/* translators: %s: size in KB. */
		echo '<li class="is-ok"><strong>' . esc_html__( 'Speed:', 'aluleth-popups' ) . '</strong> ' . esc_html( sprintf( __( 'popups load only on pages where one can open, after the page is shown (%s KB in all). They never move the page content.', 'aluleth-popups' ), number_format_i18n( ( $js + $css ) / 1024, 1 ) ) ) . '</li>';
		echo '<li class="is-ok"><strong>' . esc_html__( 'Keyboard and screen readers:', 'aluleth-popups' ) . '</strong> ' . esc_html__( 'every popup closes with Esc, keeps the focus inside while open and gives it back when closed.', 'aluleth-popups' ) . '</li>';
		foreach ( $all as $popup ) {
			if ( in_array( $states[ $popup['id'] ], array( 'paused', 'draft', 'ended' ), true ) ) {
				continue;
			}
			$warn = Checks::google( $popup['settings'] );
			if ( $warn ) {
				echo '<li class="is-warn"><strong>' . esc_html( $popup['title'] ) . ':</strong> ' . esc_html( $warn ) . ' <a href="' . esc_url(
					self::url(
						array(
							'popup' => $popup['id'],
							'step'  => 'when',
						)
					)
				) . '">' . esc_html__( 'Change it', 'aluleth-popups' ) . '</a></li>';
			}
			foreach ( Checks::problems( $popup['settings'] ) as $problem ) {
				echo '<li class="is-warn"><strong>' . esc_html( $popup['title'] ) . ':</strong> ' . esc_html( $problem ) . ' <a href="' . esc_url( self::url( array( 'popup' => $popup['id'] ) ) ) . '">' . esc_html__( 'Fix it', 'aluleth-popups' ) . '</a></li>';
			}
		}
		echo '</ul></section>';
	}

	/**
	 * Checks the nonce and the capability of an action on a popup.
	 *
	 * @param string $action Action.
	 * @return int Popup id.
	 */
	private static function guard( $action ) {
		$id = isset( $_POST['popup'] ) ? absint( $_POST['popup'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked on the next line.
		check_admin_referer( $action . '_' . $id );
		if ( ! current_user_can( Core_Admin::cap( 'popups' ) ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage popups.', 'aluleth-popups' ) );
		}
		return $id;
	}

	/**
	 * Back to the list with a message.
	 *
	 * @param string $done Message key.
	 * @return void
	 */
	private static function back( $done ) {
		wp_safe_redirect( self::url( array( 'done' => $done ) ) );
		exit;
	}

	/**
	 * Creates a draft from a design and opens the editor.
	 *
	 * @return void
	 */
	public static function create() {
		check_admin_referer( 'aluleth_popups_new' );
		if ( ! current_user_can( Core_Admin::cap( 'popups' ) ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage popups.', 'aluleth-popups' ) );
		}
		$template = Templates::get( isset( $_POST['template'] ) ? sanitize_key( wp_unslash( $_POST['template'] ) ) : 'blank' );
		if ( ! $template ) {
			$template = Templates::get( 'blank' );
		}
		$settings = $template['settings'];
		if ( 'form' === $settings['content']['action'] && ! $settings['content']['form'] ) {
			$settings['content']['form'] = Templates::signup_form();
		}
		$settings['design']['accent'] = self::site_accent( $settings['design']['accent'] );
		$id                           = Popups::create( $template['name'], $settings );
		wp_safe_redirect( $id ? self::url( array( 'popup' => $id ) ) : self::url() );
		exit;
	}

	/**
	 * The site's accent colour (Elementor kit or theme), or the default.
	 *
	 * @param string $fallback Default colour.
	 * @return string
	 */
	public static function site_accent( $fallback ) {
		if ( ! class_exists( '\\Aluleth\\Core\\Site_Style' ) ) {
			return $fallback;
		}
		$style = \Aluleth\Core\Site_Style::get();
		foreach ( $style['colors'] as $color ) {
			if ( in_array( $color['token'], array( 'el:accent', 'el:primary', 'wp:accent', 'wp:primary' ), true ) && ! empty( $color['hex'] ) ) {
				return $color['hex'];
			}
		}
		return $fallback;
	}

	/**
	 * Publishes or pauses a popup.
	 *
	 * @return void
	 */
	public static function toggle() {
		$id    = self::guard( 'aluleth_popups_toggle' );
		$popup = Popups::get( $id, true );
		if ( ! $popup ) {
			self::back( '' );
		}
		$on = 'publish' !== $popup['status'];
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => $on ? 'publish' : 'draft',
			)
		);
		if ( $on ) {
			update_post_meta( $id, '_aluleth_popup_was_live', 1 );
		}
		self::back( $on ? 'on' : 'off' );
	}

	/**
	 * Copies a popup as a draft.
	 *
	 * @return void
	 */
	public static function duplicate() {
		$id    = self::guard( 'aluleth_popups_duplicate' );
		$popup = Popups::get( $id, true );
		if ( $popup ) {
			/* translators: %s: popup name. */
			Popups::create( sprintf( __( '%s (copy)', 'aluleth-popups' ), $popup['title'] ), $popup['settings'] );
		}
		self::back( 'copied' );
	}

	/**
	 * Deletes a popup and its statistics.
	 *
	 * @return void
	 */
	public static function delete() {
		global $wpdb;
		$id = self::guard( 'aluleth_popups_delete' );
		if ( Plugin::POST_TYPE === get_post_type( $id ) ) {
			wp_delete_post( $id, true );
			$wpdb->delete( Installer::table(), array( 'popup_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		self::back( 'deleted' );
	}

	/**
	 * Moves a popup up or down in the priority list.
	 *
	 * @return void
	 */
	public static function move() {
		$id  = self::guard( 'aluleth_popups_move' );
		$dir = isset( $_POST['dir'] ) && 'up' === $_POST['dir'] ? 'up' : 'down'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		Popups::move( $id, $dir );
		$back = isset( $_POST['back'] ) ? esc_url_raw( wp_unslash( $_POST['back'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		wp_safe_redirect( $back ? $back : self::url() );
		exit;
	}

	/**
	 * Delete confirmation (no browser dialog).
	 *
	 * @param int $id Popup id.
	 * @return void
	 */
	private static function confirm_delete( $id ) {
		$popup = Popups::get( $id, true );
		echo '<div class="wrap al-wrap alp-admin"><p><a href="' . esc_url( self::url() ) . '">&larr; ' . esc_html__( 'All popups', 'aluleth-popups' ) . '</a></p>';
		if ( ! $popup ) {
			echo '<p>' . esc_html__( 'This popup does not exist.', 'aluleth-popups' ) . '</p></div>';
			return;
		}
		/* translators: %s: popup name. */
		echo '<div class="al-card alp-confirm"><h1 class="al-title">' . esc_html( sprintf( __( 'Delete "%s"?', 'aluleth-popups' ), $popup['title'] ) ) . '</h1><p>' . esc_html__( 'The popup and its statistics are deleted for good. Forms and contacts are kept. To stop showing it for a while, pause it instead.', 'aluleth-popups' ) . '</p><div class="al-actions">';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="aluleth_popups_delete"><input type="hidden" name="popup" value="' . esc_attr( $id ) . '">';
		wp_nonce_field( 'aluleth_popups_delete_' . $id );
		echo '<button type="submit" class="al-button alp-danger">' . esc_html__( 'Delete for good', 'aluleth-popups' ) . '</button></form>';
		echo '<a class="al-button al-button--ghost" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Keep it', 'aluleth-popups' ) . '</a></div></div></div>';
	}
}
