<?php
/**
 * Reading and saving popups.
 *
 * @package Aluleth\Popups
 */

namespace Aluleth\Popups;

defined( 'ABSPATH' ) || exit;

/**
 * Popups repository (custom post type + JSON settings in post meta).
 */
final class Popups {

	/**
	 * Meta key of the JSON settings.
	 */
	const META = '_aluleth_popup_settings';

	/**
	 * Popup types.
	 */
	const TYPES = array( 'modal', 'slidein', 'bar', 'fullscreen', 'inline' );

	/**
	 * Triggers.
	 */
	const TRIGGERS = array( 'exit', 'scroll', 'delay', 'idle', 'click', 'load' );

	/**
	 * Targeting rules: what => allowed operators.
	 */
	const RULES = array(
		'page'      => array( 'is', 'not' ),
		'post_type' => array( 'is', 'not' ),
		'category'  => array( 'is', 'not' ),
		'login'     => array( 'is' ),
		'role'      => array( 'is', 'not' ),
		'url'       => array( 'contains', 'not' ),
		'device'    => array( 'is' ),
		'visitor'   => array( 'is' ),
		'referrer'  => array( 'contains', 'not' ),
		'utm'       => array( 'source', 'medium', 'campaign' ),
	);

	/**
	 * Rules checked in the browser (the others are checked on the server).
	 */
	const CLIENT_RULES = array( 'device', 'visitor', 'referrer', 'utm' );

