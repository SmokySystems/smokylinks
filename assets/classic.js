( function () {
	'use strict';

	var button = document.getElementById( 'smokylinks-find' );
	if ( ! button || ! window.wp || ! wp.apiFetch ) {
		return;
	}

	var __ = wp.i18n.__;
	var spinner = document.getElementById( 'smokylinks-spinner' );
	var message = document.getElementById( 'smokylinks-message' );
	var results = document.getElementById( 'smokylinks-results' );
	var current = [];

	function escapeRegExp( value ) {
		return value.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
	}

	function escapeAttr( value ) {
		return String( value )
			.replace( /&/g, '&amp;' )
			.replace( /"/g, '&quot;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' );
	}

	function anchorPattern( anchor ) {
		return new RegExp(
			'(^|[^\\p{L}\\p{N}])(' + escapeRegExp( anchor ).replace( / /g, '\\s+' ) + ')(?![\\p{L}\\p{N}])',
			'iu'
		);
	}

	/** Visual tab active and ready? */
	function visualEditor() {
		var editor = window.tinymce && window.tinymce.get( 'content' );
		return editor && ! editor.isHidden() ? editor : null;
	}

	function textArea() {
		return document.getElementById( 'content' );
	}

	function getContent() {
		var editor = visualEditor();
		if ( editor ) {
			return editor.getContent();
		}
		var area = textArea();
		return area ? area.value : '';
	}

	/** Link inside the visual editor, one text node at a time. */
	function linkInVisual( editor, suggestion ) {
		var body = editor.getBody();
		var doc = editor.getDoc();
		var pattern = anchorPattern( suggestion.anchor );
		var walker = doc.createTreeWalker( body, NodeFilter.SHOW_TEXT, null );
		var node;

		while ( ( node = walker.nextNode() ) ) {
			if ( node.parentNode && node.parentNode.closest && node.parentNode.closest( 'a' ) ) {
				continue;
			}

			var match = pattern.exec( node.nodeValue );
			if ( ! match ) {
				continue;
			}

			var start = match.index + match[ 1 ].length;
			var range = doc.createRange();
			range.setStart( node, start );
			range.setEnd( node, start + match[ 2 ].length );

			var link = doc.createElement( 'a' );
			link.setAttribute( 'href', suggestion.url );

			editor.undoManager.transact( function () {
				range.surroundContents( link );
			} );
			editor.setDirty( true );
			editor.nodeChange();
			return true;
		}
		return false;
	}

	/** Link inside the plain text (HTML) tab. */
	function linkInText( suggestion ) {
		var area = textArea();
		if ( ! area ) {
			return false;
		}

		var parts = area.value.split( /(<[^>]+>)/ );
		var depth = 0;
		var pattern = anchorPattern( suggestion.anchor );

		for ( var i = 0; i < parts.length; i++ ) {
			var part = parts[ i ];

			if ( part.charAt( 0 ) === '<' ) {
				if ( /^<a[\s>]/i.test( part ) ) {
					depth++;
				} else if ( /^<\/a>/i.test( part ) ) {
					depth = Math.max( 0, depth - 1 );
				}
				continue;
			}
			if ( depth > 0 ) {
				continue;
			}

			var match = pattern.exec( part );
			if ( match ) {
				var start = match.index + match[ 1 ].length;
				parts[ i ] = part.slice( 0, start ) +
					'<a href="' + escapeAttr( suggestion.url ) + '">' + match[ 2 ] + '</a>' +
					part.slice( start + match[ 2 ].length );
				area.value = parts.join( '' );
				return true;
			}
		}
		return false;
	}

	function addLink( suggestion ) {
		var editor = visualEditor();
		var done = editor ? linkInVisual( editor, suggestion ) : linkInText( suggestion );

		if ( done ) {
			current = current.filter( function ( item ) {
				return item.post_id !== suggestion.post_id;
			} );
			message.textContent = '';
			render();
		} else {
			message.textContent = __( 'Could not add this link automatically. Select the text in the editor and add the link by hand.', 'smokylinks' );
		}
	}

	function render() {
		results.textContent = '';

		if ( ! current.length ) {
			var empty = document.createElement( 'li' );
			empty.textContent = __( 'No new link opportunities found in this text.', 'smokylinks' );
			results.appendChild( empty );
			return;
		}

		current.forEach( function ( item ) {
			var li = document.createElement( 'li' );
			li.style.cssText = 'margin:0 0 12px;padding-bottom:12px;border-bottom:1px solid #dcdcde;';

			var line1 = document.createElement( 'div' );
			line1.appendChild( document.createTextNode( __( 'Link the text', 'smokylinks' ) + ' ' ) );
			var strong = document.createElement( 'strong' );
			strong.textContent = '“' + item.anchor + '”';
			line1.appendChild( strong );

			var line2 = document.createElement( 'div' );
			line2.style.margin = '4px 0 8px';
			line2.appendChild( document.createTextNode( '→ ' ) );
			var anchor = document.createElement( 'a' );
			anchor.href = item.url;
			anchor.target = '_blank';
			anchor.rel = 'noopener noreferrer';
			anchor.textContent = item.title;
			line2.appendChild( anchor );
			if ( item.orphan ) {
				var orphan = document.createElement( 'span' );
				orphan.style.cssText = 'margin-left:6px;color:#b32d2e;';
				orphan.textContent = __( '(orphan page)', 'smokylinks' );
				line2.appendChild( orphan );
			}

			var add = document.createElement( 'button' );
			add.type = 'button';
			add.className = 'button button-small';
			add.textContent = __( 'Add link', 'smokylinks' );
			add.addEventListener( 'click', function () {
				addLink( item );
			} );

			li.appendChild( line1 );
			li.appendChild( line2 );
			li.appendChild( add );
			results.appendChild( li );
		} );
	}

	button.addEventListener( 'click', function () {
		button.disabled = true;
		message.textContent = '';
		spinner.classList.add( 'is-active' );

		wp.apiFetch( {
			path: '/smokylinks/v1/suggest',
			method: 'POST',
			data: { post_id: smokylinksClassic.postId, content: getContent() }
		} ).then( function ( response ) {
			current = response.suggestions || [];
			render();
		} ).catch( function () {
			message.textContent = __( 'Could not load suggestions. Please try again.', 'smokylinks' );
		} ).then( function () {
			button.disabled = false;
			spinner.classList.remove( 'is-active' );
		} );
	} );
}() );
