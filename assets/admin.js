/* UfirstMail: admin behaviour. Every screen works as plain forms; this adds the live parts. */
( function () {
	'use strict';

	var A = window.UFMAIL_ADMIN || {};
	var S = A.i18n || {};

	/* Translated text from PHP, with the English text as a fallback. %d / %s are replaced in order. */
	function t( key, fallback ) {
		var text = S[ key ] || fallback;
		var args = Array.prototype.slice.call( arguments, 2 );
		var next = 0;
		return text.replace( /%(?:(\d+)\$)?[ds]/g, function ( m, pos ) {
			var v = pos ? args[ pos - 1 ] : args[ next++ ];
			return undefined === v ? '' : String( v );
		} );
	}

	function q( sel, ctx ) {
		return ( ctx || document ).querySelector( sel );
	}
	function qa( sel, ctx ) {
		return Array.prototype.slice.call( ( ctx || document ).querySelectorAll( sel ) );
	}
	function esc( s ) {
		var d = document.createElement( 'div' );
		d.textContent = s;
		return d.innerHTML;
	}

	/** POST to admin-ajax with the nonce. $data: object or FormData. */
	function post( action, data ) {
		var body = data instanceof FormData ? data : new URLSearchParams( data || {} );
		body.set( 'action', 'ufmail_' + action );
		body.set( 'nonce', A.nonce );
		return fetch( A.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' } ).then( function ( r ) {
			return r.json();
		} );
	}

	/* ------------------------------------------------ confirm, copy, modal */

	document.addEventListener( 'click', function ( e ) {
		var el = e.target.closest( '[data-confirm]' );
		if ( el && ! window.confirm( el.getAttribute( 'data-confirm' ) ) ) {
			e.preventDefault();
			e.stopPropagation();
		}
	}, true );

	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '[data-copy]' );
		if ( btn ) {
			var src = q( btn.getAttribute( 'data-copy' ) );
			if ( src && navigator.clipboard ) {
				navigator.clipboard.writeText( src.textContent.trim() ).then( function () {
					var old = btn.textContent;
					btn.textContent = t( 'copied', 'Copied' );
					setTimeout( function () {
						btn.textContent = old;
					}, 1500 );
				} );
			}
		}
		if ( e.target.closest( '[data-close-modal]' ) || e.target.classList.contains( 'ufmail-modal' ) ) {
			qa( '.ufmail-modal.is-open' ).forEach( function ( m ) {
				m.classList.remove( 'is-open' );
			} );
		}
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key ) {
			qa( '.ufmail-modal.is-open' ).forEach( function ( m ) {
				m.classList.remove( 'is-open' );
			} );
		}
	} );

	/* ---------------------------------------------------- contacts: bulk */

	var checkAll = q( '#ufmail-check-all' );
	if ( checkAll ) {
		var boxes = function () {
			return qa( 'input[name="ids[]"]' );
		};
		var count = function () {
			var n = boxes().filter( function ( b ) {
				return b.checked;
			} ).length;
			q( '#ufmail-bulk-count' ).textContent = n ? t( 'selected', '%d selected', n ) : '';
		};
		checkAll.addEventListener( 'change', function () {
			boxes().forEach( function ( b ) {
				b.checked = checkAll.checked;
			} );
			count();
		} );
		document.addEventListener( 'change', function ( e ) {
			if ( e.target.matches( 'input[name="ids[]"]' ) ) {
				count();
			}
		} );
		var action = q( '#ufmail-bulk-action' );
		var target = q( '#ufmail-bulk-target' );
		action.addEventListener( 'change', function () {
			var v = action.value;
			var kind = ( 0 <= v.indexOf( 'list' ) ) ? 'list' : ( 0 <= v.indexOf( 'tag' ) ? 'tag' : '' );
			target.classList.toggle( 'ufmail-hide', ! kind );
			qa( 'optgroup', target ).forEach( function ( g ) {
				var on = g.getAttribute( 'data-for' ) === kind;
				g.disabled = ! on;
				g.hidden = ! on;
			} );
			var first = kind && q( 'optgroup[data-for="' + kind + '"] option', target );
			target.value = first ? first.value : '';
		} );
		var bulk = q( '[data-confirm-bulk]' );
		bulk.addEventListener( 'click', function ( e ) {
			var n = boxes().filter( function ( b ) {
				return b.checked;
			} ).length;
			if ( ! action.value || ! n || ( ! target.classList.contains( 'ufmail-hide' ) && ! target.value ) ) {
				e.preventDefault();
				window.alert( t( 'choose_first', 'Choose some contacts and an action first.' ) );
				return;
			}
			if ( 'delete' === action.value && ! window.confirm( t( 'confirm_delete', 'Delete %d contact(s)? This cannot be undone.', n ) ) ) {
				e.preventDefault();
			}
			if ( 'unsubscribe' === action.value && ! window.confirm( t( 'confirm_unsub', 'Unsubscribe %d contact(s) from all email?', n ) ) ) {
				e.preventDefault();
			}
		} );
	}

	/* ----------------------------------------------------- rules builder */

	function optionsHtml( pairs, selected ) {
		return pairs.map( function ( p ) {
			return '<option value="' + esc( String( p[ 0 ] ) ) + '"' + ( String( p[ 0 ] ) === String( selected ) ? ' selected' : '' ) + '>' + esc( p[ 1 ] ) + '</option>';
		} ).join( '' );
	}

	function valueControl( kind, name, value ) {
		var choices = A.choices || {};
		if ( choices[ kind ] ) {
			var extra = '';
			if ( value && ! choices[ kind ].some( function ( p ) { return String( p[ 0 ] ) === String( value ); } ) ) {
				extra = '<option value="' + esc( String( value ) ) + '" selected>' + ( 'campaign_link' === kind ? t( 'selected_links', 'Selected links' ) : t( 'current_choice', 'Current choice' ) ) + '</option>';
			}
			return '<select class="rule-value" name="' + name + '">' + extra + optionsHtml( choices[ kind ], value ) + '</select>';
		}
		if ( 'days' === kind ) {
			return '<input type="number" min="1" max="3650" class="rule-value" name="' + name + '" value="' + esc( String( value || 30 ) ) + '" style="width:90px"> ' + esc( t( 'days', 'days' ) );
		}
		if ( 'date' === kind ) {
			return '<input type="date" class="rule-value" name="' + name + '" value="' + esc( String( value || '' ) ) + '">';
		}
		return '<input type="text" class="rule-value" name="' + name + '" value="' + esc( String( value || '' ) ) + '" placeholder="' + esc( t( 'value', 'value' ) ) + '">';
	}

	function fillRule( row, prefix, i, type, op, value ) {
		var types = A.types || {};
		var t = types[ type ] || types[ Object.keys( types )[ 0 ] ];
		var opPairs = Object.keys( t.ops ).map( function ( k ) {
			return [ k, t.ops[ k ] ];
		} );
		row.querySelector( '.rule-op' ).innerHTML = optionsHtml( opPairs, op );
		row.querySelector( '.rule-value-wrap' ).innerHTML = valueControl( t.kind, prefix + '[conditions][' + i + '][value]', value );
	}

	function addRule( box ) {
		var prefix = box.getAttribute( 'data-prefix' );
		var list = q( '.rules-list', box );
		var i = Date.now() % 1000000;
		var types = A.types || {};
		var first = Object.keys( types )[ 0 ];
		var row = document.createElement( 'div' );
		row.className = 'rule';
		row.innerHTML = '<select class="rule-type" name="' + prefix + '[conditions][' + i + '][type]">' +
			Object.keys( types ).map( function ( k ) {
				return '<option value="' + k + '">' + esc( types[ k ].label ) + '</option>';
			} ).join( '' ) +
			'</select><select class="rule-op" name="' + prefix + '[conditions][' + i + '][op]"></select><span class="rule-value-wrap"></span><button type="button" class="ufmail-btn ufmail-btn--small rule__x" data-remove-rule>' + esc( t( 'remove', 'Remove' ) ) + '</button>';
		list.appendChild( row );
		fillRule( row, prefix, i, first, '', '' );
		box.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	}

	document.addEventListener( 'click', function ( e ) {
		var add = e.target.closest( '[data-add-rule]' );
		if ( add ) {
			addRule( add.closest( '.ufmail-rules' ) );
		}
		var rm = e.target.closest( '[data-remove-rule]' );
		if ( rm ) {
			var box = rm.closest( '.ufmail-rules' );
			rm.closest( '.rule' ).remove();
			box.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}
	} );
	document.addEventListener( 'change', function ( e ) {
		if ( e.target.classList.contains( 'rule-type' ) ) {
			var row = e.target.closest( '.rule' );
			var prefix = row.closest( '.ufmail-rules' ).getAttribute( 'data-prefix' );
			var m = e.target.name.match( /\[conditions\]\[(\d+)\]/ );
			fillRule( row, prefix, m ? m[ 1 ] : 0, e.target.value, '', '' );
		}
	} );

	/* ----------------------------------------------------- campaign editor */

	var form = q( '#ufmail-campaign-form' );
	if ( form ) {
		var timer = 0;
		var refreshReach = function () {
			var data = new FormData();
			new FormData( form ).forEach( function ( v, k ) {
				if ( 0 === k.indexOf( 'aud[' ) || 0 === k.indexOf( 'rules[' ) || 'id' === k || ( 'c[ignore_cap]' === k && '1' === v ) ) {
					'c[ignore_cap]' === k ? data.append( 'ignore_cap', v ) : data.append( k, v );
				}
			} );
			post( 'audience_count', data ).then( function ( res ) {
				if ( res.success ) {
					q( '#ufmail-reach-n' ).textContent = res.data.count.toLocaleString();
					q( '#ufmail-reach-sample' ).textContent = res.data.sample.length ? t( 'eg', 'e.g. %s', res.data.sample.join( ', ' ) ) : '';
					var held = q( '#ufmail-reach-held' );
					if ( held ) {
						held.style.display = res.data.held ? '' : 'none';
						held.textContent = res.data.held ? t( 'held', '%s of them got another campaign in the last %d hours and will be skipped (your frequency limit).', res.data.held.toLocaleString(), res.data.hours ) : '';
					}
				}
			} );
		};
		form.addEventListener( 'change', function ( e ) {
			if ( e.target.name && ( 0 === e.target.name.indexOf( 'aud[' ) || 0 === e.target.name.indexOf( 'rules[' ) || 'c[ignore_cap]' === e.target.name ) || e.target.closest( '.ufmail-rules' ) ) {
				clearTimeout( timer );
				timer = setTimeout( refreshReach, 250 );
			}
		} );
		refreshReach();

		var editor = function () {
			return window.tinymce && window.tinymce.get( 'ufmail_content' );
		};
		var content = function () {
			var ed = editor();
			return ed && ! ed.isHidden() ? ed.getContent() : q( '#ufmail_content' ).value;
		};

		q( '#ufmail-merge' ).addEventListener( 'change', function ( e ) {
			var tag = e.target.value;
			if ( ! tag ) {
				return;
			}
			var ed = editor();
			if ( ed && ! ed.isHidden() ) {
				ed.execCommand( 'mceInsertContent', false, tag );
			} else {
				var ta = q( '#ufmail_content' );
				var s = ta.selectionStart || 0;
				ta.value = ta.value.slice( 0, s ) + tag + ta.value.slice( ta.selectionEnd || s );
			}
			e.target.value = '';
		} );

		var fields = function () {
			var d = new FormData();
			d.set( 'template', q( '#ufmail-template' ).value );
			d.set( 'content', content() );
			d.set( 'subject', q( '#ufmail-subject' ).value );
			d.set( 'preheader', form.querySelector( '[name="c[preheader]"]' ).value );
			return d;
		};

		q( '#ufmail-preview-btn' ).addEventListener( 'click', function () {
			post( 'preview', fields() ).then( function ( res ) {
				if ( res.success ) {
					q( '#ufmail-preview-frame' ).srcdoc = res.data.html;
					q( '#ufmail-preview-modal' ).classList.add( 'is-open' );
				}
			} );
		} );

		q( '#ufmail-test-btn' ).addEventListener( 'click', function () {
			var msg = q( '#ufmail-test-msg' );
			var d = fields();
			d.set( 'id', form.querySelector( '[name="id"]' ).value );
			d.set( 'to', q( '#ufmail-test-to' ).value );
			msg.textContent = t( 'sending', 'Sending…' );
			post( 'send_test', d ).then( function ( res ) {
				msg.textContent = res.success ? res.data.message : ( res.data && res.data.message ) || t( 'could_not_send', 'Could not send.' );
				msg.style.color = res.success ? '#15803d' : '#b42318';
			} );
		} );

		q( '#ufmail-schedule-btn' ).addEventListener( 'click', function () {
			form.querySelector( 'input[name="when"][value="later"]' ).checked = true;
		} );
	}

	/* ----------------------------------------------- report: live sending */

	var run = q( '#ufmail-run' );
	if ( run && 'sending' === run.getAttribute( 'data-status' ) ) {
		var id = run.getAttribute( 'data-campaign' );
		var step = function () {
			post( 'run_batch', { id: id } ).then( function ( res ) {
				if ( ! res.success ) {
					q( '#ufmail-run-msg' ).textContent = t( 'could_not_continue', 'Could not continue: %s', ( res.data && res.data.message ) || t( 'unknown_error', 'unknown error' ) );
					return;
				}
				var d = res.data;
				var done = d.total ? Math.round( ( ( d.sent + d.failed ) / d.total ) * 100 ) : 0;
				q( '#ufmail-run-bar' ).style.width = done + '%';
				q( '#ufmail-run-count' ).textContent = t( 'run_count', '%s of %s sent', d.sent.toLocaleString(), d.total.toLocaleString() ) + ( d.failed ? ', ' + t( 'run_failed', '%d failed', d.failed ) : '' );
				if ( d.message ) {
					q( '#ufmail-run-msg' ).textContent = d.message;
				}
				if ( 'sending' === d.status ) {
					setTimeout( step, d.throttled ? 15000 : 600 );
				} else {
					window.location.reload();
				}
			} ).catch( function () {
				setTimeout( step, 5000 );
			} );
		};
		step();
	}

	/* ------------------------------------------------------ settings: SMTP */

	var provider = q( '#ufmail-provider' );
	if ( provider ) {
		provider.addEventListener( 'change', function () {
			qa( '[data-provider-for]' ).forEach( function ( el ) {
				el.classList.toggle( 'ufmail-hide', el.getAttribute( 'data-provider-for' ) !== provider.value );
			} );
			if ( 'ses' === provider.value ) {
				// Amazon SES: STARTTLS on 587 is its standard.
				var port = q( '#ufmail-port' );
				var enc = q( '#ufmail-enc' );
				if ( port ) {
					port.value = 587;
				}
				if ( enc ) {
					enc.value = 'tls';
				}
			}
		} );
	}

	var smtpTest = q( '#ufmail-smtp-test' );
	if ( smtpTest ) {
		var result = q( '#ufmail-smtp-result' );
		var debug = q( '#ufmail-smtp-debug' );
		var show = function ( res, label ) {
			var d = res.data || {};
			result.innerHTML = '<div class="ufmail-alert ' + ( res.success ? '' : 'ufmail-alert--error' ) + '"><span>' + esc( d.message || label ) + '</span></div>';
			if ( d.debug ) {
				debug.textContent = d.debug;
				debug.classList.remove( 'ufmail-hide' );
			}
		};
		smtpTest.addEventListener( 'click', function () {
			result.textContent = t( 'connecting', 'Connecting…' );
			var d = new FormData( q( '#ufmail-settings-form' ) );
			post( 'smtp_test', d ).then( function ( res ) {
				show( res, t( 'done', 'Done' ) );
			} );
		} );
		q( '#ufmail-smtp-send' ).addEventListener( 'click', function () {
			result.textContent = t( 'sending', 'Sending…' );
			post( 'smtp_send_test', { to: q( '#ufmail-smtp-to' ).value } ).then( function ( res ) {
				show( res, t( 'done', 'Done' ) );
			} );
		} );
	}

	/* ------------------------------------------------------- automations */

	var trig = q( '#ufmail-trigger-type' );
	if ( trig ) {
		trig.addEventListener( 'change', function () {
			qa( '[data-trigger-for]' ).forEach( function ( el ) {
				var on = el.getAttribute( 'data-trigger-for' ) === trig.value;
				el.classList.toggle( 'ufmail-hide', ! on );
				var sel = q( 'select', el );
				if ( sel ) {
					sel.disabled = ! on;
				}
			} );
		} );
	}

	var steps = q( '#ufmail-steps' );
	if ( steps ) {
		var renumber = function () {
			qa( '[data-step]', steps ).forEach( function ( s, i ) {
				q( '[data-n]', s ).textContent = i + 1;
				q( '[data-delay-hint]', s ).textContent = 0 === i ? t( 'after_enter', 'after they enter' ) : t( 'after_previous', 'after the previous email' );
				var row = q( '[data-cond-row]', s );
				if ( row ) {
					row.classList.toggle( 'ufmail-hide', 0 === i );
					var ref = q( '[data-cond-ref]', row );
					var want = ref.hasAttribute( 'data-selected' ) ? ref.getAttribute( 'data-selected' ) : ref.value;
					var html = '<option value="any">any earlier email</option>';
					for ( var k = 1; k <= i; k++ ) {
						html += '<option value="' + k + '">Email ' + k + '</option>';
					}
					ref.innerHTML = html;
					ref.value = want && 'any' !== want && Number( want ) >= 1 && Number( want ) <= i ? want : 'any';
					ref.removeAttribute( 'data-selected' );
				}
			} );
		};
		steps.addEventListener( 'change', function ( e ) {
			var w = e.target.closest( '[data-cond-when]' );
			if ( w ) {
				q( '[data-cond-more]', w.closest( '[data-step]' ) ).classList.toggle( 'ufmail-hide', ! w.value );
			}
		} );
		steps.addEventListener( 'click', function ( e ) {
			var t = e.target.closest( '[data-step-test]' );
			if ( ! t ) {
				return;
			}
			var s = t.closest( '[data-step]' );
			var msg = q( '[data-step-test-msg]', s );
			var d = new FormData();
			d.set( 'id', q( 'input[name$="[id]"]', s ).value );
			d.set( 'to', q( '#ufmail-step-test-to' ).value );
			[ 'subject', 'preheader', 'content', 'template' ].forEach( function ( f ) {
				var el = q( '[name$="[' + f + ']"]', s );
				d.set( f, el ? el.value : '' );
			} );
			msg.textContent = t( 'sending', 'Sending…' );
			post( 'step_test', d ).then( function ( res ) {
				msg.textContent = res && res.data ? res.data.message : t( 'could_not_send', 'Could not send.' );
			} ).catch( function () {
				msg.textContent = t( 'could_not_send', 'Could not send.' );
			} );
		} );
		q( '#ufmail-add-step' ).addEventListener( 'click', function () {
			var idx = Date.now() % 1000000;
			var html = q( '#ufmail-step-template' ).innerHTML.replace( /__i__/g, idx );
			steps.insertAdjacentHTML( 'beforeend', html );
			renumber();
		} );
		steps.addEventListener( 'click', function ( e ) {
			var rm = e.target.closest( '[data-remove-step]' );
			if ( rm && window.confirm( t( 'confirm_remove_step', 'Remove this email from the sequence?' ) ) ) {
				var gone = rm.closest( '[data-step]' );
				var goneNo = qa( '[data-step]', steps ).indexOf( gone ) + 1;
				// Conditions that pointed at later emails now point one number lower; ones that pointed at this email become "any earlier email".
				qa( '[data-cond-ref]', steps ).forEach( function ( ref ) {
					var v = ref.value;
					if ( 'any' === v || ! v ) {
						ref.setAttribute( 'data-selected', 'any' );
						return;
					}
					ref.setAttribute( 'data-selected', Number( v ) === goneNo ? 'any' : ( Number( v ) > goneNo ? String( Number( v ) - 1 ) : v ) );
				} );
				gone.remove();
				renumber();
			}
		} );
		if ( ! qa( '[data-step]', steps ).length ) {
			q( '#ufmail-add-step' ).click();
		} else {
			renumber();
		}
	}

	/* ------------------------------------------------------- layout editor */

	var tplHtml = q( '#ufmail-template-html' );
	if ( tplHtml ) {
		var refresh = function () {
			var d = new FormData();
			d.set( 'layout_html', tplHtml.value );
			d.set( 'content', '<h1>Your headline</h1><p>This is how the text of your email looks in this layout, with a <a href="#">link</a>.</p>' );
			d.set( 'subject', 'Preview' );
			post( 'preview', d ).then( function ( res ) {
				if ( res.success ) {
					q( '#ufmail-template-frame' ).srcdoc = res.data.html;
				}
			} );
		};
		q( '#ufmail-template-preview' ).addEventListener( 'click', refresh );
		refresh();
	}
} )();
