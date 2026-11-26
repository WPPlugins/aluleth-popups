<?php
/**
 * HTML of a popup, shared by the site and the editor preview.
 *
 * @package Aluleth\Popups
 */

namespace Aluleth\Popups;

use Aluleth\Core\Site_Style;

defined( 'ABSPATH' ) || exit;

/**
 * Renderer.
 */
final class Renderer {

	/**
	 * HTML of a popup.
	 *
	 * @param array $popup Popup (id, title, settings).
	 * @param array $args  'preview' (bool): editor preview, no form scripts needed.
	 * @return string
	 */
	public static function html( array $popup, array $args = array() ) {
		$s       = $popup['settings'];
		$id      = (int) $popup['id'];
		$type    = $s['type'];
		$design  = $s['design'];
		$content = $s['content'];
		$overlay = in_array( $type, array( 'modal', 'fullscreen' ), true );
		$inline  = 'inline' === $type;
		$bar     = 'bar' === $type;
		$title   = 'alp-t-' . $id . ( ! empty( $args['preview'] ) ? '-p' : '' );
		$image   = $design['image'] && ! $bar ? wp_get_attachment_image(
			$design['image'],
			'medium_large',
			false,
			array(
				'class'   => 'alp-img',
				'loading' => 'lazy',
			)
		) : '';

		$classes = array(
			'alp',
			'alp--' . $type,
			'alp--' . $design['style'],
			'alp-size-' . $design['size'],
			'alp-pos-' . $s['position'],
			'alp-anim-' . $design['animation'],
		);
		if ( $image ) {
			$classes[] = 'has-image';
			$classes[] = 'alp-img-' . $design['image_pos'];
		}
		if ( $s['yesno']['on'] && ! $bar ) {
			$classes[] = 'has-ask';
		}
		/**
		 * Filters the classes of a popup's outer element.
		 *
		 * @param string[] $classes Classes.
		 * @param array    $popup   Popup.
		 */
		$classes = (array) apply_filters( 'aluleth_popups/classes', $classes, $popup );
		$accent  = $design['accent'];
		$style   = '--alp-accent:' . $accent . ';--alp-on-accent:' . self::on( $accent ) . ';--alp-radius:' . (int) $design['radius'] . 'px;--alp-overlay:' . ( $design['overlay'] / 100 );

		$tag  = $inline ? 'aside' : 'div';
		$html = '<' . $tag . ' class="' . esc_attr( implode( ' ', $classes ) ) . '" data-alp="' . esc_attr( $id ) . '" data-mobile="' . esc_attr( $s['who']['mobile'] ) . '" style="' . esc_attr( $style ) . '"' . ( $inline && '' !== $content['title'] ? ' aria-labelledby="' . esc_attr( $title ) . '"' : '' ) . '>';
		if ( $overlay ) {
			$html .= '<div class="alp-overlay" data-alp-close></div>';
		}
		if ( $inline ) {
			$html .= '<div class="alp-box">';
		} else {
			$label = '' !== $content['title'] ? ' aria-labelledby="' . esc_attr( $title ) . '"' : ' aria-label="' . esc_attr( $popup['title'] ) . '"';
			$html .= '<div class="alp-box" role="dialog" aria-modal="' . ( $overlay ? 'true' : 'false' ) . '"' . $label . ' tabindex="-1">';
			$html .= '<button type="button" class="alp-x" data-alp-close aria-label="' . esc_attr__( 'Close', 'aluleth-popups' ) . '"><svg width="14" height="14" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg></button>';
		}

		if ( 'header' === $design['style'] && ! $bar && ! $image ) {
			$html .= '<div class="alp-head" aria-hidden="' . ( '' === $content['badge'] ? 'true' : 'false' ) . '"><span class="alp-head-text">' . esc_html( $content['badge'] ) . '</span></div>';
		}
		if ( $image ) {
			$html .= '<div class="alp-media">' . $image . '</div>';
		}

		$html .= '<div class="alp-body">';
		if ( '' !== $content['badge'] && ( 'header' !== $design['style'] || $bar || $image ) ) {
			$html .= '<p class="alp-badge">' . esc_html( $content['badge'] ) . '</p>';
		}
		if ( '' !== $content['title'] ) {
			$html .= $bar
				? '<p class="alp-title" id="' . esc_attr( $title ) . '">' . esc_html( $content['title'] ) . '</p>'
				: '<h2 class="alp-title" id="' . esc_attr( $title ) . '">' . esc_html( $content['title'] ) . '</h2>';
		}
		if ( '' !== $content['text'] ) {
			$html .= '<div class="alp-text">' . wp_kses( $bar ? $content['text'] : wpautop( $content['text'] ), self::text_tags() ) . '</div>';
		}

		/**
		 * HTML added above the form or button of a popup (for example a countdown).
		 *
		 * @param string $extra HTML (empty).
		 * @param array  $popup Popup.
		 * @param array  $args  Render arguments.
		 */
		$html  .= (string) apply_filters( 'aluleth_popups/before_action', '', $popup, $args );
		$action = self::action( $s, $args );
		if ( $s['yesno']['on'] && ! $bar ) {
			$html .= '<div class="alp-ask"><button type="button" class="alp-btn" data-alp-yes>' . esc_html( $s['yesno']['yes'] ) . '</button><button type="button" class="alp-btn alp-btn--ghost" data-alp-no>' . esc_html( $s['yesno']['no'] ) . '</button></div>';
			$html .= '<div class="alp-step2" hidden>' . $action . '</div>';
		} else {
			$html .= $action;
		}
		if ( '' !== $content['dismiss'] && ! $inline && ! $bar ) {
			$html .= '<button type="button" class="alp-dismiss" data-alp-close>' . esc_html( $content['dismiss'] ) . '</button>';
		}
		if ( '' !== $content['note'] ) {
			$html .= '<p class="alp-note">' . esc_html( $content['note'] ) . '</p>';
		}
		$html .= '</div></div></' . $tag . '>';

		/**
		 * Filters the whole HTML of a popup.
		 *
		 * @param string $html  HTML.
		 * @param array  $popup Popup.
		 * @param array  $args  Render arguments.
		 */
		return (string) apply_filters( 'aluleth_popups/html', $html, $popup, $args );
	}

