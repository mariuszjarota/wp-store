/**
 * WP Store admin interface. Untrusted strings are written with textContent.
 *
 * @package WP_Store
 */

(function () {
	'use strict';

	var cfg  = window.WPStoreAdmin || { ajaxUrl: '', nonce: '', i18n: {} };
	var t    = cfg.i18n || {};
	var root = document.getElementById( 'wps-root' );
	if ( ! root) {
		return;
	}

	function $(sel, ctx) {
		return (ctx || root).querySelector( sel ); }
	function $$(sel, ctx) {
		return Array.prototype.slice.call( (ctx || root).querySelectorAll( sel ) ); }
	function fmt(str, args) {
		var i = 0;
		return String( str ).replace(
			/%(?:\d\$)?[sd]/g,
			function () {
				return String( args[i++] ); }
		);
	}

	function post(action, data, useNonceField) {
		var body = new FormData();
		body.append( 'action', action );
		if (useNonceField !== false) {
			body.append( 'nonce', cfg.nonce );
		}
		Object.keys( data || {} ).forEach(
			function (k) {
				body.append( k, data[k] ); }
		);
		return send( body );
	}

	function send(body) {
		return fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then(
				function (r) {
					return r.json().then(
						function (payload) {
							if ( r.status >= 500 ) {
								payload              = payload && 'object' === typeof payload ? payload : {};
								payload.transport    = true;
								payload.data         = payload.data || {};
								payload.data.message = payload.data.message || t.failed + ' (HTTP ' + r.status + ')';
							}
							return payload;
						}
					).catch(
						function () {
							// Not JSON: a PHP fatal, a proxy timeout or a login redirect. Say which.
							return { success: false, transport: true, data: { message: t.failed + ' (HTTP ' + r.status + ')' } }; }
					);
				}
			)
			.catch(
				function (e) {
					return { success: false, transport: true, data: { message: t.failed + ' (' + (e && e.message ? e.message : 'network') + ')' } }; }
			);
	}

	function message(res) {
		return res && res.data && res.data.message ? res.data.message : t.failed;
	}

	/**
	 * Exclusive operation lock with an accessible full-screen overlay.
	 *
	 * Only critical, multi-step actions (install, update) use it; browsing and
	 * lightweight actions stay available. When the operations module is missing
	 * the handle is a no-op so the page keeps working with its busy states.
	 */
	var operations = window.WPStoreOperations ? window.WPStoreOperations.create( { doc : document, strings : t } ) : null;
	var noopOp     = {
		update: function () {},
		fail: function () {},
		release: function () {},
		isCancelled: function () {
			return false; }
	};

	/**
	 * Acquire the operation lock, or explain why it is unavailable.
	 *
	 * @param {Object} spec Overlay title, status and focus-return trigger.
	 * @return {Object|null} Operation handle, or null when another operation is running.
	 */
	function beginOperation(spec) {
		if ( ! operations) {
			return noopOp;
		}
		var op = operations.acquire( spec );
		if ( ! op) {
			toast( t.opBusy, true );
		}
		return op;
	}

	/**
	 * Write the manual update-check state into the Updates status panel.
	 *
	 * The region is looked up on every call because the panel is re-rendered
	 * whenever the Updates screen is refreshed.
	 *
	 * @param {string} text Status text; empty clears the region.
	 * @param {string} kind Optional state: error or success.
	 * @return {void}
	 */
	function checkStatus(text, kind) {
		var live = $( '.wps-status-live' );
		if ( ! live) {
			return; }
		live.className   = 'wps-status-live' + (kind ? ' is-' + kind : '');
		live.textContent = text || '';
	}

	/**
	 * Refresh the Updates screen without navigating or reloading the document.
	 *
	 * @return {Promise<{ok: boolean, message: string}>}
	 */
	function refreshUpdates() {
		return post( 'wp_store_refresh_updates', {} ).then(
			function (res) {
				if ( ! res.success || ! res.data || typeof res.data.html !== 'string') {
					return { ok: false, message: message( res ) };
				}
				var parsed       = new DOMParser().parseFromString( res.data.html, 'text/html' );
				var freshRoot    = parsed.getElementById( 'wps-root' );
				var freshMain    = freshRoot ? freshRoot.querySelector( '.wps-main' ) : null;
				var freshSidebar = freshRoot ? freshRoot.querySelector( '.wps-sidebar' ) : null;
				var currentMain  = $( '.wps-main' );
				var currentSide  = $( '.wps-sidebar' );
				if ( ! freshMain || ! freshSidebar || ! currentMain || ! currentSide) {
					return { ok: false, message: t.failed };
				}
				currentMain.innerHTML = freshMain.innerHTML;
				currentSide.innerHTML = freshSidebar.innerHTML;
				return { ok: true, message: '' };
			}
		);
	}

	/**
	 * Display a status-aware, accessible notification.
	 *
	 * @param {string} text    Notification text.
	 * @param {string} status  One of success, info or error. Boolean values are
	 *                         retained for compatibility with existing callers.
	 * @return {void}
	 */
	function toast(text, status) {
		var box = $( '.wps-toasts' );
		if ( ! box) {
			return; }

		var kind = 'success';
		if ( 'error' === status || true === status) {
			kind = 'error';
		} else if ( 'info' === status) {
			kind = 'info';
		}

		var icons    = {
			success: '✓',
			info:    'i',
			error:   '!'
		};
		var labels   = {
			success: t.notificationSuccess || 'Sukces',
			info:    t.notificationInfo || 'Informacja',
			error:   t.notificationError || 'Błąd'
		};
		var el       = document.createElement( 'div' );
		var icon     = document.createElement( 'span' );
		var content  = document.createElement( 'span' );
		var title    = document.createElement( 'strong' );
		var detail   = document.createElement( 'span' );
		var duration = 'error' === kind ? 8000 : 6000;

		el.className = 'wps-toast is-' + kind;
		el.setAttribute( 'role', 'status' );
		el.setAttribute( 'aria-live', 'error' === kind ? 'assertive' : 'polite' );
		el.setAttribute( 'aria-atomic', 'true' );
		icon.className = 'wps-toast__icon';
		icon.setAttribute( 'aria-hidden', 'true' );
		icon.textContent   = icons[kind];
		content.className  = 'wps-toast__content';
		title.className    = 'wps-toast__title';
		title.textContent  = labels[kind];
		detail.className   = 'wps-toast__message';
		detail.textContent = String( text );
		content.appendChild( title );
		content.appendChild( detail );
		el.appendChild( icon );
		el.appendChild( content );
		box.appendChild( el );

		// Avoid covering the interface with a backlog of stale notifications.
		var toastCount = box.children.length;
		while (toastCount > 4) {
			box.removeChild( box.firstElementChild );
			toastCount -= 1;
		}

		var remove = function () {
			if ( ! el.parentNode) {
				return; }
			el.classList.add( 'is-leaving' );
			window.setTimeout(
				function () {
					if (el.parentNode) {
						el.parentNode.removeChild( el ); }
				},
				220
			);
		};
		var timer  = window.setTimeout( remove, duration );
		el.addEventListener(
			'mouseenter',
			function () {
				window.clearTimeout( timer ); }
		);
		el.addEventListener(
			'mouseleave',
			function () {
				timer = window.setTimeout( remove, 1800 ); }
		);
	}

	function busy(btn, on) {
		btn.classList.toggle( 'is-busy', on );
		btn.disabled = on;
		btn.setAttribute( 'aria-busy', on ? 'true' : 'false' );
	}

	/* Product sheet ------------------------------------------------------ */
	var sheet = document.getElementById( 'wps-sheet' );

	function slot(name) {
		return sheet.querySelector( '[data-slot="' + name + '"]' ); }

	function fact(list, label, value) {
		if ( ! value) {
			return; }
		var wrap       = document.createElement( 'div' );
		var dt         = document.createElement( 'dt' );
		var dd         = document.createElement( 'dd' );
		dt.textContent = label;
		dd.textContent = value;
		wrap.appendChild( dt );
		wrap.appendChild( dd );
		list.appendChild( wrap );
	}

	function openSheet(card) {
		var app;
		try {
			app = JSON.parse( card.getAttribute( 'data-wps-app' ) ); } catch (e) {
			return; }
			if ( ! sheet || ! app || typeof sheet.showModal !== 'function') {
				return; }

			var icon         = slot( 'icon' );
			icon.textContent = '';
			var box          = document.createElement( 'span' );
			if (app.image && /^https?:\/\//i.test( app.image )) {
				box.className = 'wps-icon';
				var img       = document.createElement( 'img' );
				img.src       = app.image;
				img.alt       = '';
				box.appendChild( img );
			} else {
				box.className = 'wps-icon wps-icon--glyph';
				box.setAttribute( 'style', app.palette || '' );
				box.textContent = app.initial || '';
			}
			icon.appendChild( box );

			slot( 'name' ).textContent   = app.name;
			slot( 'author' ).textContent = app.author || '';
			slot( 'desc' ).textContent   = app.description || t.noDesc;

			var badge         = slot( 'badge' );
			badge.textContent = 'wordpress.org' === app.sourceKind ? (t.fromWporg || 'WordPress.org') : (t.fromGithub || 'GitHub');
			badge.setAttribute( 'data-kind', app.sourceKind || '' );

			var action         = slot( 'action' );
			action.textContent = '';
			var primary        = card.querySelector( '[data-wps-primary]' );
			if (primary) {
				var clone = primary.closest( 'form' ) ? primary.closest( 'form' ).cloneNode( true ) : primary.cloneNode( true );
				action.appendChild( clone );
			}

			// Headline numbers: only what the source really reports.
			var stats         = slot( 'stats' );
			stats.textContent = '';
			function stat(value, label) {
				var li         = document.createElement( 'li' );
				var b          = document.createElement( 'strong' );
				var sp         = document.createElement( 'span' );
				b.textContent  = value;
				sp.textContent = label;
				li.appendChild( b );
				li.appendChild( sp );
				stats.appendChild( li );
			}
			if (app.rating > 0 && app.rating <= 100) {
				stat( (app.rating / 20).toFixed( 1 ) + ' ★', app.numRatings ? app.numRatings.toLocaleString() + ' ' + (t.ratings || '') : t.rating );
			}
			if (app.installs > 0) {
				stat( app.installs.toLocaleString() + '+', t.installs );
			}
			if (app.stars > 0) {
				stat( app.stars.toLocaleString(), t.githubStars );
			}
			if (app.version) {
				stat( 'v' + String( app.version ).replace( /^[vV]/, '' ), app.versionStatusLabel || t.version );
			}
			stats.hidden = ! stats.children.length;

			var facts         = slot( 'facts' );
			facts.textContent = '';
			var none          = t.notGiven || '';
			fact( facts, t.source, app.private ? app.source + ' · ' + t.privateRepo : app.source );
			fact( facts, t.updatedOn, app.updated || none );
			fact( facts, t.requires, app.requires || none );
			fact( facts, t.tested, app.tested );
			if (app.installedVersion) {
				fact( facts, t.installedVersion || t.version, 'v' + String( app.installedVersion ).replace( /^[vV]/, '' ) );
			}
			fact( facts, t.featured, app.featured );

			var tags         = slot( 'tags' );
			tags.textContent = '';
			(app.tags || []).forEach(
				function (tag) {
					if ( ! tag || ! tag.label) {
						return; }
					var el         = document.createElement( 'a' );
					el.textContent = tag.label;
					if (tag.url && /^https?:\/\//i.test( tag.url )) {
						el.href = tag.url; }
					tags.appendChild( el );
				}
			);
			slot( 'tagsection' ).hidden = ! tags.children.length;

			var links         = slot( 'links' );
			links.textContent = '';
		if (app.url && /^https?:\/\//i.test( app.url )) {
			var a         = document.createElement( 'a' );
			a.href        = app.url;
			a.target      = '_blank';
			a.rel         = 'noopener noreferrer';
			a.textContent = t.openRepo;
			links.appendChild( a );
		}
		sheet.showModal();
	}

	if (sheet) {
		sheet.addEventListener(
			'click',
			function (e) {
				if (e.target === sheet || e.target.closest( '[data-wps-close]' )) {
					sheet.close(); }
			}
		);
	}

	root.addEventListener(
		'click',
		function (e) {
			var tb = e.target.closest( '#wps-sheet a.thickbox' );
			if (tb && typeof window.tb_show === 'function') {
				e.preventDefault();
				window.tb_show( '', tb.href );
				return;
			}
			var card = e.target.closest( '[data-wps-app]' );
			if (card && ! e.target.closest( 'a,button,form,input,select,label' )) {
				openSheet( card );
			}
			var close = e.target.closest( '.wps-banner-close' );
			if (close) {
				close.closest( '.wps-banner' ).remove(); }
		}
	);
	root.addEventListener(
		'keydown',
		function (e) {
			var card = e.target.closest && e.target.closest( '[data-wps-app]' );
			if (card && card === e.target && (e.key === 'Enter' || e.key === ' ')) {
				e.preventDefault();
				openSheet( card );
			}
		}
	);

	/* Install ------------------------------------------------------------ */
	root.addEventListener(
		'submit',
		function (e) {
			var form = e.target;
			if (form.getAttribute( 'data-confirm' ) && ! window.confirm( form.getAttribute( 'data-confirm' ) )) {
				e.preventDefault();
				return;
			}
			if ( ! form.classList.contains( 'wps-install-form' )) {
				return; }
			e.preventDefault();
			var btn = form.querySelector( 'button[type=submit]' );
			var err = form.querySelector( '.wps-form-error' );
			var op  = beginOperation( { title: t.opInstall, status: t.opInstalling, trigger: btn } );
			if ( ! op) {
				return; }
			if (err) {
				err.hidden = true; }
			busy( btn, true );
			var body = new FormData( form );
			body.set( 'action', 'wp_store_install' );
			send( body ).then(
				function (res) {
					if (res.success) {
						op.update( { status: t.installed } );
						toast( t.installed );
						setTimeout(
							function () {
								window.location.reload(); },
							700
						);
						return;
					}
					busy( btn, false );
					op.fail( message( res ) );
					if (err) {
						err.textContent = message( res ); err.hidden = false; }
					toast( message( res ), true );
				}
			)['catch'](
				function () {
					busy( btn, false );
					op.fail( t.failed );
				}
			);
		}
	);

	/* Update / activate / toggle ---------------------------------------- */
	function rowName(btn) {
		var row  = btn.closest( '.wps-update-row' );
		var name = row ? row.querySelector( '.wps-list-body strong' ) : null;
		return name ? name.textContent : btn.dataset.file;
	}

	/**
	 * Run one update and resolve with its own, isolated result.
	 */
	function runUpdate(btn) {
		var name = rowName( btn );
		busy( btn, true );
		return post( 'wp_store_update', { type: btn.dataset.type, file: btn.dataset.file } ).then(
			function (res) {
				if (res.success) {
					btn.classList.remove( 'is-busy', 'wps-btn--update' );
					btn.disabled    = true;
					btn.textContent = t.updated;
					btn.classList.add( 'wps-btn--soft' );
					return { ok: true, name: name, file: btn.dataset.file, type: btn.dataset.type, message: '' };
				}
				busy( btn, false );
				return { ok: false, name: name, file: btn.dataset.file, type: btn.dataset.type, message: message( res ) };
			}
		);
	}

	/**
	 * Show exactly which updates succeeded and which failed, with the reason.
	 */
	function bulkSummary(results) {
		var box = $( '.wps-bulk-summary' );
		if ( ! box) {
			box           = document.createElement( 'div' );
			box.className = 'wps-bulk-summary';
			box.setAttribute( 'role', 'status' );
			var anchor = $( '.wps-update-row' );
			var list   = anchor ? anchor.parentNode : null;
			if (list && list.parentNode) {
				list.parentNode.insertBefore( box, list );
			} else {
				root.appendChild( box );
			}
		}
		while (box.firstChild) {
			box.removeChild( box.firstChild );
		}
		var done         = results.filter(
			function (r) {
				return r.ok; }
		);
		var failed       = results.filter(
			function (r) {
				return ! r.ok; }
		);
		var head         = document.createElement( 'strong' );
		head.textContent = fmt( t.bulkResult, [done.length, failed.length] );
		box.appendChild( head );
		box.classList.toggle( 'has-errors', failed.length > 0 );
		var ul = document.createElement( 'ul' );
		results.forEach(
			function (r) {
				var li         = document.createElement( 'li' );
				li.className   = r.ok ? 'is-ok' : 'is-error';
				li.textContent = r.ok ? r.name + ' — ' + t.updated : r.name + ' — ' + r.message;
				ul.appendChild( li );
			}
		);
		box.appendChild( ul );
		if (failed.length > 0 && cfg.native) {
			// A recovery path that does not depend on WP-Store.
			var link         = document.createElement( 'a' );
			link.href        = cfg.native;
			link.textContent = t.native;
			box.appendChild( link );
		}
	}

	root.addEventListener(
		'click',
		function (e) {
			var btn = e.target.closest( '[data-wps-action]' );
			if ( ! btn || btn.tagName === 'INPUT') {
				return; }
			var kind = btn.getAttribute( 'data-wps-action' );
			if (kind === 'update') {
				var single = beginOperation( { title: fmt( t.opUpdate, [rowName( btn )] ), status: t.opUpdating, trigger: btn } );
				if ( ! single) {
					return; }
				runUpdate( btn ).then(
					function (r) {
						if (r.ok) {
							single.release();
							refreshUpdates().then(
								function (refreshed) {
									if (refreshed.ok) {
										toast( r.name + ' — ' + t.updated );
									} else {
										var row = btn.closest( '.wps-update-row' );
										if (row) {
											row.remove(); }
										toast( r.name + ' — ' + t.updated + '. ' + t.refreshFailed, true );
									}
								}
							);
						} else {
							single.fail( r.message );
							toast( r.name + ' — ' + r.message, true );
						}
					}
				)['catch'](
					function () {
						busy( btn, false );
						single.fail( t.failed );
					}
				);
			} else if (kind === 'activate') {
				busy( btn, true );
				post( 'wp_store_activate', { type: btn.dataset.type, file: btn.dataset.file, state: '1' } ).then(
					function (res) {
						if (res.success) {
							window.location.reload(); return; }
						busy( btn, false );
						toast( message( res ), true );
					}
				);
			} else if (kind === 'verify-token') {
				var out = btn.parentNode.querySelector( '.wps-verify-result' );
				busy( btn, true );
				post( 'wp_store_verify_token', { source_id: btn.dataset.source } ).then(
					function (res) {
						busy( btn, false );
						out.className   = 'wps-verify-result ' + (res.success ? 'is-ok' : 'is-error');
						out.textContent = res.success ? fmt( t.tokenOk, [res.data.login] ) : message( res );
					}
				);
			}
		}
	);

	root.addEventListener(
		'change',
		function (e) {
			var input = e.target;
			if (input.matches( 'input[data-wps-action="toggle"]' )) {
				input.disabled = true;
				post( 'wp_store_activate', { type: input.dataset.type, file: input.dataset.file, state: input.checked ? '1' : '0' } ).then(
					function (res) {
						input.disabled = false;
						if ( ! res.success) {
							input.checked = ! input.checked;
							toast( message( res ), true );
						}
					}
				);
			} else if (input.hasAttribute( 'data-autosubmit' ) && input.form) {
				input.form.submit();
			}
		}
	);

	root.addEventListener(
		'click',
		function (e) {
			var all = e.target.closest( '.wps-update-all' );
			if (all) {
				var buttons = $$( '.wps-update-row [data-wps-action="update"]' ).filter(
					function (button) {
						return ! button.disabled; }
				);
				var results = [];
				var bulk    = buttons.length ? beginOperation( { title : t.opUpdateAll, status : '', trigger : all } ) : noopOp;
				if ( ! bulk) {
					return; }
				bulk.update( { status: '', current: 0, total: buttons.length } );
				busy( all, true );
				// Run upgrades sequentially because WordPress' upgrader and filesystem
				// are not safe to drive concurrently.
				buttons.reduce(
					function (chain, button) {
						return chain.then(
							function () {
								return runUpdate( button ).then(
									function (result) {
										results.push( result );
										// Real completed count out of the real total; no estimated percentage.
										bulk.update( { status: result.name, current: results.length, total: buttons.length } );
									}
								);
							}
						);
					},
					Promise.resolve()
				).then(
					function () {
						var failures = results.filter(
							function (result) {
								return ! result.ok; }
						).length;
						busy( all, false );
						bulk.release();
						refreshUpdates().then(
							function (refreshed) {
								if ( ! refreshed.ok) {
									results.filter(
										function (result) {
											return result.ok; }
									).forEach(
										function (result) {
											$$( '.wps-update-row' ).forEach(
												function (row) {
													var button = $( '[data-wps-action="update"]', row );
													if (button && button.dataset.file === result.file && button.dataset.type === result.type) {
														row.remove(); }
												}
											);
										}
									);
								}
								bulkSummary( results );
								if (failures > 0) {
									toast( fmt( t.bulkResult, [results.length - failures, failures] ), true );
								} else {
									toast( t.updated );
								}
								if ( ! refreshed.ok) {
									toast( t.refreshFailed, true );
								}
							}
						);
					}
				)['catch'](
					function () {
						busy( all, false );
						bulk.fail( t.failed );
					}
				);
				return;
			}

			var check = e.target.closest( '.wps-check-updates' );
			if ( ! check) {
				return; }
			busy( check, true );
			checkStatus( t.checking );

			var startAttempts = 0;
			var recoveries    = 0;

			var finishCheck = function (res) {
				busy( check, false );
				var data = res && res.data ? res.data : {};
				if ( data.status === 'partial' || ( data.done && data.errors && data.errors.length ) ) {
					checkStatus( message( res ), 'error' );
					toast( message( res ), true );
				} else if ( res && res.success ) {
					checkStatus( t.checked, 'success' );
					toast( t.checked );
				} else {
					checkStatus( message( res ), 'error' );
					toast( message( res ), true );
				}
				window.setTimeout(
					function () {
						window.location.reload(); },
					data.status === 'partial' ? 1000 : 600
				);
			};

			var runSteps = function (jobId) {
				var retries       = 0;
				var retryDeadline = Date.now() + 180000;
				var advance       = function () {
					post( 'wp_store_check_updates_step', { job_id: jobId } ).then(
						function (res) {
							var data = res && res.data ? res.data : {};
							if ( data.done ) {
									finishCheck( res );
									return;
							}
							if ( res.success && data.job_id === jobId ) {
								retries = 0;
								// Only backend-reported counters are shown; no percentage is derived.
								if ( data.total > 0 ) {
									var progress = fmt( t.checkProgress || t.checking, [data.checked || 0, data.total] );
									check.setAttribute( 'aria-label', progress );
									checkStatus( progress );
								}
								window.setTimeout( advance, 250 );
								return;
							}

							var code      = data.code || '';
							var retryable = res.transport || code === 'wp_store_check_step_in_progress' || code === 'wp_store_check_step_lock_lost';
							if ( retryable && Date.now() < retryDeadline ) {
								retries      += 1;
								var wait      = Math.max( 1, parseInt( data.retry_after, 10 ) || Math.min( 15, Math.pow( 2, Math.min( 4, retries - 1 ) ) ) );
								var jitter    = Math.floor( Math.random() * 250 );
								var remaining = Math.max( 250, retryDeadline - Date.now() );
								window.setTimeout( advance, Math.min( 15000, wait * 1000 + jitter, remaining ) );
								return;
							}
							if ( retryable || code === 'wp_store_check_job_invalid' || code === 'wp_store_check_job_expired' || code === 'wp_store_check_lock_lost' ) {
								if ( recoveries < 2 ) {
									recoveries   += 1;
									startAttempts = 0;
									startCheck();
									return;
								}
							}
							busy( check, false );
							checkStatus( message( res ), 'error' );
							toast( message( res ), true );
						}
					);
				};
				advance();
			};

			var startCheck = function () {
				post( 'wp_store_check_updates', {} ).then(
					function (started) {
						if ( started.success && started.data && started.data.job_id ) {
								runSteps( started.data.job_id );
								return;
						}
						var code       = started.data && started.data.code;
						var retryAfter = Math.max( 1, parseInt( started.data && started.data.retry_after, 10 ) || 0 );
						var retryable  = started.transport || code === 'wp_store_check_throttled' || code === 'wp_store_check_in_progress';
						if ( retryable && startAttempts < 8 ) {
							startAttempts += 1;
							window.setTimeout( startCheck, Math.min( 15000, retryAfter * 1000, 1000 * Math.pow( 2, startAttempts - 1 ) ) );
							return;
						}
						busy( check, false );
						checkStatus( message( started ), 'error' );
						toast( message( started ), true );
					}
				);
			};

			startCheck();
		}
	);

	/* Catalog synchronisation ------------------------------------------- */
	var syncBoot = $( '.wps-sync-boot' );
	if (syncBoot && operations) {
		var step     = 0;
		var failures = 0;
		var timer    = null;
		var stop     = function () {
			if (timer) {
				window.clearInterval( timer ); timer = null; }
		};
		var syncOp   = operations.acquire(
			{
				title: syncBoot.getAttribute( 'data-title' ) || '',
				status: syncBoot.getAttribute( 'data-text' ) || '',
				trigger: document.body,
				onRelease: stop
			}
		);
		var run      = null;
		/* Wait 3 s, then 6, 12, 24 ... never more than 3 minutes. */
		var scheduleRetry = function (text) {
			var wait  = Math.min( 180, 3 * Math.pow( 2, failures ) );
			failures += 1;
			stop();
			var tick = function () {
				syncOp.fail(
					text + ' ' + fmt( t.retryIn, [wait] ),
					{ label: t.syncRetry, onClick: function () {
						stop(); run(); } }
				);
				if (wait <= 0) {
					stop(); run(); return; }
				wait -= 1;
			};
			tick();
			timer = window.setInterval( tick, 1000 );
		};
		run               = function () {
			stop();
			if ( ! syncOp.isActive()) {
				return; }
			syncOp.resume( syncBoot.getAttribute( 'data-text' ) || '' );
			if (step > 200) {
				syncOp.fail(
					t.syncFailed,
					{ label: t.syncRetry, onClick: function () {
						run(); } }
				);
				return;
			}
			post( 'wp_store_sync_catalog', { step: step } ).then(
				function (res) {
					if ( ! syncOp.isActive()) {
						return; }
					if ( ! res.success) {
						scheduleRetry( res.data && res.data.message && res.data.message !== t.failed ? res.data.message : t.syncFailed );
						return;
					}
					failures = 0;
					var d    = res.data;
					if (d.total > 0) {
						syncOp.update( { status: fmt( t.syncing, [d.processed, d.total] ), current: d.processed, total: d.total } );
					}
					if (d.done) {
						syncOp.release();
						window.location.reload();
						return;
					}
					step += 1;
					run();
				}
			);
		};
		if (syncOp) {
			run();
		}
	}

	/* Source order: drag and drop with autosave -------------------------- */
	var list = $( '[data-wps-reorder]' );
	if (list) {
		var dragged = null;

		var save = function () {
			var form = document.getElementById( 'wps-source-order-form' );
			var body = new FormData( form );
			$$( '.wps-source:not(.is-fixed)', list ).forEach(
				function (li) {
					body.append( 'source_order[]', li.dataset.id );
				}
			);
			body.set( 'action', 'wp_store_priorities' );
			send( body ).then(
				function (res) {
					toast( res.success ? t.saved : message( res ), ! res.success ); }
			);
		};

		$$( '.wps-source:not(.is-fixed)', list ).forEach(
			function (li) {
				var grip = $( '[data-wps-grip]', li );
				grip.addEventListener(
					'mousedown',
					function () {
						li.draggable = true; }
				);
				grip.addEventListener(
					'touchstart',
					function () {
						li.draggable = true; },
					{ passive: true }
				);
				li.addEventListener(
					'dragstart',
					function (e) {
						dragged = li;
						li.classList.add( 'is-dragging' );
						e.dataTransfer.effectAllowed = 'move';
						e.dataTransfer.setData( 'text/plain', li.dataset.id );
					}
				);
				li.addEventListener(
					'dragend',
					function () {
						li.draggable = false;
						li.classList.remove( 'is-dragging' );
						$$( '.is-over', list ).forEach(
							function (n) {
								n.classList.remove( 'is-over' ); }
						);
						dragged = null;
					}
				);
				li.addEventListener(
					'dragover',
					function (e) {
						if ( ! dragged || dragged === li) {
							return; }
						e.preventDefault();
						li.classList.add( 'is-over' );
					}
				);
				li.addEventListener(
					'dragleave',
					function () {
						li.classList.remove( 'is-over' ); }
				);
				li.addEventListener(
					'drop',
					function (e) {
						e.preventDefault();
						li.classList.remove( 'is-over' );
						if ( ! dragged || dragged === li) {
							return; }
						var after = dragged.compareDocumentPosition( li ) & Node.DOCUMENT_POSITION_FOLLOWING;
						list.insertBefore( dragged, after ? li.nextSibling : li );
						save();
					}
				);
				$$( '[data-wps-move]', li ).forEach(
					function (b) {
						b.addEventListener(
							'click',
							function () {
								var dir = parseInt( b.dataset.wpsMove, 10 );
								var sib = dir < 0 ? li.previousElementSibling : li.nextElementSibling;
								if ( ! sib || sib.classList.contains( 'is-fixed' )) {
									return; }
								list.insertBefore( li, dir < 0 ? sib : sib.nextSibling );
								save();
								b.focus();
							}
						);
					}
				);
			}
		);
	}

	/* Keep contextual menus in a body-level layer so ancestor overflow cannot clip them. */
	var menuPortalLayer = document.createElement( 'div' );
	menuPortalLayer.className = 'wps-menu-portal';
	menuPortalLayer.setAttribute( 'data-wps-menu-portal', '' );
	document.body.appendChild( menuPortalLayer );

	var activeMenu = null;
	var menuPositionFrame = 0;

	function restoreMenu( menu ) {
		if ( ! menu ) {
			return;
		}
		var parent = menu.__wpsMenuParent;
		if ( parent ) {
			var next = menu.__wpsMenuNext;
			if ( next && next.parentNode === parent ) {
				parent.insertBefore( menu, next );
			} else {
				parent.appendChild( menu );
			}
		}
		menu.classList.remove( 'is-portalled', 'is-above' );
		menu.style.removeProperty( '--wps-menu-x' );
		menu.style.removeProperty( '--wps-menu-y' );
		menu.style.removeProperty( '--wps-menu-max-height' );
		menu.style.removeProperty( '--wps-menu-min-width' );
		menu.style.removeProperty( '--wps-menu-origin' );
		menu.removeAttribute( 'data-wps-menu-placement' );
		menu.__wpsMenuParent = null;
		menu.__wpsMenuNext = null;
		if ( activeMenu === menu ) {
			activeMenu = null;
		}
	}

	function closeMenu( menu, returnFocus ) {
		if ( ! menu ) {
			return;
		}
		var trigger = menu.querySelector( 'summary' );
		menu.removeAttribute( 'open' );
		restoreMenu( menu );
		if ( returnFocus && trigger ) {
			trigger.focus();
		}
	}

	function menuViewport() {
		var vv = window.visualViewport;
		return {
			width: vv ? vv.width : document.documentElement.clientWidth || window.innerWidth,
			height: vv ? vv.height : document.documentElement.clientHeight || window.innerHeight,
			left: vv ? vv.offsetLeft : 0,
			top: vv ? vv.offsetTop : 0
		};
	}

	function positionMenu( menu ) {
		if ( ! menu || ! menu.classList.contains( 'is-portalled' ) ) {
			return;
		}
		var trigger = menu.querySelector( 'summary' );
		var pop     = menu.querySelector( '.wps-menu-pop' );
		if ( ! trigger || ! pop ) {
			return;
		}
		var rect     = trigger.getBoundingClientRect();
		var view     = menuViewport();
		var margin   = 8;
		var gap      = 8;
		var minWidth = menu.classList.contains( 'wps-sortmenu' ) ? 220 : 240;
		var width    = Math.min( Math.max( pop.offsetWidth, minWidth ), Math.max( 160, view.width - margin * 2 ) );
		var natural  = pop.scrollHeight || pop.offsetHeight;
		var below    = view.top + view.height - margin - rect.bottom - gap;
		var above    = rect.top - view.top - margin - gap;
		var useAbove = natural > below && above > below;
		var available = Math.max( 96, useAbove ? above : below );
		var height    = Math.min( natural, available );
		var left      = menu.classList.contains( 'wps-srcmenu' ) ? rect.left : rect.right - width;
		left = Math.max( view.left + margin, Math.min( left, view.left + view.width - width - margin ) );
		var top = useAbove ? rect.top - gap - height : rect.bottom + gap;
		top = Math.max( view.top + margin, Math.min( top, view.top + view.height - height - margin ) );

		menu.classList.toggle( 'is-above', useAbove );
		menu.setAttribute( 'data-wps-menu-placement', useAbove ? 'top' : 'bottom' );
		menu.style.setProperty( '--wps-menu-x', Math.round( left ) + 'px' );
		menu.style.setProperty( '--wps-menu-y', Math.round( top ) + 'px' );
		menu.style.setProperty( '--wps-menu-max-height', Math.floor( height ) + 'px' );
		menu.style.setProperty( '--wps-menu-min-width', Math.floor( width ) + 'px' );
		menu.style.setProperty( '--wps-menu-origin', useAbove ? 'bottom right' : 'top right' );
	}

	function scheduleMenuPosition() {
		if ( ! activeMenu || menuPositionFrame ) {
			return;
		}
		var request = window.requestAnimationFrame || function (fn) { return window.setTimeout( fn, 16 ); };
		menuPositionFrame = request(
			function () {
				menuPositionFrame = 0;
				if ( activeMenu && activeMenu.isConnected && activeMenu.hasAttribute( 'open' ) ) {
					positionMenu( activeMenu );
				}
			}
		);
	}

	function openMenu( menu ) {
		if ( activeMenu && activeMenu !== menu ) {
			closeMenu( activeMenu, false );
		}
		var pop = menu.querySelector( '.wps-menu-pop' );
		if ( ! pop ) {
			return;
		}
		menu.__wpsMenuParent = menu.parentNode;
		menu.__wpsMenuNext = menu.nextSibling;
		activeMenu = menu;
		menuPortalLayer.appendChild( menu );
		menu.classList.add( 'is-portalled' );
		positionMenu( menu );
	}

	document.addEventListener(
		'toggle',
		function (e) {
			var menu = e.target;
			if ( ! menu || ! menu.matches || ! menu.matches( '.wps-menu' ) ) {
				return;
			}
			if ( menu.hasAttribute( 'open' ) ) {
				openMenu( menu );
			} else if ( activeMenu === menu ) {
				restoreMenu( menu );
			}
		},
		true
	);

	window.addEventListener( 'resize', scheduleMenuPosition, { passive: true } );
	window.addEventListener( 'scroll', scheduleMenuPosition, { passive: true, capture: true } );
	if ( window.visualViewport ) {
		window.visualViewport.addEventListener( 'resize', scheduleMenuPosition, { passive: true } );
		window.visualViewport.addEventListener( 'scroll', scheduleMenuPosition, { passive: true } );
	}

	/* A click on a portalled summary is still an inside click for its menu. */
	document.addEventListener(
		'click',
		function (e) {
			var menu = activeMenu;
			if ( menu && menu.classList.contains( 'is-portalled' ) ) {
				var trigger = menu.querySelector( 'summary' );
				if ( trigger && trigger.contains( e.target ) ) {
					return;
				}
			}
		},
		true
	);

	/* Close overflow menus with Escape and return focus to the trigger ---- */
	document.addEventListener(
		'keydown',
		function (e) {
			if ('Escape' !== e.key) {
				return;
			}
			$( '.wps-menu[open]' ).forEach(
				function (m) {
					closeMenu( m, true );
				}
			);
		}
	);

	/* Close overflow menus on outside click ------------------------------ */
	document.addEventListener(
		'click',
		function (e) {
			$( '.wps-menu[open]' ).forEach(
				function (m) {
					var pop = m.querySelector( '.wps-menu-pop' );
					var trigger = m.querySelector( 'summary' );
					if ( ! m.contains( e.target ) && ( ! pop || ! pop.contains( e.target ) ) && ( ! trigger || ! trigger.contains( e.target ) ) ) {
						closeMenu( m, false );
					}
				}
			);
		}
	);
})();
