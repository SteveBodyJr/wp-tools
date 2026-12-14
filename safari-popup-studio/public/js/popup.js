/**
 * Safari Popup Studio: front end.
 *
 * Picks the highest-priority popup that suits this visitor (device, schedule,
 * frequency), arms its trigger, and shows at most one popup at a time. Links to
 * #safari-popup-ID, elements with class sps-open-ID and a popup's own CSS
 * selector open it by hand. Automatic opening waits while a cookie banner is
 * on screen. Also runs the sign-up forms and the reopen tabs. No dependencies.
 */
( function () {
	'use strict';

	var cfg = window.SafariPopupStudio || {};
	cfg.preview = parseInt( cfg.preview, 10 ) || 0;
	cfg.guard = parseInt( cfg.guard, 10 ) || 0;
	var i18n = cfg.i18n || {};
	var DAY = 864e5;
	var LIMITS = { day: DAY, week: 7 * DAY, month: 30 * DAY };
	var records = [];
	var current = null;
	var closing = null;
	var closingTimer = 0;
	var autoShown = false;
	var lastFocus = null;
	var reduced = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

	/* ---------- Storage (local storage, or cookies when set or unavailable) ---------- */

	function probe( kind ) {
		try {
			var s = window[ kind ];
			s.setItem( '__sps', '1' );
			s.removeItem( '__sps' );
			return s;
		} catch ( e ) {
			return null;
		}
	}

	var local = 'cookie' === cfg.storage ? null : probe( 'localStorage' );
	var session = 'cookie' === cfg.storage ? null : probe( 'sessionStorage' );

	function cookieGet( name ) {
		var m = document.cookie.match( new RegExp( '(?:^|; )' + name + '=([^;]*)' ) );
		return m ? decodeURIComponent( m[ 1 ] ) : null;
	}

	function cookieSet( name, value, maxAge ) {
		document.cookie = name + '=' + encodeURIComponent( value ) + '; path=/; SameSite=Lax' +
			( maxAge ? '; max-age=' + maxAge : '' ) + ( 'https:' === location.protocol ? '; Secure' : '' );
	}

	function read( key, inSession ) {
		var name = 'sps_' + key;
		var raw = inSession ? ( session ? session.getItem( name ) : cookieGet( name + '_s' ) ) : ( local ? local.getItem( name ) : cookieGet( name ) );
		try {
			return raw ? JSON.parse( raw ) : null;
		} catch ( e ) {
			return null;
		}
	}

	function write( key, value, inSession ) {
		var name = 'sps_' + key;
		var raw = JSON.stringify( value );
		if ( inSession ) {
			if ( session ) {
				session.setItem( name, raw );
			} else {
				cookieSet( name + '_s', raw, 0 );
			}
		} else if ( local ) {
			local.setItem( name, raw );
		} else {
			cookieSet( name, raw, 400 * 86400 );
		}
	}

	/* ---------- Eligibility ---------- */

	function device() {
		var w = window.innerWidth;
		if ( w < 768 ) {
			return 'mobile';
		}
		if ( w <= 1024 || ( w <= 1366 && window.matchMedia( '(pointer: coarse)' ).matches ) ) {
			return 'tablet';
		}
		return 'desktop';
	}

	function inSchedule( p ) {
		var t = Date.now();
		return ( ! p.start || t >= p.start ) && ( ! p.end || t < p.end );
	}

	function frequencyAllows( p ) {
		var r = read( p.id, false );
		// After a button click or a sign-up, "never again" outranks the frequency.
		if ( r && r.c && 'never' === p.after ) {
			return false;
		}
		if ( 'session' === p.frequency ) {
			return ! read( p.id, true );
		}
		if ( ! r || 'always' === p.frequency ) {
			return true;
		}
		if ( 'dismiss' === p.frequency ) {
			return ! r.d;
		}
		return Date.now() - ( r.t || 0 ) >= ( LIMITS[ p.frequency ] || DAY );
	}

	function guardAllows() {
		var last = read( 'last', false );
		return ! last || Date.now() - last > ( cfg.guard | 0 ) * 6e4;
	}

	function note( p, fields ) {
		if ( cfg.preview ) {
			return;
		}
		var r = read( p.id, false ) || {};
		for ( var k in fields ) {
			r[ k ] = fields[ k ];
		}
		write( p.id, r, false );
	}

	function remember( p, dismissed ) {
		if ( cfg.preview ) {
			return;
		}
		note( p, dismissed ? { d: Date.now() } : { t: Date.now() } );
		if ( 'session' === p.frequency ) {
			write( p.id, 1, true );
		}
	}

	// A button click or a sign-up: no reopen tab, and no more automatic opening when set to "never".
	function converted( rec ) {
		rec.converted = true;
		note( rec.cfg, { c: Date.now(), z: 0 } );
		hideTeaser( rec );
	}

	function bannerUp() {
		if ( ! cfg.consent ) {
			return false;
		}
		var els;
		try {
			els = document.querySelectorAll( cfg.consent );
		} catch ( e ) {
			return false;
		}
		for ( var i = 0; i < els.length; i++ ) {
			var cs = getComputedStyle( els[ i ] );
			if ( els[ i ].getClientRects().length && 'hidden' !== cs.visibility && parseFloat( cs.opacity ) > 0.05 ) {
				return true;
			}
		}
		return false;
	}

	function otherModalOpen() {
		var els = document.querySelectorAll( '.elementor-popup-modal, dialog[open]:not(.sps)' );
		for ( var i = 0; i < els.length; i++ ) {
			if ( els[ i ].getClientRects().length && 'none' !== getComputedStyle( els[ i ] ).display ) {
				return true;
			}
		}
		return false;
	}

	/* ---------- Analytics ---------- */

	function track( id, event ) {
		if ( cfg.preview || ! cfg.endpoint ) {
			return;
		}
		var body = new URLSearchParams( { id: id, event: event } );
		try {
			if ( navigator.sendBeacon && navigator.sendBeacon( cfg.endpoint, body ) ) {
				return;
			}
			fetch( cfg.endpoint, { method: 'POST', body: body, keepalive: true, credentials: 'omit' } );
		} catch ( e ) {}
	}

	/* ---------- Open and close ---------- */

	function preload( rec ) {
		var img = rec.el.querySelector( '.sps__img' );
		if ( img && 'lazy' === img.loading ) {
			img.loading = 'eager';
		}
	}

	function lock() {
		var root = document.documentElement;
		var bar = window.innerWidth - root.clientWidth;
		if ( bar > 0 ) {
			root.style.setProperty( '--sps-scrollbar', bar + 'px' );
			root.classList.add( 'sps-gutter' );
		}
		root.classList.add( 'sps-locked' );
	}

	function unlock() {
		document.documentElement.classList.remove( 'sps-locked', 'sps-gutter' );
		document.documentElement.style.removeProperty( '--sps-scrollbar' );
	}

	function open( rec, manual ) {
		var d = rec.el;
		if ( current || otherModalOpen() ) {
			return false;
		}
		if ( closing ) {
			clearTimeout( closingTimer );
			finish( closing );
		}
		current = rec;
		lastFocus = document.activeElement;
		preload( rec );

		if ( rec.cfg.modal ) {
			lock();
			if ( d.showModal ) {
				d.showModal();
			} else {
				d.setAttribute( 'open', '' );
			}
			var panel = d.querySelector( '.sps__panel' );
			if ( panel ) {
				panel.focus( { preventScroll: true } );
			}
		} else {
			// Non-modal corner card: open without moving focus away from what the visitor is doing.
			d.setAttribute( 'open', '' );
		}

		d.classList.remove( 'is-closing' );
		d.classList.add( 'is-open' );
		records.forEach( hideTeaser );

		rec.interested = false;
		startAutoClose( rec );

		if ( ! rec.seen ) {
			rec.seen = true;
			track( rec.cfg.id, 'impression' );
		}
		if ( ! manual || ! read( rec.cfg.id, false ) ) {
			remember( rec.cfg, false );
		}
		return true;
	}

	// Counts down only while the tab is visible and the visitor has shown no interest.
	function startAutoClose( rec ) {
		clearTimeout( rec.autoTimer );
		if ( rec.cfg.autoClose > 0 && ! rec.interested && ! document.hidden && current === rec ) {
			rec.autoTimer = setTimeout( function () {
				if ( current === rec ) {
					close( 'auto' );
				}
			}, rec.cfg.autoClose * 1000 );
		}
	}

	function finish( rec ) {
		var d = rec.el;
		var active = document.activeElement;
		var focusWasInside = ! active || active === document.body || d.contains( active );
		if ( closing === rec ) {
			closing = null;
		}
		clearTimeout( rec.autoTimer );
		d.classList.remove( 'is-closing', 'is-open' );
		if ( d.open && d.close ) {
			d.close();
		} else {
			d.removeAttribute( 'open' );
		}
		if ( rec.cfg.modal ) {
			unlock();
		}
		if ( focusWasInside && lastFocus && lastFocus.focus && document.contains( lastFocus ) ) {
			lastFocus.focus( { preventScroll: true } );
		}
		lastFocus = null;
		if ( rec.wantTeaser ) {
			rec.wantTeaser = false;
			showTeaser( rec );
		}
	}

	function close( how ) {
		var rec = current;
		if ( ! rec ) {
			return;
		}
		current = null;
		// Closing by itself is not the visitor saying no: "until closed once" still applies.
		if ( 'auto' !== how ) {
			remember( rec.cfg, true );
		}
		if ( ! cfg.preview ) {
			write( 'last', Date.now(), false );
		}
		if ( 'dismiss' === how ) {
			track( rec.cfg.id, 'close' );
		}
		if ( rec.cfg.teaser && 'click' !== how && ! rec.converted ) {
			note( rec.cfg, { z: 1 } );
			rec.wantTeaser = true;
		}

		var d = rec.el;
		var ms = reduced || d.classList.contains( 'sps--anim-none' ) || ! d.classList.contains( 'is-open' ) ? 0 : 0.7 * ( parseFloat( getComputedStyle( d ).getPropertyValue( '--sps-duration' ) ) || 0 );
		d.classList.remove( 'is-open' );
		if ( ms > 0 ) {
			d.classList.add( 'is-closing' );
			closing = rec;
			closingTimer = setTimeout( function () {
				finish( rec );
			}, ms );
		} else {
			finish( rec );
		}
	}

	/* ---------- Reopen tab ---------- */

	function showTeaser( rec ) {
		if ( ! rec.teaser || cfg.preview || current ) {
			return;
		}
		records.forEach( function ( r ) {
			if ( r !== rec ) {
				hideTeaser( r );
			}
		} );
		rec.teaser.hidden = false;
		requestAnimationFrame( function () {
			rec.teaser.classList.add( 'is-in' );
		} );
	}

	function hideTeaser( rec ) {
		if ( rec.teaser ) {
			rec.teaser.classList.remove( 'is-in' );
			rec.teaser.hidden = true;
		}
	}

	/* ---------- Sign-up form ---------- */

	function submit( rec, form ) {
		var status = form.querySelector( '.sps__status' );
		var email = form.elements.email;
		var consent = form.elements.consent;
		var button = form.querySelector( '.sps__submit' );
		var say = function ( text, bad ) {
			status.textContent = text;
			form.classList.toggle( 'is-error', !! bad );
		};

		if ( form.classList.contains( 'is-busy' ) ) {
			return;
		}
		if ( ! email.value.trim() || ! email.checkValidity() ) {
			email.setAttribute( 'aria-invalid', 'true' );
			say( i18n.invalid, true );
			email.focus();
			return;
		}
		email.removeAttribute( 'aria-invalid' );
		if ( ! consent.checked ) {
			consent.setAttribute( 'aria-invalid', 'true' );
			say( i18n.consent, true );
			consent.focus();
			return;
		}
		consent.removeAttribute( 'aria-invalid' );

		var done = function ( text ) {
			var p = document.createElement( 'p' );
			p.className = 'sps__done';
			p.tabIndex = -1;
			p.textContent = text;
			form.textContent = '';
			form.appendChild( p );
			form.classList.remove( 'is-error' );
			form.classList.add( 'is-done' );
			p.focus( { preventScroll: true } );
			converted( rec );
		};

		// An editor's preview never stores anything.
		if ( cfg.preview ) {
			done( form.getAttribute( 'data-success' ) || '' );
			return;
		}

		form.classList.add( 'is-busy' );
		button.disabled = true;
		say( i18n.sending, false );

		fetch( cfg.signup, {
			method: 'POST',
			credentials: 'omit',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( {
				id: rec.cfg.id,
				email: email.value.trim(),
				name: form.elements.name ? form.elements.name.value.trim() : '',
				consent: true,
				website: form.elements.website ? form.elements.website.value : '',
				page: location.pathname
			} )
		} ).then( function ( res ) {
			return res.json().then( function ( body ) {
				return { ok: res.ok, body: body || {} };
			} );
		} ).then( function ( res ) {
			form.classList.remove( 'is-busy' );
			button.disabled = false;
			if ( res.ok ) {
				done( res.body.message || form.getAttribute( 'data-success' ) || '' );
			} else {
				say( res.body.message || i18n.failed, true );
			}
		} ).catch( function () {
			form.classList.remove( 'is-busy' );
			button.disabled = false;
			say( i18n.failed, true );
		} );
	}

	/* ---------- Triggers ---------- */

	function arm( rec ) {
		var p = rec.cfg;
		var waiting = 0;
		var fire = function () {
			if ( autoShown || current || ! guardAllows() || ! inSchedule( p ) ) {
				return;
			}
			// Nobody is looking at a background tab: open when the visitor comes back to it.
			if ( document.hidden ) {
				var onShow = function () {
					if ( ! document.hidden ) {
						document.removeEventListener( 'visibilitychange', onShow );
						setTimeout( fire, 600 );
					}
				};
				document.addEventListener( 'visibilitychange', onShow );
				return;
			}
			// Never cover a cookie banner: wait until the visitor has answered it
			// (for up to ten minutes; after that this page view gets no popup).
			if ( bannerUp() ) {
				if ( ! waiting ) {
					var polls = 0;
					waiting = setInterval( function () {
						polls++;
						if ( ! bannerUp() || polls > 850 ) {
							clearInterval( waiting );
							if ( polls <= 850 ) {
								waiting = 0;
								setTimeout( fire, 600 );
							}
						}
					}, 700 );
				}
				return;
			}
			if ( open( rec, false ) ) {
				autoShown = true;
			}
		};

		if ( 'immediate' === p.trigger ) {
			// A moment's grace so a cookie banner that appears after load is seen.
			setTimeout( fire, cfg.consent ? 800 : 0 );
		} else if ( 'delay' === p.trigger ) {
			setTimeout( fire, Math.max( 0, p.delay ) * 1000 );
		} else if ( 'scroll' === p.trigger ) {
			var onScroll = function () {
				var room = document.documentElement.scrollHeight - window.innerHeight;
				if ( room <= 2 || window.scrollY + 2 >= room * p.scroll / 100 ) {
					window.removeEventListener( 'scroll', onScroll );
					fire();
				}
			};
			window.addEventListener( 'scroll', onScroll, { passive: true } );
			onScroll();
		} else if ( 'element' === p.trigger ) {
			var targets = [];
			try {
				targets = document.querySelectorAll( p.selector );
			} catch ( e ) {}
			if ( targets.length && 'IntersectionObserver' in window ) {
				var seenIo = new IntersectionObserver( function ( entries ) {
					for ( var i = 0; i < entries.length; i++ ) {
						if ( entries[ i ].isIntersecting ) {
							seenIo.disconnect();
							fire();
							return;
						}
					}
				}, { threshold: 0.25 } );
				for ( var t = 0; t < targets.length; t++ ) {
					seenIo.observe( targets[ t ] );
				}
			}
		} else if ( 'exit' === p.trigger ) {
			if ( window.matchMedia( '(pointer: fine)' ).matches ) {
				setTimeout( function () {
					var onOut = function ( e ) {
						if ( ! e.relatedTarget && e.clientY <= 0 ) {
							document.removeEventListener( 'mouseout', onOut );
							fire();
						}
					};
					document.addEventListener( 'mouseout', onOut );
				}, 2000 );
			} else {
				// Touch screens: a quick swipe back up after reading down the page.
				var deepest = 0;
				var trail = [];
				var onSwipe = function () {
					var y = window.scrollY;
					var now = Date.now();
					deepest = Math.max( deepest, y );
					trail.push( [ now, y ] );
					while ( trail.length && now - trail[ 0 ][ 0 ] > 250 ) {
						trail.shift();
					}
					if ( deepest > 600 && trail.length && trail[ 0 ][ 1 ] - y > 180 ) {
						window.removeEventListener( 'scroll', onSwipe );
						fire();
					}
				};
				window.addEventListener( 'scroll', onSwipe, { passive: true } );
			}
		} else if ( 'idle' === p.trigger ) {
			var lastActive = Date.now();
			var wake = function () {
				lastActive = Date.now();
			};
			var activity = [ 'mousemove', 'pointerdown', 'keydown', 'scroll', 'wheel', 'touchstart' ];
			activity.forEach( function ( ev ) {
				window.addEventListener( ev, wake, { passive: true } );
			} );
			var idleCheck = setInterval( function () {
				if ( ! document.hidden && Date.now() - lastActive >= p.idle * 1000 ) {
					clearInterval( idleCheck );
					activity.forEach( function ( ev ) {
						window.removeEventListener( ev, wake );
					} );
					fire();
				}
			}, 1000 );
		} else if ( 'return' === p.trigger ) {
			var awayAt = 0;
			var onVisible = function () {
				if ( document.hidden ) {
					awayAt = Date.now();
				} else if ( awayAt && Date.now() - awayAt >= 3000 ) {
					document.removeEventListener( 'visibilitychange', onVisible );
					setTimeout( fire, 600 );
				}
			};
			document.addEventListener( 'visibilitychange', onVisible );
		} else if ( 'pages' === p.trigger ) {
			if ( ( read( 'pv', true ) | 0 ) >= p.pages ) {
				setTimeout( fire, 1200 );
			}
		} else if ( 'site_time' === p.trigger ) {
			var start = read( 't0', true ) || Date.now();
			setTimeout( fire, Math.max( 800, start + p.siteTime * 1000 - Date.now() ) );
		}

		var idle = window.requestIdleCallback || function ( f ) {
			setTimeout( f, 1500 );
		};
		idle( function () {
			preload( rec );
		} );
	}

	function canFire( p ) {
		if ( 'selector' === p.trigger || 'manual' === p.trigger ) {
			return false;
		}
		if ( 'exit' === p.trigger ) {
			return p.exitTouch || window.matchMedia( '(pointer: fine)' ).matches;
		}
		return true;
	}

	function byId( id ) {
		for ( var i = 0; i < records.length; i++ ) {
			if ( records[ i ].cfg.id === id ) {
				return records[ i ];
			}
		}
		return null;
	}

	function openerId( el ) {
		var t = el.closest( 'a[href*="#safari-popup-"], [data-safari-popup], [class*="sps-open-"]' );
		if ( ! t ) {
			return 0;
		}
		var m = ( t.getAttribute( 'data-safari-popup' ) || '' ).match( /\d+/ ) ||
			( t.getAttribute( 'href' ) || '' ).match( /#safari-popup-(\d+)/ ) ||
			( typeof t.className === 'string' ? t.className : '' ).match( /sps-open-(\d+)/ );
		return m ? parseInt( m[ 1 ] || m[ 0 ], 10 ) : 0;
	}

	function onDocumentClick( e ) {
		if ( ! e.target.closest ) {
			return;
		}
		var rec = byId( openerId( e.target ) );
		if ( ! rec ) {
			for ( var i = 0; i < records.length; i++ ) {
				var sel = records[ i ].cfg.trigger === 'selector' && records[ i ].cfg.selector;
				try {
					if ( sel && e.target.closest( sel ) && ! records[ i ].el.contains( e.target ) ) {
						rec = records[ i ];
						break;
					}
				} catch ( err ) {}
			}
		}
		if ( rec ) {
			e.preventDefault();
			if ( rec === current || ! inSchedule( rec.cfg ) ) {
				return;
			}
			if ( current ) {
				// A link in one popup to another: swap them.
				close( 'click' );
			}
			open( rec, true );
			return;
		}
		if ( current && ! current.cfg.modal && current.cfg.outside && ! current.el.contains( e.target ) && ! e.target.closest( '.sps-teaser' ) ) {
			close( 'dismiss' );
		}
	}

	/* ---------- Wire-up ---------- */

	function bind( rec ) {
		var d = rec.el;

		d.addEventListener( 'cancel', function ( e ) {
			e.preventDefault();
			close( 'dismiss' );
		} );

		d.addEventListener( 'close', function () {
			if ( current === rec ) {
				current = null;
				finish( rec );
			}
		} );

		// Any sign of interest in the popup itself (not the dimmed page around it) stops the automatic close.
		var panel = d.querySelector( '.sps__panel' );
		[ 'pointerenter', 'focusin', 'input', 'touchstart' ].forEach( function ( ev ) {
			panel.addEventListener( ev, function ( e ) {
				if ( 'focusin' === ev && e.target === panel ) {
					return;
				}
				rec.interested = true;
				clearTimeout( rec.autoTimer );
			}, { passive: true } );
		} );

		var form = d.querySelector( '[data-sps-form]' );
		if ( form ) {
			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();
				submit( rec, form );
			} );
		}

		if ( rec.teaser ) {
			rec.teaser.querySelector( '.sps-teaser__open' ).addEventListener( 'click', function () {
				open( rec, true );
			} );
			rec.teaser.querySelector( '.sps-teaser__hide' ).addEventListener( 'click', function () {
				note( rec.cfg, { z: 0 } );
				hideTeaser( rec );
			} );
		}

		d.addEventListener( 'click', function ( e ) {
			if ( e.target === d ) {
				if ( rec.cfg.outside ) {
					close( 'dismiss' );
				}
				return;
			}
			if ( e.target.closest( '[data-sps-close]' ) ) {
				close( 'dismiss' );
				return;
			}
			var link = e.target.closest( '[data-sps-click]' );
			if ( link ) {
				track( rec.cfg.id, 'click' );
				converted( rec );
				if ( openerId( link ) ) {
					return;
				}
				var href = link.getAttribute( 'href' ) || '';
				var samePage = '#' === href.charAt( 0 ) || ( link.hash && link.pathname === location.pathname && link.host === location.host );
				if ( '_blank' === link.target || samePage ) {
					close( 'click' );
				} else {
					remember( rec.cfg, true );
				}
			}
		} );
	}

	function init() {
		var seen = {};
		var nodes = document.querySelectorAll( 'dialog.sps[data-sps]' );

		for ( var i = 0; i < nodes.length; i++ ) {
			var p;
			try {
				p = JSON.parse( nodes[ i ].getAttribute( 'data-sps' ) );
			} catch ( e ) {
				continue;
			}
			if ( seen[ p.id ] ) {
				nodes[ i ].parentNode.removeChild( nodes[ i ] );
				continue;
			}
			seen[ p.id ] = true;
			if ( nodes[ i ].parentNode !== document.body ) {
				document.body.appendChild( nodes[ i ] );
			}
			var rec = { el: nodes[ i ], cfg: p, seen: false, teaser: document.querySelector( '[data-sps-teaser="' + p.id + '"]' ) };
			if ( rec.teaser && rec.teaser.parentNode !== document.body ) {
				document.body.appendChild( rec.teaser );
			}
			records.push( rec );
			bind( rec );
		}

		if ( ! records.length ) {
			return;
		}

		if ( ! cfg.preview ) {
			// Pages seen and when this visit started, for the page-count and time-on-site triggers.
			write( 'pv', ( read( 'pv', true ) | 0 ) + 1, true );
			if ( ! read( 't0', true ) ) {
				write( 't0', Date.now(), true );
			}
		}

		document.addEventListener( 'click', onDocumentClick, true );
		document.addEventListener( 'visibilitychange', function () {
			if ( current ) {
				if ( document.hidden ) {
					clearTimeout( current.autoTimer );
				} else {
					startAutoClose( current );
				}
			}
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && current && ! current.cfg.modal ) {
				close( 'dismiss' );
			}
		} );

		if ( cfg.preview ) {
			var preview = byId( cfg.preview );
			if ( preview ) {
				open( preview, true );
			}
			return;
		}

		var fromHash = location.hash.match( /^#safari-popup-(\d+)$/ );
		if ( fromHash && byId( parseInt( fromHash[ 1 ], 10 ) ) && inSchedule( byId( parseInt( fromHash[ 1 ], 10 ) ).cfg ) ) {
			open( byId( parseInt( fromHash[ 1 ], 10 ) ), true );
			return;
		}

		var here = device();
		var candidates = records.filter( function ( r ) {
			var p = r.cfg;
			return p.devices.indexOf( here ) > -1 && canFire( p ) && inSchedule( p ) && frequencyAllows( p );
		} ).sort( function ( a, b ) {
			return b.cfg.priority - a.cfg.priority;
		} );

		if ( candidates.length ) {
			arm( candidates[ 0 ] );
		}

		// A reopen tab left from an earlier page, unless its popup is about to open by itself.
		var tabs = records.filter( function ( r ) {
			var saved = read( r.cfg.id, false ) || {};
			return r.teaser && r !== candidates[ 0 ] && saved.z && ! ( saved.c && 'never' === r.cfg.after ) && r.cfg.devices.indexOf( here ) > -1 && inSchedule( r.cfg );
		} ).sort( function ( a, b ) {
			return b.cfg.priority - a.cfg.priority;
		} );
		if ( tabs.length ) {
			showTeaser( tabs[ 0 ] );
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
