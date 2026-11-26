<?php
/**
 * The popup editor: four steps (Design, When, Who, Review) with a live
 * preview, and the designs to start from.
 *
 * @package Aluleth\Popups
 */

namespace Aluleth\Popups;

use Aluleth\Core\Admin as Core_Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Editor.
 */
final class Editor {

	/**
	 * Steps, in order.
	 */
	const STEPS = array( 'design', 'when', 'who', 'review' );

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_post_aluleth_popups_save', array( __CLASS__, 'save' ) );
		add_action( 'wp_ajax_aluleth_popups_preview', array( __CLASS__, 'ajax_preview' ) );
	}

	/**
	 * Step labels.
	 *
	 * @return array<string, string>
	 */
	private static function labels() {
		return array(
			'design' => __( 'Design', 'aluleth-popups' ),
			'when'   => __( 'When', 'aluleth-popups' ),
			'who'    => __( 'Who', 'aluleth-popups' ),
			'review' => __( 'Review', 'aluleth-popups' ),
		);
	}

	/**
	 * "New popup": the designs to start from.
	 *
	 * @return void
	 */
	public static function gallery() {
		echo '<div class="wrap al-wrap alp-admin"><p><a href="' . esc_url( Admin::url() ) . '">&larr; ' . esc_html__( 'All popups', 'aluleth-popups' ) . '</a></p>';
		echo '<h1 class="al-title">' . esc_html__( 'New popup', 'aluleth-popups' ) . '</h1><p class="alp-lead">' . esc_html__( 'Pick a design. You can change everything afterwards, and nothing goes live before you publish.', 'aluleth-popups' ) . '</p>';
		if ( ! Templates::forms_active() ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'To collect emails in a popup, also install the free Aluleth Forms plugin. Without it, popups can show a button, a text or the shortcode of another form plugin.', 'aluleth-popups' ) . '</p></div>';
		}
		self::designs();
		echo '</div>';
	}

	/**
	 * Cards of the designs (each one a small form that creates the popup).
	 *
	 * @param int $limit Number of designs (0 = all).
	 * @return void
	 */
	public static function designs( $limit = 0 ) {
		$all = Templates::all();
		if ( $limit ) {
			$all = array_slice( $all, 0, $limit, true );
		}
		$group = null;
		foreach ( $all as $id => $template ) {
			$name = $limit || empty( $template['group'] ) ? '' : (string) $template['group'];
			if ( $name !== $group ) {
				if ( null !== $group ) {
					echo '</ul>';
				}
				if ( '' !== $name ) {
					echo '<h2 class="alp-designs-group">' . esc_html( $name ) . '</h2>';
				}
				echo '<ul class="alp-designs' . ( $limit ? ' alp-designs--small' : '' ) . '">';
				$group = $name;
			}
			$s     = Templates::get( $id );
			$s     = $s ? $s['settings'] : Popups::defaults();
			$badge = ! empty( $template['badge'] ) ? '<span class="alp-badge-pro">' . esc_html( $template['badge'] ) . '</span>' : '';
			$thumb = ! empty( $template['thumb'] ) ? ' ' . sanitize_html_class( $template['thumb'] ) : '';
			echo '<li><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="aluleth_popups_new"><input type="hidden" name="template" value="' . esc_attr( $id ) . '">';
			wp_nonce_field( 'aluleth_popups_new' );
			echo '<button type="submit" class="alp-design"><span class="alp-thumb alp-thumb--' . esc_attr( $s['type'] ) . ' alp-thumb-' . esc_attr( $s['position'] ) . ' alp-thumb-' . esc_attr( $s['design']['style'] ) . esc_attr( $thumb ) . '" aria-hidden="true" style="--alp-accent:' . esc_attr( $s['design']['accent'] ) . '"><span></span></span><strong>' . esc_html( $template['name'] ) . wp_kses_post( $badge ) . '</strong>' . ( $limit ? '' : '<span class="alp-design-text">' . esc_html( $template['text'] ) . '</span>' ) . '</button></form></li>';
		}
		if ( null !== $group ) {
			echo '</ul>';
		}
	}

	/**
	 * The editor of one popup.
	 *
	 * @param int $id Popup id.
	 * @return void
	 */
	public static function render( $id ) {
		$popup = Popups::get( $id, true );
		echo '<div class="wrap al-wrap alp-admin alp-editor">';
		if ( ! $popup ) {
			echo '<p><a href="' . esc_url( Admin::url() ) . '">&larr; ' . esc_html__( 'All popups', 'aluleth-popups' ) . '</a></p><p>' . esc_html__( 'This popup does not exist.', 'aluleth-popups' ) . '</p></div>';
			return;
		}
		$step  = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : 'design'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$step  = in_array( $step, self::STEPS, true ) ? $step : 'design';
		$state = Popups::state( $popup );
		$index = array_search( $step, self::STEPS, true );

		// Header: back, name, steps, next. Its fields belong to the form below (form="alp-editor"):
		// the preview holds forms of its own, so it must stay outside the editor's form.
		echo '<header class="alp-bar"><a class="alp-back" href="' . esc_url( Admin::url() ) . '" aria-label="' . esc_attr__( 'Back to all popups', 'aluleth-popups' ) . '"><svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></a>';
		echo '<div class="alp-name-field"><label class="screen-reader-text" for="alp-title">' . esc_html__( 'Popup name', 'aluleth-popups' ) . '</label><input id="alp-title" name="title" type="text" form="alp-editor" value="' . esc_attr( $popup['title'] ) . '" maxlength="120"><span class="alp-state alp-state--' . esc_attr( $state ) . '">' . esc_html( Popups::state_label( $state ) ) . '</span></div>';
		echo '<ol class="alp-steps" aria-label="' . esc_attr__( 'Steps', 'aluleth-popups' ) . '">';
		foreach ( self::labels() as $key => $label ) {
			$at    = array_search( $key, self::STEPS, true );
			$class = $key === $step ? 'is-current' : ( $at < $index ? 'is-done' : '' );
			echo '<li class="' . esc_attr( $class ) . '"><button type="submit" form="alp-editor" name="go" value="step-' . esc_attr( $key ) . '"' . ( $key === $step ? ' aria-current="step"' : '' ) . '><span>' . esc_html( (string) ( $at + 1 ) ) . '</span>' . esc_html( $label ) . '</button></li>';
		}
		echo '</ol>';
		if ( 'review' === $step ) {
			echo '<button type="submit" form="alp-editor" name="go" value="publish" class="al-button al-button--accent">' . esc_html( 'publish' === $popup['status'] ? __( 'Save', 'aluleth-popups' ) : __( 'Publish', 'aluleth-popups' ) ) . '</button>';
		} else {
			$next = self::labels()[ self::STEPS[ $index + 1 ] ];
			/* translators: %s: name of the next step. */
			echo '<button type="submit" form="alp-editor" name="go" value="next" class="al-button">' . esc_html( sprintf( __( 'Next: %s', 'aluleth-popups' ), strtolower( $next ) ) ) . '</button>';
		}
		echo '</header>';
		Admin::notice();

		echo '<div class="alp-work"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="alp-settings" id="alp-editor" novalidate>';
		echo '<input type="hidden" name="action" value="aluleth_popups_save"><input type="hidden" name="popup" value="' . esc_attr( $popup['id'] ) . '"><input type="hidden" name="step" value="' . esc_attr( $step ) . '">';
		wp_nonce_field( 'aluleth_popups_save_' . $popup['id'] );
		switch ( $step ) {
			case 'when':
				self::step_when( $popup );
				break;
			case 'who':
				self::step_who( $popup );
				break;
			case 'review':
				self::step_review( $popup );
				break;
			default:
				self::step_design( $popup );
		}
		echo '</form>';
		self::preview_column( $popup, $step );
		echo '</div>';
		if ( 'who' === $step ) {
			self::rule_templates();
		}
		echo '</div>';
	}

	/**
	 * Live preview and checks.
	 *
	 * @param array  $popup Popup.
	 * @param string $step  Step.
	 * @return void
	 */
	private static function preview_column( array $popup, $step ) {
		$s = $popup['settings'];
		echo '<section class="alp-preview" aria-label="' . esc_attr__( 'Preview', 'aluleth-popups' ) . '"><div class="alp-preview-head"><strong>' . esc_html__( 'Preview', 'aluleth-popups' ) . '</strong>';
		echo '<div class="al-seg alp-devices" role="group" aria-label="' . esc_attr__( 'Device', 'aluleth-popups' ) . '"><button type="button" class="is-on" data-device="desktop" aria-pressed="true">' . esc_html__( 'Computer', 'aluleth-popups' ) . '</button><button type="button" data-device="phone" aria-pressed="false">' . esc_html__( 'Phone', 'aluleth-popups' ) . '</button></div></div>';
		echo '<div class="alp-stage" id="alp-stage" data-type="' . esc_attr( $s['type'] ) . '"><div class="alp-fake" aria-hidden="true"><span class="alp-fake-nav"></span><span class="alp-fake-h"></span><span class="alp-fake-l"></span><span class="alp-fake-l alp-fake-l--short"></span><span class="alp-fake-grid"><span></span><span></span><span></span></span></div>';
		echo '<div class="alp-stage-popup" id="alp-stage-popup">' . wp_kses( self::preview_html( $popup ), Renderer::allowed_html() ) . '</div></div>';
		echo '<div id="alp-live-checks" aria-live="polite">';
		self::checks_html( $s );
		echo '</div>';
		if ( 'design' !== $step ) {
			echo '<p class="alp-summary-line"><strong>' . esc_html__( 'In plain words:', 'aluleth-popups' ) . '</strong> <span id="alp-summary">' . esc_html( Checks::summary( $s ) ) . '</span></p>';
		}
		echo '</section>';
	}

	/**
	 * Preview HTML of a popup (opened, not counted).
	 *
	 * @param array $popup Popup.
	 * @return string
	 */
	private static function preview_html( array $popup ) {
		return str_replace( 'class="alp ', 'class="alp is-open ', Renderer::html( $popup, array( 'preview' => true ) ) );
	}

	/**
	 * Google warning and problems.
	 *
	 * @param array $s Settings.
	 * @return void
	 */
	private static function checks_html( array $s ) {
		$google   = Checks::google( $s );
		$problems = Checks::problems( $s );
		if ( ! $google && ! $problems ) {
			echo '<p class="alp-check is-ok">' . esc_html( in_array( $s['type'], array( 'modal', 'fullscreen' ), true ) && 'panel' === $s['who']['mobile'] ? __( 'Safe for Google: on phones it opens as a small panel at the bottom instead of covering the page.', 'aluleth-popups' ) : __( 'Safe for Google: it does not cover the page of phone visitors when they arrive.', 'aluleth-popups' ) ) . '</p>';
			return;
		}
		if ( $google ) {
			echo '<p class="alp-check is-warn">' . esc_html( $google ) . '</p>';
		}
		foreach ( $problems as $problem ) {
			echo '<p class="alp-check is-warn">' . esc_html( $problem ) . '</p>';
		}
	}

	/**
	 * A radio card.
	 *
	 * @param string $name    Field name.
	 * @param string $value   Value.
	 * @param string $current Current value.
	 * @param string $title   Title.
	 * @param string $text    Help text.
	 * @param string $extra   Extra HTML (already escaped).
	 * @return void
	 */
	private static function card( $name, $value, $current, $title, $text = '', $extra = '' ) {
		echo '<label class="alp-card-option"><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( $current, $value, false ) . '><span><strong>' . esc_html( $title ) . '</strong>' . ( '' !== $text ? '<small>' . esc_html( $text ) . '</small>' : '' ) . wp_kses( $extra, Renderer::allowed_html() ) . '</span></label>';
	}

	/**
	 * A text field.
	 *
	 * @param string $name  Name.
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param string $help  Help.
	 * @param string $type  Input type.
	 * @return void
	 */
	private static function text( $name, $label, $value, $help = '', $type = 'text' ) {
		$id = 'alp-' . preg_replace( '/[^a-z0-9]+/', '-', strtolower( $name ) );
		echo '<p class="alp-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . ( '' !== $help ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : '' ) . '>' . ( '' !== $help ? '<small id="' . esc_attr( $id ) . '-help">' . esc_html( $help ) . '</small>' : '' ) . '</p>';
	}

	/**
	 * Step 1: type, content and look.
	 *
	 * @param array $popup Popup.
	 * @return void
	 */
	private static function step_design( array $popup ) {
		$s = $popup['settings'];
		$c = $s['content'];
		$d = $s['design'];

		echo '<fieldset class="alp-group"><legend>' . esc_html__( 'Kind of popup', 'aluleth-popups' ) . '</legend><div class="alp-types">';
		$types = array(
			'modal'      => array( __( 'Centered', 'aluleth-popups' ), __( 'Over the page, the page dims.', 'aluleth-popups' ) ),
			'slidein'    => array( __( 'Slide-in', 'aluleth-popups' ), __( 'A small box in a corner. Never blocks reading.', 'aluleth-popups' ) ),
			'bar'        => array( __( 'Bar', 'aluleth-popups' ), __( 'A thin line at the top or bottom.', 'aluleth-popups' ) ),
			'fullscreen' => array( __( 'Full screen', 'aluleth-popups' ), __( 'For big events. Small panel on phones.', 'aluleth-popups' ) ),
			'inline'     => array( __( 'In the content', 'aluleth-popups' ), __( 'At the end of your articles or pages.', 'aluleth-popups' ) ),
		);
		foreach ( $types as $value => $info ) {
			self::card( 'type', $value, $s['type'], $info[0], $info[1], '<span class="alp-thumb alp-thumb--' . esc_attr( $value ) . '" aria-hidden="true"><span></span></span>' );
		}
		echo '</div>';
		echo '<div class="alp-inline-choices" data-show-type="slidein"><span>' . esc_html__( 'Corner:', 'aluleth-popups' ) . '</span>';
		foreach ( array(
			'right' => __( 'Bottom right', 'aluleth-popups' ),
			'left'  => __( 'Bottom left', 'aluleth-popups' ),
		) as $value => $label ) {
			echo '<label><input type="radio" name="position_slidein" value="' . esc_attr( $value ) . '"' . checked( 'bar' !== $s['type'] ? $s['position'] : 'right', $value, false ) . '> ' . esc_html( $label ) . '</label>';
		}
		echo '</div><div class="alp-inline-choices" data-show-type="bar"><span>' . esc_html__( 'Place:', 'aluleth-popups' ) . '</span>';
		foreach ( array(
			'top'    => __( 'Top', 'aluleth-popups' ),
			'bottom' => __( 'Bottom', 'aluleth-popups' ),
		) as $value => $label ) {
			echo '<label><input type="radio" name="position_bar" value="' . esc_attr( $value ) . '"' . checked( 'bar' === $s['type'] ? $s['position'] : 'top', $value, false ) . '> ' . esc_html( $label ) . '</label>';
		}
		echo '<small class="alp-hint">' . esc_html__( 'A top bar that shows when the page opens is placed above your site and pushes it down. If your header stays fixed at the top of the screen, the bar covers part of it: a bottom bar never does.', 'aluleth-popups' ) . '</small>';
		echo '</div></fieldset>';

		echo '<fieldset class="alp-group"><legend>' . esc_html__( 'Content', 'aluleth-popups' ) . '</legend>';
		self::text( 'content[badge]', __( 'Small text above the title (optional)', 'aluleth-popups' ), $c['badge'], __( 'With the "Coloured header" look, it is shown big in the header, for example -10%.', 'aluleth-popups' ) );
		self::text( 'content[title]', __( 'Title', 'aluleth-popups' ), $c['title'] );
		echo '<p class="alp-field"><label for="alp-text">' . esc_html__( 'Text', 'aluleth-popups' ) . '</label><textarea id="alp-text" name="content[text]" rows="3">' . esc_textarea( $c['text'] ) . '</textarea></p>';

		echo '<p class="alp-field"><label for="alp-action">' . esc_html__( 'What visitors can do', 'aluleth-popups' ) . '</label><select id="alp-action" name="content[action]">';
		$actions = array(
			'form'      => __( 'Fill in a form (Aluleth Forms)', 'aluleth-popups' ),
			'button'    => __( 'Click a button', 'aluleth-popups' ),
			'shortcode' => __( 'Other content (shortcode or HTML)', 'aluleth-popups' ),
			'none'      => __( 'Nothing, just read', 'aluleth-popups' ),
		);
		foreach ( $actions as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $c['action'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';

		echo '<div class="alp-sub-fields" data-show-action="form">';
		if ( Templates::forms_active() ) {
			$forms = get_posts(
				array(
					'post_type'        => 'aluleth_form',
					'post_status'      => array( 'publish', 'draft' ),
					'posts_per_page'   => 200,
					'orderby'          => 'title',
					'order'            => 'ASC',
					'suppress_filters' => true,
				)
			);
			echo '<p class="alp-field"><label for="alp-form">' . esc_html__( 'Form', 'aluleth-popups' ) . '</label><select id="alp-form" name="content[form]"><option value="0">' . esc_html__( 'Choose a form', 'aluleth-popups' ) . '</option>';
			foreach ( $forms as $form ) {
				/* translators: %s: form name. */
				$name = 'publish' === $form->post_status ? $form->post_title : sprintf( __( '%s (draft)', 'aluleth-popups' ), $form->post_title );
				echo '<option value="' . esc_attr( $form->ID ) . '"' . selected( (int) $c['form'], (int) $form->ID, false ) . '>' . esc_html( $name ) . '</option>';
			}
			echo '</select>';
			if ( $c['form'] && current_user_can( 'edit_post', $c['form'] ) ) {
				echo '<small><a href="' . esc_url( admin_url( 'admin.php?page=aluleth-forms-builder&form=' . (int) $c['form'] ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Edit this form (opens in a new tab)', 'aluleth-popups' ) . '</a></small>';
			}
			echo '</p>';
		} else {
			echo '<p class="alp-hint">' . esc_html__( 'Install and activate the free Aluleth Forms plugin to show a form here.', 'aluleth-popups' ) . '</p>';
		}
		echo '</div><div class="alp-sub-fields" data-show-action="button">';
		self::text( 'content[button_label]', __( 'Button text', 'aluleth-popups' ), $c['button_label'] );
		self::text( 'content[button_url]', __( 'Button link', 'aluleth-popups' ), $c['button_url'], __( 'Leave empty: the button only closes the popup.', 'aluleth-popups' ), 'text' );
		echo '<p class="alp-check-line"><label><input type="checkbox" name="content[button_tab]" value="1"' . checked( $c['button_tab'], true, false ) . '> ' . esc_html__( 'Open the link in a new tab', 'aluleth-popups' ) . '</label></p>';
		echo '</div><div class="alp-sub-fields" data-show-action="shortcode"><p class="alp-field"><label for="alp-shortcode">' . esc_html__( 'Shortcode or HTML', 'aluleth-popups' ) . '</label><textarea id="alp-shortcode" name="content[shortcode]" rows="3" class="code">' . esc_textarea( $c['shortcode'] ) . '</textarea><small>' . esc_html__( 'For example the shortcode of another form plugin. It is shown on the site, not in this preview.', 'aluleth-popups' ) . '</small></p></div>';

		self::text( 'content[dismiss]', __( '"No thanks" link (optional)', 'aluleth-popups' ), $c['dismiss'], __( 'A polite way out under the button. The close button is always there.', 'aluleth-popups' ) );
		self::text( 'content[note]', __( 'Small print (optional)', 'aluleth-popups' ), $c['note'], __( 'For example: unsubscribe in one click.', 'aluleth-popups' ) );
		echo '</fieldset>';

		echo '<fieldset class="alp-group"><legend>' . esc_html__( 'Ask first', 'aluleth-popups' ) . '</legend>';
		echo '<p class="alp-check-line"><label><input type="checkbox" name="yesno[on]" value="1" id="alp-yesno"' . checked( $s['yesno']['on'], true, false ) . '> ' . esc_html__( 'Start with a Yes / No question, then show the form or button after "Yes"', 'aluleth-popups' ) . '</label></p>';
		echo '<div class="alp-sub-fields alp-two" data-show-yesno="1">';
		self::text( 'yesno[yes]', __( '"Yes" button', 'aluleth-popups' ), $s['yesno']['yes'] );
		self::text( 'yesno[no]', __( '"No" button (closes)', 'aluleth-popups' ), $s['yesno']['no'] );
		echo '</div></fieldset>';

		echo '<fieldset class="alp-group"><legend>' . esc_html__( 'Look', 'aluleth-popups' ) . '</legend><div class="alp-inline-choices alp-styles"><span>' . esc_html__( 'Style:', 'aluleth-popups' ) . '</span>';
		foreach ( array(
			'light'  => __( 'Light', 'aluleth-popups' ),
			'header' => __( 'Coloured header', 'aluleth-popups' ),
			'dark'   => __( 'Dark', 'aluleth-popups' ),
		) as $value => $label ) {
			echo '<label><input type="radio" name="design[style]" value="' . esc_attr( $value ) . '"' . checked( $d['style'], $value, false ) . '> ' . esc_html( $label ) . '</label>';
		}
		echo '</div>';

		echo '<div class="alp-field alp-colors"><label for="alp-accent">' . esc_html__( 'Accent colour', 'aluleth-popups' ) . '</label><span class="alp-color-row"><input type="color" id="alp-accent" name="design[accent]" value="' . esc_attr( $d['accent'] ) . '">';
		$swatches = array();
		if ( class_exists( '\\Aluleth\\Core\\Site_Style' ) ) {
			foreach ( \Aluleth\Core\Site_Style::get()['colors'] as $color ) {
				$swatches[ $color['hex'] ] = $color['name'];
			}
		}
		$swatches += array(
			'#ff6a1f' => __( 'Orange', 'aluleth-popups' ),
			'#2f5bea' => __( 'Blue', 'aluleth-popups' ),
			'#0e1116' => __( 'Ink', 'aluleth-popups' ),
		);
		foreach ( array_slice( $swatches, 0, 8, true ) as $hex => $name ) {
			/* translators: %s: colour name. */
			echo '<button type="button" class="alp-swatch" data-color="' . esc_attr( $hex ) . '" style="background:' . esc_attr( $hex ) . '" aria-label="' . esc_attr( sprintf( __( 'Use %s', 'aluleth-popups' ), $name ) ) . '"></button>';
		}
		echo '</span><small>' . esc_html__( 'The first colours come from your site.', 'aluleth-popups' ) . '</small></div>';

		echo '<div class="alp-inline-choices"><span>' . esc_html__( 'Size:', 'aluleth-popups' ) . '</span>';
		foreach ( array(
			's' => __( 'Small', 'aluleth-popups' ),
			'm' => __( 'Medium', 'aluleth-popups' ),
			'l' => __( 'Large', 'aluleth-popups' ),
		) as $value => $label ) {
			echo '<label><input type="radio" name="design[size]" value="' . esc_attr( $value ) . '"' . checked( $d['size'], $value, false ) . '> ' . esc_html( $label ) . '</label>';
		}
		echo '</div>';
		echo '<p class="alp-field alp-range"><label for="alp-radius">' . esc_html__( 'Rounded corners', 'aluleth-popups' ) . '</label><input type="range" id="alp-radius" name="design[radius]" min="0" max="32" step="2" value="' . esc_attr( $d['radius'] ) . '"></p>';
		echo '<p class="alp-field alp-range" data-show-type="modal fullscreen"><label for="alp-overlay">' . esc_html__( 'Page dimming behind the popup', 'aluleth-popups' ) . '</label><input type="range" id="alp-overlay" name="design[overlay]" min="0" max="90" step="5" value="' . esc_attr( $d['overlay'] ) . '"></p>';

		$image = $d['image'] ? wp_get_attachment_image_url( $d['image'], 'thumbnail' ) : '';
		echo '<div class="alp-field alp-image" data-hide-type="bar"><span class="alp-label">' . esc_html__( 'Image (optional)', 'aluleth-popups' ) . '</span><input type="hidden" name="design[image]" id="alp-image" value="' . esc_attr( $d['image'] ) . '"><span class="alp-image-row"><img id="alp-image-thumb" src="' . esc_url( $image ? $image : '' ) . '" alt=""' . ( $image ? '' : ' hidden' ) . '><button type="button" class="al-button al-button--ghost" id="alp-image-pick">' . esc_html__( 'Choose an image', 'aluleth-popups' ) . '</button><button type="button" class="alp-link-button" id="alp-image-remove"' . ( $image ? '' : ' hidden' ) . '>' . esc_html__( 'Remove', 'aluleth-popups' ) . '</button></span>';
		echo '<span class="alp-inline-choices"><span>' . esc_html__( 'Place:', 'aluleth-popups' ) . '</span>';
		foreach ( array(
			'top'  => __( 'Above the text', 'aluleth-popups' ),
			'side' => __( 'On the left (centered popups)', 'aluleth-popups' ),
		) as $value => $label ) {
			echo '<label><input type="radio" name="design[image_pos]" value="' . esc_attr( $value ) . '"' . checked( $d['image_pos'], $value, false ) . '> ' . esc_html( $label ) . '</label>';
		}
		echo '</span><small>' . esc_html__( 'Images are hidden on phones to keep the popup small.', 'aluleth-popups' ) . '</small></div>';

		echo '<p class="alp-field"><label for="alp-animation">' . esc_html__( 'Animation', 'aluleth-popups' ) . '</label><select id="alp-animation" name="design[animation]">';
		foreach ( array(
			'fade'  => __( 'Fade in', 'aluleth-popups' ),
			'slide' => __( 'Slide up', 'aluleth-popups' ),
			'none'  => __( 'None', 'aluleth-popups' ),
		) as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $d['animation'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><small>' . esc_html__( 'Visitors who turned off animations in their system never see one.', 'aluleth-popups' ) . '</small></p>';
		echo '</fieldset>';
		self::more_fields( 'design', $popup );
	}

	/**
	 * Fields added by add-ons to a step.
	 *
	 * @param string $step  Step.
	 * @param array  $popup Popup.
	 * @return void
	 */
	private static function more_fields( $step, array $popup ) {
		/**
		 * Prints more fields in a step of the popup editor (inside its form).
		 *
		 * @param string $step  design, when, who or review.
		 * @param array  $popup Popup.
		 */
		do_action( 'aluleth_popups/editor_fields', $step, $popup );
	}

	/**
	 * Step 2: when the popup opens and how often.
	 *
	 * @param array $popup Popup.
	 * @return void
	 */
	private static function step_when( array $popup ) {
		$s = $popup['settings'];
		$w = $s['when'];
		if ( 'inline' === $s['type'] ) {
			echo '<div class="alp-group"><h2>' . esc_html__( 'When it shows', 'aluleth-popups' ) . '</h2><p class="alp-hint">' . esc_html__( 'A popup "in the content" is part of the page: it shows at the end of the article, on the pages chosen in the next step.', 'aluleth-popups' ) . '</p></div>';
			echo '<input type="hidden" name="when[trigger]" value="load"><input type="hidden" name="when[frequency]" value="always">';
		} else {
			echo '<fieldset class="alp-group"><legend>' . esc_html__( 'When should it open?', 'aluleth-popups' ) . '</legend><div class="alp-triggers">';
			$scroll = '<span class="alp-param"><label for="alp-scroll">' . esc_html__( 'Percentage of the page', 'aluleth-popups' ) . '</label><input type="number" id="alp-scroll" name="when[scroll]" min="5" max="100" value="' . esc_attr( $w['scroll'] ) . '"> %</span>';
			$delay  = '<span class="alp-param"><label for="alp-delay">' . esc_html__( 'Seconds', 'aluleth-popups' ) . '</label><input type="number" id="alp-delay" name="when[delay]" min="0" max="600" value="' . esc_attr( $w['delay'] ) . '"></span>';
			$idle   = '<span class="alp-param"><label for="alp-idle">' . esc_html__( 'Seconds without activity', 'aluleth-popups' ) . '</label><input type="number" id="alp-idle" name="when[idle]" min="5" max="600" value="' . esc_attr( $w['idle'] ) . '"></span>';
			$link   = '<span class="alp-param alp-param--wide"><span>' . esc_html__( 'Link to use anywhere (button, menu, text):', 'aluleth-popups' ) . ' <code>#aluleth-popup-' . esc_html( (string) $popup['id'] ) . '</code></span><label for="alp-selector">' . esc_html__( 'Or a CSS selector (optional)', 'aluleth-popups' ) . '</label><input type="text" id="alp-selector" name="when[selector]" value="' . esc_attr( $w['selector'] ) . '" placeholder=".open-offer"></span>';
			self::card( 'when[trigger]', 'exit', $w['trigger'], __( 'When the visitor is leaving', 'aluleth-popups' ), __( 'Computers: the mouse goes to the tabs or the address bar. Phones: a quick scroll back up.', 'aluleth-popups' ) );
			self::card( 'when[trigger]', 'scroll', $w['trigger'], __( 'After scrolling part of the page', 'aluleth-popups' ), __( 'They read, they are interested.', 'aluleth-popups' ), $scroll );
			self::card( 'when[trigger]', 'delay', $w['trigger'], __( 'After some time on the page', 'aluleth-popups' ), '', $delay );
			self::card( 'when[trigger]', 'idle', $w['trigger'], __( 'After a pause', 'aluleth-popups' ), __( 'No click, scroll or typing for a while.', 'aluleth-popups' ), $idle );
			self::card( 'when[trigger]', 'click', $w['trigger'], __( 'When someone clicks a button or link', 'aluleth-popups' ), __( 'Two-step: the visitor asks for it. Best sign-up rate, never annoying.', 'aluleth-popups' ), $link );
			self::card( 'when[trigger]', 'load', $w['trigger'], __( 'As soon as the page opens', 'aluleth-popups' ), __( 'Fine for bars and slide-ins. A large popup on arrival can hurt your Google ranking on phones.', 'aluleth-popups' ) );
			echo '</div></fieldset>';

			echo '<fieldset class="alp-group"><legend>' . esc_html__( 'How often', 'aluleth-popups' ) . '</legend><div class="alp-inline-choices">';
			echo '<label><input type="radio" name="when[frequency]" value="always"' . checked( $w['frequency'], 'always', false ) . '> ' . esc_html__( 'Every visit', 'aluleth-popups' ) . '</label>';
			echo '<label><input type="radio" name="when[frequency]" value="days"' . checked( $w['frequency'], 'days', false ) . '> ' . esc_html__( 'Once every', 'aluleth-popups' ) . ' <input type="number" name="when[days]" min="1" max="365" value="' . esc_attr( $w['days'] ) . '" class="alp-small-number" aria-label="' . esc_attr__( 'Number of days', 'aluleth-popups' ) . '"> ' . esc_html__( 'days', 'aluleth-popups' ) . '</label>';
			echo '<label><input type="radio" name="when[frequency]" value="once"' . checked( $w['frequency'], 'once', false ) . '> ' . esc_html__( 'Only once', 'aluleth-popups' ) . '</label></div>';
			echo '<p class="alp-check-line"><label><input type="checkbox" name="when[stop_converted]" value="1"' . checked( $w['stop_converted'], true, false ) . '> ' . esc_html__( 'Never again once the visitor has signed up or clicked the button', 'aluleth-popups' ) . '</label></p>';
			echo '<p class="alp-check-line"><label><input type="checkbox" name="when[one_per_visit]" value="1"' . checked( $w['one_per_visit'], true, false ) . '> ' . esc_html__( 'Not if another popup was already shown during this visit', 'aluleth-popups' ) . '</label></p>';
			echo '<p class="alp-hint">' . esc_html__( 'Remembered in the visitor\'s browser only: no cookie, nothing sent to us.', 'aluleth-popups' ) . '</p>';
			echo '</fieldset>';
		}

		echo '<fieldset class="alp-group"><legend>' . esc_html__( 'Dates (optional)', 'aluleth-popups' ) . '</legend><div class="alp-two">';
		self::text( 'when[start]', __( 'Start', 'aluleth-popups' ), $w['start'], __( 'Empty: as soon as you publish.', 'aluleth-popups' ), 'datetime-local' );
		self::text( 'when[end]', __( 'End', 'aluleth-popups' ), $w['end'], __( 'Empty: no end date.', 'aluleth-popups' ), 'datetime-local' );
		echo '</div></fieldset>';
		self::more_fields( 'when', $popup );
	}

	/**
	 * Labels of the targeting rules and their operators.
	 *
	 * @return array<string, array{label: string, ops: array<string, string>}>
	 */
	private static function rule_labels() {
		return array(
			'page'      => array(
				'label' => __( 'Pages', 'aluleth-popups' ),
				'ops'   => array(
					'is'  => __( 'is one of', 'aluleth-popups' ),
					'not' => __( 'is not one of', 'aluleth-popups' ),
				),
			),
			'post_type' => array(
				'label' => __( 'Content type', 'aluleth-popups' ),
				'ops'   => array(
					'is'  => __( 'is', 'aluleth-popups' ),
					'not' => __( 'is not', 'aluleth-popups' ),
				),
			),
			'category'  => array(
				'label' => __( 'Blog category', 'aluleth-popups' ),
				'ops'   => array(
					'is'  => __( 'is one of', 'aluleth-popups' ),
					'not' => __( 'is not one of', 'aluleth-popups' ),
				),
			),
			'device'    => array(
				'label' => __( 'Device', 'aluleth-popups' ),
				'ops'   => array( 'is' => __( 'is', 'aluleth-popups' ) ),
			),
			'visitor'   => array(
				'label' => __( 'Visitor', 'aluleth-popups' ),
				'ops'   => array( 'is' => __( 'is', 'aluleth-popups' ) ),
			),
			'login'     => array(
				'label' => __( 'Logged in', 'aluleth-popups' ),
				'ops'   => array( 'is' => __( 'is', 'aluleth-popups' ) ),
			),
			'role'      => array(
				'label' => __( 'User role', 'aluleth-popups' ),
				'ops'   => array(
					'is'  => __( 'is one of', 'aluleth-popups' ),
					'not' => __( 'is not one of', 'aluleth-popups' ),
				),
			),
			'referrer'  => array(
				'label' => __( 'Coming from', 'aluleth-popups' ),
				'ops'   => array(
					'contains' => __( 'contains', 'aluleth-popups' ),
					'not'      => __( 'does not contain', 'aluleth-popups' ),
				),
			),
			'utm'       => array(
				'label' => __( 'Campaign (UTM)', 'aluleth-popups' ),
				'ops'   => array(
					'source'   => __( 'source is', 'aluleth-popups' ),
					'medium'   => __( 'medium is', 'aluleth-popups' ),
					'campaign' => __( 'campaign is', 'aluleth-popups' ),
				),
			),
			'url'       => array(
				'label' => __( 'Page address', 'aluleth-popups' ),
				'ops'   => array(
					'contains' => __( 'contains', 'aluleth-popups' ),
					'not'      => __( 'does not contain', 'aluleth-popups' ),
				),
			),
		);
	}

	/**
	 * Value field of a rule.
	 *
	 * @param string   $what   Rule.
	 * @param string   $index  Row index (or __i__ in templates).
	 * @param string[] $values Current values.
	 * @return string HTML.
	 */
	private static function rule_values( $what, $index, array $values ) {
		$name = 'who[rules][' . $index . '][values]';
		$box  = function ( array $options, $multi = true ) use ( $name, $values ) {
			$html = '<span class="alp-rule-checks">';
			foreach ( $options as $value => $label ) {
				$html .= '<label><input type="' . ( $multi ? 'checkbox' : 'radio' ) . '" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $value ) . '"' . ( in_array( (string) $value, $values, true ) ? ' checked' : '' ) . '> ' . esc_html( $label ) . '</label>';
			}
			return $html . '</span>';
		};
		switch ( $what ) {
			case 'page':
				$options = array(
					'front'  => __( 'Home page', 'aluleth-popups' ),
					'blog'   => __( 'Blog page', 'aluleth-popups' ),
					'search' => __( 'Search results', 'aluleth-popups' ),
					'404'    => __( 'Page not found', 'aluleth-popups' ),
				);
				$pages   = get_pages(
					array(
						'number'      => 300,
						'sort_column' => 'menu_order,post_title',
					)
				);
				$html    = '<select multiple size="6" name="' . esc_attr( $name ) . '[]" aria-label="' . esc_attr__( 'Pages', 'aluleth-popups' ) . '" class="alp-rule-select">';
				foreach ( $options as $value => $label ) {
					$html .= '<option value="' . esc_attr( $value ) . '"' . ( in_array( $value, $values, true ) ? ' selected' : '' ) . '>' . esc_html( $label ) . '</option>';
				}
				foreach ( $pages as $page ) {
					$html .= '<option value="' . esc_attr( $page->ID ) . '"' . ( in_array( (string) $page->ID, $values, true ) ? ' selected' : '' ) . '>' . esc_html( '' !== $page->post_title ? $page->post_title : '#' . $page->ID ) . '</option>';
				}
				// Posts or products chosen before (not in the list of pages).
				foreach ( $values as $value ) {
					if ( ctype_digit( $value ) && 'page' !== get_post_type( (int) $value ) && get_post( (int) $value ) ) {
						$html .= '<option value="' . esc_attr( $value ) . '" selected>' . esc_html( get_the_title( (int) $value ) ) . '</option>';
					}
				}
				return $html . '</select><small class="alp-rule-help">' . esc_html__( 'Hold Ctrl (Cmd on a Mac) to choose several.', 'aluleth-popups' ) . '</small>';
			case 'post_type':
				$types = array();
				foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
					if ( 'attachment' !== $type->name ) {
						$types[ $type->name ] = $type->labels->name;
					}
				}
				return $box( $types );
			case 'category':
				$cats = array();
				foreach ( get_categories( array( 'hide_empty' => false ) ) as $cat ) {
					$cats[ $cat->term_id ] = $cat->name;
				}
				return $cats ? $box( $cats ) : '<span class="alp-rule-help">' . esc_html__( 'No category yet.', 'aluleth-popups' ) . '</span>';
			case 'device':
				return $box(
					array(
						'desktop' => __( 'Computer', 'aluleth-popups' ),
						'tablet'  => __( 'Tablet', 'aluleth-popups' ),
						'phone'   => __( 'Phone', 'aluleth-popups' ),
					)
				);
			case 'visitor':
				return $box(
					array(
						'new'       => __( 'New (first visit)', 'aluleth-popups' ),
						'returning' => __( 'Returning', 'aluleth-popups' ),
					),
					false
				);
			case 'login':
				return $box(
					array(
						'in'  => __( 'Logged in', 'aluleth-popups' ),
						'out' => __( 'Not logged in', 'aluleth-popups' ),
					),
					false
				);
			case 'role':
				$roles = array();
				foreach ( wp_roles()->role_names as $role => $label ) {
					$roles[ $role ] = translate_user_role( $label );
				}
				return $box( $roles );
			default:
				$help = 'utm' === $what ? __( 'Several values: separate them with commas. Example: instagram, newsletter', 'aluleth-popups' ) : ( 'referrer' === $what ? __( 'Several websites: separate them with commas. Example: google., facebook.com', 'aluleth-popups' ) : __( 'Several texts: separate them with commas. Example: /shop/, ?promo=', 'aluleth-popups' ) );
				return '<input type="text" name="' . esc_attr( $name ) . '" value="' . esc_attr( implode( ', ', $values ) ) . '" class="alp-rule-text" aria-label="' . esc_attr__( 'Values', 'aluleth-popups' ) . '"><small class="alp-rule-help">' . esc_html( $help ) . '</small>';
		}
	}

	/**
	 * One rule row.
	 *
	 * @param string $index Row index.
	 * @param array  $rule  Rule (what, op, values).
	 * @return string HTML.
	 */
	private static function rule_row( $index, array $rule ) {
		$labels = self::rule_labels();
		$what   = $rule['what'];
		$html   = '<div class="alp-rule" data-index="' . esc_attr( $index ) . '"><select name="who[rules][' . esc_attr( $index ) . '][what]" class="alp-rule-what" aria-label="' . esc_attr__( 'Rule', 'aluleth-popups' ) . '">';
		foreach ( $labels as $key => $info ) {
			$html .= '<option value="' . esc_attr( $key ) . '"' . selected( $what, $key, false ) . '>' . esc_html( $info['label'] ) . '</option>';
		}
		$html .= '</select><select name="who[rules][' . esc_attr( $index ) . '][op]" class="alp-rule-op" aria-label="' . esc_attr__( 'Condition', 'aluleth-popups' ) . '">';
		foreach ( $labels[ $what ]['ops'] as $key => $label ) {
			$html .= '<option value="' . esc_attr( $key ) . '"' . selected( $rule['op'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$html .= '</select><span class="alp-rule-values">' . self::rule_values( $what, $index, $rule['values'] ) . '</span>';
		$html .= '<button type="button" class="alp-rule-remove" aria-label="' . esc_attr__( 'Remove the rule', 'aluleth-popups' ) . '"><svg width="14" height="14" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg></button></div>';
		return $html;
	}

	/**
	 * Templates used by admin.js to add a rule or change its kind.
	 *
	 * @return void
	 */
	private static function rule_templates() {
		foreach ( array_keys( self::rule_labels() ) as $what ) {
			$ops = array_keys( self::rule_labels()[ $what ]['ops'] );
			$row = self::rule_row(
				'__i__',
				array(
					'what'   => $what,
					'op'     => $ops[0],
					'values' => array(),
				)
			);
			echo '<template id="alp-rule-' . esc_attr( $what ) . '">' . wp_kses( $row, Renderer::allowed_html() ) . '</template>';
		}
	}

	/**
	 * Step 3: who sees the popup, phones, priority.
	 *
	 * @param array $popup Popup.
	 * @return void
	 */
	private static function step_who( array $popup ) {
		$s = $popup['settings'];
		echo '<fieldset class="alp-group"><legend>' . esc_html__( 'Who sees this popup', 'aluleth-popups' ) . '</legend><p class="alp-hint">' . esc_html__( 'With no rule, everyone sees it on every page. With rules, all of them must match.', 'aluleth-popups' ) . '</p><div class="alp-rules" id="alp-rules">';
		foreach ( $s['who']['rules'] as $i => $rule ) {
			echo wp_kses( self::rule_row( (string) $i, $rule ), Renderer::allowed_html() );
		}
		echo '</div><p><button type="button" class="al-button al-button--ghost" id="alp-rule-add">' . esc_html__( '+ Add a rule', 'aluleth-popups' ) . '</button></p>';
		echo '<input type="hidden" name="who[rules_sent]" value="1"></fieldset>';

		if ( 'inline' !== $s['type'] ) {
			echo '<fieldset class="alp-group"><legend>' . esc_html__( 'On phones', 'aluleth-popups' ) . '</legend>';
			self::card( 'who[mobile]', 'panel', $s['who']['mobile'], __( 'Small panel at the bottom (recommended)', 'aluleth-popups' ), __( 'Centered and full screen popups become a panel at the bottom of the screen, with the page still visible above. Google-friendly.', 'aluleth-popups' ) );
			self::card( 'who[mobile]', 'same', $s['who']['mobile'], __( 'Same as on computers', 'aluleth-popups' ) );
			self::card( 'who[mobile]', 'hide', $s['who']['mobile'], __( 'Don\'t show on phones', 'aluleth-popups' ) );
			echo '</fieldset>';

			$all = Popups::all();
			if ( count( $all ) > 1 ) {
				echo '<div class="alp-group"><h2>' . esc_html__( 'When several popups can open', 'aluleth-popups' ) . '</h2><p class="alp-hint">' . esc_html__( 'The first one in this list opens. At most one popup per page view: bars and popups in the content don\'t count.', 'aluleth-popups' ) . '</p><ol class="alp-priority">';
				$last = count( $all ) - 1;
				foreach ( $all as $i => $item ) {
					$me = (int) $item['id'] === (int) $popup['id'];
					echo '<li' . ( $me ? ' class="is-me"' : '' ) . '><span>' . esc_html( $item['title'] ) . '</span>';
					if ( $me ) {
						echo '<span class="alp-priority-move"><button type="submit" name="go" value="up" class="alp-link-button"' . ( 0 === $i ? ' disabled' : '' ) . '>' . esc_html__( 'Move up', 'aluleth-popups' ) . '</button><button type="submit" name="go" value="down" class="alp-link-button"' . ( $last === $i ? ' disabled' : '' ) . '>' . esc_html__( 'Move down', 'aluleth-popups' ) . '</button></span>';
					}
					echo '</li>';
				}
				echo '</ol></div>';
			}
		}
		self::more_fields( 'who', $popup );
	}

	/**
	 * Step 4: everything in plain words, then publish.
	 *
	 * @param array $popup Popup.
	 * @return void
	 */
	private static function step_review( array $popup ) {
		$s     = $popup['settings'];
		$stats = Stats::per_popup( '2000-01-01' );
		$row   = isset( $stats[ $popup['id'] ] ) ? $stats[ $popup['id'] ] : null;
		echo '<div class="alp-group alp-review"><h2>' . esc_html__( 'Ready?', 'aluleth-popups' ) . '</h2><dl class="alp-dl">';
		echo '<dt>' . esc_html__( 'Kind', 'aluleth-popups' ) . '</dt><dd>' . esc_html( Popups::type_label( $s['type'], $s['position'] ) ) . '</dd>';
		echo '<dt>' . esc_html__( 'When', 'aluleth-popups' ) . '</dt><dd>' . esc_html( Checks::when_text( $s ) ) . ' <a href="' . esc_url(
			Admin::url(
				array(
					'popup' => $popup['id'],
					'step'  => 'when',
				)
			)
		) . '">' . esc_html__( 'Change', 'aluleth-popups' ) . '</a></dd>';
		echo '<dt>' . esc_html__( 'Who', 'aluleth-popups' ) . '</dt><dd>' . esc_html( ucfirst( Checks::who_text( $s ) ) ) . ' <a href="' . esc_url(
			Admin::url(
				array(
					'popup' => $popup['id'],
					'step'  => 'who',
				)
			)
		) . '">' . esc_html__( 'Change', 'aluleth-popups' ) . '</a></dd>';
		$often = Checks::often_text( $s );
		if ( '' !== $often ) {
			echo '<dt>' . esc_html__( 'How often', 'aluleth-popups' ) . '</dt><dd>' . esc_html( ucfirst( $often ) ) . '</dd>';
		}
		if ( $row ) {
			/* translators: 1: times shown, 2: sign-ups and clicks, 3: rate. */
			echo '<dt>' . esc_html__( 'Results so far', 'aluleth-popups' ) . '</dt><dd>' . esc_html( sprintf( __( 'Shown %1$s times, %2$s sign-ups and clicks (%3$s)', 'aluleth-popups' ), number_format_i18n( $row['views'] ), number_format_i18n( $row['conversions'] ), Stats::rate( $row['views'], $row['conversions'] ) ) ) . '</dd>';
		}
		echo '</dl>';
		$preview = add_query_arg(
			array(
				'aluleth_popup_preview' => $popup['id'],
				'aluleth_popups_nonce'             => wp_create_nonce( 'aluleth_popups_preview' ),
			),
			self::preview_page( $s )
		);
		echo '<p class="alp-review-actions"><a class="al-button al-button--ghost" href="' . esc_url( $preview ) . '" target="_blank" rel="noopener">' . esc_html__( 'Try it on the site', 'aluleth-popups' ) . '</a>';
		if ( 'publish' === $popup['status'] ) {
			echo '<button type="submit" name="go" value="draft" class="alp-link-button">' . esc_html__( 'Pause it (back to draft)', 'aluleth-popups' ) . '</button>';
		} else {
			echo '<button type="submit" name="go" value="draft" class="alp-link-button">' . esc_html__( 'Save as a draft', 'aluleth-popups' ) . '</button>';
		}
		echo '</p><p class="alp-hint">' . esc_html__( '"Try it on the site" opens the popup for you only, without counting it in the statistics.', 'aluleth-popups' ) . '</p></div>';
	}

	/**
	 * Page used to try a popup on the site.
	 *
	 * @param array $s Settings.
	 * @return string
	 */
	private static function preview_page( array $s ) {
		if ( 'inline' === $s['type'] ) {
			$post = get_posts(
				array(
					'post_type'      => 'post',
					'post_status'    => 'publish',
					'posts_per_page' => 1,
				)
			);
			if ( $post ) {
				return get_permalink( $post[0] );
			}
		}
		return home_url( '/' );
	}

	/**
	 * Settings built from a posted step, on top of the saved ones.
	 *
	 * @param array  $current Saved settings.
	 * @param string $step    Step.
	 * @param array  $post    Posted data (unslashed).
	 * @return array
	 */
	public static function from_post( array $current, $step, array $post ) {
		$s = $current;
		switch ( $step ) {
			case 'design':
				$s['type'] = isset( $post['type'] ) ? (string) $post['type'] : $s['type'];
				if ( 'bar' === $s['type'] ) {
					$s['position'] = isset( $post['position_bar'] ) ? (string) $post['position_bar'] : 'top';
				} else {
					$s['position'] = isset( $post['position_slidein'] ) ? (string) $post['position_slidein'] : 'right';
				}
				$content               = isset( $post['content'] ) && is_array( $post['content'] ) ? $post['content'] : array();
				$content['button_tab'] = ! empty( $content['button_tab'] );
				$s['content']          = array_merge( $s['content'], $content );
				$s['design']           = array_merge( $s['design'], isset( $post['design'] ) && is_array( $post['design'] ) ? $post['design'] : array() );
				$yesno                 = isset( $post['yesno'] ) && is_array( $post['yesno'] ) ? $post['yesno'] : array();
				$yesno['on']           = ! empty( $yesno['on'] );
				$s['yesno']            = array_merge( $s['yesno'], $yesno );
				break;
			case 'when':
				$when = isset( $post['when'] ) && is_array( $post['when'] ) ? $post['when'] : array();
				if ( isset( $when['frequency'] ) ) {
					$when['stop_converted'] = ! empty( $when['stop_converted'] );
					$when['one_per_visit']  = ! empty( $when['one_per_visit'] );
				}
				$s['when'] = array_merge( $s['when'], $when );
				break;
			case 'who':
				$who = isset( $post['who'] ) && is_array( $post['who'] ) ? $post['who'] : array();
				if ( ! empty( $who['rules_sent'] ) ) {
					$s['who']['rules'] = isset( $who['rules'] ) && is_array( $who['rules'] ) ? array_values( $who['rules'] ) : array();
				}
				if ( isset( $who['mobile'] ) ) {
					$s['who']['mobile'] = (string) $who['mobile'];
				}
				break;
		}

		/**
		 * Filters the settings built from a step of the editor, before cleaning.
		 *
		 * @param array  $s       Settings.
		 * @param string $step    Step.
		 * @param array  $post    Posted data (unslashed).
		 * @param array  $current Saved settings.
		 */
		$s = (array) apply_filters( 'aluleth_popups/editor_post', $s, $step, $post, $current );
		return Popups::clean( $s );
	}

	/**
	 * Saves a step, then goes to the step asked for.
	 *
	 * @return void
	 */
	public static function save() {
		$id = isset( $_POST['popup'] ) ? absint( $_POST['popup'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked on the next line.
		check_admin_referer( 'aluleth_popups_save_' . $id );
		if ( ! current_user_can( Core_Admin::cap( 'popups' ) ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage popups.', 'aluleth-popups' ) );
		}
		$popup = Popups::get( $id, true );
		if ( ! $popup ) {
			wp_safe_redirect( Admin::url() );
			exit;
		}
		$step = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : 'design';
		$step = in_array( $step, self::STEPS, true ) ? $step : 'design';
		$post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is cleaned in Popups::clean().
		Popups::save( $id, self::from_post( $popup['settings'], $step, (array) $post ) );

		$title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		if ( '' !== $title && $title !== $popup['title'] ) {
			wp_update_post(
				array(
					'ID'         => $id,
					'post_title' => $title,
				)
			);
		}

		$go    = isset( $_POST['go'] ) ? sanitize_key( wp_unslash( $_POST['go'] ) ) : 'next';
		$index = (int) array_search( $step, self::STEPS, true );
		$to    = $step;
		$done  = 'saved';
		if ( 'next' === $go ) {
			$to   = self::STEPS[ min( $index + 1, count( self::STEPS ) - 1 ) ];
			$done = '';
		} elseif ( 0 === strpos( $go, 'step-' ) && in_array( substr( $go, 5 ), self::STEPS, true ) ) {
			$to   = substr( $go, 5 );
			$done = '';
		} elseif ( in_array( $go, array( 'up', 'down' ), true ) ) {
			Popups::move( $id, $go );
			$done = '';
		} elseif ( 'publish' === $go || 'draft' === $go ) {
			wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => 'publish' === $go ? 'publish' : 'draft',
				)
			);
			if ( 'publish' === $go ) {
				update_post_meta( $id, '_aluleth_popup_was_live', 1 );
			}
			wp_safe_redirect( Admin::url( array( 'done' => 'publish' === $go ? 'published' : 'draft' ) ) );
			exit;
		}
		$args = array(
			'popup' => $id,
			'step'  => $to,
		);
		if ( $done ) {
			$args['done'] = $done;
		}
		wp_safe_redirect( Admin::url( $args ) );
		exit;
	}

	/**
	 * Live preview: HTML of the popup with the settings being edited, the
	 * checks and the plain-words summary.
	 *
	 * @return void
	 */
	public static function ajax_preview() {
		check_ajax_referer( 'aluleth_popups_preview', 'nonce' );
		if ( ! current_user_can( Core_Admin::cap( 'popups' ) ) ) {
			wp_send_json_error( null, 403 );
		}
		$id    = isset( $_POST['popup'] ) ? absint( $_POST['popup'] ) : 0;
		$popup = Popups::get( $id, true );
		if ( ! $popup ) {
			wp_send_json_error( null, 404 );
		}
		$step              = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : 'design';
		$post              = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is cleaned in Popups::clean().
		$popup['settings'] = self::from_post( $popup['settings'], in_array( $step, self::STEPS, true ) ? $step : 'design', (array) $post );
		if ( isset( $_POST['title'] ) ) {
			$popup['title'] = sanitize_text_field( wp_unslash( $_POST['title'] ) );
		}
		ob_start();
		self::checks_html( $popup['settings'] );
		$checks = ob_get_clean();
		wp_send_json_success(
			array(
				'html'    => wp_kses( self::preview_html( $popup ), Renderer::allowed_html() ),
				'type'    => $popup['settings']['type'],
				'checks'  => $checks,
				'summary' => Checks::summary( $popup['settings'] ),
			)
		);
	}
}
