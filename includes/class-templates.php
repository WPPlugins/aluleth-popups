<?php
/**
 * Ready-made popup designs.
 *
 * @package Aluleth\Popups
 */

namespace Aluleth\Popups;

defined( 'ABSPATH' ) || exit;

/**
 * Templates.
 */
final class Templates {

	/**
	 * All designs, in display order.
	 *
	 * @return array<string, array> Id => name, text, settings.
	 */
	public static function all() {
		$form = self::forms_active();
		$list = array(
			'newsletter' => array(
				'name'     => __( 'Newsletter offer', 'aluleth-popups' ),
				'text'     => __( 'Centered popup with a coloured header. Opens when the visitor is leaving.', 'aluleth-popups' ),
				'settings' => array(
					'type'    => 'modal',
					'design'  => array(
						'style' => 'header',
						'size'  => 's',
					),
					'content' => array(
						'badge'        => __( '-10%', 'aluleth-popups' ),
						'title'        => __( 'Get 10% off your first order', 'aluleth-popups' ),
						'text'         => __( 'Join the newsletter: one email a month with tips and member offers.', 'aluleth-popups' ),
						'action'       => $form ? 'form' : 'button',
						'button_label' => __( 'Join the newsletter', 'aluleth-popups' ),
						'dismiss'      => __( 'No thanks', 'aluleth-popups' ),
					),
					'when'    => array( 'trigger' => 'exit' ),
				),
			),
			'download'   => array(
				'name'     => __( 'Free download', 'aluleth-popups' ),
				'text'     => __( 'Slide-in at the bottom of the screen, after half of a blog post.', 'aluleth-popups' ),
				'settings' => array(
					'type'    => 'slidein',
					'design'  => array( 'size' => 's' ),
					'content' => array(
						'title'        => __( 'Get the free checklist', 'aluleth-popups' ),
						'text'         => __( 'We email it to you right away.', 'aluleth-popups' ),
						'action'       => $form ? 'form' : 'button',
						'button_label' => __( 'Send me the checklist', 'aluleth-popups' ),
					),
					'when'    => array(
						'trigger' => 'scroll',
						'scroll'  => 50,
					),
					'who'     => array(
						'rules' => array(
							array(
								'what'   => 'post_type',
								'op'     => 'is',
								'values' => array( 'post' ),
							),
						),
					),
				),
			),
			'bar'        => array(
				'name'     => __( 'Announcement bar', 'aluleth-popups' ),
				'text'     => __( 'A thin bar at the top of every page, with one button.', 'aluleth-popups' ),
				'settings' => array(
					'type'     => 'bar',
					'position' => 'top',
					'design'   => array( 'style' => 'dark' ),
					'content'  => array(
						'title'        => __( 'Free shipping on orders over $60', 'aluleth-popups' ),
						'action'       => 'button',
						'button_label' => __( 'Shop now', 'aluleth-popups' ),
						'button_url'   => home_url( '/' ),
					),
					'when'     => array(
						'trigger'   => 'load',
						'frequency' => 'always',
					),
				),
			),
			'yesno'      => array(
				'name'     => __( 'Yes / No first', 'aluleth-popups' ),
				'text'     => __( 'A simple question first, the form only after "Yes". Visitors say yes more often.', 'aluleth-popups' ),
				'settings' => array(
					'type'    => 'modal',
					'design'  => array( 'size' => 's' ),
					'content' => array(
						'title'        => __( 'Would you like a reminder before the season starts?', 'aluleth-popups' ),
						'text'         => __( 'One email, at the right time. Nothing else.', 'aluleth-popups' ),
						'action'       => $form ? 'form' : 'button',
						'button_label' => __( 'Remind me', 'aluleth-popups' ),
					),
					'yesno'   => array(
						'on'  => true,
						'yes' => __( 'Yes, remind me', 'aluleth-popups' ),
						'no'  => __( 'No thanks', 'aluleth-popups' ),
					),
					'when'    => array(
						'trigger' => 'delay',
						'delay'   => 20,
					),
				),
			),
			'welcome'    => array(
				'name'     => __( 'Full screen welcome', 'aluleth-popups' ),
				'text'     => __( 'For a big event. On phones it becomes a small panel, so Google stays happy.', 'aluleth-popups' ),
				'settings' => array(
					'type'    => 'fullscreen',
					'design'  => array( 'style' => 'dark' ),
					'content' => array(
						'badge'        => __( 'This weekend only', 'aluleth-popups' ),
						'title'        => __( '20% off everything', 'aluleth-popups' ),
						'text'         => __( 'The offer ends on Sunday at midnight.', 'aluleth-popups' ),
						'action'       => 'button',
						'button_label' => __( 'See the offers', 'aluleth-popups' ),
						'button_url'   => home_url( '/' ),
						'dismiss'      => __( 'Continue to the site', 'aluleth-popups' ),
					),
					'when'    => array(
						'trigger'   => 'delay',
						'delay'     => 5,
						'frequency' => 'once',
					),
				),
			),
			'after_post' => array(
				'name'     => __( 'After each article', 'aluleth-popups' ),
				'text'     => __( 'A sign-up box at the end of your blog posts. It never covers the page.', 'aluleth-popups' ),
				'settings' => array(
					'type'    => 'inline',
					'content' => array(
						'title'        => __( 'Liked this article?', 'aluleth-popups' ),
						'text'         => __( 'Get the next ones by email.', 'aluleth-popups' ),
						'action'       => $form ? 'form' : 'button',
						'button_label' => __( 'Subscribe', 'aluleth-popups' ),
					),
					'when'    => array(
						'trigger'   => 'load',
						'frequency' => 'always',
					),
					'who'     => array(
						'rules' => array(
							array(
								'what'   => 'post_type',
								'op'     => 'is',
								'values' => array( 'post' ),
							),
						),
					),
				),
			),
			'blank'      => array(
				'name'     => __( 'Start from scratch', 'aluleth-popups' ),
				'text'     => __( 'An empty centered popup.', 'aluleth-popups' ),
				'settings' => array(
					'content' => array(
						'title'  => __( 'Your title', 'aluleth-popups' ),
						'action' => $form ? 'form' : 'button',
					),
				),
			),
		);

		/**
		 * Filters the popup designs offered when creating a popup.
		 *
		 * @param array $list Id => name, text, settings.
		 */
		return (array) apply_filters( 'aluleth_popups/templates', $list );
	}

