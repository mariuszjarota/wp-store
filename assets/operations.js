/**
 * WP Store operation feedback: one accessible overlay for critical operations.
 *
 * An operation is acquired, updated, and then released (success), failed, or
 * cancelled. Only one exclusive operation can run at a time. Release is
 * idempotent, so every code path can call it safely.
 *
 * Progress is determinate only when the caller passes a real numerator and
 * denominator; it is never derived from elapsed time.
 *
 * @package WP_Store
 */

(function (global) {
	'use strict';

	var FOCUSABLE = 'a[href],button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])';

	/**
	 * Create an operation controller bound to a document.
	 *
	 * @param {Object} options Options: doc (Document), strings (i18n map).
	 * @return {Object} Controller with acquire(), active() and teardown().
	 */
	function create(options) {
		options     = options || {};
		var doc     = options.doc || global.document;
		var strings = options.strings || {};
		var current = null;
		var counter = 0;

		function text(key, fallback) {
			return strings[key] || fallback;
		}

		function el(tag, className, content) {
			var node = doc.createElement( tag );
			if (className) {
				node.className = className;
			}
			if (undefined !== content) {
				node.textContent = content;
			}
			return node;
		}

		function format(template, values) {
			var i = 0;
			return String( template ).replace(
				/%(?:\d\$)?[sd]/g,
				function () {
					return String( values[i++] );
				}
			);
		}

		function isDeterminate(progress) {
			return progress
				&& isFinite( progress.total ) && progress.total > 0
				&& isFinite( progress.current ) && progress.current >= 0;
		}

		/**
		 * Acquire the exclusive operation lock and show the overlay.
		 *
		 * @param {Object} spec title, status, trigger (focus is restored here), cancel and onRelease (optional callbacks).
		 * @return {Object|null} Handle, or null when another operation holds the lock.
		 */
		function acquire(spec) {
			if (current) {
				return null;
			}
			spec     = spec || {};
			counter += 1;
			var id   = 'wps-op-' + counter;

			var trigger   = spec.trigger || doc.activeElement;
			var overlay   = el( 'div', 'wps wps-op' );
			var dialog    = el( 'div', 'wps-op-dialog' );
			var title     = el( 'h2', 'wps-op-title', spec.title || text( 'opWorking', 'Trwa operacja' ) );
			var status    = el( 'p', 'wps-op-status', spec.status || '' );
			var track     = el( 'div', 'wps-op-track' );
			var bar       = el( 'span', 'wps-op-bar' );
			var errorBox  = el( 'p', 'wps-op-error' );
			var actions   = el( 'div', 'wps-op-actions' );
			var closeBtn  = el( 'button', 'wps-btn wps-btn--soft wps-op-close', text( 'opClose', 'Zamknij' ) );
			var cancelBtn = null;
			var cancelled = false;
			var released  = false;
			var failed    = false;
			var recovery  = null;
			var inerted   = [];

			overlay.id = id;
			title.id   = id + '-title';
			status.id  = id + '-status';
			dialog.setAttribute( 'role', 'dialog' );
			dialog.setAttribute( 'aria-modal', 'true' );
			dialog.setAttribute( 'aria-labelledby', title.id );
			dialog.setAttribute( 'aria-describedby', status.id );
			dialog.setAttribute( 'tabindex', '-1' );
			status.setAttribute( 'role', 'status' );
			status.setAttribute( 'aria-live', 'polite' );
			status.setAttribute( 'aria-atomic', 'true' );
			track.setAttribute( 'role', 'progressbar' );
			track.setAttribute( 'aria-valuemin', '0' );
			track.setAttribute( 'aria-labelledby', title.id );
			track.classList.add( 'is-indeterminate' );
			track.appendChild( bar );
			errorBox.setAttribute( 'role', 'alert' );
			errorBox.hidden = true;
			closeBtn.type   = 'button';
			closeBtn.hidden = true;
			actions.appendChild( closeBtn );

			if ('function' === typeof spec.cancel) {
				cancelBtn      = el( 'button', 'wps-btn wps-btn--soft wps-op-cancel', text( 'opCancel', 'Anuluj' ) );
				cancelBtn.type = 'button';
				actions.insertBefore( cancelBtn, closeBtn );
			}

			dialog.appendChild( title );
			dialog.appendChild( status );
			dialog.appendChild( track );
			dialog.appendChild( errorBox );
			dialog.appendChild( actions );
			overlay.appendChild( dialog );

			// Everything already on the page becomes inert; the overlay is added afterwards.
			Array.prototype.slice.call( doc.body.children ).forEach(
				function (node) {
					if ('SCRIPT' === node.tagName || 'STYLE' === node.tagName || node.hasAttribute( 'inert' )) {
						return;
					}
					node.setAttribute( 'inert', '' );
					inerted.push( node );
				}
			);
			doc.body.appendChild( overlay );
			doc.body.classList.add( 'wps-op-open' );

			function onKeydown(e) {
				if ('Escape' === e.key && failed) {
					e.preventDefault();
					handle.release();
					return;
				}
				if ('Tab' !== e.key) {
					return;
				}
				var items = Array.prototype.slice.call( dialog.querySelectorAll( FOCUSABLE ) ).filter(
					function (node) {
						return ! node.hidden;
					}
				);
				if ( ! items.length) {
					e.preventDefault();
					dialog.focus();
					return;
				}
				var first = items[0];
				var last  = items[items.length - 1];
				if (e.shiftKey && (doc.activeElement === first || doc.activeElement === dialog)) {
					e.preventDefault();
					last.focus();
				} else if ( ! e.shiftKey && doc.activeElement === last) {
					e.preventDefault();
					first.focus();
				}
			}

			// Fallback for engines without inert: keep focus and clicks inside the overlay.
			function onOutside(e) {
				if (overlay.contains( e.target )) {
					return;
				}
				e.preventDefault();
				e.stopPropagation();
				if ('focusin' === e.type) {
					dialog.focus();
				}
			}

			function onPageHide() {
				handle.release();
			}

			doc.addEventListener( 'keydown', onKeydown, true );
			doc.addEventListener( 'click', onOutside, true );
			doc.addEventListener( 'focusin', onOutside, true );
			doc.defaultView.addEventListener( 'pagehide', onPageHide );

			closeBtn.addEventListener(
				'click',
				function () {
					handle.release();
				}
			);
			if (cancelBtn) {
				cancelBtn.addEventListener(
					'click',
					function () {
						if (released || failed) {
							return;
						}
						cancelled          = true;
						cancelBtn.disabled = true;
						try {
							spec.cancel();
						} finally {
							handle.release();
						}
					}
				);
			}

			var handle = {
				id: id,
				/**
				 * Update status text and optional progress.
				 *
				 * @param {Object} next status, current, total.
				 * @return {void}
				 */
				update: function (next) {
					if (released || failed || ! next) {
						return;
					}
					if ('string' === typeof next.status && next.status !== status.textContent) {
						status.textContent = next.status;
					}
					if (isDeterminate( next )) {
						var total = Number( next.total );
						var done  = Math.min( Number( next.current ), total );
						track.classList.remove( 'is-indeterminate' );
						track.setAttribute( 'aria-valuemax', String( total ) );
						track.setAttribute( 'aria-valuenow', String( done ) );
						track.setAttribute( 'aria-valuetext', format( text( 'opStep', '%1$s z %2$s' ), [done, total] ) );
						bar.style.width = ((done / total) * 100) + '%';
					} else {
						track.classList.add( 'is-indeterminate' );
						track.removeAttribute( 'aria-valuenow' );
						track.removeAttribute( 'aria-valuemax' );
						track.removeAttribute( 'aria-valuetext' );
						bar.style.width = '';
					}
				},
				/**
				 * Switch to the failure state. The overlay stays until the user closes it,
				 * so the error is read, but the dialog always offers a way out.
				 *
				 * @param {string} message Error text.
				 * @param {Object} recovery Optional { label, href } recovery link.
				 * @return {void}
				 */
				fail: function (message, action) {
					if (released) {
						return;
					}
					errorBox.textContent = message || text( 'opFailed', 'Operacja nie powiodła się.' );
					if (failed) {
						return;
					}
					failed = true;
					overlay.classList.add( 'is-error' );
					track.hidden         = true;
					status.textContent   = '';
					errorBox.hidden      = false;
					if (cancelBtn) {
						cancelBtn.hidden = true;
					}
					if (action && action.label && action.href) {
						recovery      = el( 'a', 'wps-btn wps-btn--update wps-op-recovery', action.label );
						recovery.href = action.href;
					} else if (action && action.label && 'function' === typeof action.onClick) {
						recovery      = el( 'button', 'wps-btn wps-btn--update wps-op-recovery', action.label );
						recovery.type = 'button';
						recovery.addEventListener( 'click', action.onClick );
					}
					if (recovery) {
						actions.insertBefore( recovery, closeBtn );
					}
					closeBtn.hidden = false;
					( recovery && 'BUTTON' === recovery.tagName ? recovery : closeBtn ).focus();
				},
				/**
				 * Leave the failure state, e.g. when the user retries the same operation.
				 *
				 * @param {string} next Status text shown while the operation runs again.
				 * @return {void}
				 */
				resume: function (next) {
					if (released || ! failed) {
						return;
					}
					failed = false;
					overlay.classList.remove( 'is-error' );
					errorBox.hidden = true;
					track.hidden    = false;
					closeBtn.hidden = true;
					if (recovery && recovery.parentNode) {
						recovery.parentNode.removeChild( recovery );
					}
					recovery = null;
					if (cancelBtn) {
						cancelBtn.hidden = false;
					}
					status.textContent = next || '';
					dialog.focus();
				},
				/**
				 * Release the lock. Safe to call more than once.
				 *
				 * @return {void}
				 */
				release: function () {
					if (released) {
						return;
					}
					released = true;
					if ('function' === typeof spec.onRelease) {
						try {
							spec.onRelease();
						} catch (e) {
							// A broken callback must never keep the page locked.
							void e;
						}
					}
					doc.removeEventListener( 'keydown', onKeydown, true );
					doc.removeEventListener( 'click', onOutside, true );
					doc.removeEventListener( 'focusin', onOutside, true );
					doc.defaultView.removeEventListener( 'pagehide', onPageHide );
					inerted.forEach(
						function (node) {
							node.removeAttribute( 'inert' );
						}
					);
					if (overlay.parentNode) {
						overlay.parentNode.removeChild( overlay );
					}
					doc.body.classList.remove( 'wps-op-open' );
					if (current === handle) {
						current = null;
					}
					if (trigger && 'function' === typeof trigger.focus && doc.contains( trigger ) && ! trigger.disabled) {
						trigger.focus();
					}
				},
				isActive: function () {
					return ! released;
				},
				isCancelled: function () {
					return cancelled;
				},
				isFailed: function () {
					return failed;
				}
			};

			current = handle;
			handle.update( { status: spec.status } );
			dialog.focus();
			return handle;
		}

		return {
			acquire: acquire,
			active: function () {
				return current;
			},
			teardown: function () {
				if (current) {
					current.release();
				}
			}
		};
	}

	global.WPStoreOperations = { create: create };
})( window );
