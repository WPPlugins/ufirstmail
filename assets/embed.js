/* UfirstMail: puts a subscribe form on any website.
 * <script src=".../embed.js" data-site="https://your-site/" data-form="1" async></script>
 */
( function () {
	'use strict';
	var script = document.currentScript;
	if ( ! script ) {
		return;
	}
	var site = script.getAttribute( 'data-site' );
	var form = parseInt( script.getAttribute( 'data-form' ), 10 );
	if ( ! site || ! form ) {
		return;
	}
	var frame = document.createElement( 'iframe' );
	frame.src = site.replace( /\/?$/, '/' ) + '?ufmail=embed&form=' + form;
	frame.title = 'Subscribe';
	frame.setAttribute( 'loading', 'lazy' );
	frame.style.cssText = 'width:100%;border:0;display:block;height:160px;max-width:100%;overflow:hidden;background:transparent';
	script.parentNode.insertBefore( frame, script );

	var origin = ( function () {
		var a = document.createElement( 'a' );
		a.href = site;
		return a.protocol + '//' + a.host;
	} )();

	window.addEventListener( 'message', function ( e ) {
		var d = e.data;
		if ( e.origin !== origin || ! d || 'height' !== d.ufmail || d.form !== form || e.source !== frame.contentWindow ) {
			return;
		}
		frame.style.height = Math.max( 60, parseInt( d.h, 10 ) || 0 ) + 'px';
	} );
}() );
