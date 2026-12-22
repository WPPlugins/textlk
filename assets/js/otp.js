/*! Text.lk OTP widget — (c) Text.lk. GPLv2 or later. No dependencies. */
( function () {
	'use strict';

	var cfg = window.textlkOtp;
	if ( ! cfg || ! window.fetch ) {
		return;
	}

	function post( path, body, retried ) {
		body._tlk = cfg.nonce;
		return fetch( cfg.endpoint + path, {
			method: 'POST',
			credentials: 'same-origin',
			headers: cfg.restNonce
				? { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.restNonce } // Signed-in requests (My Account).
				: { 'Content-Type': 'application/json' },
			body: JSON.stringify( body )
		} ).then( function ( r ) {
			return r.json().catch( function () {
				return { ok: false, message: cfg.i18n.error };
			} );
		} ).then( function ( res ) {
			// Page came from a cache and its token expired (or the user's login state differs): get a fresh one, retry once.
			if ( res && res.code === 'textlk_nonce' && ! retried ) {
				return fetch( cfg.endpoint + 'nonce', { credentials: 'same-origin', cache: 'no-store' } )
					.then( function ( r ) {
						return r.json();
					} )
					.then( function ( j ) {
						if ( j && j.nonce ) {
							cfg.nonce = j.nonce;
							return post( path, body, true );
						}
						return res;
					}, function () {
						return res;
					} );
			}
			return res;
		} );
	}

	/* ---------------- CAPTCHA (optional) ---------------- */

	var cap = cfg.captcha;
	var capApi = function () {
		if ( ! cap ) {
			return null;
		}
		if ( cap.provider === 'turnstile' ) {
			return window.turnstile || null;
		}
		if ( cap.provider === 'hcaptcha' ) {
			return window.hcaptcha || null;
		}
		return window.grecaptcha && window.grecaptcha.render ? window.grecaptcha : null;
	};

	function renderCaptchas() {
		var api = capApi();
		if ( ! api || cap.provider === 'recaptcha_v3' ) {
			return;
		}
		var slots = document.querySelectorAll( '.textlk-otp-captcha:not([data-id])' );
		for ( var i = 0; i < slots.length; i++ ) {
			if ( slots[ i ].closest( 'dialog:not([open]), [hidden]' ) ) {
				continue; // Rendered when its popup or panel is shown.
			}
			var id = api.render( slots[ i ], { sitekey: cap.siteKey } );
			slots[ i ].setAttribute( 'data-id', String( id ) );
		}
	}
	// Provider scripts call this when loaded (onload=textlkCaptchaReady).
	window.textlkCaptchaReady = renderCaptchas;

	/** Resolves with a token ('' when CAPTCHA is off). */
	function captchaToken( box ) {
		if ( ! cap ) {
			return Promise.resolve( '' );
		}
		var api = capApi();
		if ( cap.provider === 'recaptcha_v3' ) {
			if ( ! window.grecaptcha || ! window.grecaptcha.execute ) {
				return Promise.resolve( '' );
			}
			return new Promise( function ( resolve ) {
				window.grecaptcha.ready( function () {
					window.grecaptcha.execute( cap.siteKey, { action: cap.action } ).then( resolve, function () {
						resolve( '' );
					} );
				} );
			} );
		}
		var slot = box.querySelector( '.textlk-otp-captcha' );
		var id = slot ? slot.getAttribute( 'data-id' ) : null;
		return Promise.resolve( api && id !== null ? api.getResponse( cap.provider === 'turnstile' ? id : Number( id ) ) || '' : '' );
	}

	function captchaReset( box ) {
		var api = capApi();
		var slot = box.querySelector( '.textlk-otp-captcha' );
		if ( api && slot && slot.hasAttribute( 'data-id' ) && api.reset ) {
			var id = slot.getAttribute( 'data-id' );
			api.reset( cap.provider === 'turnstile' ? id : Number( id ) );
		}
	}

	function setup( box ) {
		var purpose = box.getAttribute( 'data-purpose' );
		var length = parseInt( box.getAttribute( 'data-length' ), 10 ) || 6;
		var sendBtn = box.querySelector( '.textlk-otp-send' );
		var codeRow = box.querySelector( '.textlk-otp-code' );
		var codeIn = codeRow.querySelector( 'input' );
		var status = box.querySelector( '.textlk-otp-status' );
		var proofIn = box.querySelector( 'input[name="textlk_otp_proof"]' );
		var timer = null;
		var cooling = false;
		var sentFor = '';
		var verifiedFor = proofIn.value ? currentPhone() : '';
		var popup = box.getAttribute( 'data-mode' ) === 'popup';
		var dlg = popup ? box.querySelector( 'dialog' ) : null;
		var form = box.closest( 'form' );
		var submitter = null;

		function field( sel ) {
			return sel ? document.querySelector( sel ) : null;
		}
		// box.textlkSource (set by checkout-block.js) supplies phone/country from a data store.
		function currentPhone() {
			if ( box.textlkSource ) {
				return String( box.textlkSource.phone() || '' ).trim();
			}
			var el = field( box.getAttribute( 'data-phone' ) );
			return el ? el.value.trim() : '';
		}
		function currentCountry() {
			if ( box.textlkSource ) {
				return String( box.textlkSource.country() || '' );
			}
			var el = field( box.getAttribute( 'data-country' ) );
			return el ? el.value : '';
		}
		function say( msg, kind ) {
			status.textContent = msg || '';
			status.className = 'textlk-otp-status' + ( kind ? ' is-' + kind : '' );
		}
		function setProof( value ) {
			proofIn.value = value;
			// Lets other scripts (e.g. block checkout) pick up the proof.
			box.dispatchEvent( new CustomEvent( 'textlk:proof', { bubbles: true, detail: { proof: value } } ) );
		}
		function verifiedState( on ) {
			sendBtn.hidden = on;
			codeRow.hidden = true;
			if ( on ) {
				say( cfg.i18n.verified, 'ok' );
			}
		}
		function countdown( seconds ) {
			clearInterval( timer );
			sendBtn.disabled = true;
			cooling = true;
			var left = seconds;
			sendBtn.textContent = cfg.i18n.wait.replace( '%s', left );
			timer = setInterval( function () {
				left -= 1;
				if ( left <= 0 ) {
					clearInterval( timer );
					cooling = false;
					sendBtn.disabled = false;
					sendBtn.textContent = cfg.i18n.resend;
					return;
				}
				sendBtn.textContent = cfg.i18n.wait.replace( '%s', left );
			}, 1000 );
		}

		if ( proofIn.value ) {
			verifiedState( true );
		}

		sendBtn.addEventListener( 'click', function () {
			var phone = currentPhone();
			if ( ! phone ) {
				say( cfg.i18n.phone, 'error' );
				return;
			}
			sendBtn.disabled = true;
			captchaToken( box ).then( function ( token ) {
				if ( cap && ! token ) {
					sendBtn.disabled = false;
					say( cfg.i18n.captcha, 'error' );
					return;
				}
				say( cfg.i18n.sending );
				post( 'send', { purpose: purpose, phone: phone, country: currentCountry(), captcha: token } ).then( function ( res ) {
					captchaReset( box ); // Tokens are single-use.
					if ( res && res.ok ) {
						sentFor = phone;
						say( popup ? cfg.i18n.sent : res.message, 'ok' ); // The popup already shows the number.
						codeRow.hidden = false;
						codeIn.value = '';
						codeIn.focus();
						countdown( res.resend_after || 60 );
					} else {
						sendBtn.disabled = false;
						say( ( res && res.message ) || cfg.i18n.error, 'error' );
					}
				}, function () {
					captchaReset( box );
					sendBtn.disabled = false;
					say( cfg.i18n.error, 'error' );
				} );
			} );
		} );

		codeIn.addEventListener( 'input', function () {
			var code = codeIn.value.replace( /\D+/g, '' );
			if ( code.length < length ) {
				return;
			}
			codeIn.disabled = true;
			var phone = currentPhone();
			post( 'verify', { purpose: purpose, phone: phone, country: currentCountry(), code: code } ).then( function ( res ) {
				codeIn.disabled = false;
				if ( res && res.ok && res.proof ) {
					verifiedFor = phone;
					setProof( res.proof );
					clearInterval( timer );
					verifiedState( true );
					if ( popup ) {
						window.setTimeout( function () {
							closePopup();
							resubmit();
						}, 600 );
					}
				} else {
					codeIn.value = '';
					say( ( res && res.message ) || cfg.i18n.error, 'error' );
				}
			}, function () {
				codeIn.disabled = false;
				say( cfg.i18n.error, 'error' );
			} );
		} );

		// Changing the number after verifying requires a new code.
		function resetIfChanged() {
			if ( proofIn.value && currentPhone() !== verifiedFor ) {
				setProof( '' );
				verifiedState( false );
				clearInterval( timer );
				sendBtn.disabled = false;
				sendBtn.textContent = cfg.i18n.resend;
				say( '' );
			}
		}
		box.addEventListener( 'textlk:phonechange', resetIfChanged );

		/* ---- Popup mode: the form's own button opens the popup; after verifying, the form continues. ---- */

		function shownPhone( phone ) {
			var el = field( box.getAttribute( 'data-phone' ) );
			var wrap = el && el.closest( '.textlk-tel' );
			var cc = wrap && wrap.getAttribute( 'data-textlk-cc' );
			if ( cc && el ) {
				tidyPhone( el );
				return /^\+/.test( el.value ) ? el.value : '+' + cc + ' ' + el.value;
			}
			return phone;
		}
		function openPopup() {
			var phone = currentPhone();
			box.querySelector( '[data-textlk-to]' ).textContent = shownPhone( phone );
			if ( ! dlg.open ) {
				if ( dlg.showModal ) {
					dlg.showModal();
				} else {
					dlg.setAttribute( 'open', '' );
				}
			}
			renderCaptchas();
			if ( sentFor === phone && cooling ) {
				codeRow.hidden = false; // Code already on its way: don't send another.
				codeIn.focus();
				return;
			}
			if ( cap && cap.provider !== 'recaptcha_v3' ) {
				say( cfg.i18n.captcha );
				return; // Visitor completes the CAPTCHA, then presses "Send code".
			}
			sendBtn.click();
		}
		function closePopup() {
			if ( dlg && dlg.open ) {
				if ( dlg.close ) {
					dlg.close();
				} else {
					dlg.removeAttribute( 'open' );
				}
			}
		}
		function resubmit() {
			if ( ! form ) {
				return;
			}
			if ( form.requestSubmit ) {
				if ( submitter && submitter.form === form ) {
					form.requestSubmit( submitter );
				} else {
					form.requestSubmit();
				}
			} else if ( submitter ) {
				submitter.click();
			} else {
				form.submit();
			}
		}
		if ( popup && dlg && form ) {
			// Capture phase on the form: runs before the theme's or WooCommerce's own submit handlers.
			form.addEventListener( 'submit', function ( e ) {
				if ( proofIn.value && currentPhone() === verifiedFor ) {
					return; // Verified: let the form go.
				}
				if ( ! currentPhone() ) {
					return; // The server explains what's missing.
				}
				e.preventDefault();
				e.stopImmediatePropagation();
				submitter = e.submitter || null;
				openPopup();
			}, true );
			box.querySelector( '.textlk-dialog-close' ).addEventListener( 'click', closePopup );
			box.querySelector( '.textlk-change' ).addEventListener( 'click', function () {
				closePopup();
				var el = field( box.getAttribute( 'data-phone' ) );
				if ( el ) {
					el.focus();
				}
			} );
			codeIn.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Enter' ) {
					e.preventDefault(); // Never submit the page form from inside the popup.
				}
			} );
		}
		// Listen on the document so a re-rendered phone input is still covered.
		function onPhoneChange( e ) {
			var sel = box.getAttribute( 'data-phone' );
			if ( sel && e.target && e.target.matches && e.target.matches( sel ) ) {
				resetIfChanged();
			}
		}
		document.addEventListener( 'change', onPhoneChange, true );
		document.addEventListener( 'input', onPhoneChange, true );
	}

	// The provider script may be loaded by another plugin (no onload callback to us): wait for it.
	var capWait = 0;
	function waitForCaptcha() {
		if ( ! cap || cap.provider === 'recaptcha_v3' ) {
			return;
		}
		if ( capApi() ) {
			renderCaptchas();
		} else if ( capWait++ < 50 ) {
			window.setTimeout( waitForCaptcha, 300 );
		}
	}

	function boot() {
		renderCaptchas();
		waitForCaptcha();
		var boxes = document.querySelectorAll( '.textlk-otp[data-purpose]' ); // Only real widgets.
		for ( var i = 0; i < boxes.length; i++ ) {
			if ( ! boxes[ i ].getAttribute( 'data-ready' ) ) {
				boxes[ i ].setAttribute( 'data-ready', '1' );
				setup( boxes[ i ] );
			}
		}
	}

	// Block checkout mounts widgets after React renders.
	// Phone inputs with a fixed country code (+94): tidy 077…, +94…, 0094… or
	// pasted numbers into the local form "77 123 4567". Other numbers are left
	// exactly as typed; the server normalises and checks every number anyway.
	function tidyPhone( input ) {
		var wrap = input.closest( '.textlk-tel' );
		var cc = wrap && wrap.getAttribute( 'data-textlk-cc' );
		var raw = input.value.trim();
		if ( ! cc || ! raw ) {
			return;
		}
		var d = raw.replace( /\D+/g, '' );
		if ( /^(\+|00)/.test( raw ) ) {
			d = d.replace( /^00/, '' );
			if ( d.indexOf( cc ) !== 0 ) {
				return; // Another country's number: leave it.
			}
			d = d.slice( cc.length ).replace( /^0/, '' );
		} else if ( d.indexOf( cc ) === 0 && d.length === cc.length + 9 ) {
			d = d.slice( cc.length );
		} else if ( d.charAt( 0 ) === '0' && d.length === 10 ) {
			d = d.slice( 1 );
		}
		if ( d.length === 9 ) {
			input.value = d.slice( 0, 2 ) + ' ' + d.slice( 2, 5 ) + ' ' + d.slice( 5 );
		}
	}
	document.addEventListener( 'focusout', function ( e ) {
		if ( e.target.matches && e.target.matches( '.textlk-tel input' ) ) {
			tidyPhone( e.target );
		}
	} );

	window.textlkOtpBoot = boot;
	// Shared with the other front-end scripts (one request helper, one CAPTCHA integration).
	window.textlkOtpApi = {
		cfg: cfg,
		post: post,
		captchaToken: captchaToken,
		captchaReset: captchaReset,
		renderCaptchas: renderCaptchas,
		tidyPhone: tidyPhone
	};

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
