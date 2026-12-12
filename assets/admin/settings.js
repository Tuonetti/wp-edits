/* WP-Edits settings screen: marks a card as on or off while its switch changes. */
( function () {
	document.querySelectorAll( '.wpe-tuo-card' ).forEach( function ( card ) {
		var toggle = card.querySelector( '.wpe-tuo-switch input[type="checkbox"]' );
		if ( ! toggle ) {
			return;
		}
		toggle.addEventListener( 'change', function () {
			card.classList.toggle( 'is-on', toggle.checked );
		} );
	} );
} )();