	/**
	 * Default settings of a popup.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'type'     => 'modal',
			'position' => 'right',
			'design'   => array(
				'style'     => 'light',
				'accent'    => '#ff6a1f',
				'size'      => 'm',
				'radius'    => 16,
				'image'     => 0,
				'image_pos' => 'top',
				'overlay'   => 55,
				'animation' => 'fade',
			),
			'content'  => array(
				'badge'        => '',
				'title'        => '',
				'text'         => '',
				'action'       => 'button',
				'form'         => 0,
				'button_label' => '',
				'button_url'   => '',
				'button_tab'   => false,
				'shortcode'    => '',
				'dismiss'      => '',
				'note'         => '',
			),
			'yesno'    => array(
				'on'  => false,
				'yes' => __( 'Yes, please', 'aluleth-popups' ),
				'no'  => __( 'No thanks', 'aluleth-popups' ),
			),
			'when'     => array(
				'trigger'        => 'exit',
				'scroll'         => 50,
				'delay'          => 8,
				'idle'           => 30,
				'selector'       => '',
				'frequency'      => 'days',
				'days'           => 7,
				'stop_converted' => true,
				'one_per_visit'  => true,
				'start'          => '',
				'end'            => '',
			),
			'who'      => array(
				'rules'  => array(),
				'mobile' => 'panel',
			),
			'pro'      => array(),
		);
	}

	/**
	 * Cleans settings coming from the database, the editor or a template.
	 *
	 * @param mixed $raw Settings (array or JSON).
	 * @return array
	 */
	public static function clean( $raw ) {
		if ( is_string( $raw ) ) {
			$raw = json_decode( $raw, true );
		}
		$raw = is_array( $raw ) ? $raw : array();
		$def = self::defaults();
		$out = $def;

		$out['type'] = isset( $raw['type'] ) && in_array( $raw['type'], self::TYPES, true ) ? $raw['type'] : $def['type'];
		$pos         = isset( $raw['position'] ) ? (string) $raw['position'] : '';
		if ( 'bar' === $out['type'] ) {
			$out['position'] = in_array( $pos, array( 'top', 'bottom' ), true ) ? $pos : 'top';
		} else {
			$out['position'] = in_array( $pos, array( 'left', 'right' ), true ) ? $pos : 'right';
		}

		$d                          = isset( $raw['design'] ) && is_array( $raw['design'] ) ? $raw['design'] : array();
		$out['design']['style']     = isset( $d['style'] ) && in_array( $d['style'], array( 'light', 'header', 'dark' ), true ) ? $d['style'] : 'light';
		$accent                     = isset( $d['accent'] ) ? sanitize_hex_color( (string) $d['accent'] ) : '';
		$out['design']['accent']    = $accent ? strtolower( $accent ) : $def['design']['accent'];
		$out['design']['size']      = isset( $d['size'] ) && in_array( $d['size'], array( 's', 'm', 'l' ), true ) ? $d['size'] : 'm';
		$out['design']['radius']    = isset( $d['radius'] ) ? max( 0, min( 32, (int) $d['radius'] ) ) : 16;
		$out['design']['image']     = isset( $d['image'] ) ? absint( $d['image'] ) : 0;
		$out['design']['image_pos'] = isset( $d['image_pos'] ) && 'side' === $d['image_pos'] ? 'side' : 'top';
		$out['design']['overlay']   = isset( $d['overlay'] ) ? max( 0, min( 90, (int) $d['overlay'] ) ) : 55;
		$out['design']['animation'] = isset( $d['animation'] ) && in_array( $d['animation'], array( 'fade', 'slide', 'none' ), true ) ? $d['animation'] : 'fade';

		$c                              = isset( $raw['content'] ) && is_array( $raw['content'] ) ? $raw['content'] : array();
		$out['content']['badge']        = self::line( $c, 'badge', 60 );
		$out['content']['title']        = self::line( $c, 'title', 160 );
		$out['content']['text']         = isset( $c['text'] ) ? self::cut( wp_kses( (string) $c['text'], self::text_tags() ), 2000 ) : '';
		$out['content']['action']       = isset( $c['action'] ) && in_array( $c['action'], array( 'form', 'button', 'none', 'shortcode' ), true ) ? $c['action'] : 'button';
		$out['content']['form']         = isset( $c['form'] ) ? absint( $c['form'] ) : 0;
		$out['content']['button_label'] = self::line( $c, 'button_label', 60 );
		$url                            = isset( $c['button_url'] ) ? trim( (string) $c['button_url'] ) : '';
		$out['content']['button_url']   = '' !== $url && '#' !== $url[0] ? esc_url_raw( $url ) : self::cut( preg_replace( '/[^A-Za-z0-9_#\-]/', '', $url ), 80 );
		$out['content']['button_tab']   = ! empty( $c['button_tab'] );
		$out['content']['shortcode']    = isset( $c['shortcode'] ) ? self::cut( trim( wp_kses_post( (string) $c['shortcode'] ) ), 2000 ) : '';
		$out['content']['dismiss']      = self::line( $c, 'dismiss', 60 );
		$out['content']['note']         = self::line( $c, 'note', 200 );

		$y                   = isset( $raw['yesno'] ) && is_array( $raw['yesno'] ) ? $raw['yesno'] : array();
		$out['yesno']['on']  = ! empty( $y['on'] );
		$out['yesno']['yes'] = isset( $y['yes'] ) && '' !== trim( (string) $y['yes'] ) ? self::line( $y, 'yes', 60 ) : $def['yesno']['yes'];
		$out['yesno']['no']  = isset( $y['no'] ) && '' !== trim( (string) $y['no'] ) ? self::line( $y, 'no', 60 ) : $def['yesno']['no'];

		$w                             = isset( $raw['when'] ) && is_array( $raw['when'] ) ? $raw['when'] : array();
		$out['when']['trigger']        = isset( $w['trigger'] ) && in_array( $w['trigger'], self::TRIGGERS, true ) ? $w['trigger'] : 'exit';
		$out['when']['scroll']         = isset( $w['scroll'] ) ? max( 5, min( 100, (int) $w['scroll'] ) ) : 50;
		$out['when']['delay']          = isset( $w['delay'] ) ? max( 0, min( 600, (int) $w['delay'] ) ) : 8;
		$out['when']['idle']           = isset( $w['idle'] ) ? max( 5, min( 600, (int) $w['idle'] ) ) : 30;
		$out['when']['selector']       = isset( $w['selector'] ) ? self::cut( preg_replace( '/[^A-Za-z0-9_\-\.#,\s\[\]="\':>*]/', '', (string) $w['selector'] ), 200 ) : '';
		$out['when']['frequency']      = isset( $w['frequency'] ) && in_array( $w['frequency'], array( 'always', 'days', 'once' ), true ) ? $w['frequency'] : 'days';
		$out['when']['days']           = isset( $w['days'] ) ? max( 1, min( 365, (int) $w['days'] ) ) : 7;
		$out['when']['stop_converted'] = ! isset( $w['stop_converted'] ) || ! empty( $w['stop_converted'] );
		$out['when']['one_per_visit']  = ! isset( $w['one_per_visit'] ) || ! empty( $w['one_per_visit'] );
		$out['when']['start']          = self::date( isset( $w['start'] ) ? $w['start'] : '' );
		$out['when']['end']            = self::date( isset( $w['end'] ) ? $w['end'] : '' );

		$who                  = isset( $raw['who'] ) && is_array( $raw['who'] ) ? $raw['who'] : array();
		$out['who']['mobile'] = isset( $who['mobile'] ) && in_array( $who['mobile'], array( 'panel', 'same', 'hide' ), true ) ? $who['mobile'] : 'panel';
		$out['who']['rules']  = self::clean_rules( isset( $who['rules'] ) ? $who['rules'] : array() );

		// Settings of add-ons (Aluleth Popups Pro), kept even while the add-on is off.
		$out['pro'] = isset( $raw['pro'] ) && is_array( $raw['pro'] ) ? map_deep( $raw['pro'], array( __CLASS__, 'scalar' ) ) : array();

		/**
		 * Filters the cleaned settings of a popup. Add-ons clean their own keys (under "pro").
		 *
		 * @param array $out Clean settings.
		 * @param array $raw Settings before cleaning.
		 */
		return (array) apply_filters( 'aluleth_popups/clean', $out, $raw );
	}

