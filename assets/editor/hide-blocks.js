/**
 * Takes the blocks named in window.wpeTuoHiddenBlocks out of the block inserter.
 * Blocks already in content stay editable: they are hidden, not removed.
 */
( function ( wp, hidden ) {
	'use strict';

	if ( ! wp || ! wp.hooks || ! wp.blocks || ! Array.isArray( hidden ) || 0 === hidden.length ) {
		return;
	}

	function hide( settings, name ) {
		if ( hidden.indexOf( name ) < 0 || ! settings ) {
			return settings;
		}
		return Object.assign( {}, settings, {
			supports: Object.assign( {}, settings.supports, { inserter: false } ),
		} );
	}

	// Blocks registered from now on.
	wp.hooks.addFilter( 'blocks.registerBlockType', 'wpe-tuo/hide-blocks', hide );

	// Blocks some other script registered before this one ran: register them again, hidden.
	wp.domReady( function () {
		hidden.forEach( function ( name ) {
			var type = wp.blocks.getBlockType( name );
			if ( ! type || ( type.supports && false === type.supports.inserter ) ) {
				return;
			}
			var removed = wp.blocks.unregisterBlockType( name );
			if ( removed ) {
				wp.blocks.registerBlockType( name, hide( removed, name ) );
			}
		} );
	} );
} )( window.wp, window.wpeTuoHiddenBlocks );
