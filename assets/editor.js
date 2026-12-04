( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var Fragment = wp.element.Fragment;
	var apiFetch = wp.apiFetch;
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var Button = wp.components.Button;
	var Spinner = wp.components.Spinner;
	var registerPlugin = wp.plugins.registerPlugin;

	var Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) ||
		( wp.editPost && wp.editPost.PluginDocumentSettingPanel );

	if ( ! Panel ) {
		return;
	}

	var TEXT_BLOCKS = [ 'core/paragraph', 'core/list-item' ];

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

	/**
	 * Wrap the first whole-word match of `anchor` that is not already inside a link.
	 * Returns the new HTML, or null when the text was not found.
	 */
	function linkInHtml( html, anchor, url ) {
		var parts = html.split( /(<[^>]+>)/ );
		var depth = 0;
		var pattern = new RegExp(
			'(^|[^\\p{L}\\p{N}])(' + escapeRegExp( anchor ).replace( / /g, '\\s+' ) + ')(?![\\p{L}\\p{N}])',
			'iu'
		);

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
					'<a href="' + escapeAttr( url ) + '">' + match[ 2 ] + '</a>' +
					part.slice( start + match[ 2 ].length );
				return parts.join( '' );
			}
		}

		return null;
	}

	function contentToHtml( value ) {
		if ( typeof value === 'string' ) {
			return value;
		}
		if ( value && typeof value.toHTMLString === 'function' ) {
			return value.toHTMLString();
		}
		return value ? String( value ) : '';
	}

	function insertLink( blocks, suggestion ) {
		for ( var i = 0; i < blocks.length; i++ ) {
			var block = blocks[ i ];

			if ( TEXT_BLOCKS.indexOf( block.name ) !== -1 && block.attributes ) {
				var html = contentToHtml( block.attributes.content );
				var updated = html ? linkInHtml( html, suggestion.anchor, suggestion.url ) : null;
				if ( updated ) {
					wp.data.dispatch( 'core/block-editor' ).updateBlockAttributes( block.clientId, { content: updated } );
					return true;
				}
			}

			if ( block.innerBlocks && block.innerBlocks.length && insertLink( block.innerBlocks, suggestion ) ) {
				return true;
			}
		}
		return false;
	}

	function SuggestionsPanel() {
		var state = useState( null );
		var suggestions = state[ 0 ];
		var setSuggestions = state[ 1 ];
		var loadingState = useState( false );
		var loading = loadingState[ 0 ];
		var setLoading = loadingState[ 1 ];
		var messageState = useState( '' );
		var message = messageState[ 0 ];
		var setMessage = messageState[ 1 ];

		function find() {
			var editor = wp.data.select( 'core/editor' );
			setLoading( true );
			setMessage( '' );

			apiFetch( {
				path: '/smokylinks/v1/suggest',
				method: 'POST',
				data: {
					post_id: editor.getCurrentPostId(),
					content: editor.getEditedPostContent()
				}
			} ).then( function ( response ) {
				setSuggestions( response.suggestions || [] );
				setLoading( false );
			} ).catch( function () {
				setMessage( __( 'Could not load suggestions. Please try again.', 'smokylinks' ) );
				setLoading( false );
			} );
		}

		function add( suggestion ) {
			var blocks = wp.data.select( 'core/block-editor' ).getBlocks();
			if ( insertLink( blocks, suggestion ) ) {
				setSuggestions( suggestions.filter( function ( item ) {
					return item.post_id !== suggestion.post_id;
				} ) );
				setMessage( '' );
			} else {
				setMessage( __( 'Could not add this link automatically. Select the text in the editor and add the link by hand.', 'smokylinks' ) );
			}
		}

		var list = null;
		if ( suggestions && suggestions.length ) {
			list = el( 'ul', { style: { margin: '12px 0 0', padding: 0, listStyle: 'none' } },
				suggestions.map( function ( item ) {
					return el( 'li', { key: item.post_id, style: { margin: '0 0 12px', paddingBottom: '12px', borderBottom: '1px solid #ddd' } },
						el( 'div', null,
							__( 'Link the text', 'smokylinks' ) + ' ',
							el( 'strong', null, '“' + item.anchor + '”' )
						),
						el( 'div', { style: { margin: '4px 0 8px' } },
							'→ ',
							el( 'a', { href: item.url, target: '_blank', rel: 'noopener noreferrer' }, item.title ),
							item.orphan ? el( 'span', { style: { marginLeft: '6px', color: '#b32d2e' } }, __( '(orphan page)', 'smokylinks' ) ) : null
						),
						el( Button, { variant: 'secondary', size: 'small', onClick: function () { add( item ); } }, __( 'Add link', 'smokylinks' ) )
					);
				} )
			);
		} else if ( suggestions ) {
			list = el( 'p', { style: { marginTop: '12px' } }, __( 'No new link opportunities found in this text.', 'smokylinks' ) );
		}

		return el( Fragment, null,
			el( Button, { variant: 'primary', onClick: find, disabled: loading }, __( 'Find link suggestions', 'smokylinks' ) ),
			loading ? el( Spinner, null ) : null,
			message ? el( 'p', { style: { color: '#b32d2e', marginTop: '12px' } }, message ) : null,
			list
		);
	}

	registerPlugin( 'smokylinks', {
		render: function () {
			return el( Panel, {
				name: 'smokylinks-suggestions',
				title: __( 'Internal link suggestions', 'smokylinks' ),
				className: 'smokylinks-panel'
			}, el( SuggestionsPanel, null ) );
		}
	} );
}( window.wp ) );
