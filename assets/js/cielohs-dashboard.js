/* global jQuery, cielohsDashboard */
( function ( $ ) {
	'use strict';

	var cfg = window.cielohsDashboard || {};
	var t = cfg.i18n || {};

	function post( action, data ) {
		return $.post( cfg.ajaxUrl, $.extend( { action: action, nonce: cfg.nonce }, data ) );
	}

	function errorText( xhrOrRes ) {
		var res = xhrOrRes && xhrOrRes.responseJSON ? xhrOrRes.responseJSON : xhrOrRes;
		return res && res.data && res.data.message ? res.data.message : t.error;
	}

	function show( $out, ok, text ) {
		$out.removeClass( 'is-ok is-error' ).addClass( ok ? 'is-ok' : 'is-error' ).text( text || '' );
	}

	function busy( $btn, on ) {
		$btn.prop( 'disabled', on ).toggleClass( 'is-busy', on );
	}

	/* Open a URL in a new tab without the opener reference; the tab is opened
	 * before the request so pop-up blockers allow it. */
	function openPending() {
		var w = window.open( 'about:blank', '_blank' );
		if ( w ) {
			w.opener = null;
		}
		return w;
	}

	function runInNewTab( request, $out ) {
		var w = openPending();
		request.done( function ( res ) {
			if ( res && res.success && res.data.url ) {
				if ( w ) {
					w.location.href = res.data.url;
				} else {
					show( $out, false, t.popupBlocked );
				}
			} else {
				if ( w ) {
					w.close();
				}
				show( $out, false, errorText( res ) );
			}
		} ).fail( function ( xhr ) {
			if ( w ) {
				w.close();
			}
			show( $out, false, errorText( xhr ) );
		} );
	}

	/* ---------------- shared ---------------- */

	$( document ).on( 'click', '.cielohs-toggle', function () {
		var $target = $( $( this ).data( 'target' ) );
		$target.prop( 'hidden', ! $target.prop( 'hidden' ) );
	} );

	/* ---------------- hosting: WordPress sites ---------------- */

	function siteRow( url, buttons ) {
		var $row = $( '<div class="cielohs-site">' );
		$row.append( $( '<a target="_blank" rel="noopener noreferrer">' ).attr( 'href', url ).text( url.replace( /^https?:\/\//, '' ) ) );
		var $actions = $( '<div class="cielohs-actions">' );
		buttons.forEach( function ( b ) {
			$actions.append( $( '<button type="button" class="skyhshoso-button">' ).addClass( b.cls ).attr( 'data-url', url ).text( b.label ) );
		} );
		return $row.append( $actions );
	}

	function loadSites( $panel ) {
		var $list = $panel.find( '.cielohs-sites' ).first();
		$list.empty().append( $( '<p class="cielohs-muted">' ).text( t.scanning ) );
		post( 'cielohs_list_sites', { hosting_id: $panel.data( 'hosting-id' ) } ).done( function ( res ) {
			$list.empty();
			if ( ! res || ! res.success ) {
				$list.append( $( '<p class="cielohs-result is-error">' ).text( errorText( res ) ) );
				return;
			}
			if ( ! res.data.sites.length ) {
				$list.append( $( '<p class="cielohs-muted">' ).text( t.noSites ) );
				return;
			}
			res.data.sites.forEach( function ( s ) {
				$list.append( siteRow( s.url, [
					{ cls: 'skyhshoso-button-primary cielohs-wp-login', label: 'WP Admin' },
					{ cls: 'skyhshoso-button-secondary cielohs-change-domain', label: $panel.data( 'label-change' ) || 'Change domain' }
				] ) );
			} );
		} ).fail( function ( xhr ) {
			$list.empty().append( $( '<p class="cielohs-result is-error">' ).text( errorText( xhr ) ) );
		} );
	}

	$( function () {
		$( '.cielohs-panel[data-hosting-id]' ).each( function () {
			if ( $( this ).find( '.cielohs-sites' ).length ) {
				loadSites( $( this ) );
			}
		} );
	} );

	$( document ).on( 'click', '.cielohs-refresh-sites', function () {
		loadSites( $( this ).closest( '.cielohs-panel' ) );
	} );

	$( document ).on( 'click', '.cielohs-panel[data-hosting-id] .cielohs-wp-login', function () {
		var $panel = $( this ).closest( '.cielohs-panel' );
		var $out = ensureResult( $panel.find( '.cielohs-sites' ).first() );
		runInNewTab( post( 'cielohs_wp_login', { hosting_id: $panel.data( 'hosting-id' ), site_url: $( this ).data( 'url' ) } ), $out );
	} );

	$( document ).on( 'click', '.cielohs-change-domain', function () {
		var $btn = $( this );
		var $panel = $btn.closest( '.cielohs-panel' );
		var $out = ensureResult( $panel.find( '.cielohs-sites' ).first() );
		var domain = window.prompt( t.newDomain );
		if ( ! domain ) {
			return;
		}
		busy( $btn, true );
		show( $out, true, t.working );
		post( 'cielohs_change_domain', { hosting_id: $panel.data( 'hosting-id' ), site_url: $btn.data( 'url' ), new_domain: domain } ).done( function ( res ) {
			show( $out, res && res.success, res && res.data ? res.data.message : t.error );
			if ( res && res.success ) {
				loadSites( $panel );
			}
		} ).fail( function ( xhr ) {
			show( $out, false, errorText( xhr ) );
		} ).always( function () {
			busy( $btn, false );
		} );
	} );

	function ensureResult( $after ) {
		var $out = $after.next( '.cielohs-result' );
		if ( ! $out.length ) {
			$out = $( '<div class="cielohs-result" aria-live="polite">' ).insertAfter( $after );
		}
		return $out;
	}

	$( document ).on( 'change', '.cielohs-install input[name="address_mode"]', function () {
		var $form = $( this ).closest( 'form' );
		var mode = $form.find( 'input[name="address_mode"]:checked' ).val();
		$form.find( '.cielohs-mode-sub' ).prop( 'hidden', 'sub' !== mode );
		$form.find( '.cielohs-mode-own' ).prop( 'hidden', 'own' !== mode );
	} );

	// "Add a site to this plan" on the WordPress tab opens the shared form with that plan picked.
	$( document ).on( 'click', '.cielohs-add-to-plan', function () {
		var $form = $( '#cielohs-install-all' );
		if ( ! $form.length ) {
			return;
		}
		$form.find( 'select[name="hosting_id"]' ).val( String( $( this ).data( 'plan' ) ) );
		$form.prop( 'hidden', false );
		$form[ 0 ].scrollIntoView( { behavior: 'smooth', block: 'start' } );
	} );

	$( document ).on( 'submit', '.cielohs-install', function ( e ) {
		e.preventDefault();
		var $form = $( this );
		var $panel = $form.closest( '.cielohs-panel' );
		var $btn = $form.find( 'button[type="submit"]' );
		var $out = $form.find( '.cielohs-result' );
		var data = { hosting_id: $panel.data( 'hosting-id' ) };
		$.each( $form.serializeArray(), function ( _, f ) {
			data[ f.name ] = f.value;
		} );
		busy( $btn, true );
		show( $out, true, t.working );
		post( 'cielohs_install_wp', data ).done( function ( res ) {
			if ( ! res || ! res.success ) {
				show( $out, false, errorText( res ) );
				return;
			}
			var text = res.data.message;
			if ( res.data.credentials ) {
				text += ' ' + 'Admin: ' + res.data.credentials.user;
				if ( res.data.credentials.password ) {
					text += ' / ' + res.data.credentials.password;
				}
			}
			show( $out, true, text );
			$form.find( 'input[name="admin_pass"]' ).val( '' );
			// The WordPress tab's shared form names the plan in a field; refresh that plan's list.
			var $target = $( '.cielohs-panel[data-hosting-id="' + data.hosting_id + '"]' ).filter( function () {
				return $( this ).find( '.cielohs-sites' ).length > 0;
			} ).first();
			setTimeout( function () {
				loadSites( $target.length ? $target : $panel );
			}, 15000 );
		} ).fail( function ( xhr ) {
			show( $out, false, errorText( xhr ) );
		} ).always( function () {
			busy( $btn, false );
		} );
	} );

	$( document ).on( 'submit', '.cielohs-free-subdomain', function ( e ) {
		e.preventDefault();
		var $form = $( this );
		var $btn = $form.find( 'button[type="submit"]' );
		var $out = $form.find( '.cielohs-result' );
		busy( $btn, true );
		show( $out, true, t.working );
		post( 'cielohs_free_subdomain', {
			hosting_id: $form.closest( '.cielohs-panel' ).data( 'hosting-id' ),
			label: $form.find( '[name="label"]' ).val(),
			base: $form.find( '[name="base"]' ).val()
		} ).done( function ( res ) {
			show( $out, res && res.success, res && res.data ? res.data.message : t.error );
			if ( res && res.success && res.data.reload ) {
				setTimeout( function () {
					window.location.reload();
				}, 1500 );
			}
		} ).fail( function ( xhr ) {
			show( $out, false, errorText( xhr ) );
		} ).always( function () {
			busy( $btn, false );
		} );
	} );

	$( document ).on( 'submit', '.cielohs-password-form', function ( e ) {
		e.preventDefault();
		var $form = $( this );
		var $btn = $form.find( 'button[type="submit"]' );
		var $out = $form.find( '.cielohs-result' );
		busy( $btn, true );
		post( 'cielohs_reset_password', { hosting_id: $form.closest( '.cielohs-panel' ).data( 'hosting-id' ), password: $form.find( '[name="password"]' ).val() } ).done( function ( res ) {
			show( $out, res && res.success, res && res.data ? res.data.message : t.error );
			if ( res && res.success ) {
				$form[ 0 ].reset();
			}
		} ).fail( function ( xhr ) {
			show( $out, false, errorText( xhr ) );
		} ).always( function () {
			busy( $btn, false );
		} );
	} );

	$( document ).on( 'click', '.cielohs-ssh', function () {
		var $btn = $( this );
		var $out = $btn.closest( 'form' ).find( '.cielohs-result' );
		busy( $btn, true );
		post( 'cielohs_ssh', { hosting_id: $btn.closest( '.cielohs-panel' ).data( 'hosting-id' ), enable: $btn.data( 'enable' ) } ).done( function ( res ) {
			show( $out, res && res.success, res && res.data ? res.data.message : t.error );
		} ).fail( function ( xhr ) {
			show( $out, false, errorText( xhr ) );
		} ).always( function () {
			busy( $btn, false );
		} );
	} );

	/* ---------------- external cPanel accounts ---------------- */

	function extPost( $form, action, extra ) {
		var data = $.extend( {}, extra );
		$.each( $form.serializeArray(), function ( _, f ) {
			data[ f.name ] = f.value;
		} );
		return post( action, data );
	}

	function handleReload( $out ) {
		return function ( res ) {
			show( $out, res && res.success, res && res.data ? res.data.message : t.error );
			if ( res && res.success && res.data.reload ) {
				setTimeout( function () {
					window.location.reload();
				}, 800 );
			}
		};
	}

	$( document ).on( 'submit', '.cielohs-ext-add', function ( e ) {
		e.preventDefault();
		var $form = $( this );
		var $btn = $form.find( 'button[type="submit"]' );
		var $out = $form.find( '.cielohs-result' );
		busy( $btn, true );
		show( $out, true, t.working );
		extPost( $form, 'cielohs_ext_add' ).done( handleReload( $out ) ).fail( function ( xhr ) {
			show( $out, false, errorText( xhr ) );
		} ).always( function () {
			busy( $btn, false );
		} );
	} );

	$( document ).on( 'submit', '.cielohs-ext-edit', function ( e ) {
		e.preventDefault();
		var $form = $( this );
		var $ext = $form.closest( '.cielohs-ext' );
		var $out = $ext.children( '.cielohs-result' );
		var $btn = $form.find( 'button[type="submit"]' );
		busy( $btn, true );
		show( $out, true, t.working );
		extPost( $form, 'cielohs_ext_update', { ext_id: $ext.data( 'ext-id' ) } ).done( handleReload( $out ) ).fail( function ( xhr ) {
			show( $out, false, errorText( xhr ) );
		} ).always( function () {
			busy( $btn, false );
		} );
	} );

	$( document ).on( 'click', '.cielohs-ext-remove', function () {
		if ( ! window.confirm( t.confirmRemove ) ) {
			return;
		}
		var $ext = $( this ).closest( '.cielohs-ext' );
		var $out = $ext.children( '.cielohs-result' );
		post( 'cielohs_ext_remove', { ext_id: $ext.data( 'ext-id' ) } ).done( handleReload( $out ) ).fail( function ( xhr ) {
			show( $out, false, errorText( xhr ) );
		} );
	} );

	$( document ).on( 'click', '.cielohs-ext-scan', function () {
		var $btn = $( this );
		var $ext = $btn.closest( '.cielohs-ext' );
		var $list = $ext.find( '.cielohs-sites' );
		busy( $btn, true );
		$list.empty().append( $( '<p class="cielohs-muted">' ).text( t.scanning ) );
		post( 'cielohs_ext_sites', { ext_id: $ext.data( 'ext-id' ) } ).done( function ( res ) {
			$list.empty();
			if ( ! res || ! res.success ) {
				$list.append( $( '<p class="cielohs-result is-error">' ).text( errorText( res ) ) );
				return;
			}
			if ( ! res.data.sites.length ) {
				$list.append( $( '<p class="cielohs-muted">' ).text( t.noSites ) );
				return;
			}
			res.data.sites.forEach( function ( s ) {
				$list.append( siteRow( s.url, [ { cls: 'skyhshoso-button-primary cielohs-ext-login', label: 'WP Admin' } ] ) );
			} );
		} ).fail( function ( xhr ) {
			$list.empty().append( $( '<p class="cielohs-result is-error">' ).text( errorText( xhr ) ) );
		} ).always( function () {
			busy( $btn, false );
		} );
	} );

	$( document ).on( 'click', '.cielohs-ext-login', function () {
		var $ext = $( this ).closest( '.cielohs-ext' );
		runInNewTab( post( 'cielohs_ext_login', { ext_id: $ext.data( 'ext-id' ), site_url: $( this ).data( 'url' ) } ), $ext.children( '.cielohs-result' ) );
	} );
}( jQuery ) );
