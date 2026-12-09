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

	function actionButtons( url, buttons ) {
		var $actions = $( '<div class="cielohs-actions">' );
		buttons.forEach( function ( b ) {
			$actions.append( $( '<button type="button" class="skyhshoso-button">' ).addClass( b.cls ).attr( 'data-url', url ).text( b.label ) );
		} );
		return $actions;
	}

	function siteLink( url ) {
		return $( '<a target="_blank" rel="noopener noreferrer">' ).attr( 'href', url ).text( url.replace( /^https?:\/\//, '' ) );
	}

	function siteRow( url, buttons ) {
		return $( '<div class="cielohs-site cielohs-row">' ).append( siteLink( url ) ).append( actionButtons( url, buttons ) );
	}

	/* Buttons for a site on one of the client's hosting plans. */
	function planSiteButtons() {
		var b = [ { cls: 'skyhshoso-button-primary cielohs-wp-login', label: t.wpAdmin || 'WP Admin' } ];
		if ( cfg.cpanelLogin ) {
			b.push( { cls: 'skyhshoso-button-secondary cielohs-cpanel-login', label: t.cpanel || 'cPanel' } );
		}
		b.push( { cls: 'skyhshoso-button-secondary cielohs-change-domain', label: t.changeDomain || 'Change domain' } );
		return b;
	}

	/* The plan's own sites list (on the WordPress tab or the plan's page). */
	function planPanel( hostingId ) {
		return $( '.cielohs-panel[data-hosting-id="' + hostingId + '"]' ).filter( function () {
			return $( this ).find( '.cielohs-sites' ).length > 0;
		} ).first();
	}

	/* Admins get the scan report under the list. */
	function scanNotes( $list, data ) {
		if ( ! data || ! data.notes || ! data.notes.length ) {
			return;
		}
		var $d = $( '<details class="cielohs-scan-notes">' ).append( $( '<summary>' ).text( t.scanDetails || 'Scan details (admins only)' ) );
		$d.append( $( '<pre>' ).text( data.notes.join( '\n' ) ) );
		$list.append( $d );
	}

	function loadSites( $panel ) {
		var $list = $panel.find( '.cielohs-sites' ).first();
		$panel.data( 'cielohs-state', 'loading' );
		renderFlat();
		$list.empty().append( $( '<p class="cielohs-muted">' ).text( t.scanning ) );
		post( 'cielohs_list_sites', { hosting_id: $panel.attr( 'data-hosting-id' ) } ).done( function ( res ) {
			$list.empty();
			if ( ! res || ! res.success ) {
				var canCreate = !! ( res && res.data && res.data.can_create );
				$panel.data( { 'cielohs-state': 'error', 'cielohs-error': errorText( res ), 'cielohs-can-create': canCreate } );
				$list.append( $( '<p class="cielohs-result is-error">' ).text( errorText( res ) ) );
				if ( canCreate ) {
					$list.append( createButton( $panel.attr( 'data-hosting-id' ) ) );
				}
				scanNotes( $list, res && res.data );
				return;
			}
			$panel.data( { 'cielohs-state': 'ok', 'cielohs-sites': res.data.sites, 'cielohs-can-create': false } );
			if ( ! res.data.sites.length ) {
				$list.append( $( '<p class="cielohs-muted">' ).text( t.noSites ) );
			}
			res.data.sites.forEach( function ( s ) {
				$list.append( siteRow( s.url, planSiteButtons() ) );
			} );
			scanNotes( $list, res.data );
		} ).fail( function ( xhr ) {
			$panel.data( { 'cielohs-state': 'error', 'cielohs-error': errorText( xhr ) } );
			$list.empty().append( $( '<p class="cielohs-result is-error">' ).text( errorText( xhr ) ) );
		} ).always( renderFlat );
	}

	/* Admin fix for a plan whose cPanel account was never created. */
	function createButton( hostingId ) {
		return $( '<p class="cielohs-actions">' ).append(
			$( '<button type="button" class="skyhshoso-button skyhshoso-button-primary cielohs-create-account">' )
				.attr( 'data-plan', hostingId ).text( t.createAccount || 'Create the cPanel account' )
		);
	}

	$( document ).on( 'click', '.cielohs-create-account', function () {
		var $btn = $( this );
		var id = String( $btn.data( 'plan' ) );
		if ( ! window.confirm( t.confirmCreate || 'Create the cPanel account for this plan now? The plan owner gets the login by email.' ) ) {
			return;
		}
		var $out = $( '<p class="cielohs-result" aria-live="polite">' ).insertAfter( $btn.parent() );
		busy( $btn, true );
		show( $out, true, t.working );
		post( 'cielohs_create_account', { hosting_id: id } ).done( function ( res ) {
			show( $out, res && res.success, res && res.data ? res.data.message : t.error );
			if ( res && res.success ) {
				var $panel = planPanel( id );
				setTimeout( function () {
					if ( $panel.length ) {
						loadSites( $panel );
					}
				}, 2000 );
			}
		} ).fail( function ( xhr ) {
			show( $out, false, errorText( xhr ) );
		} ).always( function () {
			busy( $btn, false );
		} );
	} );

	/* "All sites" view: one table built from every plan's list. */
	function renderFlat() {
		var $flat = $( '.cielohs-flat' );
		if ( ! $flat.length ) {
			return;
		}
		var rows = [];
		var errors = [];
		var pending = 0;
		$( '.cielohs-plan' ).each( function () {
			var $p = $( this );
			var state = $p.data( 'cielohs-state' );
			var label = $p.attr( 'data-plan-label' ) || '';
			if ( 'ok' === state ) {
				( $p.data( 'cielohs-sites' ) || [] ).forEach( function ( s ) {
					rows.push( { url: s.url, id: $p.attr( 'data-hosting-id' ), label: label, manage: $p.attr( 'data-manage-url' ) || '' } );
				} );
			} else if ( 'error' === state ) {
				errors.push( { text: label + ': ' + $p.data( 'cielohs-error' ), id: $p.attr( 'data-hosting-id' ), create: !! $p.data( 'cielohs-can-create' ) } );
			} else {
				pending++;
			}
		} );
		rows.sort( function ( a, b ) {
			var x = a.url.replace( /^https?:\/\//, '' );
			var y = b.url.replace( /^https?:\/\//, '' );
			return x < y ? -1 : ( x > y ? 1 : 0 );
		} );

		var $body = $flat.find( 'tbody' ).empty();
		rows.forEach( function ( r ) {
			var $plan = r.manage ? $( '<a>' ).attr( 'href', r.manage ).text( r.label ) : $( '<span>' ).text( r.label );
			$( '<tr>' ).attr( 'data-hosting-id', r.id )
				.append( $( '<td class="cielohs-col-site">' ).attr( 'data-label', t.site || 'Site' ).append( siteLink( r.url ) ) )
				.append( $( '<td class="cielohs-col-plan">' ).attr( 'data-label', t.plan || 'Hosting plan' ).append( $plan ) )
				.append( $( '<td class="cielohs-col-actions">' ).append( actionButtons( r.url, planSiteButtons() ) ) )
				.appendTo( $body );
		} );
		$flat.find( 'table' ).prop( 'hidden', ! rows.length );

		var $status = $flat.find( '.cielohs-flat-status' ).empty();
		if ( pending ) {
			$status.append( $( '<p class="cielohs-muted">' ).text( t.scanning ) );
		} else if ( ! rows.length && ! errors.length ) {
			$status.append( $( '<p class="cielohs-muted">' ).text( t.noSitesAny || t.noSites ) );
		}
		errors.forEach( function ( e ) {
			$status.append( $( '<p class="cielohs-result is-error">' ).text( e.text ) );
			if ( e.create ) {
				$status.append( createButton( e.id ) );
			}
		} );
	}

	/* "By plan" / "All sites" switch on the WordPress tab. */
	function setView( view, remember ) {
		var $root = $( '.cielohs-all-sites' );
		$root.find( '.cielohs-by-plan' ).prop( 'hidden', 'plan' !== view );
		$root.find( '.cielohs-flat' ).prop( 'hidden', 'all' !== view );
		$root.find( '.cielohs-view-btn' ).each( function () {
			$( this ).attr( 'aria-pressed', $( this ).data( 'view' ) === view ? 'true' : 'false' );
		} );
		if ( remember ) {
			try {
				window.localStorage.setItem( 'cielohsSitesView', view );
			} catch ( e ) {}
		}
	}

	$( document ).on( 'click', '.cielohs-view-btn', function () {
		setView( String( $( this ).data( 'view' ) ), true );
	} );

	$( function () {
		if ( $( '.cielohs-view-switch' ).length ) {
			var saved = null;
			try {
				saved = window.localStorage.getItem( 'cielohsSitesView' );
			} catch ( e ) {}
			if ( 'plan' === saved || 'all' === saved ) {
				setView( saved, false );
			}
		}
		$( '.cielohs-panel[data-hosting-id]' ).each( function () {
			if ( $( this ).find( '.cielohs-sites' ).length ) {
				loadSites( $( this ) );
			}
		} );
	} );

	$( document ).on( 'click', '.cielohs-refresh-sites', function () {
		loadSites( $( this ).closest( '.cielohs-panel' ) );
	} );

	$( document ).on( 'click', '.cielohs-refresh-all', function () {
		$( '.cielohs-plan' ).each( function () {
			loadSites( $( this ) );
		} );
	} );

	/* Which plan a site button belongs to, where to show messages, and which list to reload. */
	function siteContext( $btn ) {
		var id = $btn.closest( '[data-hosting-id]' ).attr( 'data-hosting-id' );
		var $flat = $btn.closest( '.cielohs-flat' );
		var $panel = planPanel( id );
		var $out = $flat.length ? $flat.find( '.cielohs-result' ).last() : ensureResult( $panel.find( '.cielohs-sites' ).first() );
		return { id: id, $out: $out, $panel: $panel };
	}

	$( document ).on( 'click', '.cielohs-wp-login', function () {
		var c = siteContext( $( this ) );
		runInNewTab( post( 'cielohs_wp_login', { hosting_id: c.id, site_url: $( this ).data( 'url' ) } ), c.$out );
	} );

	$( document ).on( 'click', '.cielohs-cpanel-login', function () {
		var c = siteContext( $( this ) );
		runInNewTab( post( 'cielohs_cpanel_login', { hosting_id: c.id } ), c.$out );
	} );

	$( document ).on( 'click', '.cielohs-change-domain', function () {
		var $btn = $( this );
		var c = siteContext( $btn );
		var domain = window.prompt( t.newDomain );
		if ( ! domain ) {
			return;
		}
		busy( $btn, true );
		show( c.$out, true, t.working );
		post( 'cielohs_change_domain', { hosting_id: c.id, site_url: $btn.data( 'url' ), new_domain: domain } ).done( function ( res ) {
			show( c.$out, res && res.success, res && res.data ? res.data.message : t.error );
			if ( res && res.success && c.$panel.length ) {
				loadSites( c.$panel );
			}
		} ).fail( function ( xhr ) {
			show( c.$out, false, errorText( xhr ) );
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
			var $target = planPanel( data.hosting_id );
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
