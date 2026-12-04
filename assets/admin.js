( function () {
	'use strict';

	var button = document.getElementById( 'smokylinks-reindex' );
	var status = document.getElementById( 'smokylinks-reindex-status' );
	if ( ! button || ! status || ! window.wp || ! wp.apiFetch ) {
		return;
	}

	function format( template, a, b ) {
		return template.replace( '%1$d', a ).replace( '%2$d', b );
	}

	function run( offset ) {
		wp.apiFetch( {
			path: '/smokylinks/v1/reindex',
			method: 'POST',
			data: { offset: offset }
		} ).then( function ( result ) {
			status.textContent = format( smokylinksAdmin.progress, result.next, result.total );
			if ( result.done ) {
				window.location.reload();
			} else {
				run( result.next );
			}
		} ).catch( function () {
			status.textContent = smokylinksAdmin.failed;
			button.disabled = false;
		} );
	}

	button.addEventListener( 'click', function () {
		button.disabled = true;
		status.textContent = '…';
		run( 0 );
	} );
}() );
