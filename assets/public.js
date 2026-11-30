/* UfirstMail: submit subscription forms without a page reload. Works without JS too. */
( function () {
	'use strict';

	document.addEventListener( 'submit', function ( e ) {
		var form = e.target.closest( 'form.ufmail-form' );
		if ( ! form || ! window.UFMAIL_FORMS || ! window.fetch ) {
			return;
		}
		e.preventDefault();
		var msg = form.querySelector( '.ufmail-msg' );
		var btn = form.querySelector( '.ufmail-btn' );
		var show = function ( ok, text ) {
			msg.innerHTML = '';
			var span = document.createElement( 'span' );
			span.className = ok ? 'is-ok' : 'is-err';
			span.textContent = text;
			msg.appendChild( span );
		};
		var data = new FormData( form );
		data.set( 'action', 'ufmail_subscribe' );
		btn.disabled = true;
		fetch( window.UFMAIL_FORMS.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( res ) {
				var d = res.data || {};
				if ( res.success ) {
					if ( d.redirect ) {
						window.location.href = d.redirect;
						return;
					}
					show( true, d.message );
					form.classList.add( 'ufmail-done' );
				} else {
					show( false, d.message || ( window.UFMAIL_FORMS && window.UFMAIL_FORMS.error ) || 'Something went wrong. Please try again.' );
					btn.disabled = false;
				}
			} )
			.catch( function () {
				show( false, ( window.UFMAIL_FORMS && window.UFMAIL_FORMS.error ) || 'Something went wrong. Please try again.' );
				btn.disabled = false;
			} );
	} );
} )();
