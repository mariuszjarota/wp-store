/**
 * WP-Store app-store interactions.
 *
 * @package WP_Store
 */

document.addEventListener(
	'DOMContentLoaded',
	function () {
		'use strict';

		function setButtonLabel(button, label) {
			if (button.tagName === 'INPUT') {
				button.value = label;
			} else {
				button.textContent = label;
			}
		}

		var syncOverlay = document.querySelector( '.wp-store-sync-overlay' );
		if (syncOverlay) {
			var syncError   = syncOverlay.querySelector( '.wp-store-sync-error' );
			var retryButton = syncOverlay.querySelector( '.wp-store-sync-retry' );
			var syncCatalog = function () {
				retryButton.hidden = true;
				syncError.hidden   = true;
				syncOverlay.setAttribute( 'aria-busy', 'true' );
				var payload = new FormData();
				payload.set( 'action', 'wp_store_sync_catalog' );
				payload.set( 'nonce', WPStoreAdmin.nonce );
				fetch( WPStoreAdmin.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: payload } )
				.then(
					function (response) {
						return response.json().then(
							function (data) {
								if ( ! response.ok || ! data.success) {
										throw new Error( data && data.data && data.data.message ? data.data.message : 'Nie udało się pobrać katalogu.' );
								}
								return data;
							}
						);
					}
				)
				.then(
					function () {
						window.location.reload(); }
				)
				.catch(
					function (failure) {
						syncOverlay.setAttribute( 'aria-busy', 'false' );
						syncError.textContent = failure.message || 'Nie udało się pobrać katalogu.';
						syncError.hidden      = false;
						retryButton.hidden    = false;
					}
				);
			};
			retryButton.addEventListener( 'click', syncCatalog );
			syncCatalog();
		}

		document.querySelectorAll( '.wp-store form:not(.wp-store-install-form)' ).forEach(
			function (form) {
				form.addEventListener(
					'submit',
					function () {
						form.classList.add( 'is-processing' );
						var button = form.querySelector( '[type=submit]' );
						if ( ! button || button.disabled) {
							return;
						}
						button.disabled = true;
						button.setAttribute( 'aria-busy', 'true' );
						setButtonLabel( button, 'Przetwarzanie…' );
					}
				);
			}
		);

		document.querySelectorAll( '.wp-store-install-form' ).forEach(
			function (form) {
				form.addEventListener(
					'submit',
					function (event) {
						event.preventDefault();
						var button   = form.querySelector( '[type=submit]' );
						var progress = form.querySelector( '.wp-store-install-progress' );
						var error    = form.querySelector( '.wp-store-install-error' );
						if ( ! button || form.classList.contains( 'is-processing' )) {
							return;
						}
						form.classList.add( 'is-processing' );
						button.disabled = true;
						button.setAttribute( 'aria-busy', 'true' );
						setButtonLabel( button, WPStoreAdmin.i18n.installing );
						if (progress) {
							progress.hidden = false;
						}
						if (error) {
							error.hidden      = true;
							error.textContent = '';
						}
						var payload = new FormData( form );
						payload.set( 'action', 'wp_store_install' );
						fetch( WPStoreAdmin.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: payload } )
						.then(
							function (response) {
								return response.json().then(
									function (data) {
										if ( ! response.ok || ! data.success) {
											throw new Error( data && data.data && data.data.message ? data.data.message : WPStoreAdmin.i18n.failed );
										}
										return data;
									}
								);
							}
						)
						.then(
							function () {
								form.classList.remove( 'is-processing' );
								form.classList.add( 'is-complete' );
								if (progress) {
									progress.hidden = true;
								}
								setButtonLabel( button, WPStoreAdmin.i18n.installed );
								button.disabled = true;
								button.removeAttribute( 'aria-busy' );
								var card = form.closest( '.wp-store-card' );
								if (card && ! card.querySelector( '.wp-store-installed' )) {
									var state         = document.createElement( 'p' );
									state.className   = 'wp-store-installed';
									state.textContent = '✓ ' + WPStoreAdmin.i18n.installed;
									card.insertBefore( state, form );
								}
							}
						)
						.catch(
							function (failure) {
								form.classList.remove( 'is-processing' );
								button.disabled = false;
								button.removeAttribute( 'aria-busy' );
								setButtonLabel( button, 'Zainstaluj ponownie' );
								if (progress) {
									progress.hidden = true;
								}
								if (error) {
									error.textContent = failure.message || WPStoreAdmin.i18n.failed;
									error.hidden      = false;
								}
							}
						);
					}
				);
			}
		);

		document.querySelectorAll( '.wp-store-pin-form select' ).forEach(
			function (select) {
				select.addEventListener(
					'change',
					function () {
						var option = select.options[select.selectedIndex];
						var form   = select.closest( 'form' );
						var repo   = form ? form.querySelector( 'input[name=repo]' ) : null;
						if (repo && option) {
							repo.value = option.getAttribute( 'data-repo' ) || repo.value;
						}
					}
				);
			}
		);

		var checkButton = document.querySelector( '.wp-store-check-updates' );
		if (checkButton) {
			checkButton.addEventListener(
				'click',
				function () {
					var status           = document.querySelector( '.wp-store-update-status' );
					checkButton.disabled = true;
					checkButton.setAttribute( 'aria-busy', 'true' );
					checkButton.textContent = WPStoreAdmin.i18n.checking;
					if (status) {
						status.textContent = WPStoreAdmin.i18n.checking;
					}
					var payload = new FormData();
					payload.set( 'action', 'wp_store_check_updates' );
					payload.set( 'nonce', WPStoreAdmin.nonce );
					fetch( WPStoreAdmin.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: payload } )
					.then(
						function (response) {
							return response.json().then(
								function (data) {
									if ( ! response.ok || ! data.success) {
										throw new Error( data && data.data && data.data.message ? data.data.message : 'Nie udało się sprawdzić aktualizacji.' );
									}
									return data.data;
								}
							);
						}
					)
					.then(
						function (data) {
							if (status) {
								status.textContent = data.message + ' Wtyczki: ' + data.plugins + ', motywy: ' + data.themes + '.';
							}
							window.setTimeout(
								function () {
									window.location.reload(); },
								900
							);
						}
					)
					.catch(
						function (failure) {
							if (status) {
								status.textContent = failure.message;
							}
							checkButton.disabled = false;
							checkButton.removeAttribute( 'aria-busy' );
							checkButton.textContent = 'Sprawdź ponownie';
						}
					);
				}
			);
		}
	}
);
