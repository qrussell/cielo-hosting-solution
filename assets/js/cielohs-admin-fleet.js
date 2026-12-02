/* global jQuery, cielohsFleet */
( function ( $ ) {
	'use strict';

	var cfg = window.cielohsFleet || {};
	var t = cfg.i18n || {};

	function scan( server ) {
		return $.post( cfg.ajaxUrl, { action: 'cielohs_admin_scan_server', nonce: cfg.nonce, server_id: server.id } );
	}

	function siteLink( url ) {
		return $( '<a target="_blank" rel="noopener noreferrer">' ).attr( 'href', url ).text( url.replace( /^https?:\/\//, '' ) );
	}

	function loadBilling() {
		var $body = $( '#cielohs-fleet-billing tbody' ).empty();
		var servers = cfg.servers || [];
		if ( ! servers.length ) {
			$body.append( $( '<tr>' ).append( $( '<td colspan="6">' ).text( t.noServers ) ) );
			return;
		}
		var $status = $( '<tr>' ).append( $( '<td colspan="6">' ).text( t.scanning ) );
		$body.append( $status );
		var pending = servers.length;
		var rows = 0;

		servers.forEach( function ( server ) {
			scan( server ).done( function ( res ) {
				if ( ! res || ! res.success ) {
					return;
				}
				res.data.sites.forEach( function ( site ) {
					var acct = ( cfg.accounts || {} )[ server.id + ':' + site.account ];
					if ( ! acct ) {
						return;
					}
					rows++;
					var sub = acct.sub ? acct.sub + ' – ' + acct.status + ( acct.product ? ' (' + acct.product + ')' : '' ) : t.noSub;
					$( '<tr>' )
						.append( $( '<td>' ).append( siteLink( site.url ) ) )
						.append( $( '<td>' ).append( $( '<code>' ).text( site.account ) ) )
						.append( $( '<td>' ).text( server.name ) )
						.append( $( '<td>' ).text( acct.owner ) )
						.append( $( '<td>' ).text( sub ) )
						.append( $( '<td>' ).append( $( '<a class="button button-small">' ).attr( 'href', acct.link ).text( acct.title || t.manage ) ) )
						.insertBefore( $status );
				} );
			} ).always( function () {
				pending--;
				if ( 0 === pending ) {
					if ( rows ) {
						$status.remove();
					} else {
						$status.find( 'td' ).text( t.noManaged );
					}
				}
			} );
		} );
	}

	function loadLive() {
		var $wrap = $( '#cielohs-fleet-live' ).empty();
		var servers = cfg.servers || [];
		if ( ! servers.length ) {
			$wrap.append( $( '<div class="notice notice-warning inline">' ).append( $( '<p>' ).text( t.noServers ) ) );
			return;
		}
		servers.forEach( function ( server ) {
			var $box = $( '<div class="postbox" style="padding:12px 16px;margin-top:16px;">' );
			var $body = $( '<div>' ).text( t.scanning );
			$box.append( $( '<h2 style="margin:0 0 8px;font-size:15px;">' ).text( server.name ) ).append( $body );
			$wrap.append( $box );

			scan( server ).done( function ( res ) {
				$body.empty();
				if ( ! res || ! res.success ) {
					$body.append( $( '<p style="color:#d63638;">' ).text( res && res.data && res.data.message ? res.data.message : t.unreachable ) );
					return;
				}
				if ( ! res.data.verified ) {
					$body.append( $( '<p class="description">' ).text( t.domainsOnly ) );
				}
				if ( ! res.data.sites.length ) {
					$body.append( $( '<p>' ).text( t.noSites ) );
					return;
				}
				var groups = {};
				res.data.sites.forEach( function ( s ) {
					( groups[ s.account ] = groups[ s.account ] || [] ).push( s );
				} );
				Object.keys( groups ).sort().forEach( function ( account ) {
					var $list = $( '<ul style="margin:4px 0 12px 16px;list-style:disc;">' );
					groups[ account ].forEach( function ( s ) {
						$list.append( $( '<li>' ).append( siteLink( s.url ) ) );
					} );
					$body.append( $( '<p style="margin:8px 0 0;">' ).append( document.createTextNode( t.account + ': ' ) ).append( $( '<code>' ).text( account ) ) ).append( $list );
				} );
			} ).fail( function () {
				$body.empty().append( $( '<p style="color:#d63638;">' ).text( t.unreachable ) );
			} );
		} );
	}

	function load() {
		if ( $( '#cielohs-fleet-billing' ).length ) {
			loadBilling();
		} else {
			loadLive();
		}
	}

	$( function () {
		load();
		$( '#cielohs-fleet-refresh' ).on( 'click', load );
	} );
}( jQuery ) );
