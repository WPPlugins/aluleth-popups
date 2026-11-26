<?php
/**
 * Popup statistics (one row per popup and per day, no cookie, no personal
 * data), conversions from Aluleth forms and the numbers added to the
 * Aluleth dashboard.
 *
 * @package Aluleth\Popups
 */

namespace Aluleth\Popups;

defined( 'ABSPATH' ) || exit;

/**
 * Stats.
 */
final class Stats {

	/**
	 * Counters that can be raised.
	 */
	const COLUMNS = array( 'views', 'conversions', 'closes' );

	/**
	 * Counted actions a minute from one visitor address, at most.
	 */
	const RATE = 60;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'aluleth_forms/entry_created', array( __CLASS__, 'form_sent' ), 10, 4 );
		add_filter( 'aluleth/dashboard/kpis', array( __CLASS__, 'kpis' ), 10, 2 );
		add_filter( 'aluleth/dashboard/tools', array( __CLASS__, 'tools' ) );
	}

	/**
	 * Public route that counts what visitors do with a popup.
	 *
	 * @return void
	 */
	public static function routes() {
		register_rest_route(
			'aluleth-popups/v1',
			'/track',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_track' ),
				'permission_callback' => '__return_true', // Public counter: no personal data, published popups only.
			)
		);
	}

	/**
	 * Counts a view, a close or a click on the popup's button.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function rest_track( $request ) {
		/**
		 * Whether popup statistics are counted.
		 *
		 * @param bool $count True by default.
		 */
		if ( ! apply_filters( 'aluleth_popups/count', true ) ) {
			return new \WP_REST_Response( null, 204 );
		}
		$id   = absint( $request->get_param( 'id' ) );
		$what = sanitize_key( (string) $request->get_param( 'what' ) );
		$map  = array(
			'view'  => 'views',
			'close' => 'closes',
			'click' => 'conversions',
		);
		if ( $id && isset( $map[ $what ] ) && Plugin::POST_TYPE === get_post_type( $id ) && 'publish' === get_post_status( $id ) ) {
			// A popup with a form converts when its form is saved (form_sent()), never from the browser alone.
			if ( 'click' === $what ) {
				$popup = Popups::get( $id );
				if ( ! $popup || 'form' === $popup['settings']['content']['action'] ) {
					return new \WP_REST_Response( null, 204 );
				}
			}
			if ( ! self::within_rate() ) {
				return new \WP_REST_Response( null, 429 );
			}
			self::add( $id, $map[ $what ] );

			/**
			 * Fires after a view, close or click was counted. The request also
			 * holds "dev" (phone, tablet, desktop) and "path" (page address
			 * without query string), for detailed reports.
			 *
			 * @param int              $id      Popup id.
			 * @param string           $what    view, close or click.
			 * @param \WP_REST_Request $request Request.
			 */
			do_action( 'aluleth_popups/tracked', $id, $what, $request );
		}
		return new \WP_REST_Response( null, 204 );
	}

	/**
	 * At most RATE counted actions a minute from one visitor address, so a
	 * script cannot fill the statistics. Only a hash of the address is kept,
	 * for one minute.
	 *
	 * @return bool
	 */
	private static function within_rate() {
		if ( ! function_exists( 'aluleth_core' ) || ! class_exists( '\\Aluleth\\Core\\Util' ) ) {
			return true;
		}
		$key = 'aluleth_popups_rate_' . substr( \Aluleth\Core\Util::ip_hash(), 0, 32 ) . '_' . gmdate( 'YmdHi' );
		$n   = (int) get_transient( $key );
		if ( $n >= self::RATE ) {
			return false;
		}
		set_transient( $key, $n + 1, 2 * MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * A form sent from inside a popup: one conversion, and an event in the
	 * contact's history.
	 *
	 * @param int   $entry_id   Entry id.
	 * @param array $form       Form (id, title, schema).
	 * @param array $values     Values.
	 * @param int   $contact_id Contact id.
	 * @return void
	 */
	public static function form_sent( $entry_id, $form, $values, $contact_id ) {
		unset( $values );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- read only, the form submission is checked by Aluleth Forms (token, honeypot, rate limit).
		$popup_id = isset( $_POST['alp_popup'] ) ? absint( wp_unslash( $_POST['alp_popup'] ) ) : 0;
		if ( ! $popup_id ) {
			return;
		}
		$popup = Popups::get( $popup_id );
		if ( ! $popup || 'form' !== $popup['settings']['content']['action'] || (int) $popup['settings']['content']['form'] !== (int) $form['id'] ) {
			return;
		}
		self::add( $popup_id, 'conversions' );

		/**
		 * Fires after a form sent from a popup was counted.
		 *
		 * @param int   $popup_id Popup id.
		 * @param int   $entry_id Entry id.
		 * @param array $form     Form.
		 * @param int   $contact_id Contact id.
		 */
		do_action( 'aluleth_popups/form_converted', $popup_id, (int) $entry_id, $form, (int) $contact_id );
		if ( $contact_id ) {
			aluleth_core()->events()->record(
				'popup.converted',
				array(
					'contact' => (int) $contact_id,
					'object'  => array( 'popup', $popup_id ),
					'source'  => 'aluleth-popups',
					'data'    => array(
						'popup' => $popup['title'],
						'entry' => (int) $entry_id,
					),
				)
			);
		}
	}

	/**
	 * Adds one to today's counter of a popup.
	 *
	 * @param int    $popup_id Popup id.
	 * @param string $column   views, conversions or closes.
	 * @return void
	 */
	public static function add( $popup_id, $column ) {
		global $wpdb;
		if ( ! in_array( $column, self::COLUMNS, true ) ) {
			return;
		}
		$table = Installer::table();
		$day   = wp_date( 'Y-m-d' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- own table.
		$done = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET %i = %i + 1 WHERE popup_id = %d AND day = %s', $table, $column, $column, $popup_id, $day ) );
		if ( ! $done ) {
			$inserted = $wpdb->insert(
				$table,
				array(
					'popup_id' => (int) $popup_id,
					'day'      => $day,
					$column    => 1,
				)
			);
			if ( ! $inserted ) {
				// Another request created the row in between.
				$wpdb->query( $wpdb->prepare( 'UPDATE %i SET %i = %i + 1 WHERE popup_id = %d AND day = %s', $table, $column, $column, $popup_id, $day ) );
			}
		}
		// phpcs:enable
	}

	/**
	 * Totals per popup between two local days.
	 *
	 * @param string $since Local date Y-m-d (included).
	 * @param string $until Local date Y-m-d (excluded), optional.
	 * @return array<int, array{views:int, conversions:int, closes:int}>
	 */
	public static function per_popup( $since, $until = '' ) {
		global $wpdb;
		$until = $until ? (string) $until : '9999-12-31';
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT popup_id, SUM(views) AS views, SUM(conversions) AS conversions, SUM(closes) AS closes FROM %i WHERE day >= %s AND day < %s GROUP BY popup_id', Installer::table(), $since, $until ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out   = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row->popup_id ] = array(
				'views'       => (int) $row->views,
				'conversions' => (int) $row->conversions,
				'closes'      => (int) $row->closes,
			);
		}
		return $out;
	}

	/**
	 * Totals of all popups between two local days.
	 *
	 * @param string $since Local date Y-m-d.
	 * @param string $until Local date Y-m-d (excluded), optional.
	 * @return array{views:int, conversions:int, closes:int}
	 */
	public static function totals( $since, $until = '' ) {
		$sum = array(
			'views'       => 0,
			'conversions' => 0,
			'closes'      => 0,
		);
		foreach ( self::per_popup( $since, $until ) as $row ) {
			foreach ( $sum as $key => $value ) {
				$sum[ $key ] = $value + $row[ $key ];
			}
		}
		return $sum;
	}

	/**
	 * Conversion rate as text ("6.4%"), or a dash.
	 *
	 * @param int $views       Views.
	 * @param int $conversions Conversions.
	 * @return string
	 */
	public static function rate( $views, $conversions ) {
		if ( ! $views ) {
			return '–';
		}
		return number_format_i18n( min( 100, $conversions * 100 / $views ), 1 ) . '%';
	}

	/**
	 * First local day of a dashboard period.
	 *
	 * @param array $period Period.
	 * @return string
	 */
	private static function first_day( array $period ) {
		$key = (string) key( $period['buckets'] );
		return 7 === strlen( $key ) ? $key . '-01' : $key;
	}

	/**
	 * Key number on the Aluleth dashboard: popup conversion.
	 *
	 * @param array[] $kpis   Key numbers.
	 * @param array   $period Period.
	 * @return array[]
	 */
	public static function kpis( $kpis, $period ) {
		$totals = self::totals( self::first_day( $period ) );
		if ( ! $totals['views'] && ! Popups::all( true ) ) {
			return $kpis;
		}
		$kpis[] = array(
			'key'   => 'popups',
			'label' => __( 'Popup conversion', 'aluleth-popups' ),
			'value' => self::rate( $totals['views'], $totals['conversions'] ),
			/* translators: 1: number of times popups were shown, 2: number of sign-ups and clicks. */
			'note'  => sprintf( __( '%1$s shown → %2$s sign-ups and clicks', 'aluleth-popups' ), number_format_i18n( $totals['views'] ), number_format_i18n( $totals['conversions'] ) ),
			'order' => 40,
		);
		return $kpis;
	}

	/**
	 * The Popups card in "Your Aluleth tools".
	 *
	 * @param array[] $tools Tools.
	 * @return array[]
	 */
	public static function tools( $tools ) {
		$live = 0;
		foreach ( Popups::all( true ) as $popup ) {
			if ( 'live' === Popups::state( $popup ) ) {
				++$live;
			}
		}
		$tools[] = array(
			'name'  => 'Popups',
			/* translators: %s: number of live popups. */
			'text'  => sprintf( _n( '%s popup live', '%s popups live', $live, 'aluleth-popups' ), number_format_i18n( $live ) ),
			'state' => 'active',
		);
		return $tools;
	}
}
