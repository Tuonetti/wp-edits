/**
 * Public preview box: the classic editor's meta box, or a panel in the block editor.
 * Both talk to admin-ajax with the per-post nonce in window.wpeTuoPreview.
 */
( function () {
	'use strict';

	var cfg = window.wpeTuoPreview;
	if ( ! cfg ) {
		return;
	}

	/**
	 * Ask the server to make or revoke the link.
	 *
	 * @param {string} what  "create" or "revoke".
	 * @param {number} hours Lifetime for a new link.
	 * @return {Promise<{ok: boolean, url: string, message: string}>} The answer.
	 */
	function send( what, hours ) {
		var body = new URLSearchParams();
		body.append( 'action', cfg.action );
		body.append( 'do', what );
		body.append( 'post_id', String( cfg.postId ) );
		body.append( 'hours', String( hours ) );
		body.append( 'nonce', cfg.nonce );
		return window
			.fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( json ) {
				var data = ( json && json.data ) || {};
				return { ok: !! ( json && json.success ), url: data.url || '', message: data.message || cfg.text.failed };
			} )
			.catch( function () {
				return { ok: false, url: '', message: cfg.text.failed };
			} );
	}

	/** Copy text, quietly doing nothing where the browser refuses. */
	function copy( text ) {
		if ( window.navigator.clipboard && text ) {
			return window.navigator.clipboard.writeText( text ).then(
				function () {
					return true;
				},
				function () {
					return false;
				}
			);
		}
		return Promise.resolve( false );
	}

	/** Classic editor: wire the meta box rendered by PHP. */
	function classic( box ) {
		var url = box.querySelector( '#wpe-tuo-preview-url' );
		var hours = box.querySelector( '#wpe-tuo-preview-hours' );
		var status = box.querySelector( '#wpe-tuo-preview-status' );
		var revoke = box.querySelector( '[data-wpe-tuo-preview="revoke"]' );

		box.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '[data-wpe-tuo-preview]' );
			if ( ! button ) {
				return;
			}
			event.preventDefault();
			button.disabled = true;
			send( button.getAttribute( 'data-wpe-tuo-preview' ), parseInt( hours.value, 10 ) || cfg.hours ).then( function ( answer ) {
				button.disabled = false;
				status.textContent = answer.message;
				if ( answer.ok ) {
					url.value = answer.url;
					url.hidden = '' === answer.url;
					revoke.hidden = '' === answer.url;
					if ( answer.url ) {
						url.focus();
						url.select();
					}
				}
			} );
		} );
	}

	/** Block editor: a panel in the post sidebar, shown while the saved post is unpublished. */
	function blockEditor() {
		var wp = window.wp;
		var Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
		if ( ! Panel || ! wp.plugins || ! wp.element || ! wp.components || ! wp.data ) {
			return;
		}
		var el = wp.element.createElement;
		var c = wp.components;

		function Box() {
			var saved = wp.data.useSelect( function ( select ) {
				return select( 'core/editor' ).getCurrentPostAttribute( 'status' );
			}, [] );
			var state = wp.element.useState( { url: cfg.url, message: cfg.expires, hours: cfg.hours, busy: false } );
			var s = state[ 0 ];
			var set = function ( change ) {
				state[ 1 ]( Object.assign( {}, s, change ) );
			};
			var act = function ( what ) {
				set( { busy: true } );
				send( what, s.hours ).then( function ( answer ) {
					var next = { busy: false, message: answer.message };
					if ( answer.ok ) {
						next.url = answer.url;
					}
					state[ 1 ]( function ( prev ) {
						return Object.assign( {}, prev, next );
					} );
				} );
			};

			if ( 'auto-draft' === saved ) {
				return el( Panel, { name: 'wpe-tuo-preview', title: cfg.text.title }, el( 'p', null, cfg.text.save ) );
			}
			if ( cfg.statuses.indexOf( saved ) < 0 ) {
				return null;
			}
			return el(
				Panel,
				{ name: 'wpe-tuo-preview', title: cfg.text.title },
				el( 'p', null, cfg.text.intro ),
				s.url
					? el( c.TextControl, {
							label: cfg.text.link,
							value: s.url,
							readOnly: true,
							onChange: function () {},
							onFocus: function ( event ) {
								event.target.select();
							},
							__nextHasNoMarginBottom: true,
					  } )
					: null,
				el( c.TextControl, {
					type: 'number',
					label: cfg.text.hours,
					min: cfg.min,
					max: cfg.max,
					value: String( s.hours ),
					onChange: function ( value ) {
						set( { hours: parseInt( value, 10 ) || cfg.hours } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el(
					'p',
					null,
					el( c.Button, { variant: 'secondary', isBusy: s.busy, disabled: s.busy, onClick: function () {
						act( 'create' );
					} }, cfg.text.create ),
					' ',
					s.url
						? el( c.Button, { variant: 'tertiary', onClick: function () {
								copy( s.url ).then( function ( done ) {
									if ( done ) {
										set( { message: cfg.text.copied } );
									}
								} );
						  } }, cfg.text.copy )
						: null,
					' ',
					s.url
						? el( c.Button, { variant: 'link', isDestructive: true, disabled: s.busy, onClick: function () {
								act( 'revoke' );
						  } }, cfg.text.revoke )
						: null
				),
				el( 'p', { className: 'description', 'aria-live': 'polite' }, s.message || ( s.url ? cfg.text.renewed : '' ) )
			);
		}

		wp.plugins.registerPlugin( 'wpe-tuo-preview', { render: Box, icon: null } );
	}

	var box = document.getElementById( 'wpe-tuo-preview-box' );
	if ( box ) {
		classic( box );
	} else if ( window.wp && window.wp.plugins ) {
		blockEditor();
	}
} )();
