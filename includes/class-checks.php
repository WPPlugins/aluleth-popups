<?php
/**
 * Plain-words summaries and the checks shown to the site owner (Google on
 * phones, missing content).
 *
 * @package Aluleth\Popups
 */

namespace Aluleth\Popups;

defined( 'ABSPATH' ) || exit;

/**
 * Checks.
 */
final class Checks {

	/**
	 * Warning when a popup may hurt the Google ranking of the page on phones
	 * (a large popup that covers the content as soon as the page opens).
	 *
	 * @param array $s Settings.
	 * @return string Empty when fine.
	 */
	public static function google( array $s ) {
		if ( ! in_array( $s['type'], array( 'modal', 'fullscreen' ), true ) || 'same' !== $s['who']['mobile'] ) {
			return '';
		}
		$early = 'load' === $s['when']['trigger'] || ( 'delay' === $s['when']['trigger'] && $s['when']['delay'] < 10 );
		if ( ! $early ) {
			return '';
		}
		return __( 'On phones, it covers the page as soon as the page opens. Google may rank such pages lower. Open it later, or show it as a small panel on phones (step "Who").', 'aluleth-popups' );
	}

	/**
	 * Problems that stop the popup from working as expected.
	 *
	 * @param array $s Settings.
	 * @return string[]
	 */
	public static function problems( array $s ) {
		$out = array();
		$c   = $s['content'];
		if ( 'form' === $c['action'] ) {
			if ( ! Templates::forms_active() ) {
				$out[] = __( 'The popup shows a form, but Aluleth Forms is not active.', 'aluleth-popups' );
			} elseif ( ! $c['form'] ) {
				$out[] = __( 'Choose the form to show (step "Design").', 'aluleth-popups' );
			} elseif ( 'publish' !== get_post_status( $c['form'] ) ) {
				$out[] = __( 'The chosen form is not published, so visitors would not see it.', 'aluleth-popups' );
			}
		}
		if ( '' === $c['title'] && '' === $c['text'] && 'none' === $c['action'] ) {
			$out[] = __( 'The popup is empty: add a title, a text or a button.', 'aluleth-popups' );
		}
		return $out;
	}

	/**
	 * When the popup opens, in plain words.
	 *
	 * @param array $s Settings.
	 * @return string
	 */
	public static function when_text( array $s ) {
		if ( 'inline' === $s['type'] ) {
			return __( 'Shows at the end of the content', 'aluleth-popups' );
		}
		$w = $s['when'];
		switch ( $w['trigger'] ) {
			case 'exit':
				return __( 'Opens when the visitor is about to leave', 'aluleth-popups' );
			case 'scroll':
				/* translators: %d: percentage of the page. */
				return sprintf( __( 'Opens after the visitor scrolls %d%% of the page', 'aluleth-popups' ), $w['scroll'] );
			case 'delay':
				return $w['delay'] < 1
					? __( 'Opens as soon as the page opens', 'aluleth-popups' )
					/* translators: %d: number of seconds. */
					: sprintf( _n( 'Opens after %d second on the page', 'Opens after %d seconds on the page', $w['delay'], 'aluleth-popups' ), $w['delay'] );
			case 'idle':
				/* translators: %d: number of seconds. */
				return sprintf( __( 'Opens after %d seconds without a click, a scroll or typing', 'aluleth-popups' ), $w['idle'] );
			case 'click':
				return __( 'Opens when someone clicks a link or button to it', 'aluleth-popups' );
			default:
				return 'bar' === $s['type'] ? __( 'Shows as soon as the page opens', 'aluleth-popups' ) : __( 'Opens as soon as the page opens', 'aluleth-popups' );
		}
	}

