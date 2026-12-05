/* On-site crypto payment: pick a coin and network, then send the exact
 * amount to the address shown. The page watches the payment and, once the
 * service reports it paid, asks the store to confirm the order. */
( function () {
	var cfg = window.cpgwipPay;
	var root = document.getElementById( 'cpgwip-pay' );
	if ( ! cfg || ! root ) {
		return;
	}
	var t = cfg.i18n;
	var store = 'payment_' + cfg.tid;
	var timers = [];
	var dep = null;
	var finished = false;
	var labels = {};
	var chainCoin = { TRON: 'TRX', BSC: 'BNB', ETH: 'ETH', POLYGON: 'POL', SOL: 'SOL', TON: 'TON', ARBITRUM: 'ETH', AVALANCHE: 'AVAX', BTC: 'BTC', LTC: 'LTC', BCH: 'BCH', XMR: 'XMR', DASH: 'DASH' };

	function h( tag, attrs, kids ) {
		var n = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			if ( 'text' === k ) {
				n.textContent = attrs[ k ];
			} else if ( 'class' === k ) {
				n.className = attrs[ k ];
			} else {
				n.setAttribute( k, attrs[ k ] );
			}
		} );
		( kids || [] ).forEach( function ( c ) {
			if ( c ) {
				n.appendChild( c );
			}
		} );
		return n;
	}
	function fmt( s ) {
		var a = Array.prototype.slice.call( arguments, 1 );
		return s.replace( /%(\d)\$s/g, function ( m, i ) {
			return a[ i - 1 ];
		} );
	}
	function clear() {
		timers.forEach( clearInterval );
		timers = [];
		root.textContent = '';
	}
	function remember( v ) {
		try {
			if ( v ) {
				window.localStorage.setItem( store, v );
			} else {
				window.localStorage.removeItem( store );
			}
		} catch ( e ) {}
	}
	function recall() {
		try {
			return window.localStorage.getItem( store ) || '';
		} catch ( e ) {
			return '';
		}
	}
	function api( path, params, post ) {
		var q = new URLSearchParams( params );
		var opts = post ? { method: 'POST', body: q } : { method: 'GET' };
		var url = cfg.api + path + ( post ? '' : '?' + q.toString() );
		return fetch( url, opts ).then( function ( r ) {
			return r.json().then( function ( j ) {
				if ( ! r.ok || ! j || 'success' !== j.status ) {
					throw new Error( ( j && j.error ) || t.error );
				}
				return j.data || {};
			} );
		} );
	}
	function icon( coin ) {
		if ( cfg.iconList.indexOf( coin ) !== -1 ) {
			return h( 'img', { src: cfg.icons + coin + '.svg', alt: '', width: '22', height: '22', class: 'cpgwip-ico' } );
		}
		return h( 'span', { class: 'cpgwip-ico cpgwip-ico-txt', text: coin.slice( 0, 4 ) } );
	}
	function card( kids ) {
		clear();
		root.appendChild( h( 'div', { class: 'cpgwip-card' }, kids ) );
	}
	function message( text, kind ) {
		card( [ h( 'p', { class: 'cpgwip-msg' + ( kind ? ' cpgwip-msg-' + kind : '' ), text: text } ) ] );
	}
	function confirmOrder( force ) {
		var body = new URLSearchParams( {
			action: 'cpgwip_sync_order',
			nonce: cfg.nonce,
			order_id: cfg.orderId,
			order_key: cfg.orderKey
		} );
		return fetch( cfg.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( j ) {
				if ( j && j.success && j.data && ( j.data.paid || force ) ) {
					finished = true;
					remember( '' );
					message( t.confirmed, 'ok' );
					window.setTimeout( function () {
						window.location.href = j.data.redirect || cfg.returnUrl;
					}, 1200 );
				}
			} )
			.catch( function () {} );
	}

	/* Step 1: choose a coin and a network. */
	function picker( note ) {
		card( [ h( 'p', { class: 'cpgwip-msg', text: t.loading } ) ] );
		api( 'pairs', { tid: cfg.tid } )
			.then( function ( d ) {
				var coins = {};
				( d.pay || [] ).forEach( function ( p ) {
					if ( ! coins[ p.coin ] ) {
						coins[ p.coin ] = { coin: p.coin, name: p.name || p.coin, nets: [] };
					}
					coins[ p.coin ].nets.push( p );
					labels[ p.network ] = p.network_label || p.network;
				} );
				var list = Object.keys( coins ).map( function ( k ) {
					return coins[ k ];
				} );
				if ( ! list.length ) {
					message( t.none );
					return;
				}
				list.sort( function ( a, b ) {
					var ra = cfg.popular.indexOf( a.coin ), rb = cfg.popular.indexOf( b.coin );
					ra = -1 === ra ? 999 : ra;
					rb = -1 === rb ? 999 : rb;
					return ra - rb || ( a.coin < b.coin ? -1 : 1 );
				} );
				list.forEach( function ( c ) {
					c.nets.sort( function ( a, b ) {
						var own = function ( n ) {
							return n.network === c.coin ? -1 : [ 'TRON', 'BSC', 'ETH', 'POLYGON', 'SOL', 'TON', 'ARBITRUM' ].indexOf( n.network ) + 1 || 99;
						};
						return own( a ) - own( b );
					} );
				} );

				var coinSel = h( 'select', { id: 'cpgwip-coin', class: 'cpgwip-select' } );
				list.forEach( function ( c ) {
					var label = c.name && c.name !== c.coin ? c.name + ' (' + c.coin + ')' : c.coin;
					coinSel.appendChild( h( 'option', { value: c.coin, text: label } ) );
				} );
				var netSel = h( 'select', { id: 'cpgwip-net', class: 'cpgwip-select' } );
				var ico = h( 'span', { class: 'cpgwip-coinico' } );
				var btn = h( 'button', { type: 'button', class: 'button alt wp-element-button cpgwip-btn', text: t.continue } );

				function fillNets() {
					var c = coins[ coinSel.value ];
					ico.textContent = '';
					ico.appendChild( icon( c.coin ) );
					netSel.textContent = '';
					var first = '';
					c.nets.forEach( function ( n ) {
						var ok = false !== n.eligible;
						var o = h( 'option', { value: n.network, text: ( n.network_label || n.network ) + ( ok ? '' : ' ' + t.tooSmall ) } );
						if ( ! ok ) {
							o.disabled = true;
						} else if ( ! first ) {
							first = n.network;
						}
						netSel.appendChild( o );
					} );
					netSel.value = first;
					btn.disabled = ! first;
				}
				coinSel.addEventListener( 'change', fillNets );
				btn.addEventListener( 'click', function () {
					if ( netSel.value ) {
						deposit( coinSel.value, netSel.value );
					}
				} );
				card( [
					h( 'h3', { class: 'cpgwip-title', text: t.heading } ),
					note ? h( 'p', { class: 'cpgwip-msg cpgwip-msg-bad', text: note } ) : null,
					h( 'label', { class: 'cpgwip-label', for: 'cpgwip-coin', text: t.coin } ),
					h( 'div', { class: 'cpgwip-row' }, [ ico, coinSel ] ),
					h( 'label', { class: 'cpgwip-label', for: 'cpgwip-net', text: t.network } ),
					netSel,
					h( 'p', { class: 'cpgwip-hint', text: t.networkHint } ),
					btn
				] );
				fillNets();
			} )
			.catch( function ( e ) {
				message( e.message || t.error, 'bad' );
			} );
	}

	/* Step 2: the address, the exact amount and a QR code. */
	function deposit( coin, network ) {
		card( [ h( 'p', { class: 'cpgwip-msg', text: t.loading } ) ] );
		api( 'address', { tid: cfg.tid, coin: coin, network: network }, true )
			.then( function ( d ) {
				dep = d;
				remember( coin + '|' + network + '|' + ( labels[ network ] || '' ) );
				show();
			} )
			.catch( function ( e ) {
				remember( '' );
				picker( e.message );
			} );
	}

	function copyBtn( text ) {
		var b = h( 'button', { type: 'button', class: 'cpgwip-copy', text: t.copy } );
		b.addEventListener( 'click', function () {
			var done = function () {
				b.textContent = t.copied;
				window.setTimeout( function () {
					b.textContent = t.copy;
				}, 1500 );
			};
			if ( navigator.clipboard ) {
				navigator.clipboard.writeText( text ).then( done, function () {} );
			}
		} );
		return b;
	}

	function show() {
		var left = Math.max( 0, parseFloat( dep.amount ) - parseFloat( dep.received || 0 ) );
		var send = parseFloat( dep.received || 0 ) > 0 ? trim( left ) : dep.amount;
		var qr = h( 'div', { class: 'cpgwip-qr', 'aria-hidden': 'true' } );
		try {
			var q = window.qrcode( 0, 'M' );
			q.addData( dep.address );
			q.make();
			qr.innerHTML = q.createSvgTag( { cellSize: 5, margin: 2, scalable: true } );
		} catch ( e ) {}

		var status = h( 'div', { class: 'cpgwip-status' }, [ h( 'span', { class: 'cpgwip-dot' } ), h( 'span', { id: 'cpgwip-stext', text: t.waiting } ) ] );
		var timer = h( 'div', { class: 'cpgwip-timer' } );
		var partial = h( 'p', { class: 'cpgwip-msg cpgwip-msg-warn', hidden: 'hidden' } );
		var other = h( 'button', { type: 'button', class: 'cpgwip-link', text: t.other } );
		other.addEventListener( 'click', function () {
			remember( '' );
			picker();
		} );

		card( [
			h( 'h3', { class: 'cpgwip-title', text: t.heading } ),
			h( 'div', { class: 'cpgwip-dep' }, [
				qr,
				h( 'div', { class: 'cpgwip-depmain' }, [
					h( 'div', { class: 'cpgwip-label', text: t.send } ),
					h( 'div', { class: 'cpgwip-copyline' }, [
						h( 'span', { class: 'cpgwip-mono cpgwip-big', text: send } ),
						h( 'span', { class: 'cpgwip-mono', text: ' ' + dep.coin + ' ' } ),
						copyBtn( String( send ) )
					] ),
					dep.amount_usd ? h( 'div', { class: 'cpgwip-hint', text: '≈ $' + Number( dep.amount_usd ).toFixed( 2 ) } ) : null,
					h( 'div', { class: 'cpgwip-label', text: t.onNetwork } ),
					h( 'div', { class: 'cpgwip-row' }, [ icon( chainCoin[ dep.network ] || dep.coin ), h( 'span', { text: netName( dep.network ) } ) ] ),
					h( 'div', { class: 'cpgwip-label', text: t.to } ),
					h( 'div', { class: 'cpgwip-copyline' }, [ h( 'span', { class: 'cpgwip-mono cpgwip-addr', text: dep.address } ), copyBtn( dep.address ) ] )
				] )
			] ),
			h( 'p', { class: 'cpgwip-hint', text: fmt( t.onlySend, dep.coin, netName( dep.network ) ) } ),
			partial,
			timer,
			status,
			other
		] );

		function tick() {
			var until = dep.rate_locked_until ? Date.parse( dep.rate_locked_until ) : 0;
			var s = Math.floor( ( until - Date.now() ) / 1000 );
			timer.textContent = '';
			if ( ! until ) {
				return;
			}
			if ( s > 0 ) {
				timer.appendChild( document.createTextNode( t.priceHeld + ' ' + Math.floor( s / 60 ) + ':' + ( '0' + ( s % 60 ) ).slice( -2 ) ) );
			} else if ( parseFloat( dep.received || 0 ) <= 0 && parseFloat( dep.seen || 0 ) <= 0 ) {
				var again = h( 'button', { type: 'button', class: 'button wp-element-button cpgwip-btn', text: t.newQuote } );
				again.addEventListener( 'click', function () {
					deposit( dep.coin, dep.network );
				} );
				timer.appendChild( h( 'p', { class: 'cpgwip-msg cpgwip-msg-warn', text: t.priceGone } ) );
				timer.appendChild( again );
			}
		}
		function poll() {
			if ( finished ) {
				return;
			}
			api( 'status', { tid: cfg.tid, deposit: dep.id } )
				.then( function ( d ) {
					var st = String( d.status || '' ).toUpperCase();
					if ( d.deposit ) {
						dep.received = d.deposit.received;
						dep.seen = d.deposit.seen;
						dep.amount = d.deposit.amount;
					}
					var got = parseFloat( dep.received || 0 );
					var seen = parseFloat( dep.seen || 0 );
					var stext = document.getElementById( 'cpgwip-stext' );
					if ( stext ) {
						stext.textContent = seen > got ? t.seen : t.waiting;
					}
					if ( got > 0 && got < parseFloat( dep.amount ) ) {
						partial.hidden = false;
						partial.textContent = fmt( t.partial, trim( got ), dep.amount, dep.coin, trim( parseFloat( dep.amount ) - got ) );
					}
					if ( 'COMPLETED' === st ) {
						confirmOrder( true );
					} else if ( 'PARTIAL' === st ) {
						confirmOrder();
					} else if ( 'EXPIRED' === st || 'UNDERPAID' === st ) {
						finished = true;
						remember( '' );
						confirmOrder();
						message( t.closed, 'bad' );
					}
				} )
				.catch( function () {} );
		}
		tick();
		timers.push( window.setInterval( tick, 1000 ) );
		timers.push( window.setInterval( poll, 10000 ) );
		poll();
	}

	function trim( n ) {
		return String( Math.ceil( n * 1e8 ) / 1e8 ).replace( /(\.\d*?)0+$/, '$1' ).replace( /\.$/, '' );
	}
	function netName( code ) {
		if ( labels[ code ] ) {
			return labels[ code ];
		}
		var names = { BTC: 'Bitcoin', ETH: 'Ethereum', BSC: 'BNB Smart Chain', TRON: 'TRON', POLYGON: 'Polygon', SOL: 'Solana', TON: 'TON', ARBITRUM: 'Arbitrum', AVALANCHE: 'Avalanche C-Chain', LTC: 'Litecoin', BCH: 'Bitcoin Cash', DOGE: 'Dogecoin', XMR: 'Monero', DASH: 'Dash' };
		return names[ code ] || code;
	}

	/* Start: closed or paid orders say so; a coin picked earlier comes back. */
	api( 'status', { tid: cfg.tid } )
		.then( function ( d ) {
			var st = String( d.status || '' ).toUpperCase();
			if ( 'COMPLETED' === st ) {
				message( t.loading );
				confirmOrder( true );
				return;
			}
			if ( 'OPEN' !== st && 'PARTIAL' !== st ) {
				message( t.closed, 'bad' );
				return;
			}
			var last = recall().split( '|' );
			if ( last.length >= 2 && last[ 0 ] ) {
				if ( last[ 2 ] ) {
					labels[ last[ 1 ] ] = last[ 2 ];
				}
				deposit( last[ 0 ], last[ 1 ] );
			} else {
				picker();
			}
		} )
		.catch( function ( e ) {
			message( e.message || t.error, 'bad' );
		} );
} )();
