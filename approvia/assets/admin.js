/* Approvia admin script. */
( function () {
	var text  = document.getElementById( 'approvia_text_provider' );
	var image = document.getElementById( 'approvia_image_mode' );
	var fb    = document.getElementById( 'approvia_stock_fallback' );
	function update() {
		var t = text ? text.value : '', i = image ? image.value : '';
		var stock = 'stock' === i || ( ( 'cloudflare' === i || 'gemini' === i ) && fb && fb.checked );
		document.querySelectorAll( '.approvia-settings [data-text]' ).forEach( function ( el ) {
			el.style.display = el.getAttribute( 'data-text' ).split( ' ' ).indexOf( t ) > -1 ? '' : 'none';
		} );
		document.querySelectorAll( '.approvia-settings [data-image]' ).forEach( function ( el ) {
			var show = el.getAttribute( 'data-image' ).split( ' ' ).indexOf( i ) > -1;
			// The Gemini key is asked for in the image section only when text does not use Gemini.
			if ( show && el.hasAttribute( 'data-gemini-key-image' ) ) { show = 'gemini' !== t; }
			el.style.display = show ? '' : 'none';
		} );
		document.querySelectorAll( '.approvia-settings [data-stock]' ).forEach( function ( el ) {
			el.style.display = stock ? '' : 'none';
		} );
	}
	[ text, image, fb ].forEach( function ( el ) { if ( el ) { el.addEventListener( 'change', update ); } } );
	update();

	// Confirmation before buttons that replace settings.
	document.querySelectorAll( '.approvia-settings [data-approvia-confirm]' ).forEach( function ( el ) {
		el.addEventListener( 'click', function ( e ) {
			if ( ! window.confirm( el.getAttribute( 'data-approvia-confirm' ) ) ) {
				e.preventDefault();
			}
		} );
	} );

	// Disable the button and show the spinner while a long action runs.
	document.querySelectorAll( '.approvia-settings form.approvia-busy' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function () {
			var btn = form.querySelector( '[type=submit]' ), sp = form.querySelector( '.spinner' );
			if ( btn ) {
				btn.disabled = true;
			}
			if ( sp ) {
				sp.classList.add( 'is-active' );
			}
		} );
	} );
} )();
