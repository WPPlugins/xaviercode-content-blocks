/* Xaviercode Content Blocks: reading options. Each choice is a class on <html>, kept in this browser (localStorage). */
( function () {
	'use strict';
	var root = document.querySelector( '.xaviercode-ro[data-xaviercode-ro]' );
	if ( ! root ) {
		return;
	}
	var KEY = root.getAttribute( 'data-xaviercode-ro' );
	var html = document.documentElement;
	var toggle = root.querySelector( '.xaviercode-ro-toggle' );
	var panel = root.querySelector( '.xaviercode-ro-panel' );
	var boxes = root.querySelectorAll( '.xaviercode-ro-choice input' );
	var paused = [];
	var current = {}; // The choices on this page, also when the browser keeps nothing.

	function read() {
		try {
			var s = JSON.parse( window.localStorage.getItem( KEY ) || '{}' );
			return s && typeof s === 'object' ? s : {};
		} catch ( e ) {
			return {};
		}
	}
	function write( s ) {
		try {
			window.localStorage.setItem( KEY, JSON.stringify( s ) );
		} catch ( e ) {
			// A browser that keeps nothing: the choice holds for this page only.
		}
	}
	function videos( pause ) {
		if ( pause ) {
			document.querySelectorAll( 'video' ).forEach( function ( v ) {
				// A video set to start by itself may not have started yet: it is held as well, and started again
				// when the choice is taken off.
				if ( ! v.paused || v.autoplay ) {
					v.autoplay = false;
					v.pause();
					if ( paused.indexOf( v ) < 0 ) {
						paused.push( v );
					}
				}
			} );
		} else {
			paused.forEach( function ( v ) {
				var p = v.play();
				if ( p && p.catch ) {
					p.catch( function () {} );
				}
			} );
			paused = [];
		}
	}
	function apply( s ) {
		boxes.forEach( function ( b ) {
			var on = s[ b.value ] === true;
			b.checked = on;
			html.classList.toggle( 'xaviercode-ro-' + b.value, on );
		} );
		videos( s.pause === true );
	}
	function open( yes ) {
		panel.hidden = ! yes;
		toggle.setAttribute( 'aria-expanded', yes ? 'true' : 'false' );
		if ( yes && boxes[ 0 ] ) {
			boxes[ 0 ].focus();
		}
	}

	current = read();
	apply( current );
	toggle.addEventListener( 'click', function () {
		open( panel.hidden );
	} );
	boxes.forEach( function ( b ) {
		b.addEventListener( 'change', function () {
			current[ b.value ] = b.checked;
			write( current );
			apply( current );
		} );
	} );
	root.querySelector( '.xaviercode-ro-reset' ).addEventListener( 'click', function () {
		current = {};
		write( current );
		apply( current );
		boxes[ 0 ].focus();
	} );
	root.querySelector( '.xaviercode-ro-close' ).addEventListener( 'click', function () {
		open( false );
		toggle.focus();
	} );
	root.addEventListener( 'keydown', function ( e ) {
		if ( ( e.key === 'Escape' || e.key === 'Esc' ) && ! panel.hidden ) {
			e.preventDefault();
			open( false );
			toggle.focus();
		}
	} );
	// Keyboard focus moved on past the panel (Tab after Close): the panel closes, so it does not cover what has focus.
	// A press inside the panel (on its words, say) moves focus to the page body for a moment: not a way out.
	var pressing = false;
	root.addEventListener( 'pointerdown', function () {
		pressing = true;
		window.setTimeout( function () {
			pressing = false;
		}, 0 );
	} );
	root.addEventListener( 'focusout', function () {
		if ( pressing ) {
			return;
		}
		window.setTimeout( function () {
			if ( ! panel.hidden && ! root.contains( document.activeElement ) ) {
				open( false );
			}
		}, 0 );
	} );
	document.addEventListener( 'click', function ( e ) {
		if ( ! panel.hidden && ! root.contains( e.target ) ) {
			open( false );
		}
	} );
	// Another tab changed the choices: follow them.
	window.addEventListener( 'storage', function ( e ) {
		if ( e.key === KEY ) {
			current = read();
			apply( current );
		}
	} );
}() );
