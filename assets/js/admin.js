/*! Text.lk admin — (c) Text.lk. GPLv2 or later. No dependencies. */
( function () {
	'use strict';

	var cfg = window.textlkAdmin || { samples: {}, i18n: {} };
	var i18n = cfg.i18n || {};
	var samples = cfg.samples || {};

	/* ---------------- SMS length (GSM-7 vs Unicode) ---------------- */

	var GSM = '@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà';
	var GSM_EXT = '^{}\\[~]|€';

	function count( text ) {
		var gsm = true;
		var units = 0;
		for ( var i = 0; i < text.length; i++ ) {
			var ch = text.charAt( i );
			if ( GSM.indexOf( ch ) !== -1 ) {
				units += 1;
			} else if ( GSM_EXT.indexOf( ch ) !== -1 ) {
				units += 2;
			} else {
				gsm = false;
				break;
			}
		}
		if ( ! gsm ) {
			units = text.length;
		}
		var single = gsm ? 160 : 70;
		var multi = gsm ? 153 : 67;
		var parts = units === 0 ? 0 : units <= single ? 1 : Math.ceil( units / multi );
		return { units: units, parts: parts, unicode: ! gsm };
	}

	/* ---------------- Template preview ---------------- */

	// Same rule as TextLK\Template: [key] → value; unknown tokens stay as typed.
	function render( text ) {
		var unknown = [];
		var out = text.replace( /\[([a-z0-9_]+)\]/gi, function ( whole, key ) {
			if ( Object.prototype.hasOwnProperty.call( samples, key ) ) {
				return samples[ key ];
			}
			if ( unknown.indexOf( whole ) === -1 ) {
				unknown.push( whole );
			}
			return whole;
		} );
		return { text: out, unknown: unknown };
	}

	function el( tag, cls ) {
		var n = document.createElement( tag );
		n.className = cls;
		return n;
	}

	var last = null;

	Array.prototype.forEach.call( document.querySelectorAll( '.textlk-sms' ), function ( ta ) {
		var wrap = el( 'div', 'textlk-sms-meta' );
		var counter = el( 'span', 'textlk-counter' );
		var warn = el( 'span', 'textlk-unknown' );
		var bubble = el( 'div', 'textlk-bubble' );
		bubble.setAttribute( 'aria-live', 'polite' );
		wrap.appendChild( counter );
		wrap.appendChild( warn );
		ta.parentNode.insertBefore( wrap, ta.nextSibling );
		wrap.parentNode.insertBefore( bubble, wrap.nextSibling );
		// A message's own placeholder bar goes right under it, above the count and preview.
		var own = ta.parentNode.querySelector( ':scope > [data-textlk-chipbar]' );
		if ( own ) {
			ta.parentNode.insertBefore( own, ta.nextSibling );
		}

		function update() {
			var hasTokens = /\[[a-z0-9_]+\]/i.test( ta.value );
			var r = render( ta.value );
			// Count what is actually sent (placeholders filled in), since that is what is billed.
			var c = count( hasTokens ? r.text : ta.value );
			counter.textContent = ( i18n.parts || '%1$d characters · %2$d SMS' ).replace( '%1$d', c.units ).replace( '%2$d', c.parts ) + ( c.unicode ? ' · Unicode' : '' );
			counter.classList.toggle( 'is-long', c.parts > 1 );
			warn.textContent = r.unknown.length ? ( i18n.unknown || 'Unknown placeholder:' ) + ' ' + r.unknown.join( ' ' ) : '';
			bubble.hidden = ! hasTokens || ! ta.value.trim();
			bubble.textContent = r.text;
		}
		ta.addEventListener( 'input', update );
		ta.addEventListener( 'focus', function () {
			last = ta;
			moveChips( ta );
		} );
		update();
	} );

	// Send SMS: show the name options only while the message uses a name placeholder.
	var personal = document.querySelector( '[data-textlk-personal]' );
	var sendBox = document.getElementById( 'textlk_message' );
	if ( personal && sendBox ) {
		var togglePersonal = function () {
			personal.hidden = ! /\[(first|last)_name\]/.test( sendBox.value );
		};
		sendBox.addEventListener( 'input', togglePersonal );
		togglePersonal();
	}

	// Placeholder bar follows the message being edited, so it is always right under the cursor's textarea.
	var chipbar = document.querySelector( '[data-textlk-chipbar]' );
	var chipcard = document.querySelector( '[data-textlk-chipcard]' );
	function moveChips( ta ) {
		if ( chipbar && ta.closest( 'form' ) === chipbar.closest( 'form' ) && ta.nextSibling !== chipbar ) {
			ta.parentNode.insertBefore( chipbar, ta.nextSibling );
		}
	}
	if ( chipbar && chipcard ) {
		var first = chipcard.closest( 'form' ).querySelector( '.textlk-sms' );
		if ( first ) {
			chipcard.hidden = true;
			last = first;
			moveChips( first );
		}
	}
	// Keep the textarea's cursor and focus when a chip is pressed.
	document.addEventListener( 'mousedown', function ( e ) {
		if ( e.target.closest && e.target.closest( '[data-textlk-chipbar] .textlk-chip' ) ) {
			e.preventDefault();
		}
	} );

	/* ---------------- Clicks: placeholder chips, confirmations ---------------- */

	/* data-show-when="name" (switch on / select not empty) or "name=value": hide until it applies. */
	var dependents = document.querySelectorAll( '[data-show-when]' );
	function applyShowWhen() {
		Array.prototype.forEach.call( dependents, function ( el ) {
			var rule = el.getAttribute( 'data-show-when' ).split( '=' );
			var field = document.querySelector( '[name="' + rule[ 0 ] + '"]:not([type=hidden])' );
			if ( ! field ) {
				return;
			}
			var on = field.type === 'checkbox' ? field.checked : ( rule.length > 1 ? field.value === rule[ 1 ] : '' !== field.value );
			el.hidden = ! on;
		} );
	}
	// Chart tooltips: hover or keyboard focus on a day shows its value.
	Array.prototype.forEach.call( document.querySelectorAll( '[data-textlk-chart]' ), function ( chart ) {
		var tip = chart.querySelector( '.textlk-tip' );
		function show( e ) {
			var t = e.target.getAttribute && e.target.getAttribute( 'data-tip' );
			if ( ! t ) {
				return;
			}
			var box = chart.getBoundingClientRect();
			var r = e.target.getBoundingClientRect();
			tip.textContent = t;
			tip.hidden = false;
			var x = r.left - box.left + r.width / 2 - tip.offsetWidth / 2;
			tip.style.left = Math.max( 0, Math.min( x, box.width - tip.offsetWidth ) ) + 'px';
			tip.style.top = '0px';
			e.target.classList.add( 'is-active' );
		}
		function hide( e ) {
			tip.hidden = true;
			if ( e.target.classList ) {
				e.target.classList.remove( 'is-active' );
			}
		}
		chart.addEventListener( 'mouseover', show );
		chart.addEventListener( 'focusin', show );
		chart.addEventListener( 'mouseout', hide );
		chart.addEventListener( 'focusout', hide );
	} );

	// Order statuses: fade the ones that are switched off.
	document.addEventListener( 'change', function ( e ) {
		var row = e.target.closest && e.target.closest( '.textlk-status-row' );
		if ( row && e.target.type === 'checkbox' ) {
			row.classList.toggle( 'is-off', ! e.target.checked );
		}
	} );
	if ( dependents.length ) {
		document.addEventListener( 'change', applyShowWhen );
		applyShowWhen();
	}

	document.addEventListener( 'click', function ( e ) {
		var chip = e.target.closest( '.textlk-chip' );
		if ( chip && ! last ) {
			// Nothing focused yet: use the message this bar sits under.
			var near = chip.closest( 'td, p, .textlk-card' );
			last = near ? near.querySelector( '.textlk-sms' ) : null;
			if ( last ) {
				last.selectionStart = last.selectionEnd = last.value.length;
			}
		}
		if ( chip && last ) {
			var token = chip.getAttribute( 'data-insert' );
			var s = last.selectionStart || 0;
			var t = last.selectionEnd || 0;
			last.value = last.value.slice( 0, s ) + token + last.value.slice( t );
			last.focus();
			last.selectionStart = last.selectionEnd = s + token.length;
			last.dispatchEvent( new Event( 'input' ) );
			return;
		}
		var confirmEl = e.target.closest( '[data-confirm]' );
		if ( confirmEl && ! window.confirm( confirmEl.getAttribute( 'data-confirm' ) ) ) {
			e.preventDefault();
		}
	} );

	/* ---------------- Widget appearance preview ---------------- */

	// Same rule as Widget::text_on(): white or near-black text, whichever contrasts more.
	function textOn( hex ) {
		var lum = 0;
		[ 0.2126, 0.7152, 0.0722 ].forEach( function ( w, i ) {
			var c = parseInt( hex.substr( 1 + i * 2, 2 ), 16 ) / 255;
			lum += w * ( c <= 0.03928 ? c / 12.92 : Math.pow( ( c + 0.055 ) / 1.055, 2.4 ) );
		} );
		return 1.05 / ( lum + 0.05 ) >= ( lum + 0.05 ) / 0.066 ? '#ffffff' : '#1d2327';
	}

	var styleSet = document.querySelector( '[data-textlk-style]' );
	if ( styleSet ) {
		var accent = document.getElementById( 'textlk_w_accent' );
		var radius = document.getElementById( 'textlk_w_radius' );
		var radiusOut = document.querySelector( '[data-textlk-radius-out]' );
		var preview = document.querySelector( '[data-textlk-preview]' );
		var paint = function () {
			var branded = !! styleSet.querySelector( 'input[value="branded"]:checked' );
			Array.prototype.forEach.call( document.querySelectorAll( '[data-textlk-branded]' ), function ( row ) {
				row.hidden = ! branded;
			} );
			preview.style.setProperty( '--textlk-accent', accent.value );
			preview.style.setProperty( '--textlk-on-accent', textOn( accent.value ) );
			preview.style.setProperty( '--textlk-radius', radius.value + 'px' );
			radiusOut.textContent = radius.value;
		};
		[ styleSet, accent, radius ].forEach( function ( n ) {
			n.addEventListener( 'input', paint );
			n.addEventListener( 'change', paint );
		} );
		paint();
	}

	/* ---------------- Live balance ---------------- */

	var balanceEls = document.querySelectorAll( '[data-textlk-balance]' );
	var refreshBtn = document.querySelector( '[data-textlk-refresh]' );

	function showBalance( data ) {
		var header = document.querySelector( '[data-textlk-status]' );
		if ( header ) {
			header.textContent = '';
			var pill = el( 'span', 'textlk-pill ' + ( data.ok ? 'is-on' : 'is-error' ) );
			pill.textContent = data.ok ? i18n.connected : i18n.problem;
			header.appendChild( pill );
			if ( data.ok ) {
				var b = el( 'span', 'textlk-header-balance' );
				var strong = document.createElement( 'strong' );
				strong.textContent = data.balance;
				b.appendChild( strong );
				b.appendChild( document.createTextNode( ' ' + i18n.credits ) );
				header.appendChild( b );
			}
		}
		Array.prototype.forEach.call( document.querySelectorAll( '[data-textlk-balance]' ), function ( n ) {
			n.textContent = data.ok ? data.balance : '—';
		} );
		var cardPill = document.querySelector( '[data-textlk-pill]' );
		if ( cardPill ) {
			cardPill.className = 'textlk-pill ' + ( data.ok ? 'is-on' : 'is-error' );
			cardPill.textContent = data.ok ? i18n.connected : i18n.problem;
		}
	}

	function loadBalance( refresh ) {
		if ( ! cfg.hasKey || ! window.fetch ) {
			return;
		}
		var body = new window.FormData();
		body.append( 'action', 'textlk_balance' );
		body.append( '_ajax_nonce', cfg.nonce );
		if ( refresh ) {
			body.append( 'refresh', '1' );
		}
		if ( refreshBtn ) {
			refreshBtn.disabled = true;
		}
		window.fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( j ) {
				if ( j && j.success && j.data ) {
					showBalance( j.data );
				}
			} )
			.catch( function () {} )
			.then( function () {
				if ( refreshBtn ) {
					refreshBtn.disabled = false;
				}
			} );
	}

	if ( refreshBtn ) {
		refreshBtn.addEventListener( 'click', function () {
			loadBalance( true );
		} );
	}
	// Fill in the balance when the page rendered without a cached value.
	var unknownStatus = cfg.hasKey && document.querySelector( '[data-textlk-status] .is-off' );
	var emptyCard = balanceEls.length && balanceEls[ 0 ].textContent === '—';
	if ( unknownStatus || emptyCard ) {
		loadBalance( false );
	}
}() );
