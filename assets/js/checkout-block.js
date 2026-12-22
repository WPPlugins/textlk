/*! Text.lk OTP for the WooCommerce Checkout block — (c) Text.lk. GPLv2 or later. */
( function () {
	'use strict';

	var wpData = window.wp && window.wp.data;
	var tpl = document.getElementById( 'textlk-otp-block' );
	if ( ! tpl || ! tpl.content || ! wpData ) {
		return;
	}
	var box = tpl.content.querySelector( '.textlk-otp' );
	if ( ! box ) {
		return;
	}
	box = document.importNode( box, true );
	box.classList.add( 'textlk-otp--block' );

	var i18n = ( window.textlkOtp && window.textlkOtp.i18n ) || {};
	var title = document.createElement( 'p' );
	title.className = 'textlk-otp-for';
	box.insertBefore( title, box.firstChild );

	/*
	 * Same rule as the server: the billing phone, or the shipping phone when
	 * billing has none. Read from the checkout data store, so it works whether
	 * the address is shown as a form or as a summary card.
	 */
	function address() {
		var cart = wpData.select( 'wc/store/cart' );
		var data = cart && cart.getCustomerData ? cart.getCustomerData() : null;
		if ( ! data ) {
			return { phone: '', country: '' };
		}
		var bill = data.billingAddress || {};
		var ship = data.shippingAddress || {};
		return bill.phone ? { phone: bill.phone, country: bill.country } : { phone: ship.phone || '', country: ship.country || '' };
	}
	box.textlkSource = {
		phone: function () {
			return address().phone;
		},
		country: function () {
			return address().country;
		}
	};

	// Pass the proof to the Store API checkout request (extensions.textlk.proof).
	box.addEventListener( 'textlk:proof', function ( e ) {
		var checkout = wpData.dispatch( 'wc/store/checkout' );
		if ( checkout && checkout.setExtensionData ) {
			checkout.setExtensionData( 'textlk', { proof: ( e.detail && e.detail.proof ) || '' } );
		}
	} );

	var lastPhone = null;
	function syncPhone() {
		var phone = address().phone;
		if ( phone === lastPhone ) {
			return;
		}
		lastPhone = phone;
		title.textContent = phone && i18n.sendTo ? i18n.sendTo.replace( '%s', phone ) : ( i18n.title || '' );
		box.dispatchEvent( new CustomEvent( 'textlk:phonechange' ) );
	}

	// After the address step (billing if shown, else shipping), outside the form React rebuilds.
	function anchor() {
		return document.querySelector( '.wp-block-woocommerce-checkout-billing-address-block' ) ||
			document.querySelector( '.wp-block-woocommerce-checkout-shipping-address-block' ) ||
			document.querySelector( '.wp-block-woocommerce-checkout-contact-information-block' );
	}

	var booted = false;
	function place() {
		var a = anchor();
		if ( ! a || ! a.parentNode ) {
			return;
		}
		if ( a.nextSibling !== box ) {
			a.parentNode.insertBefore( box, a.nextSibling );
		}
		if ( ! booted && window.textlkOtpBoot ) {
			booted = true;
			syncPhone();
			window.textlkOtpBoot();
		}
	}

	wpData.subscribe( syncPhone );

	// React renders (and re-renders) the checkout after load: keep the widget in place.
	var queued = false;
	new MutationObserver( function () {
		if ( ! queued ) {
			queued = true;
			window.requestAnimationFrame( function () {
				queued = false;
				place();
			} );
		}
	} ).observe( document.body, { childList: true, subtree: true } );

	place();
}() );
