/* Aluleth Popups – editor: live preview, rules, image picker. */
( function () {
	'use strict';
	var cfg = window.alulethPopupsAdmin || {};
	var form = document.getElementById( 'alp-editor' );
	if ( ! form ) { return; }
	var stage = document.getElementById( 'alp-stage' );
	var holder = document.getElementById( 'alp-stage-popup' );
	var checks = document.getElementById( 'alp-live-checks' );
	var summary = document.getElementById( 'alp-summary' );
	var timer = null;
	var seq = 0;

	function val( name ) {
		var checked = form.querySelector( '[name="' + name + '"]:checked' );
		if ( checked ) { return checked.value; }
		var el = form.querySelector( '[name="' + name + '"]' );
		return el && el.type !== 'radio' && el.type !== 'checkbox' ? el.value : '';
	}

	// Show the fields that fit the current choices.
	function toggles() {
		var type = val( 'type' ) || ( stage ? stage.getAttribute( 'data-type' ) : '' );
		var action = val( 'content[action]' );
		var yes = form.querySelector( '#alp-yesno' );
		form.querySelectorAll( '[data-show-type]' ).forEach( function ( el ) {
			el.hidden = el.getAttribute( 'data-show-type' ).split( ' ' ).indexOf( type ) === -1;
		} );
		form.querySelectorAll( '[data-hide-type]' ).forEach( function ( el ) {
			el.hidden = el.getAttribute( 'data-hide-type' ).split( ' ' ).indexOf( type ) !== -1;
		} );
		form.querySelectorAll( '[data-show-action]' ).forEach( function ( el ) {
			el.hidden = el.getAttribute( 'data-show-action' ) !== action;
		} );
		form.querySelectorAll( '[data-show-yesno]' ).forEach( function ( el ) {
			el.hidden = ! ( yes && yes.checked );
		} );
		form.querySelectorAll( '.alp-triggers .alp-card-option' ).forEach( function ( card ) {
			var radio = card.querySelector( 'input[type="radio"]' );
			var param = card.querySelector( '.alp-param' );
			if ( param ) { param.hidden = ! radio.checked; }
		} );
	}

	function refresh() {
		if ( ! holder || ! window.fetch ) { return; }
		var body = new FormData( form );
		body.set( 'action', 'aluleth_popups_preview' );
		body.set( 'nonce', cfg.nonce );
		var mine = ++seq;
		fetch( cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( mine !== seq || ! res || ! res.success ) { return; }
				holder.innerHTML = res.data.html;
				if ( stage ) { stage.setAttribute( 'data-type', res.data.type ); }
				if ( checks ) { checks.innerHTML = res.data.checks; }
				if ( summary ) { summary.textContent = res.data.summary; }
				wirePreview();
			} )
			.catch( function () {} );
	}

	function later() {
		toggles();
		window.clearTimeout( timer );
		timer = window.setTimeout( refresh, 350 );
	}

	// The preview popup: the Yes button shows the second step, nothing else reacts.
	function wirePreview() {
		if ( ! holder ) { return; }
		holder.querySelectorAll( 'a' ).forEach( function ( a ) { a.addEventListener( 'click', function ( e ) { e.preventDefault(); } ); } );
		holder.querySelectorAll( 'form' ).forEach( function ( f ) { f.addEventListener( 'submit', function ( e ) { e.preventDefault(); } ); } );
		var yes = holder.querySelector( '[data-alp-yes]' );
		if ( yes ) {
			yes.addEventListener( 'click', function () {
				var ask = holder.querySelector( '.alp-ask' );
				var step = holder.querySelector( '.alp-step2' );
				if ( ask && step ) { ask.hidden = true; step.hidden = false; }
			} );
		}
	}

	form.addEventListener( 'input', function ( e ) {
		if ( e.target.closest( '.alp-rule' ) ) { later(); return; }
		later();
	} );
	form.addEventListener( 'change', later );
	var titleInput = document.getElementById( 'alp-title' );
	if ( titleInput ) { titleInput.addEventListener( 'input', later ); }

	// Device switch of the preview.
	document.querySelectorAll( '.alp-devices button' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			document.querySelectorAll( '.alp-devices button' ).forEach( function ( b ) {
				b.classList.toggle( 'is-on', b === btn );
				b.setAttribute( 'aria-pressed', b === btn ? 'true' : 'false' );
			} );
			if ( stage ) { stage.classList.toggle( 'is-phone', btn.getAttribute( 'data-device' ) === 'phone' ); }
		} );
	} );

	// Colour swatches.
	form.querySelectorAll( '.alp-swatch' ).forEach( function ( sw ) {
		sw.addEventListener( 'click', function () {
			var input = form.querySelector( '#alp-accent' );
			if ( input ) { input.value = sw.getAttribute( 'data-color' ); later(); }
		} );
	} );

	// Image from the media library.
	var pick = document.getElementById( 'alp-image-pick' );
	var remove = document.getElementById( 'alp-image-remove' );
	var imageId = document.getElementById( 'alp-image' );
	var thumb = document.getElementById( 'alp-image-thumb' );
	var frame = null;
	if ( pick && window.wp && window.wp.media ) {
		pick.addEventListener( 'click', function () {
			if ( ! frame ) {
				frame = window.wp.media( { title: cfg.i18n.pick, button: { text: cfg.i18n.use }, library: { type: 'image' }, multiple: false } );
				frame.on( 'select', function () {
					var att = frame.state().get( 'selection' ).first().toJSON();
					imageId.value = att.id;
					var size = att.sizes && att.sizes.thumbnail ? att.sizes.thumbnail.url : att.url;
					thumb.src = size;
					thumb.hidden = false;
					remove.hidden = false;
					later();
				} );
			}
			frame.open();
		} );
	}
	if ( remove ) {
		remove.addEventListener( 'click', function () {
			imageId.value = '0';
			thumb.hidden = true;
			thumb.removeAttribute( 'src' );
			remove.hidden = true;
			pick.focus();
			later();
		} );
	}

	// Targeting rules.
	var rules = document.getElementById( 'alp-rules' );
	var add = document.getElementById( 'alp-rule-add' );
	var counter = rules ? rules.querySelectorAll( '.alp-rule' ).length : 0;
	function makeRule( what, index ) {
		var tpl = document.getElementById( 'alp-rule-' + what );
		if ( ! tpl ) { return null; }
		var html = tpl.innerHTML.split( '__i__' ).join( String( index ) );
		var wrap = document.createElement( 'div' );
		wrap.innerHTML = html;
		return wrap.firstElementChild;
	}
	if ( rules && add ) {
		add.addEventListener( 'click', function () {
			var row = makeRule( 'page', 'n' + ( counter++ ) );
			if ( row ) {
				rules.appendChild( row );
				row.querySelector( '.alp-rule-what' ).focus();
				later();
			}
		} );
		rules.addEventListener( 'change', function ( e ) {
			if ( ! e.target.classList.contains( 'alp-rule-what' ) ) { return; }
			var old = e.target.closest( '.alp-rule' );
			var row = makeRule( e.target.value, old.getAttribute( 'data-index' ) );
			if ( row ) {
				old.parentNode.replaceChild( row, old );
				row.querySelector( '.alp-rule-what' ).focus();
			}
		} );
		rules.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest( '.alp-rule-remove' );
			if ( ! btn ) { return; }
			var row = btn.closest( '.alp-rule' );
			var next = row.nextElementSibling || row.previousElementSibling;
			row.parentNode.removeChild( row );
			( next ? next.querySelector( '.alp-rule-what' ) : add ).focus();
			later();
		} );
	}

	toggles();
	wirePreview();
}() );
