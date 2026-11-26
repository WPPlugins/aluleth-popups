<?php
/**
 * Popups on the site: which ones can open on this page, their HTML and the
 * small script that opens them.
 *
 * @package Aluleth\Popups
 */

namespace Aluleth\Popups;

use Aluleth\Core\Admin as Core_Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Front.
 */
final class Front {

	/**
	 * Popups that can open on this page (null until computed).
	 *
	 * @var array[]|null
	 */
	private static $popups = null;

	/**
	 * Popup previewed by an editor (id), 0 when none.
	 *
	 * @var int
	 */
	private static $preview = 0;

	/**
	 * Top bars already printed at the top of the page (ids).
	 *
	 * @var int[]
	 */
	private static $flow_done = array();

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'wp', array( __CLASS__, 'prepare' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_body_open', array( __CLASS__, 'top_bars' ), 1 );
		add_action( 'wp_footer', array( __CLASS__, 'footer' ), 5 );
		add_filter( 'the_content', array( __CLASS__, 'inline' ), 30 );
		add_shortcode( 'aluleth_popup_link', array( __CLASS__, 'link_shortcode' ) );
	}

	/**
	 * Finds the popups that can open on this page (server-side rules).
	 *
	 * @return void
	 */
	public static function prepare() {
		self::$popups = array();
		if ( is_admin() || is_feed() || is_embed() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_customize_preview() ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the nonce is checked below.
		if ( isset( $_GET['aluleth_popup_preview'], $_GET['aluleth_popups_nonce'] ) && current_user_can( Core_Admin::cap( 'popups' ) ) && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['aluleth_popups_nonce'] ) ), 'aluleth_popups_preview' ) ) {
			$popup = Popups::get( absint( $_GET['aluleth_popup_preview'] ), true );
			// phpcs:enable
			if ( $popup ) {
				self::$preview                          = (int) $popup['id'];
				$popup['settings']['when']['trigger']   = 'inline' === $popup['settings']['type'] ? 'load' : 'delay';
				$popup['settings']['when']['delay']     = 1;
				$popup['settings']['when']['frequency'] = 'always';
				$popup['settings']['who']['rules']      = array();
				self::$popups[]                         = $popup;
			}
			return;
		}
		$now = time();
		foreach ( Popups::all( true ) as $popup ) {
			if ( 'live' !== Popups::state( $popup, $now ) ) {
				continue;
			}
			if ( ! self::server_rules( $popup['settings']['who']['rules'] ) ) {
				continue;
			}
			self::$popups[] = $popup;
		}

		/**
		 * Filters the popups that can open on the current page.
		 *
		 * @param array[] $popups Popups (id, title, status, order, settings), in priority order.
		 */
		self::$popups = (array) apply_filters( 'aluleth_popups/page_popups', self::$popups );
	}

	/**
	 * Whether the rules checked on the server pass on the current page.
	 *
	 * @param array[] $rules Rules.
	 * @return bool
	 */
	public static function server_rules( array $rules ) {
		foreach ( $rules as $rule ) {
			if ( in_array( $rule['what'], Popups::CLIENT_RULES, true ) ) {
				continue;
			}
			$match = self::rule_matches( $rule['what'], $rule['values'] );
			$want  = ! in_array( $rule['op'], array( 'not' ), true );
			if ( $match !== $want ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether one of the rule's values matches the current page.
	 *
	 * @param string   $what   Rule.
	 * @param string[] $values Values.
	 * @return bool
	 */
	private static function rule_matches( $what, array $values ) {
		switch ( $what ) {
			case 'page':
				$current = is_singular() ? (int) get_queried_object_id() : 0;
				foreach ( $values as $value ) {
					if ( ( 'front' === $value && is_front_page() ) || ( 'blog' === $value && is_home() ) || ( 'search' === $value && is_search() ) || ( '404' === $value && is_404() ) || ( $current && (string) $current === $value ) ) {
						return true;
					}
				}
				return false;
			case 'post_type':
				return is_singular( $values ) || is_post_type_archive( $values ) || ( in_array( 'post', $values, true ) && ( is_home() || is_category() || is_tag() ) );
			case 'category':
				$ids = array_map( 'intval', $values );
				return is_category( $ids ) || ( is_singular( 'post' ) && has_category( $ids, get_queried_object_id() ) );
			case 'login':
				return is_user_logged_in() === in_array( 'in', $values, true );
			case 'role':
				$user = wp_get_current_user();
				return $user->exists() && (bool) array_intersect( (array) $user->roles, $values );
			case 'url':
				$uri = isset( $_SERVER['REQUEST_URI'] ) ? strtolower( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) : '';
				foreach ( $values as $value ) {
					if ( '' !== $value && false !== strpos( $uri, strtolower( $value ) ) ) {
						return true;
					}
				}
				return false;
		}
		return true;
	}

	/**
	 * Popups shown on the current page (after prepare()).
	 *
	 * @return array[]
	 */
	public static function popups() {
		return null === self::$popups ? array() : self::$popups;
	}

	/**
	 * Loads the stylesheet and the script when a popup can open.
	 *
	 * @return void
	 */
	public static function assets() {
		if ( ! self::popups() ) {
			return;
		}
		wp_enqueue_style( 'aluleth-popups' );
		wp_enqueue_script( 'aluleth-popups' );
	}

	/**
	 * Prints the popups (inside <template> tags: nothing is drawn or loaded
	 * before a popup opens) and their settings.
	 *
	 * @return void
	 */
	public static function footer() {
		$items = array();
		$html  = '';
		foreach ( self::popups() as $popup ) {
			$s    = $popup['settings'];
			$item = self::client( $popup );
			if ( in_array( (int) $popup['id'], self::$flow_done, true ) ) {
				$item['flow'] = true;
			} elseif ( 'inline' !== $s['type'] ) {
				$html .= '<template id="alp-tpl-' . esc_attr( $popup['id'] ) . '">' . Renderer::html( $popup ) . '</template>';
				/**
				 * Filters more templates printed for a popup, for other versions of it
				 * (A/B tests): <template id="alp-tpl-ID-b">…</template>.
				 *
				 * @param string $more  HTML of the extra templates.
				 * @param array  $popup Popup.
				 */
				$html .= (string) apply_filters( 'aluleth_popups/more_templates', '', $popup );
			}
			$items[] = $item;
		}
		if ( ! $items ) {
			return;
		}
		echo wp_kses( $html, Renderer::allowed_html() );
		wp_add_inline_script( 'aluleth-popups', 'window.alulethPopups=' . wp_json_encode( self::config( $items ) ) . ';', 'before' );
	}

	/**
	 * Whether a popup is a bar shown at the top of the page from the start:
	 * printed in the page (it pushes the content down instead of covering the
	 * header, with no layout shift because it is there from the first paint).
	 *
	 * @param array $popup Popup.
	 * @return bool
	 */
	public static function is_flow( array $popup ) {
		$s    = $popup['settings'];
		$flow = 'bar' === $s['type'] && 'top' === $s['position'] && 'load' === $s['when']['trigger'];
		foreach ( $s['who']['rules'] as $rule ) {
			if ( in_array( $rule['what'], Popups::CLIENT_RULES, true ) ) {
				$flow = false;
			}
		}

		/**
		 * Filters whether a top bar is printed in the page (add-ons turn it off
		 * when the bar has other versions to choose from in the browser).
		 *
		 * @param bool  $flow  Printed in the page.
		 * @param array $popup Popup.
		 */
		return (bool) apply_filters( 'aluleth_popups/is_flow', $flow, $popup );
	}

	/**
	 * Prints the top bars right after <body>, with a tiny check that removes a
	 * bar before it is drawn when the visitor closed it recently.
	 *
	 * @return void
	 */
	public static function top_bars() {
		foreach ( self::popups() as $popup ) {
			if ( ! self::is_flow( $popup ) || in_array( (int) $popup['id'], self::$flow_done, true ) ) {
				continue;
			}
			$id  = (int) $popup['id'];
			$w   = $popup['settings']['when'];
			$cls = 'hide' === $popup['settings']['who']['mobile'] ? ' alp-flow-wrap--no-phone' : '';
			$js  = '(function(){try{var d=JSON.parse(localStorage.getItem("alp")||"{}"),r=(d.p||{})[' . $id . ']||{},n=Date.now(),f=' . wp_json_encode( $w['frequency'] ) . ';if(' . ( $w['stop_converted'] ? 'r.c||' : '' ) . '(f==="once"&&r.s)||(f==="days"&&r.s&&n-r.s<' . (int) $w['days'] . '*864e5)||r.x&&n-r.x<' . ( 'always' === $w['frequency'] ? 1 : (int) $w['days'] ) . '*864e5){var e=document.getElementById("alp-flow-' . $id . '");e&&e.parentNode.removeChild(e);}}catch(e){}})();';
			$bar = str_replace( 'class="alp ', 'class="alp alp--flow is-open ', Renderer::html( $popup ) );
			echo '<div id="alp-flow-' . esc_attr( $id ) . '" class="alp-flow-wrap' . esc_attr( $cls ) . '">' . wp_kses( $bar, Renderer::allowed_html() ) . '</div>';
			wp_print_inline_script_tag( $js );
			self::$flow_done[] = $id;
		}
	}

	/**
	 * Settings of the script.
	 *
	 * @param array[] $items Popups for the script.
	 * @return array
	 */
	private static function config( array $items ) {
		return array(
			'track'   => esc_url_raw( rest_url( 'aluleth-popups/v1/track' ) ),
			'count'   => ! self::$preview && ! current_user_can( 'edit_posts' ),
			'preview' => (bool) self::$preview,
			'popups'  => $items,
		);
	}

	/**
	 * What the script needs to know about a popup.
	 *
	 * @param array $popup Popup.
	 * @return array
	 */
	public static function client( array $popup ) {
		$s     = $popup['settings'];
		$w     = $s['when'];
		$rules = array();
		foreach ( $s['who']['rules'] as $rule ) {
			if ( in_array( $rule['what'], Popups::CLIENT_RULES, true ) ) {
				$rules[] = $rule;
			}
		}
		$item = array(
			'id'       => (int) $popup['id'],
			'type'     => $s['type'],
			'overlay'  => Popups::is_overlay( $s['type'] ),
			'trigger'  => $w['trigger'],
			'scroll'   => (int) $w['scroll'],
			'delay'    => (int) $w['delay'],
			'idle'     => (int) $w['idle'],
			'selector' => $w['selector'],
			'freq'     => $w['frequency'],
			'days'     => (int) $w['days'],
			'stop'     => (bool) $w['stop_converted'],
			'visit'    => (bool) $w['one_per_visit'],
			'mobile'   => $s['who']['mobile'],
			'rules'    => $rules,
			'form'     => 'form' === $s['content']['action'] ? (int) $s['content']['form'] : 0,
		);

		/**
		 * Filters what the browser script knows about a popup.
		 *
		 * @param array $item  Data for the script.
		 * @param array $popup Popup.
		 */
		return (array) apply_filters( 'aluleth_popups/client', $item, $popup );
	}

	/**
	 * "In the content" popups, after the article.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function inline( $content ) {
		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		foreach ( self::popups() as $popup ) {
			if ( 'inline' === $popup['settings']['type'] ) {
				$content .= wp_kses( Renderer::html( $popup ), Renderer::allowed_html() );
			}
		}
		return $content;
	}

	/**
	 * [aluleth_popup_link id="12"]Get the guide[/aluleth_popup_link]: a link
	 * that opens a popup (the popup's "When" must be "When someone clicks").
	 *
	 * @param array       $atts    Attributes.
	 * @param string|null $content Link text.
	 * @return string
	 */
	public static function link_shortcode( $atts, $content = null ) {
		$atts = shortcode_atts(
			array(
				'id'    => 0,
				'class' => '',
			),
			$atts,
			'aluleth_popup_link'
		);
		$id   = absint( $atts['id'] );
		if ( ! $id ) {
			return '';
		}
		$text = null !== $content && '' !== trim( $content ) ? $content : __( 'Open', 'aluleth-popups' );
		return '<a href="#aluleth-popup-' . esc_attr( $id ) . '" class="aluleth-popup-link ' . esc_attr( sanitize_html_class( $atts['class'] ) ) . '">' . esc_html( wp_strip_all_tags( $text ) ) . '</a>';
	}
}