	/**
	 * A plain value for the add-on settings kept as they are.
	 *
	 * @param mixed $value Value.
	 * @return string|int|float|bool
	 */
	public static function scalar( $value ) {
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		return sanitize_text_field( (string) $value );
	}

	/**
	 * Cleans targeting rules.
	 *
	 * @param mixed $rules Rules.
	 * @return array[] what, op, values (strings).
	 */
	public static function clean_rules( $rules ) {
		$out = array();
		foreach ( is_array( $rules ) ? $rules : array() as $rule ) {
			if ( ! is_array( $rule ) || empty( $rule['what'] ) || ! isset( self::RULES[ $rule['what'] ] ) ) {
				continue;
			}
			$what   = (string) $rule['what'];
			$op     = isset( $rule['op'] ) && in_array( $rule['op'], self::RULES[ $what ], true ) ? (string) $rule['op'] : self::RULES[ $what ][0];
			$values = isset( $rule['values'] ) ? $rule['values'] : array();
			if ( is_string( $values ) ) {
				$values = explode( ',', $values );
			}
			$clean = array();
			foreach ( (array) $values as $value ) {
				$value = trim( sanitize_text_field( (string) $value ) );
				if ( '' === $value ) {
					continue;
				}
				switch ( $what ) {
					case 'page':
						$value = in_array( $value, array( 'front', 'blog', 'search', '404' ), true ) ? $value : (string) absint( $value );
						break;
					case 'category':
						$value = (string) absint( $value );
						break;
					case 'post_type':
					case 'role':
						$value = sanitize_key( $value );
						break;
					case 'login':
						$value = 'in' === $value ? 'in' : 'out';
						break;
					case 'device':
						$value = in_array( $value, array( 'desktop', 'tablet', 'phone' ), true ) ? $value : '';
						break;
					case 'visitor':
						$value = 'returning' === $value ? 'returning' : 'new';
						break;
					default:
						$value = self::cut( $value, 120 );
				}
				if ( '' !== $value && '0' !== $value && ! in_array( $value, $clean, true ) ) {
					$clean[] = $value;
				}
				if ( count( $clean ) >= 50 ) {
					break;
				}
			}
			if ( $clean ) {
				$out[] = array(
					'what'   => $what,
					'op'     => $op,
					'values' => $clean,
				);
			}
			if ( count( $out ) >= 20 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * HTML allowed in the popup text.
	 *
	 * @return array
	 */
	public static function text_tags() {
		return array(
			'a'      => array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
			'strong' => array(),
			'b'      => array(),
			'em'     => array(),
			'i'      => array(),
			'br'     => array(),
		);
	}

	/**
	 * One line of text from an array.
	 *
	 * @param array  $arr Source.
	 * @param string $key Key.
	 * @param int    $max Maximum length.
	 * @return string
	 */
	private static function line( array $arr, $key, $max ) {
		return isset( $arr[ $key ] ) ? self::cut( sanitize_text_field( (string) $arr[ $key ] ), $max ) : '';
	}

	/**
	 * Cuts a string to a length (multibyte safe).
	 *
	 * @param string $text Text.
	 * @param int    $max  Maximum length.
	 * @return string
	 */
	private static function cut( $text, $max ) {
		return function_exists( 'mb_substr' ) ? mb_substr( (string) $text, 0, $max ) : substr( (string) $text, 0, $max );
	}

	/**
	 * Local date and time "Y-m-d\TH:i", or ''.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function date( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})/', $value, $m ) ) {
			return $m[1] . 'T' . $m[2];
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return $value . 'T00:00';
		}
		return '';
	}

	/**
	 * Timestamp of a local date saved in the settings.
	 *
	 * @param string $local "Y-m-d\TH:i" in the site's time zone.
	 * @return int 0 when empty.
	 */
	public static function timestamp( $local ) {
		if ( '' === (string) $local ) {
			return 0;
		}
		$date = date_create_immutable( str_replace( 'T', ' ', $local ), wp_timezone() );
		return $date ? $date->getTimestamp() : 0;
	}

	/**
	 * Creates a popup.
	 *
	 * @param string $title    Name (only seen in the admin).
	 * @param array  $settings Settings.
	 * @param string $status   publish or draft.
	 * @return int Popup id or 0.
	 */
	public static function create( $title, array $settings, $status = 'draft' ) {
		$id = wp_insert_post(
			array(
				'post_type'   => Plugin::POST_TYPE,
				'post_status' => 'publish' === $status ? 'publish' : 'draft',
				'post_title'  => sanitize_text_field( $title ),
				'menu_order'  => self::next_order(),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return 0;
		}
		self::save( (int) $id, $settings );
		if ( 'publish' === $status ) {
			update_post_meta( (int) $id, '_aluleth_popup_was_live', 1 );
		}
		return (int) $id;
	}

	/**
	 * Saves the settings of a popup.
	 *
	 * @param int   $id       Popup id.
	 * @param array $settings Settings.
	 * @return void
	 */
	public static function save( $id, array $settings ) {
		update_post_meta( (int) $id, self::META, wp_slash( wp_json_encode( self::clean( $settings ) ) ) );
	}

	/**
	 * Order given to a new popup: after the others.
	 *
	 * @return int
	 */
	private static function next_order() {
		global $wpdb;
		$max = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(menu_order) FROM {$wpdb->posts} WHERE post_type = %s", Plugin::POST_TYPE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return null === $max ? 0 : (int) $max + 1;
	}

	/**
	 * Returns a popup, or null.
	 *
	 * @param int  $id  Popup id.
	 * @param bool $any Also drafts.
	 * @return array|null id, title, status, order, settings.
	 */
	public static function get( $id, $any = false ) {
		$post = get_post( (int) $id );
		if ( ! $post || Plugin::POST_TYPE !== $post->post_type || 'trash' === $post->post_status ) {
			return null;
		}
		if ( 'publish' !== $post->post_status && ! $any ) {
			return null;
		}
		return self::from_post( $post );
	}

	/**
	 * Popup array from its post.
	 *
	 * @param \WP_Post $post Post.
	 * @return array
	 */
	private static function from_post( $post ) {
		return array(
			'id'       => (int) $post->ID,
			'title'    => '' !== $post->post_title ? $post->post_title : __( '(no name)', 'aluleth-popups' ),
			'status'   => $post->post_status,
			'order'    => (int) $post->menu_order,
			'settings' => self::clean( get_post_meta( $post->ID, self::META, true ) ),
		);
	}

	/**
	 * All popups, in priority order.
	 *
	 * @param bool $live_only Only published popups.
	 * @return array[]
	 */
	public static function all( $live_only = false ) {
		$posts = get_posts(
			array(
				'post_type'        => Plugin::POST_TYPE,
				'post_status'      => $live_only ? 'publish' : array( 'publish', 'draft' ),
				'posts_per_page'   => 200,
				'orderby'          => array(
					'menu_order' => 'ASC',
					'ID'         => 'ASC',
				),
				'suppress_filters' => true,
			)
		);
		return array_map( array( __CLASS__, 'from_post' ), $posts );
	}

	/**
	 * Status shown in the admin: live, scheduled, ended, paused or draft.
	 *
	 * @param array    $popup Popup.
	 * @param int|null $now   Timestamp (tests).
	 * @return string
	 */
	public static function state( array $popup, $now = null ) {
		$now = null === $now ? time() : (int) $now;
		if ( 'publish' !== $popup['status'] ) {
			return get_post_meta( $popup['id'], '_aluleth_popup_was_live', true ) ? 'paused' : 'draft';
		}
		$start = self::timestamp( $popup['settings']['when']['start'] );
		$end   = self::timestamp( $popup['settings']['when']['end'] );
		if ( $end && $end <= $now ) {
			return 'ended';
		}
		if ( $start && $start > $now ) {
			return 'scheduled';
		}
		return 'live';
	}

	/**
	 * Label of a state.
	 *
	 * @param string $state State.
	 * @return string
	 */
	public static function state_label( $state ) {
		$labels = array(
			'live'      => __( 'Live', 'aluleth-popups' ),
			'scheduled' => __( 'Scheduled', 'aluleth-popups' ),
			'ended'     => __( 'Ended', 'aluleth-popups' ),
			'paused'    => __( 'Paused', 'aluleth-popups' ),
			'draft'     => __( 'Draft', 'aluleth-popups' ),
		);
		return isset( $labels[ $state ] ) ? $labels[ $state ] : $state;
	}

	/**
	 * Label of a type.
	 *
	 * @param string $type     Type.
	 * @param string $position Position.
	 * @return string
	 */
	public static function type_label( $type, $position = '' ) {
		switch ( $type ) {
			case 'slidein':
				return 'left' === $position ? __( 'Slide-in, bottom left', 'aluleth-popups' ) : __( 'Slide-in, bottom right', 'aluleth-popups' );
			case 'bar':
				return 'bottom' === $position ? __( 'Bottom bar', 'aluleth-popups' ) : __( 'Top bar', 'aluleth-popups' );
			case 'fullscreen':
				return __( 'Full screen', 'aluleth-popups' );
			case 'inline':
				return __( 'In the content', 'aluleth-popups' );
			default:
				return __( 'Centered popup', 'aluleth-popups' );
		}
	}

	/**
	 * Whether a type covers the page (one per page view, focus kept inside).
	 *
	 * @param string $type Type.
	 * @return bool
	 */
	public static function is_overlay( $type ) {
		return in_array( $type, array( 'modal', 'fullscreen', 'slidein' ), true );
	}

	/**
	 * Moves a popup one place up or down in the priority list.
	 *
	 * @param int    $id        Popup id.
	 * @param string $direction up or down.
	 * @return void
	 */
	public static function move( $id, $direction ) {
		$all = self::all();
		$ids = wp_list_pluck( $all, 'id' );
		$at  = array_search( (int) $id, $ids, true );
		if ( false === $at ) {
			return;
		}
		$to = 'up' === $direction ? $at - 1 : $at + 1;
		if ( $to < 0 || $to >= count( $ids ) ) {
			return;
		}
		$moved      = $ids[ $at ];
		$ids[ $at ] = $ids[ $to ];
		$ids[ $to ] = $moved;
		foreach ( $ids as $order => $popup_id ) {
			wp_update_post(
				array(
					'ID'         => $popup_id,
					'menu_order' => $order,
				)
			);
		}
	}
}
