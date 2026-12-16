/**
 * 100 Days Challenge - front-end app. Vanilla JS, no dependencies.
 * Strings use wp.i18n so they are translatable (text domain: hundred-days).
 */
( function () {
	'use strict';

	const { __, _n, sprintf } = wp.i18n;
	const CFG = window.hundreddaysApp;
	const app = document.getElementById( 'hdc-app' );
	if ( ! app ) { return; }
	app.innerHTML = '<div id="hdc-main"></div><div id="hdc-layer" class="hdc-layer"></div><div class="hdc-toasts" id="hdc-toasts" aria-live="polite"></div><div class="hdc-confetti" id="hdc-confetti" aria-hidden="true"></div>';
	const main = document.getElementById( 'hdc-main' );
	const layer = document.getElementById( 'hdc-layer' );
	const toasts = document.getElementById( 'hdc-toasts' );
	const confettiBox = document.getElementById( 'hdc-confetti' );
	const E = function ( s ) {
		return String( s === null || s === undefined ? '' : s ).replace( /[&<>"']/g, function ( c ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ];
		} );
	};

	const S = {
		data: null, view: CFG.view, day: null, goalId: null, edit: null, pending: 0,
		celebrating: false, detailFocus: null, drafts: {}, pub: null, pubLoading: false, pubErr: false, undo: null, onClose: null, log: null, advOpen: false,
		wiz: { step: 0, title: '', date: '', focus: [], goal: '', icon: '🏃', busy: false },
	};

	/* ------------------------------------------------------------- Helpers */

	const parseYmd = ( s ) => { const p = s.split( '-' ); return new Date( +p[ 0 ], +p[ 1 ] - 1, +p[ 2 ] ); };
	const fmt = ( s, o ) => parseYmd( s ).toLocaleDateString( undefined, o );
	const num = ( n ) => String( Math.round( n * 100 ) / 100 );
	const goalById = ( id ) => S.data.goals.filter( ( g ) => g.id === id )[ 0 ];
	const maxDay = () => Math.min( S.data.challenge.today_day, S.data.challenge.duration );
	const pad = ( n ) => ( n < 10 ? '0' : '' ) + n;
	const weekday = ( n ) => new Date( 2024, 0, n ).toLocaleDateString( undefined, { weekday: 'short' } ); // 2024-01-01 is a Monday.

	function bar( p, label, cls ) {
		return '<div class="hdc-bar ' + ( cls || '' ) + '" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + p + '" aria-label="' + E( label ) + '"><span style="width:' + p + '%"></span></div>';
	}

	function api( path, body ) {
		const opts = { method: body === undefined ? 'GET' : 'POST', headers: { 'X-WP-Nonce': CFG.nonce, 'Content-Type': 'application/json' }, credentials: 'same-origin' };
		if ( body !== undefined ) { opts.body = JSON.stringify( body ); }
		return fetch( CFG.root + path, opts ).then( function ( res ) {
			return res.json().catch( function () { return null; } ).then( function ( json ) {
				if ( ! res.ok ) {
					const err = new Error( 'request failed' );
					err.friendly = json && json.code && json.code.indexOf( 'hundreddays_' ) === 0 ? json.message : null; // Only our own, user-friendly messages.
					throw err;
				}
				return json;
			} );
		} );
	}

	function fail( e ) {
		toast( '😕 ' + ( e && e.friendly ? e.friendly : __( 'Something went wrong. Please try again.', '100-days-challenge-tracker' ) ), { kind: 'error' } );
	}

	function freqLabel( g ) {
		if ( g.frequency === 'weekdays' ) { return __( 'Weekdays', '100-days-challenge-tracker' ); }
		if ( g.frequency === 'custom' ) { return g.days.map( weekday ).join( ', ' ); }
		return __( 'Every day', '100-days-challenge-tracker' );
	}
	const targetText = ( g, t ) => ( g.type === 'boolean' ? '' : num( t ) + ' ' + g.unit );

	function empty( emoji, title, text, btn ) {
		return '<section class="hdc-panel hdc-empty"><div class="hdc-wiz-emoji" aria-hidden="true">' + emoji + '</div><h3>' + E( title ) + '</h3><p class="hdc-muted">' + E( text ) + '</p>' + ( btn || '' ) + '</section>';
	}
	const addGoalBtn = ( primary, label ) => '<button type="button" class="hdc-btn ' + ( primary ? 'is-primary is-big' : '' ) + '" data-act="add-goal" data-key="add-goal">' + E( label || __( '+ Add Goal', '100-days-challenge-tracker' ) ) + '</button>';

	/* ---------------------------------------------------------- Navigation */

	function nav() {
		const items = [
			[ 'dashboard', '🏠', __( 'Dashboard', '100-days-challenge-tracker' ) ], [ 'today', '☀️', __( 'Today', '100-days-challenge-tracker' ) ],
			[ 'goals', '🎯', __( 'My Goals', '100-days-challenge-tracker' ) ], [ 'progress', '📊', __( 'Progress', '100-days-challenge-tracker' ) ],
			[ 'achievements', '🏆', __( 'Achievements', '100-days-challenge-tracker' ) ], [ 'settings', '⚙️', __( 'Settings', '100-days-challenge-tracker' ) ],
		];
		return '<nav class="hdc-nav" aria-label="' + E( __( 'Main menu', '100-days-challenge-tracker' ) ) + '">' + items.map( function ( i ) {
			const cur = S.view === i[ 0 ] || ( S.view === 'goal' && i[ 0 ] === 'goals' );
			return '<a href="' + E( CFG.pages[ i[ 0 ] ] ) + '" data-act="go" data-view="' + i[ 0 ] + '"' + ( cur ? ' class="is-on" aria-current="page"' : '' ) + '><span aria-hidden="true">' + i[ 1 ] + '</span><span>' + E( i[ 2 ] ) + '</span></a>';
		} ).join( '' ) + '</nav>';
	}

	function syncMenu() {
		const slug = ( CFG.pages[ S.view === 'goal' ? 'goals' : S.view ] || '' ).split( 'page=' )[ 1 ];
		const re = new RegExp( 'page=' + slug + '($|&)' );
		document.querySelectorAll( '#toplevel_page_hundreddays .wp-submenu li' ).forEach( function ( li ) {
			const a = li.querySelector( 'a' );
			const on = !! ( a && re.test( a.getAttribute( 'href' ) || '' ) );
			li.classList.toggle( 'current', on );
			if ( a ) { a.classList.toggle( 'current', on ); }
		} );
	}

	function go( view, o ) {
		o = o || {};
		closeModal();
		popClose( false );
		S.view = view;
		if ( ! o.keepDay ) { S.day = null; }
		S.edit = null;
		try { window.history.replaceState( null, '', CFG.pages[ view === 'goal' ? 'goals' : view ] ); } catch ( e ) { /* ignore */ }
		render( true );
		syncMenu();
		window.scrollTo( 0, 0 );
	}

	/* -------------------------------------------------------------- Render */

	function render( focusHeading ) {
		if ( ! S.data ) { return; }
		const active = document.activeElement;
		const key = active && active.dataset ? active.dataset.key : null;
		// Keep what the person is typing (book name, amount) when the screen refreshes after a save.
		const typing = active && active.tagName === 'INPUT' && active.id && /^(det|amt)-/.test( active.id ) && main.contains( active ) ? { id: active.id, v: active.value, s: active.selectionStart } : null;
		const views = { dashboard: viewDashboard, today: viewToday, goals: viewGoals, goal: viewGoal, progress: viewProgress, achievements: viewAchievements, settings: viewSettings };
		main.innerHTML = S.data.challenge ? nav() + '<div class="hdc-stack">' + ( views[ S.view ] || viewDashboard )() + '</div>' : wizard();
		document.body.setAttribute( 'data-hdc-theme', S.data.prefs.theme );
		document.body.setAttribute( 'data-hdc-density', S.data.prefs.density );
		let el = null;
		if ( S.detailFocus ) { el = document.getElementById( 'det-' + S.detailFocus ); S.detailFocus = null; }
		if ( ! el && key && ! focusHeading ) { el = main.querySelector( '[data-key="' + key + '"]' ); }
		if ( ! el ) { el = main.querySelector( '[data-autofocus]' ); }
		if ( ! el && focusHeading ) {
			el = main.querySelector( 'h2' );
			if ( el ) { el.setAttribute( 'tabindex', '-1' ); }
		}
		if ( el ) { el.focus( { preventScroll: true } ); }
		if ( typing ) {
			const t = document.getElementById( typing.id );
			if ( t ) { t.value = typing.v; t.focus( { preventScroll: true } ); try { t.setSelectionRange( typing.s, typing.s ); } catch ( e ) { /* not supported */ } }
		}
		popGuard();
	}

	/* ----------------------------------------------------------- Dashboard */

	function dayLine( c ) {
		if ( c.today_day < 1 ) { return sprintf( _n( 'Starts in %d day', 'Starts in %d days', c.days_to_start, '100-days-challenge-tracker' ), c.days_to_start ); }
		if ( c.today_day > c.duration ) { return __( 'Challenge complete! 🎉', '100-days-challenge-tracker' ); }
		return sprintf( __( 'Day %1$s of %2$s', '100-days-challenge-tracker' ), c.today_day, c.duration );
	}
	const streakText = ( n ) => sprintf( __( '%d-day streak', '100-days-challenge-tracker' ), n );

	function stages() {
		return [
			[ 'goals', '🎯', __( 'Goals', '100-days-challenge-tracker' ), __( 'New goals wait here for their first check-in.', '100-days-challenge-tracker' ) ],
			[ 'started', '🚀', __( 'Started', '100-days-challenge-tracker' ), __( 'You are on your way.', '100-days-challenge-tracker' ) ],
			[ 'halfway', '🟡', __( 'Halfway', '100-days-challenge-tracker' ), __( 'You passed the middle!', '100-days-challenge-tracker' ) ],
			[ 'almost', '🔥', __( 'Almost There', '100-days-challenge-tracker' ), __( 'The finish line is close.', '100-days-challenge-tracker' ) ],
			[ 'finished', '🏆', __( 'Finished', '100-days-challenge-tracker' ), __( 'You completed these!', '100-days-challenge-tracker' ) ],
		];
	}

	function viewDashboard() {
		const d = S.data, c = d.challenge, s = d.summary;
		const hero = '<section class="hdc-panel hdc-hero" aria-labelledby="hdc-t"><div class="hdc-hero-top"><div><h2 id="hdc-t">🎯 ' + E( c.title ) + '</h2><p class="hdc-big">' + E( dayLine( c ) ) + '</p></div>' +
			'<span class="hdc-chip is-fire">🔥 ' + E( streakText( s.streak ) ) + '</span></div>' +
			bar( s.time_pct, __( 'Challenge progress', '100-days-challenge-tracker' ) ) +
			'<p class="hdc-muted"><b>' + s.time_pct + '%</b> ' + E( __( 'Complete', '100-days-challenge-tracker' ) ) + '</p>' +
			'<div class="hdc-actions"><button type="button" class="hdc-btn is-primary" data-act="go" data-view="today" data-key="h-today">☀️ ' + E( __( 'Today', '100-days-challenge-tracker' ) ) + '</button>' +
			'<button type="button" class="hdc-btn" data-act="go" data-view="progress">📊 ' + E( __( 'Progress', '100-days-challenge-tracker' ) ) + '</button>' + addGoalBtn( false ) +
			'<button type="button" class="hdc-btn" data-act="share">🌐 ' + E( __( 'Show on my website', '100-days-challenge-tracker' ) ) + '</button></div></section>';

		if ( ! d.goals.length ) {
			return hero + empty( '🎯', __( 'No goals yet', '100-days-challenge-tracker' ), __( 'Your 100-day journey starts with one small goal.', '100-days-challenge-tracker' ), addGoalBtn( true, __( '+ Add Your First Goal', '100-days-challenge-tracker' ) ) );
		}
		const cols = stages().map( function ( st ) {
			const gs = d.goals.filter( ( g ) => g.stage === st[ 0 ] );
			return '<section class="hdc-col' + ( gs.length ? '' : ' is-empty' ) + '" aria-labelledby="hdc-col-' + st[ 0 ] + '"><div class="hdc-col-head"><h3 id="hdc-col-' + st[ 0 ] + '"><span aria-hidden="true">' + st[ 1 ] + '</span> ' + E( st[ 2 ] ) + '</h3><span class="hdc-chip">' + gs.length + '</span></div>' +
				'<p class="hdc-col-sub">' + E( st[ 3 ] ) + '</p>' +
				( gs.length ? '<ul class="hdc-cards">' + gs.map( card ).join( '' ) + '</ul>' : '<p class="hdc-col-empty">' + E( __( 'Nothing here yet', '100-days-challenge-tracker' ) ) + '</p>' ) + '</section>';
		} ).join( '' );
		return hero + '<div class="hdc-board">' + cols + '</div>';
	}

	function card( g ) {
		const c = S.data.challenge, s = g.stats;
		const dayNow = Math.max( 0, Math.min( c.today_day, c.duration ) );
		return '<li><article class="hdc-card"><div class="hdc-card-top"><span class="hdc-card-ico" aria-hidden="true">' + E( g.icon ) + '</span><div><h4>' + E( g.title ) + '</h4><p class="hdc-card-sub">' + E( freqLabel( g ) + ( g.type === 'boolean' ? '' : ' · ' + targetText( g, g.target ) ) ) + '</p></div></div>' +
			'<p><span class="hdc-chip is-fire">' + ( s.streak ? '🔥 ' + E( streakText( s.streak ) ) : '🌱 ' + E( __( 'Start your streak today', '100-days-challenge-tracker' ) ) ) + '</span></p>' +
			bar( s.pct, g.title, 'is-ok' ) + '<p><b>' + s.pct + '%</b> <span class="hdc-muted">· ' + E( sprintf( __( 'Day %1$s / %2$s', '100-days-challenge-tracker' ), dayNow, c.duration ) ) + '</span></p>' +
			'<ul class="hdc-counts"><li>✅ ' + s.done + '<span class="hdc-sr"> ' + E( __( 'done', '100-days-challenge-tracker' ) ) + '</span></li><li>❌ ' + s.missed + '<span class="hdc-sr"> ' + E( __( 'missed', '100-days-challenge-tracker' ) ) + '</span></li><li>⏳ ' + s.remaining + '<span class="hdc-sr"> ' + E( __( 'to go', '100-days-challenge-tracker' ) ) + '</span></li></ul>' +
			'<button type="button" class="hdc-btn" data-act="open-goal" data-id="' + g.id + '" data-key="open-' + g.id + '">' + E( __( 'Open Challenge', '100-days-challenge-tracker' ) ) + '</button></article></li>';
	}

	/* --------------------------------------------------------------- Today */

	function viewToday() {
		const d = S.data, c = d.challenge;
		if ( c.today_day < 1 ) {
			return empty( '⏳', __( 'Your challenge has not started yet', '100-days-challenge-tracker' ), sprintf( __( 'It starts on %s. Get your goals ready!', '100-days-challenge-tracker' ), fmt( c.start_date, { month: 'long', day: 'numeric', year: 'numeric' } ) ), addGoalBtn( true ) );
		}
		if ( ! d.goals.length ) {
			return empty( '🎯', __( 'No goals yet', '100-days-challenge-tracker' ), __( 'Your 100-day journey starts with one small goal.', '100-days-challenge-tracker' ), addGoalBtn( true, __( '+ Add Your First Goal', '100-days-challenge-tracker' ) ) );
		}
		const day = Math.max( 1, Math.min( S.day || maxDay(), maxDay() ) ), isToday = day === c.today_day, cell = d.grid[ day - 1 ], items = cell.it;
		const hr = new Date().getHours();
		const hello = hr < 12 ? __( 'Good morning, %s! ☀️', '100-days-challenge-tracker' ) : ( hr < 18 ? __( 'Good afternoon, %s! 🌤️', '100-days-challenge-tracker' ) : __( 'Good evening, %s! 🌙', '100-days-challenge-tracker' ) );
		const done = items.filter( ( i ) => i.s === 'done' ).length;

		let head = '<section class="hdc-panel hdc-today-head" aria-labelledby="hdc-t">' + ( isToday ? '<p class="hdc-muted">' + E( sprintf( hello, d.user.name ) ) + '</p>' : '' ) +
			'<h2 id="hdc-t" class="hdc-daynum">' + E( sprintf( __( 'DAY %1$s OF %2$s', '100-days-challenge-tracker' ), day, c.duration ) ) + '</h2><p class="hdc-big">' + E( fmt( cell.date, { month: 'long', day: 'numeric' } ) ) + '</p>' +
			bar( Math.round( day / c.duration * 100 ), __( 'Challenge progress', '100-days-challenge-tracker' ) ) +
			'<p class="hdc-muted">' + E( sprintf( _n( '%d goal today', '%d goals today', items.length, '100-days-challenge-tracker' ), items.length ) ) + '</p>' +
			'<div class="hdc-daynav"><button type="button" class="hdc-btn" data-act="day-step" data-dir="-1" ' + ( day <= 1 ? 'disabled' : '' ) + ' aria-label="' + E( __( 'Day before', '100-days-challenge-tracker' ) ) + '">‹</button>' +
			( isToday ? '' : '<button type="button" class="hdc-btn is-primary" data-act="day-today">' + E( __( 'Back to today', '100-days-challenge-tracker' ) ) + '</button>' ) +
			'<button type="button" class="hdc-btn" data-act="day-step" data-dir="1" ' + ( day >= maxDay() ? 'disabled' : '' ) + ' aria-label="' + E( __( 'Next day', '100-days-challenge-tracker' ) ) + '">›</button></div></section>';

		let notice = '';
		if ( isToday && d.summary.unrecorded > 0 ) {
			const past = d.grid.filter( ( x ) => x.st === 'open' )[ 0 ];
			notice = '<div class="hdc-notice" role="note"><span>⏳ ' + E( sprintf( _n( '%d earlier day has no answer yet.', '%d earlier days have no answer yet.', d.summary.unrecorded, '100-days-challenge-tracker' ), d.summary.unrecorded ) ) + '</span><button type="button" class="hdc-btn hdc-mini" data-act="day-go" data-day="' + past.d + '">' + E( __( 'Fix it', '100-days-challenge-tracker' ) ) + '</button></div>';
		}
		const late = d.goals.filter( ( g ) => g.start_day > day );
		if ( late.length ) {
			notice += '<div class="hdc-notice" role="note"><span>🌱 ' + E( sprintf( _n( '%1$s started on Day %2$d, so it is not on this day.', '%1$s started later, so they are not on this day.', late.length, '100-days-challenge-tracker' ), late.map( ( g ) => g.title ).join( ', ' ), Math.min.apply( null, late.map( ( g ) => g.start_day ) ) ) ) + '</span><span class="hdc-actions"><button type="button" class="hdc-btn hdc-mini is-primary" data-act="backfill" data-day="' + day + '">➕ ' + E( __( 'Add to this day', '100-days-challenge-tracker' ) ) + '</button>' +
				( day > 1 ? '<button type="button" class="hdc-btn hdc-mini" data-act="backfill" data-day="1">' + E( __( 'Add to all days (from Day 1)', '100-days-challenge-tracker' ) ) + '</button>' : '' ) + '</span></div>';
		}
		if ( ! items.length ) {
			return head + notice + empty( '🌴', __( 'A day off!', '100-days-challenge-tracker' ), __( 'No goals are planned for this day.', '100-days-challenge-tracker' ), addGoalBtn( false ) );
		}

		const tiles = items.map( function ( it ) {
			const g = goalById( it.g );
			const label = it.s === 'done' ? '<span class="hdc-chip is-done"><span aria-hidden="true">🟢</span> ✅ ' + E( __( 'Done', '100-days-challenge-tracker' ) ) + '</span>' : ( it.s === 'missed' ? '<span class="hdc-chip is-missed"><span aria-hidden="true">🔴</span> ❌ ' + E( __( 'Missed', '100-days-challenge-tracker' ) ) + '</span>' : '<span class="hdc-chip is-pending">⏳ ' + E( __( 'Not done yet', '100-days-challenge-tracker' ) ) + '</span>' );
			let tgt = '';
			if ( g.type !== 'boolean' ) {
				tgt = ( it.s === 'done' && it.v !== null && it.v !== it.t ) ? sprintf( __( 'You did: %s', '100-days-challenge-tracker' ), num( it.v ) + ' ' + g.unit ) : targetText( g, it.t );
			}
			let amount = '';
			if ( g.type !== 'boolean' ) {
				amount = S.edit === g.id ?
					'<form class="hdc-amount" data-form="amount" data-goal="' + g.id + '"><label class="hdc-sr" for="amt-' + g.id + '">' + E( __( 'How much?', '100-days-challenge-tracker' ) ) + '</label><input class="hdc-input" id="amt-' + g.id + '" type="number" min="0" step="any" value="' + E( num( it.v !== null ? it.v : it.t ) ) + '" data-autofocus><span>' + E( g.unit ) + '</span><button type="submit" class="hdc-btn hdc-mini is-primary">' + E( __( 'Save', '100-days-challenge-tracker' ) ) + '</button></form>' :
					'<button type="button" class="hdc-link" data-act="edit-amount" data-goal="' + g.id + '" data-key="amt-btn-' + g.id + '">✏️ ' + E( __( 'Change amount', '100-days-challenge-tracker' ) ) + '</button>';
			}
			return '<li><article class="hdc-tile is-' + it.s + '"><div class="hdc-tile-ico" aria-hidden="true">' + E( g.icon ) + '</div><h4>' + E( g.title ) + '</h4>' +
				( tgt ? '<p class="hdc-card-sub"><b>' + E( tgt ) + '</b></p>' : '' ) +
				( it.b ? '<p class="hdc-boost">⚠️ ' + E( __( 'Doubled — you missed last time', '100-days-challenge-tracker' ) ) + '</p>' : '' ) + label + detailHtml( g, it, day ) + amount +
				'<div class="hdc-actions"><button type="button" class="hdc-btn hdc-btn-done' + ( it.s === 'done' ? ' is-on' : '' ) + '" aria-pressed="' + ( it.s === 'done' ) + '" data-act="mark" data-goal="' + g.id + '" data-status="done" data-key="done-' + g.id + '">✅ ' + E( __( 'Done', '100-days-challenge-tracker' ) ) + '</button>' +
				'<button type="button" class="hdc-btn hdc-btn-miss' + ( it.s === 'missed' ? ' is-on' : '' ) + '" aria-pressed="' + ( it.s === 'missed' ) + '" data-act="mark" data-goal="' + g.id + '" data-status="missed" data-key="miss-' + g.id + '">❌ ' + E( __( 'Missed', '100-days-challenge-tracker' ) ) + '</button></div></article></li>';
		} ).join( '' );

		const rules = isToday ? d.penalties.filter( ( p ) => p.apply_day <= c.today_day ).map( function ( p ) {
			const g = goalById( p.goal_id );
			return g ? '<div class="hdc-rule" role="group"><span>⚠️ <b>' + E( g.icon + ' ' + g.title ) + '</b> — ' + E( p.text ) + '</span><span class="hdc-actions"><button type="button" class="hdc-btn hdc-mini is-primary" data-act="penalty" data-id="' + p.id + '" data-status="done">✅ ' + E( __( 'I did it', '100-days-challenge-tracker' ) ) + '</button><button type="button" class="hdc-btn hdc-mini" data-act="penalty" data-id="' + p.id + '" data-status="skipped">' + E( __( 'Skip', '100-days-challenge-tracker' ) ) + '</button></span></div>' : '';
		} ).join( '' ) : '';

		const stars = Math.round( done / items.length * 5 );
		const score = done === items.length ?
			'<section class="hdc-panel hdc-complete" role="status"><div class="hdc-wiz-emoji" aria-hidden="true">🎉</div><h3>' + E( __( 'DAY COMPLETE!', '100-days-challenge-tracker' ) ) + '</h3><p>' + E( __( 'You showed up today.', '100-days-challenge-tracker' ) ) + '</p><p><b>' + E( __( 'See you tomorrow! 🔥', '100-days-challenge-tracker' ) ) + '</b></p></section>' :
			'<section class="hdc-panel hdc-score"><h3>' + E( __( "Today's Score", '100-days-challenge-tracker' ) ) + '</h3><p class="hdc-stars" aria-hidden="true">' + '⭐'.repeat( stars ) + '☆'.repeat( 5 - stars ) + '</p><p><b>' + E( sprintf( __( '%1$d / %2$d Completed', '100-days-challenge-tracker' ), done, items.length ) ) + '</b></p></section>';

		return head + notice + '<h3>' + E( isToday ? __( 'How did you do today?', '100-days-challenge-tracker' ) : __( 'How did you do on this day?', '100-days-challenge-tracker' ) ) + '</h3><ul class="hdc-tiles">' + tiles + '</ul>' + rules + score;
	}

	/**
	 * Optional detail (Home workout / Gym, a book name). Visible BEFORE pressing Done so it can be chosen first:
	 * until the goal is Done the choice is kept as a draft and is saved together with Done.
	 */
	function detailHtml( g, it, day ) {
		const dt = g.detail;
		if ( ! dt || dt.type === 'none' ) { return ''; }
		const done = it.s === 'done', val = done ? it.n : ( S.drafts[ day + ':' + g.id ] || '' );
		if ( dt.type === 'choice' ) {
			return '<div class="hdc-detail" role="group" aria-label="' + E( dt.label ) + '"><p class="hdc-card-sub">' + E( dt.label ) + ' <span class="hdc-muted">(' + E( __( 'optional', '100-days-challenge-tracker' ) ) + ')</span></p><div class="hdc-opts" style="justify-content:center">' + dt.options.map( ( o, i ) =>
				'<button type="button" class="hdc-pill' + ( val === o ? ' is-on' : '' ) + '" aria-pressed="' + ( val === o ) + '" data-act="detail" data-goal="' + g.id + '" data-val="' + E( o ) + '" data-key="det-' + g.id + '-' + i + '">' + E( o ) + '</button>' ).join( '' ) + '</div></div>';
		}
		const input = '<label class="hdc-sr" for="det-' + g.id + '">' + E( dt.label ) + '</label><input class="hdc-input" id="det-' + g.id + '" maxlength="120" placeholder="' + E( dt.label + ' (' + __( 'optional', '100-days-challenge-tracker' ) + ')' ) + '" value="' + E( val ) + '" data-draft="' + g.id + '">';
		return done ?
			'<form class="hdc-amount hdc-detail" data-form="detail" data-goal="' + g.id + '">' + input + '<button type="submit" class="hdc-btn hdc-mini is-primary">' + E( __( 'Save', '100-days-challenge-tracker' ) ) + '</button></form>' :
			'<div class="hdc-amount hdc-detail">' + input + '</div>';
	}

	/* ------------------------------------------------------------ Goals */

	function viewGoals() {
		const gs = S.data.goals;
		if ( ! gs.length ) {
			return empty( '🎯', __( 'No goals yet', '100-days-challenge-tracker' ), __( 'Your 100-day journey starts with one small goal.', '100-days-challenge-tracker' ), addGoalBtn( true, __( '+ Add Your First Goal', '100-days-challenge-tracker' ) ) );
		}
		return '<div class="hdc-hero-top"><h2 id="hdc-t">🎯 ' + E( __( 'My Goals', '100-days-challenge-tracker' ) ) + '</h2>' + addGoalBtn( true ) + '</div><p class="hdc-muted">' + E( __( 'Drag a goal by its handle, or use the arrows, to change the order.', '100-days-challenge-tracker' ) ) + '</p>' +
			'<ul class="hdc-list" id="hdc-sort">' + gs.map( function ( g, i ) {
				return '<li class="hdc-row-goal" data-id="' + g.id + '"><span class="hdc-handle" aria-hidden="true">⠿</span><span class="hdc-card-ico" aria-hidden="true">' + E( g.icon ) + '</span><div class="hdc-grow"><h4>' + E( g.title ) + '</h4><p class="hdc-card-sub">' + E( freqLabel( g ) + ( g.type === 'boolean' ? '' : ' · ' + targetText( g, g.target ) ) ) + '</p></div>' +
					'<button type="button" class="hdc-btn hdc-mini" data-act="move" data-id="' + g.id + '" data-dir="-1" ' + ( i === 0 ? 'disabled' : '' ) + ' aria-label="' + E( sprintf( __( 'Move %s up', '100-days-challenge-tracker' ), g.title ) ) + '" data-key="up-' + g.id + '">↑</button>' +
					'<button type="button" class="hdc-btn hdc-mini" data-act="move" data-id="' + g.id + '" data-dir="1" ' + ( i === gs.length - 1 ? 'disabled' : '' ) + ' aria-label="' + E( sprintf( __( 'Move %s down', '100-days-challenge-tracker' ), g.title ) ) + '" data-key="down-' + g.id + '">↓</button>' +
					'<button type="button" class="hdc-btn hdc-mini" data-act="open-goal" data-id="' + g.id + '">' + E( __( 'Open', '100-days-challenge-tracker' ) ) + '</button>' +
					'<button type="button" class="hdc-btn hdc-mini" data-act="edit-goal" data-id="' + g.id + '">✏️ ' + E( __( 'Edit', '100-days-challenge-tracker' ) ) + '</button></li>';
			} ).join( '' ) + '</ul>';
	}

	function viewGoal() {
		const g = goalById( S.goalId );
		if ( ! g ) { S.view = 'goals'; return viewGoals(); }
		const s = g.stats;
		return '<button type="button" class="hdc-link" data-act="go" data-view="goals">← ' + E( __( 'My Goals', '100-days-challenge-tracker' ) ) + '</button>' +
			'<section class="hdc-panel hdc-hero"><div class="hdc-hero-top"><div><h2 id="hdc-t">' + E( g.icon + ' ' + g.title ) + '</h2><p class="hdc-card-sub">' + E( freqLabel( g ) + ( g.type === 'boolean' ? '' : ' · ' + targetText( g, g.target ) ) ) + '</p></div><span class="hdc-chip is-fire">🔥 ' + E( streakText( s.streak ) ) + '</span></div>' +
			bar( s.pct, g.title, 'is-ok' ) + '<ul class="hdc-counts"><li>✅ ' + s.done + ' ' + E( __( 'done', '100-days-challenge-tracker' ) ) + '</li><li>❌ ' + s.missed + ' ' + E( __( 'missed', '100-days-challenge-tracker' ) ) + '</li><li>⏳ ' + s.remaining + ' ' + E( __( 'to go', '100-days-challenge-tracker' ) ) + '</li><li>📊 ' + s.rate + '%</li></ul>' +
			'<div class="hdc-actions"><button type="button" class="hdc-btn is-primary" data-act="go" data-view="today">☀️ ' + E( __( 'Today', '100-days-challenge-tracker' ) ) + '</button><button type="button" class="hdc-btn" data-act="edit-goal" data-id="' + g.id + '">✏️ ' + E( __( 'Edit', '100-days-challenge-tracker' ) ) + '</button></div></section>' +
			'<section class="hdc-panel"><h3>' + E( __( 'Your days', '100-days-challenge-tracker' ) ) + '</h3><div style="margin-top:14px">' + gridHtml( g.id ) + legend() + '</div></section>';
	}

	/* ---------------------------------------------------- Grid & Progress */

	const CELL = { done: '✓', missed: '✕', partial: '◐', open: '⏳', today: '★', future: '', rest: '–' };
	function cellLabels() {
		return { done: __( 'Done', '100-days-challenge-tracker' ), missed: __( 'Missed', '100-days-challenge-tracker' ), partial: __( 'Some goals done', '100-days-challenge-tracker' ), open: __( 'Not recorded', '100-days-challenge-tracker' ), today: __( 'Today — not done yet', '100-days-challenge-tracker' ), future: __( 'Coming up', '100-days-challenge-tracker' ), rest: __( 'No goals', '100-days-challenge-tracker' ) };
	}

	function cellStatus( c, gid ) {
		if ( ! gid ) { return c.st; }
		if ( c.st === 'future' ) { return 'future'; }
		const it = c.it.filter( ( x ) => x.g === gid )[ 0 ];
		if ( ! it ) { return 'rest'; }
		return it.s === 'done' ? 'done' : ( it.s === 'missed' ? 'missed' : ( c.d === S.data.challenge.today_day ? 'today' : 'open' ) );
	}

	function gridHtml( gid ) {
		const L = cellLabels(), startDay = Math.max( 1, Math.min( S.data.challenge.today_day, S.data.challenge.duration ) );
		return '<ol class="hdc-grid" aria-label="' + E( __( 'Your days', '100-days-challenge-tracker' ) ) + '">' + S.data.grid.map( function ( c ) {
			const st = cellStatus( c, gid );
			const lab = sprintf( __( 'Day %1$s, %2$s: %3$s', '100-days-challenge-tracker' ), c.d, fmt( c.date, { month: 'long', day: 'numeric' } ), L[ st ] );
			return '<li><button type="button" class="hdc-cell is-' + st + '" data-act="day-open" data-day="' + c.d + '"' + ( gid ? ' data-goal="' + gid + '"' : '' ) + ' tabindex="' + ( c.d === startDay ? 0 : -1 ) + '" aria-haspopup="dialog" aria-expanded="false" aria-label="' + E( lab ) + '"><span>' + pad( c.d ) + '</span><span class="hdc-cell-sym" aria-hidden="true">' + CELL[ st ] + '</span></button></li>';
		} ).join( '' ) + '</ol>';
	}

	function legend() {
		return '<p class="hdc-legend-row"><span>🟢 ✓ ' + E( __( 'Done', '100-days-challenge-tracker' ) ) + '</span><span>🔴 ✕ ' + E( __( 'Missed', '100-days-challenge-tracker' ) ) + '</span><span>🟡 ◐ ' + E( __( 'Some done', '100-days-challenge-tracker' ) ) + '</span><span>⚪ ' + E( __( 'Coming up', '100-days-challenge-tracker' ) ) + '</span><span>⏳ ' + E( __( 'Not recorded', '100-days-challenge-tracker' ) ) + '</span></p>';
	}

	function viewProgress() {
		const d = S.data, c = d.challenge, s = d.summary;
		const pct = Math.round( s.done_days / c.duration * 100 );
		const firstTime = s.check_ins === 0;
		const stats = '<section class="hdc-panel hdc-stack" aria-labelledby="hdc-t"><h2 id="hdc-t">🏆 ' + E( sprintf( _n( '%d Day Challenge', '%d Day Challenge', c.duration, '100-days-challenge-tracker' ), c.duration ) ) + '</h2>' + bar( pct, __( 'Days completed', '100-days-challenge-tracker' ), 'is-ok' ) +
			'<p><b>' + E( sprintf( __( '%1$d / %2$d Days', '100-days-challenge-tracker' ), s.done_days, c.duration ) ) + '</b> <span class="hdc-muted">' + E( __( 'with every goal done', '100-days-challenge-tracker' ) ) + '</span></p>' +
			'<div class="hdc-stats"><div class="hdc-stat"><span class="hdc-muted">' + E( __( 'Current Streak', '100-days-challenge-tracker' ) ) + '</span><b>🔥 ' + E( sprintf( _n( '%d Day', '%d Days', s.streak, '100-days-challenge-tracker' ), s.streak ) ) + '</b></div>' +
			'<div class="hdc-stat"><span class="hdc-muted">' + E( __( 'Best Streak', '100-days-challenge-tracker' ) ) + '</span><b>🏅 ' + E( sprintf( _n( '%d Day', '%d Days', s.best, '100-days-challenge-tracker' ), s.best ) ) + '</b></div>' +
			'<div class="hdc-stat"><span class="hdc-muted">' + E( __( 'Completion Rate', '100-days-challenge-tracker' ) ) + '</span><b>📊 ' + s.rate + '%</b></div>' +
			'<div class="hdc-stat"><span class="hdc-muted">' + E( __( 'Days left', '100-days-challenge-tracker' ) ) + '</span><b>⏳ ' + Math.max( 0, c.duration - Math.max( 0, c.today_day ) ) + '</b></div></div>' +
			'<p class="hdc-muted">' + E( __( 'A day counts when every goal is ✅ Done.', '100-days-challenge-tracker' ) ) + '</p></section>';
		const first = firstTime ? '<section class="hdc-panel hdc-empty"><div class="hdc-wiz-emoji" aria-hidden="true">🌱</div><h3>' + E( __( 'Your journey starts today.', '100-days-challenge-tracker' ) ) + '</h3><p class="hdc-muted">' + E( __( 'Complete your first goal and your progress will appear here.', '100-days-challenge-tracker' ) ) + '</p><button type="button" class="hdc-btn is-primary is-big" data-act="go" data-view="today">☀️ ' + E( __( 'Go to Today', '100-days-challenge-tracker' ) ) + '</button></section>' : '';
		const rates = d.goals.length ? '<section class="hdc-panel"><h3>' + E( __( 'Your goals', '100-days-challenge-tracker' ) ) + '</h3>' + d.goals.map( function ( g ) {
			return '<div class="hdc-rate"><span>' + E( g.icon + ' ' + g.title ) + '</span>' + bar( g.stats.rate, g.title, 'is-ok' ) + '<b>' + g.stats.rate + '%</b></div>';
		} ).join( '' ) + '</section>' : '';
		const grid = '<section class="hdc-panel"><h3>' + E( sprintf( __( 'YOUR %d DAYS', '100-days-challenge-tracker' ), c.duration ) ) + '</h3><div style="margin-top:14px">' + gridHtml() + legend() + '</div></section>';
		const journey = '<section class="hdc-panel" id="hdc-journey"><h3>' + E( __( 'Your journey', '100-days-challenge-tracker' ) ) + '</h3><ol class="hdc-journey" style="margin-top:18px">' + d.journey.map( function ( j ) {
			return '<li class="hdc-j' + ( j.reached ? ' is-on' : '' ) + '"><b>' + E( sprintf( __( 'DAY %d', '100-days-challenge-tracker' ), j.day ) ) + ' · ' + E( fmt( j.date, { month: 'short', day: 'numeric' } ) ) + ' · ' + E( j.reached ? __( '✓ Reached', '100-days-challenge-tracker' ) : __( 'Coming up', '100-days-challenge-tracker' ) ) + '</b>' + E( j.icon + ' ' + j.title ) + '</li>';
		} ).join( '' ) + '</ol></section>';
		return stats + first + rates + grid + journey;
	}

	function viewAchievements() {
		const list = S.data.achievements, n = list.filter( ( a ) => a.earned ).length;
		return '<div class="hdc-hero-top"><h2 id="hdc-t">🏆 ' + E( __( 'Achievements', '100-days-challenge-tracker' ) ) + '</h2><span class="hdc-chip is-gold">' + E( sprintf( __( '%1$d of %2$d earned', '100-days-challenge-tracker' ), n, list.length ) ) + '</span></div><ul class="hdc-badges">' + list.map( function ( a ) {
			return '<li class="hdc-panel hdc-badge' + ( a.earned ? ' is-on' : '' ) + '"><span class="hdc-card-ico" aria-hidden="true">' + a.icon + '</span><h4>' + E( a.title ) + '</h4><p class="hdc-card-sub">' + E( a.text ) + '</p><span class="hdc-chip ' + ( a.earned ? 'is-gold' : '' ) + '">' + E( a.earned ? __( '🏆 Earned', '100-days-challenge-tracker' ) : __( '🔒 Locked', '100-days-challenge-tracker' ) ) + '</span></li>';
		} ).join( '' ) + '</ul>';
	}

	/* ------------------------------------------------------------ Settings */

	function viewSettings() {
		const d = S.data, c = d.challenge, p = d.prefs;
		const radio = ( name, val, label, cur ) => '<label class="hdc-opt"><input type="radio" name="' + name + '" value="' + val + '" data-pref="' + name + '"' + ( cur === val ? ' checked' : '' ) + '><span>' + E( label ) + '</span></label>';
		const sw = ( key, label ) => '<label class="hdc-switch"><input type="checkbox" data-pref="' + key + '"' + ( p[ key ] ? ' checked' : '' ) + '> ' + E( label ) + '</label>';
		let hours = '';
		for ( let h = 0; h < 24; h++ ) { hours += '<option value="' + h + '"' + ( p.remind_hour === h ? ' selected' : '' ) + '>' + pad( h ) + ':00</option>'; }
		let log = '';
		if ( CFG.isAdmin ) {
			log = '<h4 style="margin-top:18px">' + E( __( 'Error log (for administrators)', '100-days-challenge-tracker' ) ) + '</h4><p class="hdc-actions"><button type="button" class="hdc-btn hdc-mini" data-act="log-show">' + E( __( 'Show log', '100-days-challenge-tracker' ) ) + '</button><button type="button" class="hdc-btn hdc-mini" data-act="log-clear">' + E( __( 'Clear log', '100-days-challenge-tracker' ) ) + '</button></p>' +
				( S.log ? '<pre class="hdc-log">' + ( S.log.length ? E( S.log.map( ( l ) => l.t + '  ' + l.m + '  ' + l.c ).join( '\n' ) ) : E( __( 'The log is empty.', '100-days-challenge-tracker' ) ) ) + '</pre>' : '' ) +
				'<label class="hdc-switch"><input type="checkbox" data-pref="remove_data"' + ( d.admin && d.admin.remove_data ? ' checked' : '' ) + '> ' + E( __( 'Delete all plugin data when the plugin is deleted', '100-days-challenge-tracker' ) ) + '</label>';
		}
		const jump = ( id, label ) => '<button type="button" class="hdc-chip" style="border:0;cursor:pointer;font-family:inherit" data-act="jump" data-target="' + id + '">' + E( label ) + '</button>';
		return '<h2 id="hdc-t">⚙️ ' + E( __( 'Settings', '100-days-challenge-tracker' ) ) + '</h2><p class="hdc-opts" aria-label="' + E( __( 'Jump to', '100-days-challenge-tracker' ) ) + '">' + jump( 'hdc-set-general', __( 'General', '100-days-challenge-tracker' ) ) + jump( 'hdc-set-look', __( 'Appearance', '100-days-challenge-tracker' ) ) + jump( 'hdc-set-notify', __( 'Notifications', '100-days-challenge-tracker' ) ) + jump( 'hdc-pub-h', '🌐 ' + __( 'Show on my website', '100-days-challenge-tracker' ) ) + '</p>' +
			'<section class="hdc-panel"><h3 id="hdc-set-general">' + E( __( 'General', '100-days-challenge-tracker' ) ) + '</h3><form data-form="general" novalidate><label class="hdc-label" for="s-title">' + E( __( 'Challenge name', '100-days-challenge-tracker' ) ) + '</label><input class="hdc-input" id="s-title" maxlength="80" value="' + E( c.title ) + '">' +
			'<label class="hdc-label" for="s-start">' + E( __( 'Start date', '100-days-challenge-tracker' ) ) + '</label><input class="hdc-input" id="s-start" type="date" value="' + E( c.start_date ) + '">' +
			'<label class="hdc-label" for="s-dur">' + E( __( 'Duration (days)', '100-days-challenge-tracker' ) ) + '</label><input class="hdc-input" id="s-dur" type="number" min="7" max="365" value="' + c.duration + '">' +
			'<p class="hdc-err" id="s-err" role="alert" hidden></p><div class="hdc-actions" style="margin-top:20px"><button type="submit" class="hdc-btn is-primary">' + E( __( 'Save changes', '100-days-challenge-tracker' ) ) + '</button></div></form></section>' +
			'<section class="hdc-panel"><h3 id="hdc-set-look">' + E( __( 'Appearance', '100-days-challenge-tracker' ) ) + '</h3><fieldset><legend class="hdc-legend">' + E( __( 'Look', '100-days-challenge-tracker' ) ) + '</legend><div class="hdc-opts">' + radio( 'theme', 'light', '☀️ ' + __( 'Light', '100-days-challenge-tracker' ), p.theme ) + radio( 'theme', 'dark', '🌙 ' + __( 'Dark', '100-days-challenge-tracker' ), p.theme ) + '</div></fieldset>' +
			'<fieldset><legend class="hdc-legend">' + E( __( 'Spacing', '100-days-challenge-tracker' ) ) + '</legend><div class="hdc-opts">' + radio( 'density', 'comfortable', __( 'Comfortable', '100-days-challenge-tracker' ), p.density ) + radio( 'density', 'compact', __( 'Compact', '100-days-challenge-tracker' ), p.density ) + '</div></fieldset></section>' +
			'<section class="hdc-panel"><h3 id="hdc-set-notify">' + E( __( 'Notifications', '100-days-challenge-tracker' ) ) + '</h3>' + sw( 'remind_daily', __( 'Send me a daily reminder by e-mail', '100-days-challenge-tracker' ) ) +
			'<label class="hdc-label" for="s-hour">' + E( __( 'Reminder time', '100-days-challenge-tracker' ) ) + '</label><select class="hdc-select" id="s-hour" data-pref="remind_hour">' + hours + '</select>' +
			sw( 'remind_streak', __( 'Remind me to keep my streak alive', '100-days-challenge-tracker' ) ) + sw( 'milestones', __( 'Celebrate milestones', '100-days-challenge-tracker' ) ) + '</section>' +
			publicSection() +
			'<details class="hdc-adv"' + ( S.advOpen ? ' open' : '' ) + '><summary>' + E( __( 'Advanced', '100-days-challenge-tracker' ) ) + '</summary><section class="hdc-panel">' + log +
			'<div class="hdc-danger"><h4>' + E( __( 'Delete this challenge', '100-days-challenge-tracker' ) ) + '</h4><p class="hdc-muted">' + E( __( 'This removes all your goals and your progress history.', '100-days-challenge-tracker' ) ) + '</p><p style="margin-top:12px"><button type="button" class="hdc-btn is-danger" data-act="delete-challenge-ask">' + E( __( 'Delete Challenge', '100-days-challenge-tracker' ) ) + '</button></p></div></section></details>';
	}


	/* ------------------------------------------------ Show on my website */

	function loadPub() {
		if ( S.pubLoading ) { return; }
		S.pubLoading = true;
		S.pubErr = false;
		api( '/public' ).then( function ( p ) {
			S.pub = p; S.pubLoading = false;
			if ( S.view === 'settings' ) { render(); }
		} ).catch( function () {
			S.pubLoading = false; S.pubErr = true;
			if ( S.view === 'settings' ) { render(); }
		} );
	}

	function publicSection() {
		const head = '<section class="hdc-panel" aria-labelledby="hdc-pub-h"><h3 id="hdc-pub-h">🌐 ' + E( __( 'Show on my website', '100-days-challenge-tracker' ) ) + '</h3>';
		if ( S.pubErr ) {
			return head + '<p class="hdc-muted">😕 ' + E( __( 'Something went wrong. Please try again.', '100-days-challenge-tracker' ) ) + '</p><button type="button" class="hdc-btn hdc-mini" data-act="pub-retry">' + E( __( 'Try again', '100-days-challenge-tracker' ) ) + '</button></section>';
		}
		if ( ! S.pub ) {
			loadPub();
			return head + '<p class="hdc-muted">' + E( __( 'Loading…', '100-days-challenge-tracker' ) ) + '</p></section>';
		}
		const P = S.pub, v = P.settings;
		const radio = ( name, val, label, cur ) => '<label class="hdc-opt"><input type="radio" name="' + name + '" value="' + val + '"' + ( cur === val ? ' checked' : '' ) + '><span>' + E( label ) + '</span></label>';
		const secs = [
			[ 'today', __( "Today's progress", '100-days-challenge-tracker' ) ], [ 'stats', __( 'Best streak and completion rate', '100-days-challenge-tracker' ) ], [ 'goals', __( 'Goals and how each is going', '100-days-challenge-tracker' ) ],
			[ 'penalties', __( 'Penalties and consequences', '100-days-challenge-tracker' ) ], [ 'grid', __( 'The 100-day grid', '100-days-challenge-tracker' ) ], [ 'journey', __( 'Journey timeline', '100-days-challenge-tracker' ) ],
		];
		return head + '<p class="hdc-muted">' + E( __( 'Let visitors follow your challenge. Nothing is shared until you turn this on.', '100-days-challenge-tracker' ) ) + '</p>' +
			'<form data-form="public" novalidate><label class="hdc-switch"><input type="checkbox" id="p-enabled"' + ( v.enabled ? ' checked' : '' ) + '> ' + E( __( 'Show my challenge on my website', '100-days-challenge-tracker' ) ) + '</label>' +
			'<div id="p-body"' + ( v.enabled ? '' : ' hidden' ) + '>' +
			'<fieldset><legend class="hdc-legend">' + E( __( 'How do you want to show it?', '100-days-challenge-tracker' ) ) + '</legend><div class="hdc-opts">' + radio( 'p-mode', 'page', '📄 ' + __( 'On a page I choose', '100-days-challenge-tracker' ), v.mode ) + radio( 'p-mode', 'shortcode', '🔖 ' + __( 'With a shortcode', '100-days-challenge-tracker' ), v.mode ) + '</div></fieldset>' +
			'<div id="p-page-box"' + ( v.mode === 'page' ? '' : ' hidden' ) + '><label class="hdc-label" for="p-page">' + E( __( 'Which page?', '100-days-challenge-tracker' ) ) + '</label><select class="hdc-select" id="p-page"><option value="0">' + E( __( '— Choose a page —', '100-days-challenge-tracker' ) ) + '</option>' +
			P.pages.map( ( pg ) => '<option value="' + pg.id + '"' + ( pg.id === v.page_id ? ' selected' : '' ) + '>' + E( pg.title ) + '</option>' ).join( '' ) + '</select>' +
			'<label class="hdc-label" for="p-pos">' + E( __( 'Where on the page?', '100-days-challenge-tracker' ) ) + '</label><select class="hdc-select" id="p-pos">' +
			[ [ 'after', __( 'Below the page content', '100-days-challenge-tracker' ) ], [ 'before', __( 'Above the page content', '100-days-challenge-tracker' ) ], [ 'replace', __( 'Instead of the page content', '100-days-challenge-tracker' ) ] ].map( ( o ) => '<option value="' + o[ 0 ] + '"' + ( v.position === o[ 0 ] ? ' selected' : '' ) + '>' + E( o[ 1 ] ) + '</option>' ).join( '' ) + '</select>' +
			'<p class="hdc-card-sub" style="margin-top:8px"><a href="' + E( P.new_page_url ) + '" target="_blank" rel="noopener">' + E( __( 'Need a new page? Create one', '100-days-challenge-tracker' ) ) + '</a>' + ( P.page_url && v.enabled ? ' · <a href="' + E( P.page_url ) + '" target="_blank" rel="noopener">' + E( __( 'View the page', '100-days-challenge-tracker' ) ) + '</a>' : '' ) + '</p></div>' +
			'<div id="p-sc-box"' + ( v.mode === 'shortcode' ? '' : ' hidden' ) + '><label class="hdc-label" for="p-sc">' + E( __( 'Copy this shortcode and paste it into any page or post:', '100-days-challenge-tracker' ) ) + '</label><div class="hdc-row"><input class="hdc-input" id="p-sc" readonly value="' + E( P.shortcode ) + '"><button type="button" class="hdc-btn" data-act="copy-sc" style="flex:0 0 auto">📋 ' + E( __( 'Copy', '100-days-challenge-tracker' ) ) + '</button></div>' +
			'<p class="hdc-card-sub" style="margin-top:8px">' + E( __( 'Optional: show only some parts, e.g.', '100-days-challenge-tracker' ) ) + ' <code>[hundred_days_challenge sections="goals,grid"]</code></p></div>' +
			'<fieldset><legend class="hdc-legend">' + E( __( 'What should visitors see?', '100-days-challenge-tracker' ) ) + '</legend><p class="hdc-card-sub" style="margin-bottom:8px">' + E( __( 'Your challenge name, the day and your streak are always shown. Penalties need Goals, and are hidden when "Hide missed days" is on.', '100-days-challenge-tracker' ) ) + '</p>' +
			secs.map( ( x ) => '<label class="hdc-switch"><input type="checkbox" name="p-sec" value="' + x[ 0 ] + '"' + ( v.sections.indexOf( x[ 0 ] ) > -1 ? ' checked' : '' ) + '> ' + E( x[ 1 ] ) + '</label>' ).join( '' ) + '</fieldset>' +
			'<label class="hdc-switch"><input type="checkbox" id="p-details"' + ( v.show_details ? ' checked' : '' ) + '> ' + E( __( 'Show details like Gym or the book name', '100-days-challenge-tracker' ) ) + '</label>' +
			'<label class="hdc-switch"><input type="checkbox" id="p-hide"' + ( v.hide_missed ? ' checked' : '' ) + '> ' + E( __( 'Hide missed days (only show wins)', '100-days-challenge-tracker' ) ) + '</label>' +
			'<fieldset><legend class="hdc-legend">📣 ' + E( __( 'Share buttons', '100-days-challenge-tracker' ) ) + '</legend><label class="hdc-switch"><input type="checkbox" id="p-share"' + ( v.share_enabled ? ' checked' : '' ) + '> ' + E( __( 'Let visitors share my progress (shown under the grid)', '100-days-challenge-tracker' ) ) + '</label>' +
			'<div id="p-share-box"' + ( v.share_enabled ? '' : ' hidden' ) + '><p class="hdc-card-sub" style="margin:6px 0">' + E( __( 'Which buttons?', '100-days-challenge-tracker' ) ) + '</p><div class="hdc-opts">' +
			Object.keys( P.networks ).map( ( k ) => '<label class="hdc-opt"><input type="checkbox" name="p-net" value="' + k + '"' + ( v.share_networks.indexOf( k ) > -1 ? ' checked' : '' ) + '><span>' + E( P.networks[ k ] ) + '</span></label>' ).join( '' ) + '</div>' +
			'<label class="hdc-label" for="p-tags">' + E( __( 'Hashtags (optional)', '100-days-challenge-tracker' ) ) + '</label><input class="hdc-input" id="p-tags" maxlength="80" placeholder="#100DaysChallenge #habits" value="' + E( v.share_tags ) + '">' +
			'<p class="hdc-card-sub" style="margin-top:8px">' + E( __( 'The message is written for you: challenge name, day, % complete and streak. Facebook and LinkedIn show a preview card from your page; they refresh it only now and then.', '100-days-challenge-tracker' ) ) + '</p></div></fieldset>' +
			'<fieldset><legend class="hdc-legend">' + E( __( 'Who can see it?', '100-days-challenge-tracker' ) ) + '</legend><div class="hdc-opts">' + radio( 'p-vis', 'everyone', '🌍 ' + __( 'Everyone', '100-days-challenge-tracker' ), v.visibility ) + radio( 'p-vis', 'logged_in', '🔒 ' + __( 'Only logged-in users', '100-days-challenge-tracker' ), v.visibility ) + '</div></fieldset></div>' +
			'<div class="hdc-actions" style="margin-top:20px"><button type="submit" class="hdc-btn is-primary">' + E( __( 'Save changes', '100-days-challenge-tracker' ) ) + '</button></div></form></section>';
	}

	function syncPubForm() {
		const sh = document.getElementById( 'p-share' ), box = document.getElementById( 'p-share-box' );
		if ( sh && box ) { box.hidden = ! sh.checked; }
		const g = ( id ) => document.getElementById( id ), mode = document.querySelector( 'input[name="p-mode"]:checked' );
		g( 'p-body' ).hidden = ! g( 'p-enabled' ).checked;
		g( 'p-page-box' ).hidden = ! mode || mode.value !== 'page';
		g( 'p-sc-box' ).hidden = ! mode || mode.value !== 'shortcode';
	}

	function savePub() {
		const g = ( id ) => document.getElementById( id ), val = ( n ) => { const el = document.querySelector( 'input[name="' + n + '"]:checked' ); return el ? el.value : ''; };
		const body = {
			enabled: g( 'p-enabled' ).checked, mode: val( 'p-mode' ) || 'page', page_id: +g( 'p-page' ).value, position: g( 'p-pos' ).value,
			sections: Array.prototype.map.call( document.querySelectorAll( 'input[name="p-sec"]:checked' ), ( x ) => x.value ),
			hide_missed: g( 'p-hide' ).checked, visibility: val( 'p-vis' ) || 'everyone',
			details: g( 'p-details' ).checked, share: g( 'p-share' ).checked, tags: g( 'p-tags' ).value,
			networks: Array.prototype.map.call( document.querySelectorAll( 'input[name="p-net"]:checked' ), ( x ) => x.value ),
		};
		api( '/public', body ).then( function ( p ) { S.pub = p; render(); toast( '✅ ' + __( 'Saved', '100-days-challenge-tracker' ) ); } ).catch( fail );
	}

	/* -------------------------------------------------------------- Wizard */

	const FOCUS = [
		[ 'faith', '🕌', __( 'Faith', '100-days-challenge-tracker' ), __( 'Pray Fajr on time', '100-days-challenge-tracker' ) ], [ 'fitness', '💪', __( 'Fitness', '100-days-challenge-tracker' ), __( 'Exercise 30 minutes', '100-days-challenge-tracker' ) ],
		[ 'reading', '📚', __( 'Reading', '100-days-challenge-tracker' ), __( 'Read 15 minutes', '100-days-challenge-tracker' ) ], [ 'learning', '💻', __( 'Learning', '100-days-challenge-tracker' ), __( 'Learn something new', '100-days-challenge-tracker' ) ],
		[ 'career', '💼', __( 'Career', '100-days-challenge-tracker' ), __( 'Work on my career goal', '100-days-challenge-tracker' ) ], [ 'content', '🎥', __( 'Content', '100-days-challenge-tracker' ), __( 'Create one piece of content', '100-days-challenge-tracker' ) ],
		[ 'mindset', '🧠', __( 'Mindset', '100-days-challenge-tracker' ), __( 'Write in my journal', '100-days-challenge-tracker' ) ], [ 'other', '✏️', __( 'Other', '100-days-challenge-tracker' ), __( 'Do something good for myself', '100-days-challenge-tracker' ) ],
	];
	const GOAL_ICON = { faith: '🕌', fitness: '🏃', reading: '📖', learning: '💻', career: '💼', content: '🎥', mindset: '🧠', other: '🎯' };

	function ymdLocal( d ) { return d.getFullYear() + '-' + pad( d.getMonth() + 1 ) + '-' + pad( d.getDate() ); }

	function wizard() {
		const w = S.wiz;
		if ( ! w.title ) { w.title = ( ( S.data.user.name || 'ME' ).toUpperCase().replace( /\s+/g, '_' ) ) + '_' + new Date().getFullYear(); }
		if ( ! w.date ) { w.date = ymdLocal( new Date() ); }
		const dots = '<div class="hdc-dots" role="img" aria-label="' + E( sprintf( __( 'Step %1$d of %2$d', '100-days-challenge-tracker' ), w.step + 1, 5 ) ) + '">' + [ 0, 1, 2, 3, 4 ].map( ( i ) => '<i class="' + ( i === w.step ? 'is-on' : '' ) + '"></i>' ).join( '' ) + '</div>';
		const back = w.step > 0 ? '<button type="button" class="hdc-link" data-act="wiz-back">← ' + E( __( 'Back', '100-days-challenge-tracker' ) ) + '</button>' : '';
		const next = ( label, act ) => '<button type="button" class="hdc-btn is-primary is-big" data-act="' + ( act || 'wiz-next' ) + '">' + E( label ) + '</button>';
		const err = '<p class="hdc-err" id="hdc-wiz-err" role="alert" hidden></p>';
		let body = '';
		if ( w.step === 0 ) {
			body = '<div class="hdc-wiz-emoji" aria-hidden="true">🎯</div><h2 tabindex="-1" data-autofocus>' + E( __( 'Welcome to Your 100 Days Challenge!', '100-days-challenge-tracker' ) ) + '</h2><p class="hdc-muted">' + E( __( "Let's build your challenge in 3 easy steps.", '100-days-challenge-tracker' ) ) + '</p>' + next( __( "Let's Start →", '100-days-challenge-tracker' ) );
		} else if ( w.step === 1 ) {
			body = '<h2><label for="w-title">' + E( __( 'What is your challenge called?', '100-days-challenge-tracker' ) ) + '</label></h2><input class="hdc-input" id="w-title" maxlength="80" data-bind="title" data-autofocus value="' + E( w.title ) + '">' + err + next( __( 'Continue →', '100-days-challenge-tracker' ) );
		} else if ( w.step === 2 ) {
			body = '<h2><label for="w-date">' + E( __( 'When does your challenge start?', '100-days-challenge-tracker' ) ) + '</label></h2><input class="hdc-input" id="w-date" type="date" data-bind="date" data-autofocus value="' + E( w.date ) + '">' + err + next( __( 'Continue →', '100-days-challenge-tracker' ) );
		} else if ( w.step === 3 ) {
			body = '<h2 id="w-h">' + E( __( 'What do you want to improve?', '100-days-challenge-tracker' ) ) + '</h2><p class="hdc-muted">' + E( __( 'Choose one or more:', '100-days-challenge-tracker' ) ) + '</p><fieldset aria-labelledby="w-h"><div class="hdc-opts">' + FOCUS.map( ( f, i ) =>
				'<label class="hdc-opt"><input type="checkbox" data-focus="' + f[ 0 ] + '"' + ( w.focus.indexOf( f[ 0 ] ) > -1 ? ' checked' : '' ) + ( i === 0 ? ' data-autofocus' : '' ) + '><span>' + f[ 1 ] + ' ' + E( f[ 2 ] ) + '</span></label>' ).join( '' ) + '</div></fieldset>' + next( __( 'Continue →', '100-days-challenge-tracker' ) );
		} else {
			const f = FOCUS.filter( ( x ) => x[ 0 ] === w.focus[ 0 ] )[ 0 ] || FOCUS[ 1 ];
			if ( ! w.goal ) { w.goal = f[ 3 ]; w.icon = GOAL_ICON[ f[ 0 ] ]; }
			body = '<div class="hdc-wiz-emoji" aria-hidden="true">🎉</div><h2>' + E( __( 'Great!', '100-days-challenge-tracker' ) ) + '</h2><p><label for="w-goal">' + E( __( "Let's add your first goal. What do you want to do every day?", '100-days-challenge-tracker' ) ) + '</label></p><input class="hdc-input" id="w-goal" maxlength="80" data-bind="goal" data-autofocus value="' + E( w.goal ) + '">' + err + next( w.busy ? __( 'Creating…', '100-days-challenge-tracker' ) : __( 'Create Goal', '100-days-challenge-tracker' ), 'wiz-finish' );
		}
		return '<div class="hdc-wiz">' + dots + body + back + '</div>';
	}

	/* ---------------------------------------------------------- Modal layer */

	function openModal( html, cls ) {
		S.lastFocus = document.activeElement;
		layer.innerHTML = '<div class="hdc-overlay" data-act="overlay"><div class="hdc-modal ' + ( cls || '' ) + '" role="dialog" aria-modal="true" aria-labelledby="hdc-mt" tabindex="-1">' + html + '</div></div>';
		document.body.classList.add( 'hdc-modal-open' );
		const m = layer.querySelector( '.hdc-modal' );
		( m.querySelector( '[data-first]' ) || m.querySelector( 'input:not([type=hidden]),button,select' ) || m ).focus();
	}

	function closeModal() {
		if ( ! layer.firstChild ) { return; }
		layer.innerHTML = '';
		document.body.classList.remove( 'hdc-modal-open' );
		const cb = S.onClose;
		S.onClose = null;
		if ( cb ) { cb(); }
		if ( S.lastFocus && document.contains( S.lastFocus ) ) { S.lastFocus.focus( { preventScroll: true } ); }
	}

	function confirmModal( title, text, label, act, id ) {
		openModal( '<h2 id="hdc-mt">' + E( title ) + '</h2><p class="hdc-muted">' + E( text ) + '</p><div class="hdc-actions"><button type="button" class="hdc-btn" data-act="close" data-first>' + E( __( 'Cancel', '100-days-challenge-tracker' ) ) + '</button><button type="button" class="hdc-btn is-danger" data-act="' + act + '" data-id="' + ( id || '' ) + '">' + E( label ) + '</button></div>' );
	}

	function toast( msg, o ) {
		o = o || {};
		toasts.innerHTML = '';
		const el = document.createElement( 'div' );
		el.className = 'hdc-toast' + ( o.kind ? ' is-' + o.kind : '' );
		el.innerHTML = '<span>' + E( msg ) + '</span>' + ( o.undo ? '<button type="button" data-act="undo">' + E( __( 'Undo', '100-days-challenge-tracker' ) ) + '</button>' : '' );
		S.undo = o.undo || null;
		toasts.appendChild( el );
		window.clearTimeout( toast.t );
		toast.t = window.setTimeout( function () { if ( el.parentNode ) { el.parentNode.removeChild( el ); } }, o.undo ? 9000 : 5000 );
	}

	function confetti() {
		const colors = [ '#5b3fd9', '#0b7a52', '#f2a900', '#e0457b', '#1b58c4' ];
		let html = '';
		for ( let i = 0; i < 26; i++ ) {
			html += '<i style="left:' + Math.round( Math.random() * 100 ) + '%;background:' + colors[ i % 5 ] + ';animation-delay:' + ( Math.random() * 0.6 ).toFixed( 2 ) + 's"></i>';
		}
		confettiBox.innerHTML = html;
		window.setTimeout( function () { confettiBox.innerHTML = ''; }, 3200 );
	}

	/* --- Goal form */

	function units() {
		return [
			[ '', 'boolean', __( 'Just ✅ Yes / ❌ No', '100-days-challenge-tracker' ) ], [ 'minutes', 'duration', __( 'minutes', '100-days-challenge-tracker' ) ], [ 'hours', 'duration', __( 'hours', '100-days-challenge-tracker' ) ],
			[ 'pages', 'count', __( 'pages', '100-days-challenge-tracker' ) ], [ 'times', 'count', __( 'times', '100-days-challenge-tracker' ) ], [ 'glasses', 'count', __( 'glasses', '100-days-challenge-tracker' ) ],
			[ 'km', 'quantity', __( 'km', '100-days-challenge-tracker' ) ], [ 'custom', 'custom', __( 'Something else…', '100-days-challenge-tracker' ) ],
		];
	}

	function goalModal( g ) {
		const U = units(), icons = [ '🏃', '💪', '📖', '🕌', '💻', '🎥', '🧠', '🎯' ];
		let ui = 0, cu = '';
		if ( g && g.type !== 'boolean' ) {
			ui = U.findIndex( ( u ) => u[ 2 ] === g.unit );
			if ( ui < 0 ) { ui = U.length - 1; cu = g.unit; }
		}
		const icon = g ? g.icon : '🏃', freq = g ? g.frequency : 'daily', cons = g ? g.consequence : 'none';
		const radio = ( name, val, label, cur, cls ) => '<label class="hdc-opt ' + ( cls || '' ) + '"><input type="radio" name="' + name + '" value="' + E( val ) + '"' + ( cur === val ? ' checked' : '' ) + '><span>' + label + '</span></label>';
		const nowDay = Math.max( 1, Math.min( S.data.challenge.today_day, S.data.challenge.duration ) );
		let startBlock = '';
		if ( ( ! g && nowDay > 1 ) || ( g && g.start_day > 1 ) ) {
			startBlock = '<fieldset><legend class="hdc-legend">' + E( __( 'Start counting from:', '100-days-challenge-tracker' ) ) + '</legend><div class="hdc-opts">' +
				radio( 'g-start', '1', __( 'Day 1 — I will fill in past days', '100-days-challenge-tracker' ), g ? '' : '' ) +
				( g ? radio( 'g-start', String( g.start_day ), sprintf( __( 'Day %d (as it is now)', '100-days-challenge-tracker' ), g.start_day ), String( g.start_day ) ) : radio( 'g-start', String( nowDay ), sprintf( __( 'Today (Day %d)', '100-days-challenge-tracker' ), nowDay ), String( nowDay ) ) ) + '</div></fieldset>';
		}
		const det = ( g && g.detail ) || { type: 'none', label: '', options: [] };
		const detBlock = '<fieldset><legend class="hdc-legend">📝 ' + E( __( 'Add details when I finish? (optional)', '100-days-challenge-tracker' ) ) + '</legend><div class="hdc-opts">' +
			radio( 'g-det', 'none', E( __( 'No', '100-days-challenge-tracker' ) ), det.type ) + radio( 'g-det', 'choice', E( __( 'Pick from choices', '100-days-challenge-tracker' ) ), det.type ) + radio( 'g-det', 'text', E( __( 'Type a note', '100-days-challenge-tracker' ) ), det.type ) + '</div>' +
			'<div id="g-det-box" style="margin-top:10px"><label class="hdc-label" for="g-det-label" style="margin-top:0">' + E( __( 'Question to ask', '100-days-challenge-tracker' ) ) + '</label><input class="hdc-input" id="g-det-label" maxlength="60" value="' + E( det.label ) + '">' +
			'<div id="g-det-opts"><label class="hdc-label" for="g-det-options">' + E( __( 'Choices (separate with commas)', '100-days-challenge-tracker' ) ) + '</label><input class="hdc-input" id="g-det-options" maxlength="300" placeholder="' + E( __( 'Home workout, Gym', '100-days-challenge-tracker' ) ) + '" value="' + E( det.options.join( ', ' ) ) + '"></div>' +
			'<p class="hdc-card-sub" style="margin-top:6px">' + E( __( 'Examples: Exercise → Home workout or Gym. Reading → the book name.', '100-days-challenge-tracker' ) ) + '</p></div></fieldset>';
		let iconOpts = icons.indexOf( icon ) < 0 ? icons.concat( [ icon ] ) : icons;
		openModal( '<h2 id="hdc-mt">' + ( g ? '✏️ ' + E( __( 'Edit Goal', '100-days-challenge-tracker' ) ) : '✨ ' + E( __( 'New Goal', '100-days-challenge-tracker' ) ) ) + '</h2>' +
			'<form id="hdc-goal-form" data-form="goal" data-id="' + ( g ? g.id : '' ) + '" novalidate>' +
			'<label class="hdc-label" for="g-title">' + E( __( 'What do you want to achieve?', '100-days-challenge-tracker' ) ) + '</label><input class="hdc-input" id="g-title" maxlength="80" placeholder="' + E( __( 'Exercise every day', '100-days-challenge-tracker' ) ) + '" value="' + E( g ? g.title : '' ) + '" data-first>' +
			'<p class="hdc-err" id="g-err" role="alert" hidden></p>' +
			'<fieldset><legend class="hdc-legend">' + E( __( 'Choose an icon:', '100-days-challenge-tracker' ) ) + '</legend><div class="hdc-opts">' + iconOpts.map( ( i ) => radio( 'g-icon', i, E( i ), icon, 'is-icon' ) ).join( '' ) + '</div></fieldset>' +
			'<fieldset><legend class="hdc-legend">' + E( __( 'How often?', '100-days-challenge-tracker' ) ) + '</legend><div class="hdc-opts">' + radio( 'g-freq', 'daily', E( __( 'Every day', '100-days-challenge-tracker' ) ), freq ) + radio( 'g-freq', 'weekdays', E( __( 'Weekdays', '100-days-challenge-tracker' ) ), freq ) + radio( 'g-freq', 'custom', E( __( 'Custom', '100-days-challenge-tracker' ) ), freq ) + '</div>' +
			'<div class="hdc-opts" id="g-days" style="margin-top:10px">' + [ 1, 2, 3, 4, 5, 6, 7 ].map( ( n ) => '<label class="hdc-opt"><input type="checkbox" name="g-day" value="' + n + '"' + ( g && g.days.indexOf( n ) > -1 ? ' checked' : '' ) + '><span>' + E( weekday( n ) ) + '</span></label>' ).join( '' ) + '</div></fieldset>' +
			startBlock + '<fieldset><legend class="hdc-legend">' + E( __( 'Target:', '100-days-challenge-tracker' ) ) + '</legend><div class="hdc-row"><input class="hdc-input" id="g-target" type="number" min="1" step="any" value="' + E( g && g.type !== 'boolean' ? num( g.target ) : 30 ) + '" aria-label="' + E( __( 'How much?', '100-days-challenge-tracker' ) ) + '" style="max-width:120px">' +
			'<select class="hdc-select" id="g-unit" aria-label="' + E( __( 'Unit', '100-days-challenge-tracker' ) ) + '">' + U.map( ( u, i ) => '<option value="' + i + '"' + ( i === ui ? ' selected' : '' ) + '>' + E( u[ 2 ] ) + '</option>' ).join( '' ) + '</select></div>' +
			'<input class="hdc-input" id="g-custom-unit" maxlength="40" placeholder="' + E( __( 'What do you count? (e.g. laps)', '100-days-challenge-tracker' ) ) + '" aria-label="' + E( __( 'Custom unit', '100-days-challenge-tracker' ) ) + '" value="' + E( cu ) + '" style="margin-top:10px"></fieldset>' +
			detBlock + '<details style="margin-top:16px"' + ( cons !== 'none' ? ' open' : '' ) + '><summary class="hdc-legend" style="cursor:pointer">⚠️ ' + E( __( 'If I miss this goal… (optional)', '100-days-challenge-tracker' ) ) + '</summary><div class="hdc-opts">' + radio( 'g-cons', 'none', E( __( 'Do nothing', '100-days-challenge-tracker' ) ), cons ) +
			'<span id="g-cons-extra">' + radio( 'g-cons', 'extra', E( __( 'Add extra work tomorrow', '100-days-challenge-tracker' ) ), cons ) + '</span>' + radio( 'g-cons', 'penalty', E( __( 'Add a penalty', '100-days-challenge-tracker' ) ), cons ) + radio( 'g-cons', 'custom', E( __( 'Custom consequence', '100-days-challenge-tracker' ) ), cons ) + '</div>' +
			'<input class="hdc-input" id="g-cons-text" maxlength="200" placeholder="' + E( __( 'What will you do?', '100-days-challenge-tracker' ) ) + '" aria-label="' + E( __( 'Consequence', '100-days-challenge-tracker' ) ) + '" value="' + E( g ? g.cons_text : '' ) + '" style="margin-top:10px"></details>' +
			'<div class="hdc-actions"><button type="button" class="hdc-btn" data-act="close">' + E( __( 'Cancel', '100-days-challenge-tracker' ) ) + '</button><button type="submit" class="hdc-btn is-primary">' + E( g ? __( 'Save Goal', '100-days-challenge-tracker' ) : __( 'Create Goal', '100-days-challenge-tracker' ) ) + '</button></div>' +
			( g ? '<p style="margin-top:16px;text-align:center"><button type="button" class="hdc-link" data-act="delete-goal-ask" data-id="' + g.id + '">🗑 ' + E( __( 'Delete this goal', '100-days-challenge-tracker' ) ) + '</button></p>' : '' ) + '</form>' );
		syncGoalForm();
	}

	function syncGoalForm( prefill ) {
		const f = document.getElementById( 'hdc-goal-form' );
		if ( ! f ) { return; }
		const u = units()[ +f.querySelector( '#g-unit' ).value ];
		const bool = u[ 1 ] === 'boolean';
		f.querySelector( '#g-target' ).hidden = bool;
		f.querySelector( '#g-custom-unit' ).hidden = u[ 1 ] !== 'custom';
		f.querySelector( '#g-cons-extra' ).hidden = bool;
		const freq = f.querySelector( 'input[name="g-freq"]:checked' );
		f.querySelector( '#g-days' ).hidden = ! freq || freq.value !== 'custom';
		let cons = f.querySelector( 'input[name="g-cons"]:checked' );
		if ( bool && cons && cons.value === 'extra' ) { f.querySelector( 'input[name="g-cons"][value="none"]' ).checked = true; cons = f.querySelector( 'input[name="g-cons"]:checked' ); }
		const dt = f.querySelector( 'input[name="g-det"]:checked' ), mode = dt ? dt.value : 'none';
		f.querySelector( '#g-det-box' ).hidden = mode === 'none';
		f.querySelector( '#g-det-opts' ).hidden = mode !== 'choice';
		if ( prefill ) { // Friendly starting point, only when switching the option on.
			const lab = f.querySelector( '#g-det-label' ), opt = f.querySelector( '#g-det-options' );
			if ( mode === 'choice' ) { if ( ! lab.value ) { lab.value = __( 'Where?', '100-days-challenge-tracker' ); } if ( ! opt.value ) { opt.value = __( 'Home workout, Gym', '100-days-challenge-tracker' ); } }
			if ( mode === 'text' && ! lab.value ) { lab.value = __( 'Book name', '100-days-challenge-tracker' ); }
		}
		f.querySelector( '#g-cons-text' ).hidden = ! cons || ( cons.value !== 'penalty' && cons.value !== 'custom' );
	}

	function saveGoal( f ) {
		const val = ( sel ) => f.querySelector( sel );
		const title = val( '#g-title' ).value.trim();
		const err = val( '#g-err' );
		if ( ! title ) { err.textContent = __( 'Please tell us what you want to achieve.', '100-days-challenge-tracker' ); err.hidden = false; val( '#g-title' ).focus(); return; }
		const u = units()[ +val( '#g-unit' ).value ];
		const checked = ( n ) => { const el = f.querySelector( 'input[name="' + n + '"]:checked' ); return el ? el.value : ''; };
		const body = {
			title: title, icon: checked( 'g-icon' ) || '🎯', type: u[ 1 ], frequency: checked( 'g-freq' ) || 'daily',
			days: Array.prototype.map.call( f.querySelectorAll( 'input[name="g-day"]:checked' ), ( x ) => +x.value ),
			target: u[ 1 ] === 'boolean' ? 0 : parseFloat( val( '#g-target' ).value ) || 1,
			unit: u[ 1 ] === 'custom' ? val( '#g-custom-unit' ).value.trim() : u[ 2 ],
			consequence: checked( 'g-cons' ) || 'none', cons_text: val( '#g-cons-text' ).value.trim(),
			detail_type: checked( 'g-det' ) || 'none', detail_label: val( '#g-det-label' ).value.trim(), detail_options: val( '#g-det-options' ).value.trim(),
		};
		if ( checked( 'g-start' ) ) { body.start_day = +checked( 'g-start' ); }
		const id = f.dataset.id;
		const btn = f.querySelector( '[type="submit"]' );
		btn.disabled = true;
		api( id ? '/goals/' + id : '/goals', body ).then( function ( d ) {
			S.data = d;
			closeModal();
			render();
			toast( id ? __( '✅ Goal saved!', '100-days-challenge-tracker' ) : '🎉 ' + __( 'Goal created!', '100-days-challenge-tracker' ) );
		} ).catch( function ( e ) { btn.disabled = false; fail( e ); } );
	}

	/* --- Day popover, penalty, celebration */

	/* --- Day popup: hover/focus previews, click or tap pins it (same behaviour as the public page) */
	const POP = { el: null, cell: null, pinned: false, timer: null, restoring: false };

	function popEl() {
		if ( ! POP.el ) {
			POP.el = document.createElement( 'div' );
			POP.el.className = 'hdc-pop';
			POP.el.setAttribute( 'role', 'dialog' );
			POP.el.setAttribute( 'aria-modal', 'false' );
			POP.el.hidden = true;
			POP.el.addEventListener( 'mouseenter', function () { window.clearTimeout( POP.timer ); } );
			POP.el.addEventListener( 'mouseleave', popLater );
			app.appendChild( POP.el );
		}
		return POP.el;
	}

	function popBuild( cellEl ) {
		const d = S.data, c = d.challenge, day = +cellEl.dataset.day, gid = +cellEl.dataset.goal || 0, cell = d.grid[ day - 1 ];
		const st = cellStatus( cell, gid ), SL = cellLabels(), ICON = { done: '🟢', missed: '🔴', partial: '🟡', open: '⏳', today: '⏳', future: '⚪', rest: '🌴' };
		const SI = { done: '✅ ' + __( 'Done', '100-days-challenge-tracker' ), missed: '❌ ' + __( 'Missed', '100-days-challenge-tracker' ), pending: '⏳ ' + __( 'Not done yet', '100-days-challenge-tracker' ) };
		const title = sprintf( __( 'Day %d', '100-days-challenge-tracker' ), day ) + ' · ' + fmt( cell.date, { month: 'long', day: 'numeric' } ) + ( day === c.today_day ? ' · ' + __( 'Today', '100-days-challenge-tracker' ) : '' );
		let items = '';
		if ( cell.st !== 'future' ) {
			const rows = cell.it.filter( ( i ) => ! gid || i.g === gid );
			items = rows.length ? '<ul>' + rows.map( function ( i ) {
				const g = goalById( i.g );
				return '<li><b>' + E( g.icon + ' ' + g.title ) + '</b> — ' + E( SI[ i.s ] + ( i.s === 'done' && g.type !== 'boolean' && i.v !== null ? ' · ' + num( i.v ) + ' ' + g.unit : '' ) + ( i.s === 'done' && i.n ? ' · ' + i.n : '' ) ) + '</li>';
			} ).join( '' ) + '</ul>' : '<p class="hdc-muted">' + E( __( 'No goals on this day.', '100-days-challenge-tracker' ) ) + '</p>';
		} else {
			items = '<p class="hdc-muted">' + E( __( 'This day has not come yet. 🌱', '100-days-challenge-tracker' ) ) + '</p>';
		}
		POP.el.innerHTML = '<button type="button" class="hdc-pop-x" data-act="pop-close" aria-label="' + E( __( 'Close', '100-days-challenge-tracker' ) ) + '">×</button><h4>' + E( title ) + '</h4><p class="hdc-pop-st is-' + st + '">' + ICON[ st ] + ' ' + E( SL[ st ] ) + '</p>' + items +
			( cell.st !== 'future' ? '<p style="margin-top:10px"><button type="button" class="hdc-btn hdc-mini is-primary" data-act="day-go" data-day="' + day + '">' + E( __( 'View Details →', '100-days-challenge-tracker' ) ) + '</button></p>' : '' ) + '<span class="hdc-pop-arrow"></span>';
		POP.el.setAttribute( 'aria-label', title );
	}

	function popPlace( cellEl ) {
		const el = popEl(), c = cellEl.getBoundingClientRect(), vw = document.documentElement.clientWidth;
		el.style.visibility = 'hidden';
		el.hidden = false;
		const w = el.offsetWidth, h = el.offsetHeight, cx = c.left + c.width / 2;
		const left = Math.max( 8, Math.min( cx - w / 2, vw - w - 8 ) ), above = c.top - h - 10 >= 8;
		el.style.left = Math.round( left ) + 'px';
		el.style.top = Math.round( above ? c.top - h - 10 : c.bottom + 10 ) + 'px';
		el.classList.toggle( 'is-above', above );
		el.classList.toggle( 'is-below', ! above );
		const ar = el.querySelector( '.hdc-pop-arrow' );
		if ( ar ) { ar.style.left = Math.round( Math.max( 14, Math.min( cx - left - 6, w - 26 ) ) ) + 'px'; }
		el.style.visibility = '';
	}

	function popOpen( cellEl, pin ) {
		window.clearTimeout( POP.timer );
		popEl();
		POP.cell = cellEl;
		POP.pinned = !! pin;
		popBuild( cellEl );
		POP.el.classList.toggle( 'is-pinned', POP.pinned );
		popPlace( cellEl );
		Array.prototype.forEach.call( main.querySelectorAll( '.hdc-cell' ), function ( x ) {
			x.classList.toggle( 'is-selected', x === cellEl );
			x.setAttribute( 'aria-expanded', x === cellEl ? 'true' : 'false' );
		} );
	}

	function popClose( returnFocus ) {
		window.clearTimeout( POP.timer );
		const was = POP.cell;
		if ( POP.el ) { POP.el.hidden = true; }
		POP.pinned = false;
		POP.cell = null;
		Array.prototype.forEach.call( main.querySelectorAll( '.hdc-cell' ), function ( x ) { x.classList.remove( 'is-selected' ); x.setAttribute( 'aria-expanded', 'false' ); } );
		if ( returnFocus && was && document.contains( was ) ) { POP.restoring = true; was.focus(); POP.restoring = false; }
	}

	function popLater() {
		window.clearTimeout( POP.timer );
		if ( POP.pinned ) { return; }
		POP.timer = window.setTimeout( function () { if ( ! POP.pinned ) { popClose( false ); } }, 160 );
	}

	/** After a re-render the old cell is gone: re-attach the popup to the same day (fresh data) or close it. */
	function popGuard() {
		if ( ! POP.el || POP.el.hidden || ! POP.cell || document.contains( POP.cell ) ) { return; }
		const old = POP.cell, again = main.querySelector( '.hdc-cell[data-day="' + old.dataset.day + '"]' + ( old.dataset.goal ? '[data-goal="' + old.dataset.goal + '"]' : ':not([data-goal])' ) );
		if ( again ) { popOpen( again, POP.pinned ); } else { popClose( false ); }
	}

	function penaltyModal( p, day, undoFn ) {
		const g = goalById( p.goal_id );
		const when = p.apply_day === day + 1 ? __( 'Tomorrow:', '100-days-challenge-tracker' ) : sprintf( __( 'Day %d:', '100-days-challenge-tracker' ), p.apply_day );
		S.undo = undoFn;
		openModal( '<div class="hdc-wiz-emoji" aria-hidden="true">⚠️</div><h2 id="hdc-mt">' + E( __( 'Missed Goal', '100-days-challenge-tracker' ) ) + '</h2><p>' + E( sprintf( __( 'You missed %s.', '100-days-challenge-tracker' ), g.title ) ) + '</p>' +
			'<p style="margin-top:12px" class="hdc-muted">' + E( __( 'Your rule says:', '100-days-challenge-tracker' ) ) + '</p><p><b>“' + E( p.text ) + '”</b></p>' +
			( p.type === 'extra' ? '<p style="margin-top:12px">' + E( when ) + '<br><b>' + E( g.icon + ' ' + g.title + ' → ' + num( p.new_target ) + ' ' + g.unit ) + '</b></p>' : '' ) +
			'<div class="hdc-actions"><button type="button" class="hdc-btn" data-act="undo-close">' + E( __( 'Undo — I did not miss it', '100-days-challenge-tracker' ) ) + '</button><button type="button" class="hdc-btn is-primary" data-act="close" data-first>' + E( __( 'Got It', '100-days-challenge-tracker' ) ) + '</button></div>', 'is-center' );
	}

	function celebrationModal( c ) {
		const d = S.data, dur = d.challenge.duration, s = d.summary, day = c.day, r = ( p ) => Math.round( dur * p );
		let html;
		if ( c.big ) {
			html = '<div class="hdc-wiz-emoji" aria-hidden="true">🏆</div><h2 id="hdc-mt">' + E( __( 'YOU DID IT!', '100-days-challenge-tracker' ) ) + '</h2><p><b>' + E( sprintf( __( '%d DAYS COMPLETE!', '100-days-challenge-tracker' ), dur ) ) + '</b></p><p class="hdc-muted" style="margin-top:10px">' + E( __( 'You started.', '100-days-challenge-tracker' ) ) + '<br>' + E( __( 'You showed up.', '100-days-challenge-tracker' ) ) + '<br>' + E( __( 'You finished.', '100-days-challenge-tracker' ) ) + '</p>' +
				'<p style="margin-top:14px">🔥 <b>' + s.rate + '%</b> ' + E( __( 'Completion', '100-days-challenge-tracker' ) ) + '<br>🏅 <b>' + E( sprintf( _n( '%d Day', '%d Days', s.best, '100-days-challenge-tracker' ), s.best ) ) + '</b> ' + E( __( 'Best streak', '100-days-challenge-tracker' ) ) + '<br>✅ <b>' + s.done_days + '</b> ' + E( __( 'Successful days', '100-days-challenge-tracker' ) ) + '</p>' +
				'<div class="hdc-actions"><button type="button" class="hdc-btn is-primary is-big" data-act="journey" data-first>' + E( __( 'View My Journey', '100-days-challenge-tracker' ) ) + '</button></div>';
			confetti();
		} else {
			let e = '🎉', t = sprintf( __( 'DAY %d!', '100-days-challenge-tracker' ), day ), sub = __( 'KEEP GOING!', '100-days-challenge-tracker' ), txt = sprintf( __( "You've been at it for %d days. Don't stop now. 🔥", '100-days-challenge-tracker' ), day );
			if ( day === 1 ) { e = '🚀'; sub = __( 'YOU STARTED!', '100-days-challenge-tracker' ); txt = __( 'The first day is the hardest. You did it!', '100-days-challenge-tracker' ); }
			else if ( day === 7 ) { e = '🔥'; sub = __( 'ONE WEEK!', '100-days-challenge-tracker' ); txt = __( 'A whole week of showing up. Habits are forming.', '100-days-challenge-tracker' ); }
			else if ( day === r( 0.25 ) ) { e = '🎯'; sub = __( 'A QUARTER DONE!', '100-days-challenge-tracker' ); }
			else if ( day === r( 0.5 ) ) { sub = __( 'HALFWAY THERE!', '100-days-challenge-tracker' ); }
			else if ( day === r( 0.75 ) ) { e = '🔥'; sub = __( 'ALMOST THERE!', '100-days-challenge-tracker' ); txt = __( 'The finish line is in sight. Keep showing up!', '100-days-challenge-tracker' ); }
			else if ( day === r( 0.9 ) ) { e = '⚡'; sub = __( 'FINAL STRETCH!', '100-days-challenge-tracker' ); txt = __( 'Only a few days left. You can do this!', '100-days-challenge-tracker' ); }
			html = '<div class="hdc-wiz-emoji" aria-hidden="true">' + e + '</div><h2 id="hdc-mt">' + E( t ) + '</h2><p><b>' + E( sub ) + '</b></p><p class="hdc-muted" style="margin-top:10px">' + E( txt ) + '</p><div class="hdc-actions"><button type="button" class="hdc-btn is-primary is-big" data-act="close" data-first>' + E( __( 'Continue →', '100-days-challenge-tracker' ) ) + '</button></div>';
			if ( day >= 7 ) { confetti(); }
		}
		S.onClose = function () {
			S.celebrating = false;
			if ( S.data ) { S.data.celebration = null; }
			api( '/celebrated', { day: day } ).catch( function () { /* not critical */ } );
		};
		openModal( html, 'is-center' );
	}

	function checkCelebration() {
		if ( S.data && S.data.celebration && ! S.celebrating && ! layer.firstChild && S.data.challenge ) {
			S.celebrating = true;
			celebrationModal( S.data.celebration );
		}
	}

	/* ------------------------------------------------------ Recording days */

	function setRecord( gid, day, status, value, silent, note ) {
		const cell = S.data.grid[ day - 1 ], it = cell.it.filter( ( x ) => x.g === gid )[ 0 ];
		if ( ! it ) { return; }
		const prev = { s: it.s, v: it.v, n: it.n }, dkey = day + ':' + gid;
		it.s = status;
		if ( status === 'done' ) {
			const gd = goalById( gid );
			if ( note !== undefined ) { it.n = note; } else if ( ! it.n && S.drafts[ dkey ] && gd && gd.detail && gd.detail.type !== 'none' ) { it.n = S.drafts[ dkey ]; }
			delete S.drafts[ dkey ];
		} else {
			if ( prev.s === 'done' && prev.n ) { S.drafts[ dkey ] = prev.n; } // Un-marking keeps the detail ready for the next Done.
			it.n = '';
		}
		it.v = status === 'done' && value !== undefined ? value : ( status === 'done' ? it.v : null );
		render();
		S.pending++;
		api( '/records', { goal_id: gid, day: day, status: status, value: value, note: status === 'done' ? it.n : undefined } ).then( function ( res ) {
			S.pending--;
			if ( S.pending === 0 ) { S.data = res; }
			render();
			const res_ = res.result || {}, g = goalById( gid );
			const undoFn = function () { setRecord( gid, day, prev.s, prev.v === null ? undefined : prev.v, true, prev.n ); };
			if ( silent ) { toast( __( 'Undone.', '100-days-challenge-tracker' ) ); }
			else if ( status === 'done' ) {
				const gs = g ? g.stats.streak : 0;
				if ( res_.day_complete ) {
					confetti();
					toast( '🎉 ' + __( 'AMAZING!', '100-days-challenge-tracker' ) + ' ' + __( 'Day complete!', '100-days-challenge-tracker' ) + ' ' + sprintf( _n( '🔥 Your streak is now %d day!', '🔥 Your streak is now %d days!', S.data.summary.streak, '100-days-challenge-tracker' ), S.data.summary.streak ), { undo: undoFn } );
				} else {
					toast( '🎉 ' + __( 'AMAZING!', '100-days-challenge-tracker' ) + ' ' + __( 'You completed your goal!', '100-days-challenge-tracker' ) + ( gs > 1 ? ' 🔥 ' + streakText( gs ) : '' ), { undo: undoFn } );
				}
			} else if ( status === 'missed' ) {
				if ( res_.penalty ) { penaltyModal( res_.penalty, day, undoFn ); }
				else { toast( __( 'Goal marked as missed.', '100-days-challenge-tracker' ), { undo: undoFn } ); }
			} else {
				toast( '⏳ ' + __( 'Back to "Not done yet".', '100-days-challenge-tracker' ), { undo: undoFn } );
			}
			checkCelebration();
		} ).catch( function ( e ) {
			S.pending--;
			it.s = prev.s; it.v = prev.v; it.n = prev.n;
			render();
			fail( e );
		} );
	}

	function setNote( gid, day, val, quiet ) {
		const it = S.data.grid[ day - 1 ].it.filter( ( x ) => x.g === gid )[ 0 ];
		if ( ! it ) { return; }
		const prev = it.n;
		it.n = val;
		render();
		api( '/records/note', { goal_id: gid, day: day, note: val } ).then( function ( d ) {
			if ( S.pending === 0 ) { S.data = d; }
			render();
			if ( ! quiet ) { toast( '✅ ' + __( 'Saved', '100-days-challenge-tracker' ) ); }
		} ).catch( function ( e ) { it.n = prev; render(); fail( e ); } );
	}

	function applyState( d, then ) { S.data = d; render(); if ( then ) { then(); } }

	/* -------------------------------------------------------------- Actions */

	const A = {
		go: function ( el ) { go( el.dataset.view ); },
		close: function () { closeModal(); },
		overlay: function ( el, e ) { if ( e.target === el ) { closeModal(); } },
		'add-goal': function () { goalModal( null ); },
		'edit-goal': function ( el ) { goalModal( goalById( +el.dataset.id ) ); },
		'open-goal': function ( el ) { S.goalId = +el.dataset.id; go( 'goal' ); },
		mark: function ( el ) {
			const gid = +el.dataset.goal, day = S.day || maxDay();
			const it = S.data.grid[ day - 1 ].it.filter( ( x ) => x.g === gid )[ 0 ];
			if ( it ) { setRecord( gid, day, it.s === el.dataset.status ? 'pending' : el.dataset.status ); }
		},
		detail: function ( el ) {
			const gid = +el.dataset.goal, day = S.day || maxDay(), it = S.data.grid[ day - 1 ].it.filter( ( x ) => x.g === gid )[ 0 ];
			if ( ! it ) { return; }
			if ( it.s === 'done' ) { setNote( gid, day, it.n === el.dataset.val ? '' : el.dataset.val, true ); } // Tap again to clear.
			else { const k = day + ':' + gid; S.drafts[ k ] = S.drafts[ k ] === el.dataset.val ? '' : el.dataset.val; render(); }
		},
		'edit-amount': function ( el ) { S.edit = +el.dataset.goal; render(); },
		'day-step': function ( el ) { S.day = Math.max( 1, Math.min( maxDay(), ( S.day || maxDay() ) + ( +el.dataset.dir ) ) ); render(); },
		'day-today': function () { S.day = null; render(); },
		'day-open': function ( el ) { if ( POP.pinned && POP.cell === el ) { popClose( false ); } else { popOpen( el, true ); } },
		'pop-close': function () { popClose( true ); },
		'day-go': function ( el ) { const day = +el.dataset.day; popClose( false ); closeModal(); S.day = day; go( 'today', { keepDay: true } ); },
		undo: function () { const fn = S.undo; S.undo = null; toasts.innerHTML = ''; if ( fn ) { fn(); } },
		'undo-close': function () { const fn = S.undo; S.undo = null; closeModal(); if ( fn ) { fn(); } },
		penalty: function ( el ) { api( '/penalties/' + el.dataset.id, { status: el.dataset.status } ).then( ( d ) => applyState( d ) ).catch( fail ); },
		journey: function () { closeModal(); go( 'progress' ); const j = document.getElementById( 'hdc-journey' ); if ( j ) { j.scrollIntoView( { behavior: 'smooth' } ); } },
		move: function ( el ) {
			const ids = S.data.goals.map( ( g ) => g.id ), i = ids.indexOf( +el.dataset.id ), j = i + ( +el.dataset.dir );
			if ( j < 0 || j >= ids.length ) { return; }
			ids.splice( j, 0, ids.splice( i, 1 )[ 0 ] );
			saveOrder( ids, true );
		},
		'delete-goal-ask': function ( el ) { confirmModal( __( 'Delete this goal?', '100-days-challenge-tracker' ), __( 'This will remove its progress history.', '100-days-challenge-tracker' ), __( 'Delete Goal', '100-days-challenge-tracker' ), 'delete-goal', el.dataset.id ); },
		'delete-goal': function ( el ) {
			api( '/goals/' + el.dataset.id + '/delete', {} ).then( function ( d ) { S.data = d; closeModal(); if ( S.view === 'goal' ) { S.view = 'goals'; } render( true ); toast( __( 'Goal deleted.', '100-days-challenge-tracker' ) ); } ).catch( fail );
		},
		'delete-challenge-ask': function () { confirmModal( __( 'Delete this challenge?', '100-days-challenge-tracker' ), __( 'This will remove your progress history.', '100-days-challenge-tracker' ), __( 'Delete Challenge', '100-days-challenge-tracker' ), 'delete-challenge' ); },
		'delete-challenge': function () {
			api( '/challenge/delete', {} ).then( function ( d ) { S.data = d; S.view = 'dashboard'; S.wiz = { step: 0, title: '', date: '', focus: [], goal: '', icon: '🏃', busy: false }; closeModal(); render( true ); } ).catch( fail );
		},
		'log-show': function () { api( '/log' ).then( function ( r ) { S.log = r.log; S.advOpen = true; render(); } ).catch( fail ); },
		'log-clear': function () { api( '/log/clear', {} ).then( function ( r ) { S.log = r.log; S.advOpen = true; render(); } ).catch( fail ); },
		share: function () { go( 'settings' ); const h = document.getElementById( 'hdc-pub-h' ); if ( h ) { h.scrollIntoView( { behavior: 'smooth', block: 'start' } ); } },
		jump: function ( el ) { const h = document.getElementById( el.dataset.target ); if ( h ) { h.scrollIntoView( { behavior: 'smooth', block: 'start' } ); h.setAttribute( 'tabindex', '-1' ); h.focus( { preventScroll: true } ); } },
		backfill: function ( el ) {
			const day = +el.dataset.day;
			api( '/goals/backfill', { day: day } ).then( function ( d ) {
				applyState( d );
				toast( '✅ ' + sprintf( __( 'Your goals now count from Day %d.', '100-days-challenge-tracker' ), day ) );
			} ).catch( fail );
		},
		'pub-retry': function () { S.pubErr = false; S.pub = null; render(); },
		'copy-sc': function () {
			const i = document.getElementById( 'p-sc' ), done = function () { toast( '📋 ' + __( 'Copied!', '100-days-challenge-tracker' ) ); }, old = function () { i.select(); document.execCommand( 'copy' ); done(); };
			if ( navigator.clipboard && navigator.clipboard.writeText ) { navigator.clipboard.writeText( i.value ).then( done ).catch( old ); } else { old(); }
		},
		'wiz-back': function () { S.wiz.step = Math.max( 0, S.wiz.step - 1 ); render(); },
		'wiz-next': function () {
			const w = S.wiz, err = document.getElementById( 'hdc-wiz-err' );
			if ( w.step === 1 && ! w.title.trim() ) { err.textContent = __( 'Please give your challenge a name.', '100-days-challenge-tracker' ); err.hidden = false; return; }
			if ( w.step === 2 && ! w.date ) { err.textContent = __( 'Please choose a start date.', '100-days-challenge-tracker' ); err.hidden = false; return; }
			if ( w.step === 3 ) { w.goal = ''; }
			w.step++;
			render();
		},
		'wiz-finish': function () {
			const w = S.wiz, err = document.getElementById( 'hdc-wiz-err' );
			if ( ! w.goal.trim() ) { err.textContent = __( 'Please tell us what you want to do every day.', '100-days-challenge-tracker' ); err.hidden = false; return; }
			if ( w.busy ) { return; }
			w.busy = true;
			api( '/onboard', { title: w.title, start_date: w.date, focus: w.focus, goal: { title: w.goal, icon: w.icon, type: 'boolean', frequency: 'daily' } } ).then( function ( d ) {
				w.busy = false; S.data = d; S.view = 'dashboard'; render( true ); syncMenu();
				toast( '🎉 ' + __( 'Your challenge is ready. Let’s go!', '100-days-challenge-tracker' ) );
			} ).catch( function ( e ) { w.busy = false; fail( e ); } );
		},
	};

	function saveOrder( ids, rerender ) {
		const byId = {};
		S.data.goals.forEach( ( g ) => { byId[ g.id ] = g; } );
		S.data.goals = ids.map( ( id ) => byId[ id ] );
		if ( rerender ) { render(); }
		api( '/goals/reorder', { ids: ids } ).then( function ( d ) { S.data = d; if ( rerender ) { render(); } } ).catch( fail );
	}

	function savePref( key, value ) {
		const body = {};
		body[ key ] = value;
		if ( S.data.prefs.hasOwnProperty( key ) ) { S.data.prefs[ key ] = value; }
		if ( key === 'theme' || key === 'density' ) { render(); }
		api( '/prefs', body ).then( function ( d ) { S.data.prefs = d.prefs; S.data.admin = d.admin; toast( __( '✅ Saved', '100-days-challenge-tracker' ) ); } ).catch( fail );
	}

	/* --------------------------------------------------------------- Events */

	app.addEventListener( 'click', function ( e ) {
		const el = e.target.closest( '[data-act]' );
		if ( ! el || ! app.contains( el ) ) { return; }
		if ( el.tagName === 'A' ) {
			if ( e.metaKey || e.ctrlKey || e.shiftKey ) { return; }
			e.preventDefault();
		}
		if ( A[ el.dataset.act ] ) { A[ el.dataset.act ]( el, e ); }
	} );

	app.addEventListener( 'submit', function ( e ) {
		const f = e.target.closest( '[data-form]' );
		if ( ! f ) { return; }
		e.preventDefault();
		if ( f.dataset.form === 'goal' ) { saveGoal( f ); }
		else if ( f.dataset.form === 'public' ) { savePub(); }
		else if ( f.dataset.form === 'detail' ) { setNote( +f.dataset.goal, S.day || maxDay(), f.querySelector( 'input' ).value.trim(), false ); }
		else if ( f.dataset.form === 'amount' ) {
			const gid = +f.dataset.goal, v = parseFloat( f.querySelector( 'input' ).value );
			S.edit = null;
			setRecord( gid, S.day || maxDay(), 'done', isNaN( v ) ? undefined : Math.max( 0, v ) );
		} else if ( f.dataset.form === 'general' ) {
			const err = document.getElementById( 's-err' ), title = document.getElementById( 's-title' ).value.trim(), start = document.getElementById( 's-start' ).value, dur = parseInt( document.getElementById( 's-dur' ).value, 10 );
			if ( ! title || ! start || ! ( dur >= 7 && dur <= 365 ) ) { err.textContent = __( 'Please check the name, the start date and a duration between 7 and 365 days.', '100-days-challenge-tracker' ); err.hidden = false; return; }
			err.hidden = true;
			api( '/challenge', { title: title, start_date: start, duration: dur } ).then( function ( d ) { applyState( d ); toast( __( '✅ Saved', '100-days-challenge-tracker' ) ); checkCelebration(); } ).catch( fail );
		}
	} );

	app.addEventListener( 'input', function ( e ) {
		const t = e.target;
		if ( t.dataset && t.dataset.bind ) { S.wiz[ t.dataset.bind ] = t.value; }
		if ( t.dataset && t.dataset.draft && ! t.closest( 'form' ) ) { S.drafts[ ( S.day || maxDay() ) + ':' + t.dataset.draft ] = t.value; }
	} );

	app.addEventListener( 'change', function ( e ) {
		const t = e.target;
		if ( t.dataset.focus ) {
			const i = S.wiz.focus.indexOf( t.dataset.focus );
			if ( t.checked && i < 0 ) { S.wiz.focus.push( t.dataset.focus ); }
			if ( ! t.checked && i > -1 ) { S.wiz.focus.splice( i, 1 ); }
		} else if ( t.dataset.pref ) {
			savePref( t.dataset.pref, t.type === 'checkbox' ? t.checked : ( t.dataset.pref === 'remind_hour' ? +t.value : t.value ) );
		} else if ( t.closest( '[data-form="public"]' ) ) {
			syncPubForm();
		} else if ( t.closest( '#hdc-goal-form' ) ) {
			syncGoalForm( t.name === 'g-det' );
		}
	} );

	main.addEventListener( 'mouseover', function ( e ) {
		const c = e.target.closest ? e.target.closest( '.hdc-cell' ) : null;
		if ( ! c ) { return; }
		if ( POP.cell === c ) { window.clearTimeout( POP.timer ); } else if ( ! POP.pinned ) { popOpen( c, false ); }
	} );
	main.addEventListener( 'mouseout', function ( e ) {
		const c = e.target.closest ? e.target.closest( '.hdc-cell' ) : null;
		if ( c && ! c.contains( e.relatedTarget ) ) { popLater(); }
	} );
	main.addEventListener( 'focusin', function ( e ) {
		const c = e.target.closest ? e.target.closest( '.hdc-cell' ) : null;
		if ( c && ! POP.restoring ) { popOpen( c, POP.pinned ); }
	} );
	document.addEventListener( 'click', function ( e ) {
		if ( POP.pinned && POP.el && ! POP.el.contains( e.target ) && ! ( e.target.closest && e.target.closest( '.hdc-cell' ) ) ) { popClose( false ); }
	} );
	const popReflow = function () { if ( POP.cell && POP.el && ! POP.el.hidden ) { if ( document.contains( POP.cell ) ) { popPlace( POP.cell ); } else { popClose( false ); } } };
	window.addEventListener( 'scroll', popReflow, true );
	window.addEventListener( 'resize', popReflow );

	app.addEventListener( 'toggle', function ( e ) { if ( e.target.classList && e.target.classList.contains( 'hdc-adv' ) ) { S.advOpen = e.target.open; } }, true );

	document.addEventListener( 'keydown', function ( e ) {
		if ( ! layer.firstChild && e.key === 'Escape' && POP.el && ! POP.el.hidden ) { e.preventDefault(); popClose( true ); return; }
		if ( ! layer.firstChild && e.target.classList && e.target.classList.contains( 'hdc-cell' ) ) {
			const grid = e.target.closest( '.hdc-grid' ), cells = Array.prototype.slice.call( grid.querySelectorAll( '.hdc-cell' ) ), i = cells.indexOf( e.target );
			const cols = window.getComputedStyle( grid ).gridTemplateColumns.split( ' ' ).length || 10;
			const step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -cols, ArrowDown: cols }[ e.key ];
			const next = step !== undefined ? i + step : ( e.key === 'Home' ? 0 : ( e.key === 'End' ? cells.length - 1 : null ) );
			if ( next !== null && next >= 0 && next < cells.length ) {
				e.preventDefault();
				cells.forEach( ( c, j ) => c.setAttribute( 'tabindex', j === next ? '0' : '-1' ) );
				cells[ next ].focus(); // The focus handler moves the popup to that day.
			}
			return;
		}
		if ( layer.firstChild ) {
			if ( e.key === 'Escape' ) { closeModal(); return; }
			if ( e.key === 'Tab' ) {
				const f = Array.prototype.filter.call( layer.querySelectorAll( 'a[href],button,input,select,textarea,summary,[tabindex="0"]' ), ( x ) => ! x.disabled && ! x.hidden && x.offsetParent !== null );
				if ( ! f.length ) { return; }
				const first = f[ 0 ], last = f[ f.length - 1 ];
				if ( e.shiftKey && document.activeElement === first ) { e.preventDefault(); last.focus(); }
				else if ( ! e.shiftKey && document.activeElement === last ) { e.preventDefault(); first.focus(); }
			}
			return;
		}
		if ( e.key === 'Enter' && e.target.closest && e.target.closest( '.hdc-wiz' ) && e.target.tagName === 'INPUT' && e.target.type !== 'checkbox' ) {
			const b = main.querySelector( '.hdc-wiz .is-primary' );
			if ( b ) { e.preventDefault(); b.click(); }
		}
	} );

	// Drag & drop reordering (mouse + touch) on the My Goals list. Arrow buttons remain the keyboard alternative.
	main.addEventListener( 'pointerdown', function ( e ) {
		const h = e.target.closest( '.hdc-handle' );
		if ( ! h ) { return; }
		const li = h.closest( 'li' ), ul = li.parentElement;
		e.preventDefault();
		li.classList.add( 'is-drag' );
		h.setPointerCapture( e.pointerId );
		const move = function ( ev ) {
			const after = Array.prototype.filter.call( ul.children, ( c ) => c !== li ).filter( function ( c ) { const r = c.getBoundingClientRect(); return ev.clientY < r.top + r.height / 2; } )[ 0 ];
			ul.insertBefore( li, after || null );
		};
		const up = function () {
			h.removeEventListener( 'pointermove', move );
			h.removeEventListener( 'pointerup', up );
			h.removeEventListener( 'pointercancel', up );
			li.classList.remove( 'is-drag' );
			saveOrder( Array.prototype.map.call( ul.children, ( c ) => +c.dataset.id ), false );
		};
		h.addEventListener( 'pointermove', move );
		h.addEventListener( 'pointerup', up );
		h.addEventListener( 'pointercancel', up );
	} );

	/* ----------------------------------------------------------------- Boot */

	function load() {
		main.innerHTML = '<p class="hdc-boot" role="status">' + E( __( 'Loading your challenge…', '100-days-challenge-tracker' ) ) + '</p>';
		api( '/state' ).then( function ( d ) {
			S.data = d;
			render( true );
			syncMenu();
			checkCelebration();
		} ).catch( function () {
			main.innerHTML = '<section class="hdc-panel hdc-empty"><div class="hdc-wiz-emoji" aria-hidden="true">😕</div><h3>' + E( __( 'Something went wrong.', '100-days-challenge-tracker' ) ) + '</h3><p class="hdc-muted">' + E( __( 'Please try again.', '100-days-challenge-tracker' ) ) + '</p><button type="button" class="hdc-btn is-primary" id="hdc-retry">' + E( __( 'Try again', '100-days-challenge-tracker' ) ) + '</button></section>';
			document.getElementById( 'hdc-retry' ).addEventListener( 'click', load );
		} );
	}
	load();
}() );