	/**
	 * Where and for whom, in plain words.
	 *
	 * @param array $s Settings.
	 * @return string
	 */
	public static function who_text( array $s ) {
		$parts = array();
		$where = '';
		foreach ( $s['who']['rules'] as $rule ) {
			$names = self::names( $rule );
			$list  = wp_sprintf( '%l', $names );
			switch ( $rule['what'] ) {
				case 'page':
				case 'post_type':
				case 'category':
					/* translators: %s: list of pages. */
					$text  = 'not' === $rule['op'] ? sprintf( __( 'except on %s', 'aluleth-popups' ), $list ) : sprintf( __( 'on %s', 'aluleth-popups' ), $list ); // phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment
					$where = '' === $where ? $text : $where . ', ' . $text;
					break;
				case 'login':
					$parts[] = in_array( 'in', $rule['values'], true ) ? __( 'for logged-in visitors', 'aluleth-popups' ) : __( 'for visitors who are not logged in', 'aluleth-popups' );
					break;
				case 'role':
					/* translators: %s: list of user roles. */
					$parts[] = 'not' === $rule['op'] ? sprintf( __( 'not for %s', 'aluleth-popups' ), $list ) : sprintf( __( 'for %s', 'aluleth-popups' ), $list ); // phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment
					break;
				case 'device':
					/* translators: %s: list of devices, for example "phones and tablets". */
					$parts[] = sprintf( _x( 'on %s', 'devices', 'aluleth-popups' ), $list );
					break;
				case 'visitor':
					$parts[] = in_array( 'new', $rule['values'], true ) && ! in_array( 'returning', $rule['values'], true ) ? __( 'for new visitors', 'aluleth-popups' ) : ( in_array( 'returning', $rule['values'], true ) && ! in_array( 'new', $rule['values'], true ) ? __( 'for returning visitors', 'aluleth-popups' ) : '' );
					break;
				case 'referrer':
					/* translators: %s: list of websites. */
					$parts[] = 'not' === $rule['op'] ? sprintf( __( 'unless they come from %s', 'aluleth-popups' ), $list ) : sprintf( __( 'for visitors coming from %s', 'aluleth-popups' ), $list ); // phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment
					break;
				case 'url':
					/* translators: %s: list of texts. */
					$parts[] = 'not' === $rule['op'] ? sprintf( __( 'when the address does not contain %s', 'aluleth-popups' ), $list ) : sprintf( __( 'when the address contains %s', 'aluleth-popups' ), $list ); // phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment
					break;
				case 'utm':
					/* translators: 1: campaign field (source, medium or campaign), 2: list of values. */
					$parts[] = sprintf( __( 'for visitors from the campaign %1$s %2$s', 'aluleth-popups' ), $rule['op'], $list );
					break;
			}
		}
		if ( '' === $where ) {
			$where = 'inline' === $s['type'] ? __( 'on every article', 'aluleth-popups' ) : __( 'on every page', 'aluleth-popups' );
		}
		array_unshift( $parts, $where );
		/**
		 * Filters the parts of "who sees this popup", in plain words.
		 *
		 * @param string[] $parts    Parts, the place first.
		 * @param array    $settings Popup settings.
		 */
		$parts = (array) apply_filters( 'aluleth_popups/who_parts', $parts, $s );
		$parts = array_values( array_filter( $parts ) );
		return implode( ', ', $parts );
	}

	/**
	 * How often, in plain words.
	 *
	 * @param array $s Settings.
	 * @return string
	 */
	public static function often_text( array $s ) {
		$w = $s['when'];
		if ( 'inline' === $s['type'] ) {
			return '';
		}
		switch ( $w['frequency'] ) {
			case 'always':
				$text = __( 'on every visit', 'aluleth-popups' );
				break;
			case 'once':
				$text = __( 'only once per visitor', 'aluleth-popups' );
				break;
			default:
				if ( 1 === (int) $w['days'] ) {
					$text = __( 'at most once a day', 'aluleth-popups' );
				} else {
					/* translators: %d: number of days (2 or more). */
					$text = sprintf( _n( 'at most once every %d day', 'at most once every %d days', $w['days'], 'aluleth-popups' ), $w['days'] );
				}
		}
		if ( $w['stop_converted'] ) {
			$text .= __( ', and never again once the visitor has signed up or clicked', 'aluleth-popups' );
		}
		return $text;
	}

