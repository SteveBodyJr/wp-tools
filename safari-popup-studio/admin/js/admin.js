/**
 * Safari Popup Studio: admin screens. Vanilla JS; wp.media is used for the
 * Media Library picker only.
 */
( function () {
	'use strict';

	var data = window.SafariPopupAdmin || { library: {}, widths: {}, i18n: {} };
	var i18n = data.i18n || {};

	function $( sel, root ) {
		return ( root || document ).querySelector( sel );
	}

	function $$( sel, root ) {
		return Array.prototype.slice.call( ( root || document ).querySelectorAll( sel ) );
	}

	/* ---------- Shared: confirmations, copy buttons, checklist filters ---------- */

	document.addEventListener( 'click', function ( e ) {
		var link = e.target.closest( 'a[data-spsa-confirm]' );
		if ( link && ! window.confirm( 'signup' === link.getAttribute( 'data-spsa-confirm' ) ? i18n.confirmSignup : i18n.confirmDelete ) ) {
			e.preventDefault();
		}
		var copy = e.target.closest( '[data-copy]' );
		if ( copy && navigator.clipboard ) {
			navigator.clipboard.writeText( copy.getAttribute( 'data-copy' ) ).then( function () {
				var old = copy.textContent;
				copy.textContent = i18n.copied;
				setTimeout( function () {
					copy.textContent = old;
				}, 1400 );
			} );
		}
	} );

	$$( 'form[data-spsa-confirm]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			if ( ! window.confirm( 'signups' === form.getAttribute( 'data-spsa-confirm' ) ? i18n.confirmSignups : i18n.confirmClear ) ) {
				e.preventDefault();
			}
		} );
	} );

	$$( '.spsa-check__filter' ).forEach( function ( input ) {
		input.addEventListener( 'input', function () {
			var q = input.value.trim().toLowerCase();
			$$( 'label', input.parentNode ).forEach( function ( label ) {
				label.hidden = q && label.textContent.toLowerCase().indexOf( q ) === -1;
			} );
		} );
	} );

	/* ---------- Analytics chart tooltip ---------- */

	var chart = $( '#spsa-chart' );
	if ( chart ) {
		var tip = $( '#spsa-tip' );
		var showTip = function ( g ) {
			var parts = ( g.getAttribute( 'data-tip' ) || '' ).split( '|' );
			var box = g.getBoundingClientRect();
			var host = chart.getBoundingClientRect();
			$$( '.spsa-chart__day.is-active', chart ).forEach( function ( el ) {
				el.classList.remove( 'is-active' );
			} );
			g.classList.add( 'is-active' );
			tip.innerHTML = '';
			var title = document.createElement( 'strong' );
			title.textContent = parts[ 0 ];
			tip.appendChild( title );
			[ [ 'views', 1 ], [ 'clicks', 2 ], [ 'ctr', 3 ] ].forEach( function ( row ) {
				var line = document.createElement( 'span' );
				var val = document.createElement( 'b' );
				line.textContent = tip.getAttribute( 'data-' + row[ 0 ] );
				val.textContent = parts[ row[ 1 ] ];
				line.appendChild( val );
				tip.appendChild( line );
			} );
			tip.hidden = false;
			tip.style.left = Math.min( Math.max( box.left - host.left + box.width / 2, 80 ), host.width - 80 ) + 'px';
			tip.style.top = Math.max( box.top - host.top + 20, 60 ) + 'px';
		};
		$$( '.spsa-chart__day', chart ).forEach( function ( g ) {
			g.addEventListener( 'mouseenter', function () {
				showTip( g );
			} );
		} );
		chart.addEventListener( 'mouseleave', function () {
			tip.hidden = true;
			$$( '.spsa-chart__day.is-active', chart ).forEach( function ( el ) {
				el.classList.remove( 'is-active' );
			} );
		} );
	}

	/* ---------- Editor ---------- */

	var form = $( '#spsa-form' );
	if ( ! form ) {
		return;
	}

	var popup = $( '.sps--preview' );
	var stage = $( '#spsa-stage' );
	var viewport = $( '#spsa-viewport' );
	var dirty = false;

	function field( name ) {
		return form.elements[ 'sps[' + name + ']' ];
	}

	function value( name ) {
		var el = field( name );
		if ( ! el ) {
			return '';
		}
		if ( el instanceof RadioNodeList ) {
			return el.value;
		}
		if ( 'checkbox' === el.type ) {
			return el.checked ? el.value : '';
		}
		return el.value;
	}

	/* Tabs */
	var tabs = $$( '.spsa-tab' );
	function selectTab( tab, focus ) {
		tabs.forEach( function ( t ) {
			var on = t === tab;
			t.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			t.classList.toggle( 'nav-tab-active', on );
			t.tabIndex = on ? 0 : -1;
			$( '#' + t.getAttribute( 'aria-controls' ) ).hidden = ! on;
		} );
		$( '#spsa-tab-field' ).value = tab.getAttribute( 'data-tab' );
		if ( focus ) {
			tab.focus();
		}
	}
	tabs.forEach( function ( tab, i ) {
		tab.tabIndex = 'true' === tab.getAttribute( 'aria-selected' ) ? 0 : -1;
		tab.addEventListener( 'click', function () {
			selectTab( tab );
		} );
		tab.addEventListener( 'keydown', function ( e ) {
			var next = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[ e.key ];
			if ( next ) {
				e.preventDefault();
				selectTab( tabs[ ( i + next + tabs.length ) % tabs.length ], true );
			}
		} );
	} );

	/* Text helpers */
	function escapeHtml( s ) {
		var div = document.createElement( 'div' );
		div.textContent = s;
		return div.innerHTML;
	}

	function richText( s ) {
		var safe = escapeHtml( s.trim() ).replace( /&lt;(\/?)(strong|em)&gt;/g, '<$1$2>' ).replace( /&lt;br\s*\/?&gt;/g, '<br>' );
		return safe ? safe.split( /\n{2,}/ ).map( function ( p ) {
			return '<p>' + p.replace( /\n/g, '<br>' ) + '</p>';
		} ).join( '' ) : '';
	}

	function hexToRgba( hex, alpha ) {
		var h = ( hex || '#000000' ).replace( '#', '' );
		if ( 3 === h.length ) {
			h = h[ 0 ] + h[ 0 ] + h[ 1 ] + h[ 1 ] + h[ 2 ] + h[ 2 ];
		}
		var n = parseInt( h, 16 ) || 0;
		return 'rgba(' + ( ( n >> 16 ) & 255 ) + ',' + ( ( n >> 8 ) & 255 ) + ',' + ( n & 255 ) + ',' + alpha + ')';
	}

	function luminance( hex ) {
		var h = ( hex || '#000000' ).replace( '#', '' );
		var n = parseInt( h, 16 ) || 0;
		return [ ( n >> 16 ) & 255, ( n >> 8 ) & 255, n & 255 ].map( function ( c ) {
			c /= 255;
			return c <= 0.03928 ? c / 12.92 : Math.pow( ( c + 0.055 ) / 1.055, 2.4 );
		} ).reduce( function ( sum, c, i ) {
			return sum + c * [ 0.2126, 0.7152, 0.0722 ][ i ];
		}, 0 );
	}

	function contrast( a, b ) {
		var l1 = luminance( a );
		var l2 = luminance( b );
		return ( Math.max( l1, l2 ) + 0.05 ) / ( Math.min( l1, l2 ) + 0.05 );
	}

	function swapClass( prefix, val ) {
		popup.className = popup.className.split( ' ' ).filter( function ( c ) {
			return c.indexOf( prefix ) !== 0;
		} ).join( ' ' ) + ' ' + prefix + val;
	}

	/* Image state */
	var img = $( '.sps__img', popup );
	var credit = $( '.sps__credit', popup );
	var autoCredit = credit ? credit.textContent : '';
	var thumb = $( '#spsa-media-thumb' );
	var bundledBox = $( '.spsa-bundled' );

	function setImage( src, srcset, credits ) {
		if ( img ) {
			img.src = src;
			if ( srcset ) {
				img.setAttribute( 'srcset', srcset );
			} else {
				img.removeAttribute( 'srcset' );
			}
		}
		if ( thumb ) {
			thumb.src = src;
			thumb.hidden = ! src;
		}
		autoCredit = credits || '';
		update();
	}

	function useBundled() {
		var key = value( 'image_bundled' );
		var photo = data.library[ key ];
		if ( photo ) {
			setImage( photo.src, photo.srcset, photo.credit_line );
		}
	}

	/* Live preview */
	function update() {
		var template = value( 'template' );

		[ 'eyebrow', 'headline' ].forEach( function ( k ) {
			var el = $( 'headline' === k ? '.sps__title' : '.sps__eyebrow', popup );
			if ( el ) {
				el.textContent = value( k );
			}
		} );

		$( '.sps__text', popup ).innerHTML = richText( value( 'description' ) );
		$( '.sps__badge strong', popup ).textContent = value( 'offer_label' );
		$( '.sps__badge span', popup ).textContent = value( 'offer_note' );
		$( '.sps__expiry span', popup ).textContent = value( 'expiry_text' );
		$( '.sps__actions .sps__cta span', popup ).textContent = value( 'cta_label' );
		$( '.sps__link', popup ).textContent = value( 'secondary_label' );

		var formTexts = data.formDefaults || {};
		var setText = function ( sel, key ) {
			var el = $( sel, popup );
			if ( el ) {
				el.textContent = value( key ) || formTexts[ key ] || '';
			}
		};
		setText( '.sps__field:not(.sps__field--name) .sps__label', 'form_email_label' );
		setText( '.sps__submit span', 'form_button' );
		setText( '.sps__consent-text', 'form_consent' );
		var emailInput = $( '.sps__form input[type="email"]', popup );
		if ( emailInput ) {
			emailInput.placeholder = value( 'form_placeholder' ) || formTexts.form_placeholder || '';
		}
		var nameField = $( '.sps__field--name', popup );
		if ( nameField ) {
			nameField.hidden = ! value( 'form_name' );
		}
		var formFields = $( '.spsa-form-fields' );
		if ( formFields ) {
			formFields.hidden = ! value( 'form' );
		}

		var facts = $( '.sps__facts', popup );
		facts.innerHTML = '';
		value( 'facts' ).split( '\n' ).map( function ( l ) {
			return l.trim();
		} ).filter( Boolean ).slice( 0, 3 ).forEach( function ( line ) {
			var li = document.createElement( 'li' );
			var at = line.indexOf( ':' );
			var strong = document.createElement( 'strong' );
			if ( at > -1 ) {
				var span = document.createElement( 'span' );
				span.textContent = line.slice( 0, at ).trim();
				li.appendChild( span );
				strong.textContent = line.slice( at + 1 ).trim();
			} else {
				strong.textContent = line;
			}
			li.appendChild( strong );
			facts.appendChild( li );
		} );

		if ( credit ) {
			credit.textContent = value( 'image_credit' ) || autoCredit;
			credit.hidden = ! value( 'show_credit' ) || ! credit.textContent;
		}
		if ( img ) {
			img.alt = value( 'image_alt' );
		}

		var s = popup.style;
		s.setProperty( '--sps-bg', value( 'bg_color' ) );
		s.setProperty( '--sps-text', value( 'text_color' ) );
		s.setProperty( '--sps-accent', value( 'accent_color' ) );
		s.setProperty( '--sps-on-accent', value( 'button_text_color' ) );
		s.setProperty( '--sps-label', value( 'label_color' ) );
		s.setProperty( '--sps-overlay', hexToRgba( value( 'overlay_color' ), ( parseInt( value( 'overlay_opacity' ), 10 ) || 0 ) / 100 ) );
		s.setProperty( '--sps-width', value( 'width' ) + 'px' );
		s.setProperty( '--sps-height', parseInt( value( 'height' ), 10 ) >= 280 ? value( 'height' ) + 'px' : 'auto' );
		s.setProperty( '--sps-duration', value( 'duration' ) + 'ms' );

		swapClass( 'sps--anim-', value( 'animation' ) );
		swapClass( 'sps--close-', value( 'close_style' ) );
		swapClass( 'sps--font-', value( 'font' ) );
		swapClass( 'sps--pos-', value( 'image_position' ) );
		swapClass( 'sps--btn-', 'auto' === value( 'button_style' ) ? ( 'photo' === template ? 'outline' : 'solid' ) : value( 'button_style' ) );
		swapClass( 'sps--shadow-', value( 'shadow' ) );
		swapClass( 'sps--frame-', value( 'frame' ) );
		swapClass( 'sps--tone-', value( 'tone' ) );
		popup.classList.toggle( 'sps--align-center', 'center' === value( 'align' ) );
		popup.classList.toggle( 'sps--blur', !! value( 'blur' ) );
		popup.classList.toggle( 'sps--has-form', !! value( 'form' ) );
		[ 'cinematic', 'fullbleed', 'split', 'offer', 'destination', 'minimal', 'photo' ].forEach( function ( t ) {
			popup.classList.toggle( 'sps--' + t, t === template );
		} );
		var corner = ( 'minimal' === template || 'photo' === template ) && 0 === value( 'placement' ).indexOf( 'corner' );
		popup.classList.toggle( 'sps--corner', corner );
		popup.classList.toggle( 'sps--corner-left', corner && 'corner-left' === value( 'placement' ) );
		popup.classList.toggle( 'sps--fixed-height', parseInt( value( 'height' ), 10 ) >= 280 );

		$$( '.spsa-only' ).forEach( function ( el ) {
			el.hidden = el.getAttribute( 'data-only' ).split( ' ' ).indexOf( template ) === -1;
		} );
		$$( '.spsa-only-trigger' ).forEach( function ( el ) {
			el.hidden = el.getAttribute( 'data-trigger' ).split( ' ' ).indexOf( value( 'trigger' ) ) === -1;
		} );
		var specific = $( '.spsa-scope-specific' );
		if ( specific ) {
			specific.hidden = 'specific' !== value( 'scope' );
		}
		if ( bundledBox ) {
			bundledBox.classList.toggle( 'is-overridden', parseInt( value( 'image_id' ), 10 ) > 0 );
		}

		var warn = $( '#spsa-contrast' );
		var notes = [];
		if ( contrast( value( 'text_color' ), value( 'bg_color' ) ) < 4.5 ) {
			notes.push( i18n.lowText );
		}
		if ( contrast( value( 'button_text_color' ), value( 'accent_color' ) ) < 4.5 ) {
			notes.push( i18n.lowButton );
		}
		if ( contrast( value( 'label_color' ), value( 'bg_color' ) ) < 4.5 ) {
			notes.push( i18n.lowLabel );
		}
		warn.hidden = ! notes.length;
		warn.textContent = notes.length ? notes.join( i18n.and ) + ': ' + i18n.lowContrast : '';

		$$( '.spsa-field--range output' ).forEach( function ( out ) {
			var input = $( '#' + out.getAttribute( 'for' ) );
			out.textContent = input.value + out.getAttribute( 'data-unit' );
		} );
	}

	/* Device sizes and scaling */
	var sizes = { desktop: [ 1280, 800 ], tablet: [ 834, 1000 ], mobile: [ 390, 780 ] };
	var device = 'desktop';

	function fit() {
		var size = sizes[ device ];
		var avail = viewport.clientWidth;
		var maxH = Math.max( 320, window.innerHeight - 240 );
		var scale = Math.min( avail / size[ 0 ], maxH / size[ 1 ], 1 );
		stage.style.width = size[ 0 ] + 'px';
		stage.style.height = size[ 1 ] + 'px';
		stage.style.setProperty( '--spsa-stage-h', size[ 1 ] + 'px' );
		stage.style.transformOrigin = 'top center';
		stage.style.transform = 'translateX(-50%) scale(' + scale + ')';
		stage.setAttribute( 'data-device', device );
		viewport.style.height = Math.round( size[ 1 ] * scale ) + 'px';
	}

	$$( '.spsa-seg__btn' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			device = btn.getAttribute( 'data-device' );
			$$( '.spsa-seg__btn' ).forEach( function ( b ) {
				b.setAttribute( 'aria-pressed', b === btn ? 'true' : 'false' );
			} );
			fit();
			replay();
		} );
	} );

	function replay() {
		popup.classList.remove( 'is-open' );
		void popup.offsetWidth; // Restart the CSS animation.
		popup.classList.add( 'is-open' );
		if ( img ) {
			img.style.animation = 'none';
			void img.offsetWidth;
			img.style.animation = '';
		}
	}

	$( '#spsa-replay' ).addEventListener( 'click', replay );
	window.addEventListener( 'resize', fit );

	/* Colour sets */
	$$( '.spsa-preset' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var set = ( data.presets || {} )[ btn.getAttribute( 'data-preset' ) ];
			if ( ! set ) {
				return;
			}
			Object.keys( set ).forEach( function ( key ) {
				var picker = field( key );
				if ( picker ) {
					picker.value = set[ key ];
					picker.parentNode.querySelector( '.spsa-color__hex' ).value = set[ key ];
				}
			} );
			dirty = true;
			update();
		} );
	} );

	/* Inputs */
	form.addEventListener( 'input', function ( e ) {
		dirty = true;
		if ( e.target.classList.contains( 'spsa-color__hex' ) ) {
			var picker = e.target.parentNode.querySelector( 'input[type="color"]' );
			if ( /^#[0-9a-f]{6}$/i.test( e.target.value ) ) {
				picker.value = e.target.value;
			}
		} else if ( 'color' === e.target.type ) {
			e.target.parentNode.querySelector( '.spsa-color__hex' ).value = e.target.value;
		}
		update();
	} );

	form.addEventListener( 'change', function ( e ) {
		dirty = true;
		var name = e.target.name;
		if ( 'sps[template]' === name ) {
			var width = data.widths[ e.target.value ];
			if ( width ) {
				field( 'width' ).value = width;
			}
			update();
			replay();
		} else if ( 'sps[image_bundled]' === name ) {
			field( 'image_id' ).value = 0;
			$( '#spsa-media-clear' ).hidden = true;
			useBundled();
		} else if ( 'sps[animation]' === name || 'sps[placement]' === name ) {
			update();
			replay();
		} else {
			update();
		}
	} );

	form.addEventListener( 'submit', function () {
		dirty = false;
	} );

	window.addEventListener( 'beforeunload', function ( e ) {
		if ( dirty ) {
			e.preventDefault();
			e.returnValue = i18n.unsaved;
		}
	} );

	/* Media Library */
	var frame = null;
	$( '#spsa-media-pick' ).addEventListener( 'click', function () {
		if ( ! window.wp || ! wp.media ) {
			return;
		}
		if ( ! frame ) {
			frame = wp.media( {
				title: i18n.chooseImage,
				button: { text: i18n.useImage },
				library: { type: 'image' },
				multiple: false
			} );
			frame.on( 'select', function () {
				var att = frame.state().get( 'selection' ).first().toJSON();
				var size = att.sizes && ( att.sizes.large || att.sizes.full );
				field( 'image_id' ).value = att.id;
				$( '#spsa-media-clear' ).hidden = false;
				dirty = true;
				setImage( size ? size.url : att.url, '', att.caption || '' );
				if ( img && ! value( 'image_alt' ) ) {
					img.alt = att.alt || '';
				}
			} );
		}
		frame.open();
	} );

	$( '#spsa-media-clear' ).addEventListener( 'click', function () {
		field( 'image_id' ).value = 0;
		this.hidden = true;
		dirty = true;
		useBundled();
	} );

	update();
	fit();
	replay();
}() );
