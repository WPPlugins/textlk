/*! Text.lk login popup — (c) Text.lk. GPLv2 or later. No dependencies. */
( function () {
	'use strict';

	var cfg = window.textlkLogin;
	if ( ! cfg || ! window.fetch || ! window.FormData ) {
		return; // The normal login (with the separate code page) keeps working.
	}
	var t = cfg.i18n;

	function request( path, body, retried ) {
		body.set( '_tlk', cfg.nonce );
		return fetch( cfg.endpoint + path, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) {
				return r.json().then( function ( j ) {
					j = j || {};
					j.httpStatus = r.status;
					return j;
				}, function () {
					return { ok: false, httpStatus: r.status, broken: true };
				} );
			} )
			.then( function ( res ) {
				if ( res.code === 'textlk_nonce' && ! retried ) {
					// Page came from a cache and its token expired: get a fresh one, retry once.
					return fetch( cfg.endpoint + 'otp/nonce', { credentials: 'same-origin', cache: 'no-store' } )
						.then( function ( r ) {
							return r.json();
						} )
						.then( function ( j ) {
							if ( j && j.nonce ) {
								cfg.nonce = j.nonce;
								return request( path, body, true );
							}
							return res;
						} );
				}
				return res;
			} );
	}

	// Our replies always carry "ok"; anything else (REST disabled, firewall page, outage) means: use the normal login.
	function usable( res ) {
		return res && typeof res.ok === 'boolean' && ! res.broken;
	}

	function el( tag, cls, text ) {
		var n = document.createElement( tag );
		if ( cls ) {
			n.className = cls;
		}
		if ( text ) {
			n.textContent = text;
		}
		return n;
	}

	function showError( form, message ) {
		var box = form.previousElementSibling && form.previousElementSibling.classList.contains( 'textlk-login-error' )
			? form.previousElementSibling
			: null;
		if ( ! box ) {
			box = el( 'div', 'textlk-login-error' );
			box.setAttribute( 'role', 'alert' );
			form.parentNode.insertBefore( box, form );
		}
		box.textContent = message;
		box.hidden = ! message;
	}

	/* ---------------- Code popup ---------------- */

	function codePopup( form, start ) {
		var wrap = el( 'div', cfg.cls + ' textlk-otp--popup' );
		var dlg = el( 'dialog', 'textlk-dialog' );
		dlg.setAttribute( 'aria-labelledby', 'textlk_login_title' );
		var inner = el( 'div', 'textlk-dialog-inner' );
		var close = el( 'button', 'textlk-dialog-close', '×' );
		close.type = 'button';
		close.setAttribute( 'aria-label', t.close );
		var title = el( 'p', 'textlk-dialog-title', t.title );
		title.id = 'textlk_login_title';
		var to = el( 'p', 'textlk-dialog-to', t.sentTo.replace( '%s', start.to ) );
		var row = el( 'p', 'textlk-otp-row textlk-otp-code' );
		var label = el( 'label', '', t.code );
		label.setAttribute( 'for', 'textlk_login_code' );
		var input = el( 'input', 'input-text input' );
		input.id = 'textlk_login_code';
		input.type = 'text';
		input.setAttribute( 'inputmode', 'numeric' );
		input.setAttribute( 'pattern', '[0-9]*' );
		input.setAttribute( 'autocomplete', 'one-time-code' );
		input.maxLength = 8;
		row.appendChild( label );
		row.appendChild( input );
		var resendRow = el( 'p', 'textlk-otp-row' );
		var resend = el( 'button', 'button textlk-otp-send', t.resend );
		resend.type = 'button';
		resendRow.appendChild( resend );
		var status = el( 'p', 'textlk-otp-status' );
		status.setAttribute( 'role', 'status' );
		status.setAttribute( 'aria-live', 'polite' );

		[ close, title, to, row, resendRow, status ].forEach( function ( n ) {
			inner.appendChild( n );
		} );
		dlg.appendChild( inner );
		wrap.appendChild( dlg );
		document.body.appendChild( wrap );

		var timer = null;
		function say( msg, kind ) {
			status.textContent = msg || '';
			status.className = 'textlk-otp-status' + ( kind ? ' is-' + kind : '' );
		}
		function countdown( seconds ) {
			clearInterval( timer );
			var left = seconds;
			resend.disabled = true;
			resend.textContent = t.wait.replace( '%s', left );
			timer = setInterval( function () {
				left -= 1;
				if ( left <= 0 ) {
					clearInterval( timer );
					resend.disabled = false;
					resend.textContent = t.resend;
					return;
				}
				resend.textContent = t.wait.replace( '%s', left );
			}, 1000 );
		}
		function shut() {
			clearInterval( timer );
			if ( dlg.open && dlg.close ) {
				dlg.close();
			}
			wrap.parentNode.removeChild( wrap );
		}
		function expired( res ) {
			shut();
			showError( form, res.message || t.error );
		}

		close.addEventListener( 'click', shut );
		dlg.addEventListener( 'cancel', function ( e ) {
			e.preventDefault();
			shut();
		} );

		input.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Enter' ) {
				e.preventDefault();
			}
		} );
		input.addEventListener( 'input', function () {
			var code = input.value.replace( /\D+/g, '' );
			if ( code.length < cfg.length ) {
				return;
			}
			input.disabled = true;
			say( t.working );
			var body = new window.FormData();
			body.set( 'token', start.token );
			body.set( 'code', code );
			request( 'login/verify', body ).then( function ( res ) {
				if ( res.ok && res.redirect ) {
					say( t.done, 'ok' );
					window.location.assign( res.redirect );
					return;
				}
				if ( res.expired ) {
					expired( res );
					return;
				}
				input.disabled = false;
				input.value = '';
				input.focus();
				say( res.message || t.error, 'error' );
			}, function () {
				input.disabled = false;
				say( t.error, 'error' );
			} );
		} );

		resend.addEventListener( 'click', function () {
			resend.disabled = true;
			var body = new window.FormData();
			body.set( 'token', start.token );
			request( 'login/resend', body ).then( function ( res ) {
				if ( res.expired ) {
					expired( res );
					return;
				}
				say( res.message || ( res.ok ? '' : t.error ), res.ok ? 'ok' : 'error' );
				countdown( res.ok ? start.resend_after || 60 : 15 );
			}, function () {
				resend.disabled = false;
				say( t.error, 'error' );
			} );
		} );

		if ( dlg.showModal ) {
			dlg.showModal();
		} else {
			dlg.setAttribute( 'open', '' );
		}
		if ( start.message ) {
			say( start.message, 'error' );
			countdown( 15 );
		} else if ( start.note ) {
			say( start.note );
			countdown( 20 );
		} else {
			countdown( start.resend_after || 60 );
		}
		input.focus();
	}

	/* ---------------- Login forms ---------------- */

	var FORMS = 'form#loginform, form.woocommerce-form-login';

	document.addEventListener( 'submit', function ( e ) {
		var form = e.target;
		if ( ! form.matches || ! form.matches( FORMS ) || form.getAttribute( 'data-textlk-native' ) || form.classList.contains( 'textlk-signin-on' ) ) {
			return;
		}
		e.preventDefault();
		e.stopImmediatePropagation();

		var button = e.submitter || form.querySelector( '[type=submit]' );
		var body = new window.FormData( form );
		// Never send WooCommerce's "login" trigger: Woo would process the form itself on any request.
		body.delete( 'login' );
		if ( button ) {
			button.disabled = true;
		}
		showError( form, '' );

		function native() {
			// Anything unexpected: submit the form the normal way (separate code page).
			form.setAttribute( 'data-textlk-native', '1' );
			if ( button ) {
				button.disabled = false;
			}
			if ( form.requestSubmit ) {
				form.requestSubmit( button && button.form === form ? button : undefined );
			} else {
				form.submit();
			}
		}

		request( 'login/start', body ).then( function ( res ) {
			if ( ! usable( res ) ) {
				native();
				return;
			}
			if ( button ) {
				button.disabled = false;
			}
			if ( res.ok && res.redirect ) {
				window.location.assign( res.redirect );
			} else if ( res.ok && res.need_code ) {
				codePopup( form, res );
			} else {
				showError( form, res.message || t.error );
			}
		}, native );
	}, true );
}() );