	/**
	 * The whole popup in one or two sentences.
	 *
	 * @param array $s Settings.
	 * @return string
	 */
	public static function summary( array $s ) {
		$text  = self::when_text( $s ) . ', ' . self::who_text( $s );
		$often = self::often_text( $s );
		if ( '' !== $often ) {
			$text .= ', ' . $often;
		}
		$text .= '.';
		if ( 'hide' === $s['who']['mobile'] && 'inline' !== $s['type'] ) {
			$text .= ' ' . __( 'Not shown on phones.', 'aluleth-popups' );
		} elseif ( 'panel' === $s['who']['mobile'] && in_array( $s['type'], array( 'modal', 'fullscreen' ), true ) ) {
			$text .= ' ' . __( 'On phones it opens as a small panel at the bottom.', 'aluleth-popups' );
		}
		$start = Popups::timestamp( $s['when']['start'] );
		$end   = Popups::timestamp( $s['when']['end'] );
		$fmt   = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		if ( $start && $end ) {
			/* translators: 1: start date, 2: end date. */
			$text .= ' ' . sprintf( __( 'From %1$s to %2$s.', 'aluleth-popups' ), wp_date( $fmt, $start ), wp_date( $fmt, $end ) );
		} elseif ( $start ) {
			/* translators: %s: start date. */
			$text .= ' ' . sprintf( __( 'From %s.', 'aluleth-popups' ), wp_date( $fmt, $start ) );
		} elseif ( $end ) {
			/* translators: %s: end date. */
			$text .= ' ' . sprintf( __( 'Until %s.', 'aluleth-popups' ), wp_date( $fmt, $end ) );
		}
		return $text;
	}

	/**
	 * Readable names of a rule's values.
	 *
	 * @param array $rule Rule.
	 * @return string[]
	 */
	public static function names( array $rule ) {
		$out = array();
		foreach ( $rule['values'] as $value ) {
			$out[] = self::name( $rule['what'], $value );
		}
		return $out;
	}

	/**
	 * Readable name of one value.
	 *
	 * @param string $what  Rule.
	 * @param string $value Value.
	 * @return string
	 */
	public static function name( $what, $value ) {
		switch ( $what ) {
			case 'page':
				$special = array(
					'front'  => __( 'the home page', 'aluleth-popups' ),
					'blog'   => __( 'the blog page', 'aluleth-popups' ),
					'search' => __( 'search results', 'aluleth-popups' ),
					'404'    => __( 'the "page not found" page', 'aluleth-popups' ),
				);
				if ( isset( $special[ $value ] ) ) {
					return $special[ $value ];
				}
				$title = get_the_title( (int) $value );
				return '' !== $title ? '"' . $title . '"' : '#' . $value;
			case 'post_type':
				$object = get_post_type_object( $value );
				return $object ? strtolower( $object->labels->name ) : $value;
			case 'category':
				$term = get_term( (int) $value, 'category' );
				/* translators: %s: category name. */
				return $term && ! is_wp_error( $term ) ? sprintf( __( 'the "%s" category', 'aluleth-popups' ), $term->name ) : '#' . $value;
			case 'role':
				$roles = wp_roles()->role_names;
				return isset( $roles[ $value ] ) ? translate_user_role( $roles[ $value ] ) : $value;
			case 'device':
				$devices = array(
					'desktop' => __( 'computers', 'aluleth-popups' ),
					'tablet'  => __( 'tablets', 'aluleth-popups' ),
					'phone'   => __( 'phones', 'aluleth-popups' ),
				);
				return isset( $devices[ $value ] ) ? $devices[ $value ] : $value;
			default:
				return '"' . $value . '"';
		}
	}
}