	/**
	 * One design with clean settings, or null.
	 *
	 * @param string $id Design id.
	 * @return array|null name, text, settings.
	 */
	public static function get( $id ) {
		$all = self::all();
		if ( ! isset( $all[ $id ] ) ) {
			return null;
		}
		$template             = $all[ $id ];
		$template['settings'] = Popups::clean( self::merge( Popups::defaults(), (array) $template['settings'] ) );
		return $template;
	}

	/**
	 * Recursive merge where the second array wins (lists are replaced).
	 *
	 * @param array $base  Base.
	 * @param array $extra Values to apply.
	 * @return array
	 */
	public static function merge( array $base, array $extra ) {
		foreach ( $extra as $key => $value ) {
			if ( is_array( $value ) && isset( $base[ $key ] ) && is_array( $base[ $key ] ) && ! wp_is_numeric_array( $value ) && 'rules' !== $key ) {
				$base[ $key ] = self::merge( $base[ $key ], $value );
			} else {
				$base[ $key ] = $value;
			}
		}
		return $base;
	}

	/**
	 * Whether Aluleth Forms is running.
	 *
	 * @return bool
	 */
	public static function forms_active() {
		return class_exists( '\\Aluleth\\Forms\\Forms' ) && class_exists( '\\Aluleth\\Forms\\Renderer' );
	}

	/**
	 * A sign-up form for a new popup: the one made for popups before, otherwise
	 * a new one made from the Forms "Newsletter" design (without its heading:
	 * the popup has its own title).
	 *
	 * @return int Form id or 0.
	 */
	public static function signup_form() {
		if ( ! self::forms_active() ) {
			return 0;
		}
		$found = get_posts(
			array(
				'post_type'        => 'aluleth_form',
				'post_status'      => 'publish',
				'meta_key'         => '_aluleth_popup_signup', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a few forms at most.
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'suppress_filters' => true,
			)
		);
		if ( $found ) {
			return (int) $found[0];
		}
		if ( ! class_exists( '\\Aluleth\\Forms\\Templates' ) ) {
			return 0;
		}
		$template = \Aluleth\Forms\Templates::get( 'newsletter' );
		if ( ! $template ) {
			return 0;
		}
		// No heading inside the popup: the popup has its own title.
		$template['schema']['fields'] = array_values(
			array_filter(
				$template['schema']['fields'],
				static function ( $field ) {
					return 'heading' !== $field['type'];
				}
			)
		);
		$id                           = \Aluleth\Forms\Forms::create( __( 'Newsletter (popup)', 'aluleth-popups' ), $template['schema'] );
		if ( $id ) {
			update_post_meta( $id, '_aluleth_popup_signup', 1 );
		}
		return $id;
	}
}
