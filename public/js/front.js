/**
 * 100 Days Challenge - public widget: shows a day's update in a popup next to the day.
 * Hover (mouse) or focus (keyboard) previews it; click/tap pins it open with a close button.
 * Progressive enhancement: without JavaScript every day still has its status in a tooltip.
 */
( function () {
	'use strict';

	if ( window.__hundreddaysFront ) { return; } // Already running (e.g. inline copy plus an old cached file).
	window.__hundreddaysFront = true;

	function init( root ) {
		var grid = root.querySelector( '.hdc-pub-grid' ), live = root.querySelector( '.hdc-pub-detail' );
		if ( ! grid ) { return; }
		var D;
		try { D = JSON.parse( grid.getAttribute( 'data-hdc-days' ) || '' ); } catch ( e ) { return; }
		var cells = Array.prototype.slice.call( grid.querySelectorAll( '.hdc-pub-cell' ) );
		if ( ! cells.length ) { return; }

		var pop = document.createElement( 'div' );
		pop.className = 'hdc-pub-pop';
		pop.id = 'hdc-pub-pop-' + Math.random().toString( 36 ).slice( 2, 8 );
		pop.setAttribute( 'role', 'dialog' );
		pop.setAttribute( 'aria-modal', 'false' );
		pop.hidden = true;
		root.appendChild( pop );

		var current = -1, pinned = false, timer = null, restoring = false;

		function el( tag, cls, text ) {
			var n = document.createElement( tag );
			if ( cls ) { n.className = cls; }
			if ( text !== undefined ) { n.textContent = text; } // textContent only: never inject HTML.
			return n;
		}

		function build( i ) {
			var d = D.days[ i ], title = D.dayFmt.replace( '%d', d.n ) + ' · ' + d.date, summary = ( D.icons[ d.st ] || '' ) + ' ' + d.label, spoken = [ title, summary ];
			pop.textContent = '';
			pop.setAttribute( 'aria-label', title );
			var x = el( 'button', 'hdc-pub-pop-x', '×' );
			x.type = 'button';
			x.setAttribute( 'aria-label', D.close || 'Close' );
			x.addEventListener( 'click', function ( e ) { e.stopPropagation(); close( true ); } );
			pop.appendChild( x );
			pop.appendChild( el( 'h4', '', title ) );
			pop.appendChild( el( 'p', 'hdc-pub-pop-st is-' + d.st, summary ) );
			if ( d.items && d.items.length ) {
				var ul = el( 'ul' );
				d.items.forEach( function ( it ) {
					var line = it.i + ' ' + it.t + ' — ' + ( D.status[ it.s ] || '' ) + ( it.v ? ' · ' + it.v : '' ) + ( it.d ? ' · ' + it.d : '' ) + ( it.p ? ' · ⚠️ ' + it.p : '' );
					ul.appendChild( el( 'li', '', line ) );
					spoken.push( line );
				} );
				pop.appendChild( ul );
			}
			pop.appendChild( el( 'span', 'hdc-pub-pop-arrow' ) );
			if ( live ) { live.textContent = spoken.join( '. ' ); } // Screen readers hear the same update.
		}

		function place( cell ) {
			var r = root.getBoundingClientRect(), c = cell.getBoundingClientRect(), gap = 10;
			pop.style.visibility = 'hidden';
			pop.hidden = false;
			var w = pop.offsetWidth, h = pop.offsetHeight;
			var cx = c.left - r.left - root.clientLeft + c.width / 2;
			var left = Math.max( 8, Math.min( cx - w / 2, r.width - w - 8 ) );
			var above = ( c.top - r.top - h - gap >= 8 ) && ( c.top - h - gap >= 8 ); // Needs room inside the card AND on screen.
			var top = above ? c.top - r.top - root.clientTop - h - gap : c.bottom - r.top - root.clientTop + gap;
			pop.style.left = Math.round( left ) + 'px';
			pop.style.top = Math.round( top ) + 'px';
			pop.classList.toggle( 'is-above', above );
			pop.classList.toggle( 'is-below', ! above );
			var arrow = pop.querySelector( '.hdc-pub-pop-arrow' );
			if ( arrow ) { arrow.style.left = Math.round( Math.max( 14, Math.min( cx - left - 6, w - 26 ) ) ) + 'px'; }
			pop.style.visibility = '';
		}

		function open( i, pin ) {
			window.clearTimeout( timer );
			current = i;
			pinned = !! pin;
			build( i );
			pop.classList.toggle( 'is-pinned', pinned );
			place( cells[ i ] );
			cells.forEach( function ( c, j ) {
				c.classList.toggle( 'is-selected', j === i );
				c.setAttribute( 'aria-expanded', j === i ? 'true' : 'false' );
				if ( j === i ) { c.setAttribute( 'aria-controls', pop.id ); } else { c.removeAttribute( 'aria-controls' ); }
				c.setAttribute( 'tabindex', j === i ? '0' : '-1' ); // One tab stop; arrow keys move inside the grid.
			} );
		}

		function close( returnFocus ) {
			window.clearTimeout( timer );
			var was = current;
			pop.hidden = true;
			pinned = false;
			current = -1;
			cells.forEach( function ( c ) { c.classList.remove( 'is-selected' ); c.setAttribute( 'aria-expanded', 'false' ); c.removeAttribute( 'aria-controls' ); } );
			if ( returnFocus && was > -1 ) {
				restoring = true; // Giving focus back must not re-open the popup.
				cells[ was ].focus();
				restoring = false;
			}
		}

		function later() {
			window.clearTimeout( timer );
			if ( pinned ) { return; }
			timer = window.setTimeout( function () { if ( ! pinned ) { close( false ); } }, 160 );
		}

		var start = Math.min( Math.max( D.start || 0, 0 ), cells.length - 1 );
		cells.forEach( function ( c, i ) {
			c.removeAttribute( 'title' ); // The popup replaces the native tooltip.
			c.setAttribute( 'aria-haspopup', 'dialog' );
			c.setAttribute( 'aria-expanded', 'false' );
			c.setAttribute( 'tabindex', i === start ? '0' : '-1' );
			c.addEventListener( 'mouseenter', function () { if ( ! pinned ) { open( i, false ); } } );
			c.addEventListener( 'mouseleave', later );
			c.addEventListener( 'focus', function () { if ( restoring ) { return; } if ( pinned ) { open( i, true ); } else { open( i, false ); } } );
			c.addEventListener( 'click', function ( e ) {
				e.stopPropagation();
				if ( pinned && current === i ) { close( false ); } else { open( i, true ); }
			} );
		} );
		pop.addEventListener( 'mouseenter', function () { window.clearTimeout( timer ); } );
		pop.addEventListener( 'mouseleave', later );
		grid.addEventListener( 'focusout', function ( e ) {
			if ( ! pinned && ! grid.contains( e.relatedTarget ) && ! pop.contains( e.relatedTarget ) ) { close( false ); }
		} );
		document.addEventListener( 'click', function ( e ) { if ( pinned && ! pop.contains( e.target ) ) { close( false ); } } );
		window.addEventListener( 'resize', function () { if ( current > -1 ) { place( cells[ current ] ); } } );

		root.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Escape' && current > -1 ) { e.preventDefault(); close( true ); return; }
			var i = cells.indexOf( document.activeElement );
			if ( i < 0 ) { return; }
			var cols = window.getComputedStyle( grid ).gridTemplateColumns.split( ' ' ).length || 10;
			var step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -cols, ArrowDown: cols }[ e.key ];
			var next = step !== undefined ? i + step : ( e.key === 'Home' ? 0 : ( e.key === 'End' ? cells.length - 1 : null ) );
			if ( next === null || next < 0 || next >= cells.length ) { return; }
			e.preventDefault();
			cells[ next ].focus(); // The focus handler opens the popup for the new day.
		} );
	}

	/* Share row. Links are built here, at click time, so ad/tracker blockers have nothing to hide. */
	function initShare( root ) {
		var box = root.querySelector( '.hdc-pub-out' );
		if ( ! box ) { return; }
		var note = box.querySelector( '.hdc-pub-out-note' );
		var title = box.getAttribute( 'data-title' ), text = box.getAttribute( 'data-text' ), url = box.getAttribute( 'data-url' ) || window.location.href.split( '#' )[ 0 ];
		var u = encodeURIComponent( url ), t = encodeURIComponent( text );
		var targets = {
			facebook: 'https://www.facebook.com/sharer/sharer.php?u=' + u + '&quote=' + t,
			linkedin: 'https://www.linkedin.com/sharing/share-offsite/?url=' + u,
			x: 'https://x.com/intent/post?text=' + t + '&url=' + u,
			whatsapp: 'https://wa.me/?text=' + encodeURIComponent( text + ' ' + url ),
			telegram: 'https://t.me/share/url?url=' + u + '&text=' + t,
			email: 'mailto:?subject=' + encodeURIComponent( title ) + '&body=' + encodeURIComponent( text + '\n\n' + url )
		};
		function say( msg ) { if ( note ) { note.textContent = msg; window.setTimeout( function () { note.textContent = ''; }, 3500 ); } }

		function copy() {
			var done = function () { say( box.getAttribute( 'data-copied' ) ); };
			var fallback = function () {
				var ta = document.createElement( 'textarea' ), ok = false;
				ta.value = url; ta.setAttribute( 'readonly', '' ); ta.style.cssText = 'position:fixed;opacity:0;top:0;left:0';
				document.body.appendChild( ta ); ta.select();
				try { ok = document.execCommand( 'copy' ); } catch ( e ) { ok = false; }
				document.body.removeChild( ta );
				if ( ok ) { done(); } else { say( box.getAttribute( 'data-failed' ) ); }
			};
			if ( navigator.clipboard && navigator.clipboard.writeText ) { navigator.clipboard.writeText( url ).then( done ).catch( fallback ); } else { fallback(); }
		}

		Array.prototype.forEach.call( box.querySelectorAll( 'button[data-net]' ), function ( b ) { // Network links are plain <a> tags and need no script.
			var net = b.getAttribute( 'data-net' );
			if ( net === 'native' ) {
				if ( navigator.share ) { b.hidden = false; }
			}
			b.addEventListener( 'click', function () {
				if ( net === 'native' ) { navigator.share( { title: title, text: text, url: url } ).catch( function () { /* cancelled */ } ); }
				else if ( net === 'copy' ) { copy(); }
				else if ( net === 'email' ) { window.location.href = targets.email; }
				else if ( targets[ net ] ) { window.open( targets[ net ], '_blank', 'noopener,noreferrer' ); }
			} );
		} );
	}

	function boot() {
		Array.prototype.forEach.call( document.querySelectorAll( '.hdc-pub' ), function ( r ) {
			if ( r.getAttribute( 'data-hdc-ready' ) ) { return; }
			try { init( r ); } catch ( e ) { /* one widget part failing must not stop the other */ }
			try { initShare( r ); } catch ( e ) { /* ditto */ }
			r.setAttribute( 'data-hdc-ready', '1' ); // Diagnostic + hides the admin-only warning.
		} );
	}
	if ( document.readyState === 'loading' ) { document.addEventListener( 'DOMContentLoaded', boot ); } else { boot(); }
}() );
