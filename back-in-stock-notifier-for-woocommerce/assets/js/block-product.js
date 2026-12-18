/**
 * Shows the subscribe form of the chosen variation in WooCommerce's block
 * based product area.
 */
( function () {
	'use strict';

	// The product form next to the container, matched by product, so pages with
	// more than one product keep their forms apart.
	function findProductForm( box ) {
		var id = box.getAttribute( 'data-product_id' );
		var parent = box.parentElement;
		while ( parent ) {
			var fields = parent.querySelectorAll( 'form input[name="product_id"]' );
			for ( var i = 0; i < fields.length; i++ ) {
				if ( fields[ i ].value === id ) {
					return fields[ i ].form;
				}
			}
			parent = parent.parentElement;
		}
		return null;
	}

	function setUp( box ) {
		var holder = box.querySelector( '.cwginstock-block-variations__form' );
		var picker = box.querySelector( 'select' );
		var shown = '';

		function show( id ) {
			id = /^[1-9]\d*$/.test( id || '' ) ? id : '';
			if ( id === shown ) {
				return;
			}
			shown = id;
			holder.textContent = '';

			var template = id ? box.querySelector( 'template[data-variation_id="' + id + '"]' ) : null;
			if ( ! template ) {
				return;
			}
			holder.appendChild( template.content.cloneNode( true ) );

			// Same follow up as on the classic page: captcha and phone field.
			if ( window.instock_notifier && window.instock_notifier.perform_upon_show_variation ) {
				window.instock_notifier.perform_upon_show_variation( null, { variation_id: id } );
			}
		}

		if ( picker ) {
			picker.addEventListener( 'change', function () {
				show( picker.value );
			} );
			show( picker.value );
			return;
		}

		var form = findProductForm( box );
		if ( ! form ) {
			return;
		}

		function sync() {
			var field = form.querySelector( 'input[name="variation_id"]' );
			show( field ? field.value : '' );
		}

		new MutationObserver( sync ).observe( form, {
			subtree: true,
			childList: true,
			attributes: true,
			attributeFilter: [ 'value' ]
		} );
		sync();
	}

	function start() {
		document.querySelectorAll( '.cwginstock-block-variations' ).forEach( setUp );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
