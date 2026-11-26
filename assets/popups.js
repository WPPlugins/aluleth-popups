/* Aluleth Popups – opens the popups of the page at the right moment. No dependency, no cookie. */
( function () {
	'use strict';
	var cfg = window.alulethPopups;
	if ( ! cfg || ! cfg.popups || ! cfg.popups.length || ! document.querySelector ) { return; }

	var KEY = 'alp';
	var VISIT = 'alp_visit';
	var now = Date.now();
	var started = now;
	var pageOverlay = false;
	var openNodes = {};
	var queue = [];
	var queued = false;

	// Small storage helpers: the browser may refuse storage (private mode).
	function read( store, key ) {
		try { return JSON.parse( window[ store ].getItem( key ) || '{}' ) || {}; } catch ( e ) { return {}; }
	}
	function write( store, key, value ) {
		try { window[ store ].setItem( key, JSON.stringify( value ) ); } catch ( e ) {}
	}
	var memory = read( 'localStorage', KEY );
	var visit = read( 'sessionStorage', VISIT );
	memory.p = memory.p || {};

	// First visit in this browser: "new visitor" for the whole visit.
	if ( ! memory.first ) {
		memory.first = now;
		visit.isNew = 1;
	}
	// Where the visitor came from and the campaign, kept for the whole visit.
	if ( ! visit.seen ) {
		visit.seen = 1;
		var ref = document.referrer || '';
		visit.ref = ref && ref.indexOf( location.host ) === -1 ? ref.toLowerCase() : '';
		visit.utm = {};
	}
	try {
		var params = new URLSearchParams( location.search );
		[ 'source', 'medium', 'campaign' ].forEach( function ( k ) {
			var v = params.get( 'utm_' + k );
			if ( v ) { visit.utm[ k ] = v.toLowerCase(); }
		} );
	} catch ( e ) {}
	write( 'localStorage', KEY, memory );
	write( 'sessionStorage', VISIT, visit );

	function save() { write( 'localStorage', KEY, memory ); write( 'sessionStorage', VISIT, visit ); }
	function rec( p ) { memory.p[ p.id ] = memory.p[ p.id ] || {}; return memory.p[ p.id ]; }

	function device() {
		var w = window.innerWidth || document.documentElement.clientWidth;
		if ( w < 768 ) { return 'phone'; }
		if ( w < 1025 ) { return 'tablet'; }
		return 'desktop';
	}

	function has( list, value ) { return list.indexOf( value ) !== -1; }

	function rulesPass( p ) {
		for ( var i = 0; i < p.rules.length; i++ ) {
			var r = p.rules[ i ];
			var ok = true;
			if ( r.what === 'device' ) {
				ok = has( r.values, device() );
			} else if ( r.what === 'visitor' ) {
				ok = has( r.values, visit.isNew ? 'new' : 'returning' );
			} else if ( r.what === 'referrer' ) {
				var match = r.values.some( function ( v ) { return visit.ref && visit.ref.indexOf( v.toLowerCase() ) !== -1; } );
				ok = r.op === 'not' ? ! match : match;
			} else if ( r.what === 'utm' ) {
				var got = ( visit.utm || {} )[ r.op ] || '';
				ok = r.values.some( function ( v ) { return got === v.toLowerCase(); } );
			}
			if ( ! ok ) { return false; }
		}
		return true;
	}

	function allowed( p ) {
		if ( cfg.preview ) { return true; }
		var r = rec( p );
		if ( p.stop && r.c ) { return false; }
		if ( p.freq === 'once' && r.s ) { return false; }
		if ( p.freq === 'days' && r.s && now - r.s < p.days * 864e5 ) { return false; }
		if ( p.overlay && p.visit && visit.shown ) { return false; }
		// Closed recently: not again for a day ("every visit") or for the chosen number of days.
		if ( r.x && now - r.x < ( p.freq === 'days' ? p.days : 1 ) * 864e5 ) { return false; }
		return true;
	}

	function track( p, what ) {
		if ( ! cfg.count || ! navigator.sendBeacon || ! window.FormData ) { return; }
		var body = new FormData();
		body.append( 'id', p.id );
		body.append( 'what', what );
		body.append( 'dev', device() );
		body.append( 'path', location.pathname.slice( 0, 190 ) );
		// Add-ons can send more (the version of an A/B test…).
		if ( typeof cfg.extra === 'function' ) {
			var more = cfg.extra( p ) || {};
			Object.keys( more ).forEach( function ( k ) { body.append( k, more[ k ] ); } );
		}
		try { navigator.sendBeacon( cfg.track, body ); } catch ( e ) {}
	}

	function focusables( root ) {
		return Array.prototype.filter.call(
			root.querySelectorAll( 'a[href],button:not([disabled]),input:not([disabled]):not([type="hidden"]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])' ),
			function ( el ) { return el.getClientRects().length > 0 && ! el.closest( '[hidden]' ); }
		);
	}

	function converted( p ) {
		rec( p ).c = Date.now();
		save();
	}

	// Elements outside the popup can't be reached while a covering popup is open.
	function setInert( node, on ) {
		Array.prototype.forEach.call( document.body.children, function ( el ) {
			if ( el === node || el.tagName === 'SCRIPT' || el.tagName === 'TEMPLATE' ) { return; }
			if ( on ) {
				if ( ! el.hasAttribute( 'inert' ) ) { el.setAttribute( 'inert', '' ); el.setAttribute( 'data-alp-inert', '' ); }
			} else if ( el.hasAttribute( 'data-alp-inert' ) ) {
				el.removeAttribute( 'inert' );
				el.removeAttribute( 'data-alp-inert' );
			}
		} );
	}

	function close( p, node, counted ) {
		if ( ! node.parentNode || node.alpClosing ) { return; }
		node.alpClosing = true;
		node.classList.remove( 'is-open' );
		if ( counted ) {
			track( p, 'close' );
			rec( p ).x = Date.now();
			save();
		}
		var cover = p.type === 'modal' || p.type === 'fullscreen';
		if ( cover ) {
			setInert( node, false );
			document.documentElement.classList.remove( 'alp-lock' );
		}
		var back = node.alpReturn;
		window.setTimeout( function () {
			if ( node.parentNode ) { node.parentNode.removeChild( node ); }
			delete openNodes[ p.id ];
		}, 260 );
		if ( back && back.focus && document.contains( back ) ) { try { back.focus( { preventScroll: true } ); } catch ( e ) { back.focus(); } }
	}

	function wire( p, node, isInline ) {
		var box = node.querySelector( '.alp-box' );
		node.addEventListener( 'click', function ( e ) {
			var t = e.target.closest ? e.target.closest( '[data-alp-close],[data-alp-convert],[data-alp-yes],[data-alp-no]' ) : null;
			if ( ! t || ! node.contains( t ) ) { return; }
			if ( t.hasAttribute( 'data-alp-convert' ) ) {
				track( p, 'click' );
				converted( p );
			}
			if ( t.hasAttribute( 'data-alp-yes' ) ) {
				var ask = node.querySelector( '.alp-ask' );
				var step = node.querySelector( '.alp-step2' );
				if ( ask && step ) {
					ask.hidden = true;
					step.hidden = false;
					var first = focusables( step )[ 0 ];
					if ( first ) { first.focus(); }
				}
				return;
			}
			if ( isInline ) { return; }
			if ( t.hasAttribute( 'data-alp-no' ) || t.hasAttribute( 'data-alp-close' ) ) {
				close( p, node, ! t.hasAttribute( 'data-alp-convert' ) );
			}
		} );
		// A form sent from the popup: Aluleth Forms counts the conversion on the server.
		node.addEventListener( 'alf:done', function () { converted( p ); } );
		if ( isInline ) { return; }
		node.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Escape' || e.key === 'Esc' ) {
				e.stopPropagation();
				close( p, node, true );
				return;
			}
			if ( e.key !== 'Tab' || ( p.type !== 'modal' && p.type !== 'fullscreen' ) ) { return; }
			var list = focusables( box );
			if ( ! list.length ) { e.preventDefault(); box.focus(); return; }
			var first = list[ 0 ];
			var last = list[ list.length - 1 ];
			if ( e.shiftKey && ( document.activeElement === first || document.activeElement === box ) ) {
				e.preventDefault();
				last.focus();
			} else if ( ! e.shiftKey && document.activeElement === last ) {
				e.preventDefault();
				first.focus();
			}
		} );
	}

	function hidden( form, name, value ) {
		var input = document.createElement( 'input' );
		input.type = 'hidden';
		input.name = name;
		input.value = value;
		form.appendChild( input );
	}

	// Aluleth forms inside the popup: start them, count the form view and say which popup sent them.
	function startForms( p, node ) {
		var forms = node.querySelectorAll( 'form[data-alf]' );
		if ( ! forms.length ) { return; }
		Array.prototype.forEach.call( forms, function ( f ) {
			hidden( f, 'alp_popup', p.id );
			hidden( f, 'alp_dev', device() );
		} );
		var af = window.alulethForms;
		if ( af && typeof af.init === 'function' ) { af.init( node ); }
		if ( af && af.views && navigator.sendBeacon && window.FormData ) {
			var ids = [];
			Array.prototype.forEach.call( forms, function ( f ) {
				if ( f.getAttribute( 'data-alf-count' ) !== '0' ) { ids.push( f.getAttribute( 'data-alf' ) ); }
			} );
			if ( ids.length ) {
				var body = new FormData();
				body.append( 'forms', ids.join( ',' ) );
				try { navigator.sendBeacon( af.views, body ); } catch ( e ) {}
			}
		}
	}

	// Tells add-ons that a popup is on screen (countdowns…).
	function announce( p, node ) {
		try { document.dispatchEvent( new CustomEvent( 'alp:open', { detail: { id: p.id, node: node, popup: p } } ) ); } catch ( e ) {}
	}

	function open( p, forced ) {
		if ( openNodes[ p.id ] ) { return; }
		// Add-ons can stop a popup at the last moment (a countdown that ended, a cart that is empty…).
		if ( typeof cfg.can === 'function' && ! cfg.can( p, !! forced ) ) { return; }
		if ( ! forced && p.overlay && pageOverlay ) { return; }
		var tpl = document.getElementById( 'alp-tpl-' + p.id );
		// Add-ons can show another version of the popup (A/B tests): template "alp-tpl-ID-b".
		var other = typeof cfg.variant === 'function' ? cfg.variant( p ) : '';
		if ( other && document.getElementById( 'alp-tpl-' + p.id + '-' + other ) ) {
			tpl = document.getElementById( 'alp-tpl-' + p.id + '-' + other );
		}
		if ( ! tpl || ! tpl.content ) { return; }
		var node = document.importNode( tpl.content, true ).firstElementChild;
		if ( ! node ) { return; }
		var cover = p.type === 'modal' || p.type === 'fullscreen';
		node.alpReturn = document.activeElement;
		document.body.appendChild( node );
		openNodes[ p.id ] = node;
		wire( p, node, false );
		startForms( p, node );
		if ( cover ) {
			document.documentElement.classList.add( 'alp-lock' );
			setInert( node, true );
		}
		// Two frames so the opening animation runs; the timer covers pages where frames are paused.
		var show = function () { node.classList.add( 'is-open' ); };
		window.requestAnimationFrame( function () { window.requestAnimationFrame( show ); } );
		window.setTimeout( show, 80 );
		if ( cover ) {
			var box = node.querySelector( '.alp-box' );
			if ( box ) { try { box.focus( { preventScroll: true } ); } catch ( e ) { box.focus(); } }
		}
		if ( p.overlay ) {
			pageOverlay = true;
			if ( p.visit ) { visit.shown = 1; }
		}
		var r = rec( p );
		r.s = Date.now();
		r.n = ( r.n || 0 ) + 1;
		save();
		track( p, 'view' );
		announce( p, node );
	}

	// Several popups can fire at the same moment (two "leaving" popups): the first in priority order wins.
	function fire( p ) {
		queue.push( p );
		if ( queued ) { return; }
		queued = true;
		window.setTimeout( function () {
			queued = false;
			var list = queue.slice();
			queue = [];
			list.sort( function ( a, b ) { return a.order - b.order; } );
			var go = function () { list.forEach( function ( item ) { open( item, false ); } ); };
			// Add-ons can fetch what they need first (the visitor's cart…): cfg.wait( list ) returns a promise.
			var wait = typeof cfg.wait === 'function' ? cfg.wait( list ) : null;
			if ( wait && typeof wait.then === 'function' ) { wait.then( go, go ); } else { go(); }
		}, 0 );
	}

	function onScroll( fn ) { window.addEventListener( 'scroll', fn, { passive: true } ); }

	function arm( p ) {
		var done = false;
		function go() { if ( ! done ) { done = true; fire( p ); } }
		switch ( p.trigger ) {
			case 'load':
				window.setTimeout( go, 400 );
				break;
			case 'delay':
				window.setTimeout( go, Math.max( 0, p.delay ) * 1000 + 50 );
				break;
			case 'scroll':
				var check = function () {
					var doc = document.documentElement;
					var max = Math.max( 1, ( doc.scrollHeight || document.body.scrollHeight ) - window.innerHeight );
					if ( ( window.pageYOffset || doc.scrollTop ) * 100 / max >= p.scroll ) { go(); }
				};
				onScroll( check );
				break;
			case 'idle':
				var timer = null;
				var reset = function () {
					if ( done ) { return; }
					window.clearTimeout( timer );
					timer = window.setTimeout( go, p.idle * 1000 );
				};
				[ 'mousemove', 'keydown', 'touchstart', 'click' ].forEach( function ( ev ) { document.addEventListener( ev, reset, { passive: true } ); } );
				onScroll( reset );
				reset();
				break;
			case 'exit':
				// Computers: the mouse leaves through the top of the window.
				document.addEventListener( 'mouseout', function ( e ) {
					if ( ! e.relatedTarget && e.clientY <= 0 && Date.now() - started > 2000 ) { go(); }
				} );
				// Phones and tablets: a fast scroll back up after reading part of the page.
				var marks = [];
				var deepest = 0;
				onScroll( function () {
					var y = window.pageYOffset || document.documentElement.scrollTop;
					var t = Date.now();
					deepest = Math.max( deepest, y );
					marks.push( [ t, y ] );
					while ( marks.length && t - marks[ 0 ][ 0 ] > 500 ) { marks.shift(); }
					if ( deepest > window.innerHeight && marks.length && marks[ 0 ][ 1 ] - y > window.innerHeight * 0.35 && t - started > 4000 ) { go(); }
				} );
				break;
		}
	}

	// Links and buttons that open a popup: href="#aluleth-popup-12", data-aluleth-popup="12",
	// class "aluleth-popup-12", or the CSS selector chosen in the popup's settings.
	document.addEventListener( 'click', function ( e ) {
		if ( ! e.target || ! e.target.closest ) { return; }
		for ( var i = 0; i < cfg.popups.length; i++ ) {
			var p = cfg.popups[ i ];
			if ( p.type === 'inline' ) { continue; }
			var sel = 'a[href$="#aluleth-popup-' + p.id + '"],[data-aluleth-popup="' + p.id + '"],.aluleth-popup-' + p.id;
			if ( p.trigger === 'click' && p.selector ) { sel += ',' + p.selector; }
			var hit = null;
			try { hit = e.target.closest( sel ); } catch ( err ) { hit = e.target.closest( 'a[href$="#aluleth-popup-' + p.id + '"],[data-aluleth-popup="' + p.id + '"]' ); }
			if ( hit && ! hit.closest( '.alp' ) ) {
				e.preventDefault();
				if ( p.mobile === 'hide' && device() === 'phone' && ! cfg.preview ) { return; }
				open( p, true );
				return;
			}
		}
	} );

	// Popups in the content: count a view when they come into sight.
	function watchInline( p ) {
		var nodes = document.querySelectorAll( '.alp--inline[data-alp="' + p.id + '"]' );
		Array.prototype.forEach.call( nodes, function ( node ) {
			wire( p, node, true );
			Array.prototype.forEach.call( node.querySelectorAll( 'form[data-alf]' ), function ( f ) {
				hidden( f, 'alp_popup', p.id );
				hidden( f, 'alp_dev', device() );
			} );
			node.classList.add( 'is-open' );
			announce( p, node );
			if ( ! ( 'IntersectionObserver' in window ) ) { track( p, 'view' ); return; }
			var io = new IntersectionObserver( function ( entries ) {
				entries.forEach( function ( en ) {
					if ( en.isIntersecting ) { track( p, 'view' ); io.disconnect(); }
				} );
			}, { threshold: 0.4 } );
			io.observe( node );
		} );
	}

	// Top bars printed in the page: already drawn (or removed before drawing), just wire them.
	function startFlow( p ) {
		var holder = document.getElementById( 'alp-flow-' + p.id );
		var node = holder ? holder.querySelector( '.alp' ) : null;
		if ( ! node ) { return; }
		openNodes[ p.id ] = node;
		wire( p, node, false );
		var r = rec( p );
		r.s = Date.now();
		r.n = ( r.n || 0 ) + 1;
		save();
		track( p, 'view' );
		announce( p, node );
	}

	cfg.popups.forEach( function ( p, index ) {
		p.order = index;
		if ( p.type === 'inline' ) { watchInline( p ); return; }
		if ( p.flow ) { startFlow( p ); return; }
		if ( p.mobile === 'hide' && device() === 'phone' && ! cfg.preview ) { return; }
		if ( p.trigger === 'click' ) { return; }
		if ( ! cfg.preview && ( ! rulesPass( p ) || ! allowed( p ) ) ) { return; }
		arm( p );
	} );

	// Lets other scripts open or close a popup: alulethPopups.open( 12 ).
	cfg.open = function ( id ) {
		cfg.popups.forEach( function ( p ) { if ( p.id === +id && p.type !== 'inline' ) { open( p, true ); } } );
	};
	cfg.close = function ( id ) {
		cfg.popups.forEach( function ( p ) { if ( p.id === +id && openNodes[ p.id ] ) { close( p, openNodes[ p.id ], false ); } } );
	};
}() );