	/**
	 * Tags and attributes a popup may hold when it is printed: the post tags of WordPress, plus the
	 * template, form and SVG elements popups use (an Aluleth form, the close icon, add-ons such as a prize
	 * wheel). Every printed popup goes through wp_kses() with this list, so HTML added by a filter, a
	 * shortcode or another plugin cannot add scripts or event handlers.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		static $tags = null;
		if ( null !== $tags ) {
			return $tags;
		}
		$common = array(
			'class'            => true,
			'id'               => true,
			'style'            => true,
			'role'             => true,
			'title'            => true,
			'hidden'           => true,
			'tabindex'         => true,
			'lang'             => true,
			'dir'              => true,
			'data-*'           => true,
			'aria-label'       => true,
			'aria-labelledby'  => true,
			'aria-describedby' => true,
			'aria-hidden'      => true,
			'aria-modal'       => true,
			'aria-live'        => true,
			'aria-atomic'      => true,
			'aria-expanded'    => true,
			'aria-controls'    => true,
			'aria-invalid'     => true,
			'aria-required'    => true,
			'aria-checked'     => true,
			'aria-pressed'     => true,
			'aria-current'     => true,
		);
		$svg    = array(
			'fill'              => true,
			'stroke'            => true,
			'stroke-width'      => true,
			'stroke-linecap'    => true,
			'stroke-linejoin'   => true,
			'transform'         => true,
			'opacity'           => true,
			'fill-rule'         => true,
			'clip-rule'         => true,
			'font-size'         => true,
			'font-weight'       => true,
			'text-anchor'       => true,
			'dominant-baseline' => true,
		);
		$more   = array(
			'img'      => array(
				'srcset'        => true,
				'sizes'         => true,
				'decoding'      => true,
				'fetchpriority' => true,
				'loading'       => true,
			),
			'template' => array(),
			'aside'    => array(),
			'section'  => array(),
			'form'     => array(
				'action'         => true,
				'method'         => true,
				'enctype'        => true,
				'novalidate'     => true,
				'autocomplete'   => true,
				'name'           => true,
				'target'         => true,
				'accept-charset' => true,
			),
			'input'    => array(
				'type'         => true,
				'name'         => true,
				'value'        => true,
				'placeholder'  => true,
				'required'     => true,
				'checked'      => true,
				'disabled'     => true,
				'readonly'     => true,
				'min'          => true,
				'max'          => true,
				'step'         => true,
				'pattern'      => true,
				'autocomplete' => true,
				'inputmode'    => true,
				'maxlength'    => true,
				'minlength'    => true,
				'size'         => true,
				'accept'       => true,
				'multiple'     => true,
				'form'         => true,
				'list'         => true,
				'spellcheck'   => true,
			),
			'select'   => array(
				'name'         => true,
				'required'     => true,
				'multiple'     => true,
				'disabled'     => true,
				'size'         => true,
				'autocomplete' => true,
			),
			'option'   => array(
				'value'    => true,
				'selected' => true,
				'disabled' => true,
				'label'    => true,
			),
			'optgroup' => array(
				'label'    => true,
				'disabled' => true,
			),
			'textarea' => array(
				'name'         => true,
				'rows'         => true,
				'cols'         => true,
				'placeholder'  => true,
				'required'     => true,
				'maxlength'    => true,
				'minlength'    => true,
				'disabled'     => true,
				'readonly'     => true,
				'autocomplete' => true,
				'spellcheck'   => true,
			),
			'button'   => array(
				'type'     => true,
				'name'     => true,
				'value'    => true,
				'disabled' => true,
				'form'     => true,
			),
			'label'    => array( 'for' => true ),
			'fieldset' => array(
				'disabled' => true,
				'name'     => true,
			),
			'legend'   => array(),
			'output'   => array(
				'for'  => true,
				'name' => true,
			),
			'progress' => array(
				'value' => true,
				'max'   => true,
			),
			'noscript' => array(),
			'svg'      => array(
				'xmlns'               => true,
				'width'               => true,
				'height'              => true,
				'viewbox'             => true,
				'focusable'           => true,
				'preserveaspectratio' => true,
			) + $svg,
			'g'        => $svg,
			'path'     => array( 'd' => true ) + $svg,
			'circle'   => array(
				'cx' => true,
				'cy' => true,
				'r'  => true,
			) + $svg,
			'rect'     => array(
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
				'rx'     => true,
				'ry'     => true,
			) + $svg,
			'text'     => array(
				'x'  => true,
				'y'  => true,
				'dx' => true,
				'dy' => true,
			) + $svg,
			'tspan'    => array(
				'x'  => true,
				'y'  => true,
				'dx' => true,
				'dy' => true,
			) + $svg,
		);
		$tags   = wp_kses_allowed_html( 'post' );
		foreach ( $more as $tag => $attrs ) {
			$tags[ $tag ] = isset( $tags[ $tag ] ) && is_array( $tags[ $tag ] ) ? array_merge( $tags[ $tag ], $attrs ) : $attrs;
		}
		foreach ( $tags as $tag => $attrs ) {
			$tags[ $tag ] = array_merge( $common, is_array( $attrs ) ? $attrs : array() );
		}
		/**
		 * Filters the tags and attributes allowed in a printed popup (see wp_kses()).
		 *
		 * @param array $tags Allowed tags and their attributes.
		 */
		$tags = (array) apply_filters( 'aluleth_popups/allowed_html', $tags );
		return $tags;
	}

	/**
	 * Tags allowed in the text (paragraphs added by wpautop).
	 *
	 * @return array
	 */
	private static function text_tags() {
		return Popups::text_tags() + array( 'p' => array() );
	}

	/**
	 * The call to action: form, button, other content or nothing.
	 *
	 * @param array $s    Settings.
	 * @param array $args Render arguments.
	 * @return string
	 */
	private static function action( array $s, array $args ) {
		$content = $s['content'];
		switch ( $content['action'] ) {
			case 'form':
				return self::form( $s, $args );
			case 'shortcode':
				if ( '' === $content['shortcode'] ) {
					return '';
				}
				if ( ! empty( $args['preview'] ) ) {
					return '<div class="alp-custom alp-placeholder">' . esc_html__( 'Your content (shortcode or HTML) shows here on the site.', 'aluleth-popups' ) . '</div>';
				}
				return '<div class="alp-custom">' . do_shortcode( wp_kses_post( $content['shortcode'] ) ) . '</div>';
			case 'button':
				$label = '' !== $content['button_label'] ? $content['button_label'] : __( 'Continue', 'aluleth-popups' );
				if ( '' === $content['button_url'] ) {
					return '<div class="alp-actions"><button type="button" class="alp-btn" data-alp-close data-alp-convert>' . esc_html( $label ) . '</button></div>';
				}
				$tab = $content['button_tab'] ? ' target="_blank" rel="noopener"' : '';
				return '<div class="alp-actions"><a class="alp-btn" href="' . esc_url( $content['button_url'] ) . '" data-alp-convert' . $tab . '>' . esc_html( $label ) . '</a></div>';
			default:
				return '';
		}
	}

	/**
	 * An Aluleth form inside the popup.
	 *
	 * @param array $s    Settings.
	 * @param array $args Render arguments.
	 * @return string
	 */
	private static function form( array $s, array $args ) {
		$form_id = (int) $s['content']['form'];
		if ( ! Templates::forms_active() ) {
			return current_user_can( 'edit_posts' ) ? '<p class="alp-placeholder">' . esc_html__( 'Install and activate Aluleth Forms (free) to show a form here.', 'aluleth-popups' ) . '</p>' : '';
		}
		if ( ! $form_id ) {
			return current_user_can( 'edit_posts' ) ? '<p class="alp-placeholder">' . esc_html__( 'Choose the form to show in this popup.', 'aluleth-popups' ) . '</p>' : '';
		}
		$style = 'dark' === $s['design']['style'] ? 'dark' : 'clean';
		$html  = \Aluleth\Forms\Renderer::render(
			$form_id,
			array(
				'style'   => $style,
				'preview' => ! empty( $args['preview'] ),
			)
		);
		return '' === $html ? '' : '<div class="alp-form">' . $html . '</div>';
	}

	/**
	 * Text colour readable on the accent colour.
	 *
	 * @param string $hex Colour.
	 * @return string
	 */
	public static function on( $hex ) {
		if ( class_exists( Site_Style::class ) && method_exists( Site_Style::class, 'on' ) ) {
			return Site_Style::on( $hex );
		}
		return '#ffffff';
	}
}
