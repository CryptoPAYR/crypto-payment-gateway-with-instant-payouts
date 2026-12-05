/* Block checkout: registers the payment method. */
( function () {
	var wc = window.wc || {};
	var wp = window.wp || {};
	if ( ! wc.wcBlocksRegistry || ! wc.wcSettings || ! wp.element ) {
		return;
	}
	var el = wp.element.createElement;
	var settings = wc.wcSettings.getSetting( 'cpgwip_crypto_data', {} );
	var decode = wp.htmlEntities ? wp.htmlEntities.decodeEntities : function ( s ) { return s; };
	var title = decode( settings.title || '' );

	var Label = function () {
		return el(
			'span',
			{ style: { display: 'inline-flex', alignItems: 'center', gap: '8px', width: '100%' } },
			el( 'span', null, title ),
			settings.icon ? el( 'img', { src: settings.icon, alt: '', style: { height: '22px', width: 'auto', marginLeft: 'auto' } } ) : null
		);
	};
	var Content = function () {
		return el( 'div', null, decode( settings.description || '' ) );
	};

	wc.wcBlocksRegistry.registerPaymentMethod( {
		name: 'cpgwip_crypto',
		label: el( Label, null ),
		ariaLabel: title,
		content: el( Content, null ),
		edit: el( Content, null ),
		canMakePayment: function () {
			return true;
		},
		supports: { features: settings.supports || [ 'products' ] }
	} );
} )();
