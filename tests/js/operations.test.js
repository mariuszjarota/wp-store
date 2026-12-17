'use strict';
/**
 * Operation overlay (assets/operations.js) and its integration in assets/admin.js,
 * run in jsdom. fetch() is replaced by a scripted queue of backend replies.
 */
const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { JSDOM } = require( 'jsdom' );

const assets = path.join( __dirname, '..', '..', 'assets' );
const opsScript = fs.readFileSync( path.join( assets, 'operations.js' ), 'utf8' );
const adminScript = fs.readFileSync( path.join( assets, 'admin.js' ), 'utf8' );

const PAGE = `
<div id="wpwrap">
  <a id="outside" href="#x">Outside link</a>
  <div class="wrap wp-store wps" id="wps-root">
    <main class="wps-main">
      <div class="wps-toasts" role="status" aria-live="polite"></div>
      <button type="button" id="start" class="wps-btn">Start</button>
      <button type="button" class="wps-update-all wps-btn">Aktualizuj wszystko</button>
      <div class="wps-update-row"><div class="wps-list-body"><strong>Alpha</strong></div><button type="button" class="wps-btn wps-btn--update" data-wps-action="update" data-type="plugin" data-file="alpha/alpha.php">Aktualizuj</button></div>
      <div class="wps-update-row"><div class="wps-list-body"><strong>Beta</strong></div><button type="button" class="wps-btn wps-btn--update" data-wps-action="update" data-type="plugin" data-file="beta/beta.php">Aktualizuj</button></div>
      <form class="wps-install-form"><input name="slug" value="gamma"><button type="submit" class="wps-btn">Instaluj</button><p class="wps-form-error" hidden></p></form>
    </main>
  </div>
</div>`;

const STRINGS = {
	failed: 'Operacja nie powiodła się.',
	opClose: 'Zamknij',
	opCancel: 'Anuluj',
	opStep: 'Krok %1$s z %2$s',
	opBusy: 'Inna operacja jest w toku.',
	opInstall: 'Instalacja',
	opInstalling: 'Instalowanie…',
	opUpdate: 'Aktualizacja: %s',
	opUpdating: 'Aktualizowanie…',
	opUpdateAll: 'Aktualizowanie wszystkich',
	installed: 'Zainstalowano',
	updated: 'Zaktualizowano',
	bulkResult: 'Zaktualizowano: %1$s, błędy: %2$s'
};

/**
 * Fresh DOM with operations.js loaded.
 *
 * @param {boolean} withAdmin Also boot admin.js.
 * @param {Array<Function|object>} replies Scripted backend replies.
 * @return {object} Context.
 */
function boot( withAdmin = false, replies = [] ) {
	const dom = new JSDOM( '<!doctype html><body>' + PAGE + '</body>', { runScripts: 'outside-only', url: 'https://example.test/wp-admin/admin.php' } );
	const { window } = dom;
	const calls = [];
	window.WPStoreAdmin = { ajaxUrl: '/admin-ajax.php', nonce: 'n', native: '/update-core.php', i18n: STRINGS };
	window.fetch = ( url, init ) => {
		calls.push( init.body.get( 'action' ) );
		const next = replies.shift();
		if ( ! next ) {
			throw new Error( 'Unexpected request' );
		}
		const reply = 'function' === typeof next ? next() : next;
		if ( reply && reply.__reject ) {
			return Promise.reject( new Error( reply.__reject ) );
		}
		return Promise.resolve( { status: 200, json: () => Promise.resolve( reply ) } );
	};
	const realSetTimeout = window.setTimeout.bind( window );
	window.setTimeout = ( fn ) => realSetTimeout( fn, 0 );
	window.eval( opsScript );
	if ( withAdmin ) {
		window.eval( adminScript.split( 'window.location.reload()' ).join( '(window.__reloaded = true)' ) );
	}
	const doc = window.document;
	return {
		window,
		doc,
		calls,
		ops: window.WPStoreOperations.create( { doc, strings: STRINGS } ),
		overlay: () => doc.querySelector( '.wps-op' ),
		wrap: () => doc.getElementById( 'wpwrap' )
	};
}

const settle = ( ms = 40 ) => new Promise( ( resolve ) => setTimeout( resolve, ms ) );
const ok = ( data ) => ( { success: true, data } );

test( 'acquire shows a labelled modal dialog and makes the page inert', () => {
	const ctx = boot();
	const op = ctx.ops.acquire( { title: 'Aktualizacja', status: 'Start', trigger: ctx.doc.getElementById( 'start' ) } );
	assert.ok( op );
	const dialog = ctx.doc.querySelector( '.wps-op-dialog' );
	assert.equal( dialog.getAttribute( 'role' ), 'dialog' );
	assert.equal( dialog.getAttribute( 'aria-modal' ), 'true' );
	assert.equal( ctx.doc.getElementById( dialog.getAttribute( 'aria-labelledby' ) ).textContent, 'Aktualizacja' );
	assert.equal( ctx.doc.querySelector( '.wps-op-status' ).getAttribute( 'role' ), 'status' );
	assert.equal( ctx.wrap().hasAttribute( 'inert' ), true );
	assert.equal( ctx.doc.activeElement, dialog, 'focus moves into the dialog' );
	assert.equal( ctx.overlay().parentNode, ctx.doc.body, 'the overlay lives outside the WordPress wrapper' );
	op.release();
});

test( 'release removes the overlay, the lock and restores focus; it is idempotent', () => {
	const ctx = boot();
	const start = ctx.doc.getElementById( 'start' );
	start.focus();
	const op = ctx.ops.acquire( { title: 'X', trigger: start } );
	op.release();
	op.release();
	assert.equal( ctx.overlay(), null );
	assert.equal( ctx.wrap().hasAttribute( 'inert' ), false );
	assert.equal( ctx.doc.body.classList.contains( 'wps-op-open' ), false );
	assert.equal( ctx.doc.activeElement, start );
	assert.equal( ctx.ops.active(), null );
});

test( 'a second operation cannot start while one is running, and can after release', () => {
	const ctx = boot();
	const first = ctx.ops.acquire( { title: 'A' } );
	assert.equal( ctx.ops.acquire( { title: 'B' } ), null );
	assert.equal( ctx.doc.querySelectorAll( '.wps-op' ).length, 1 );
	first.release();
	const third = ctx.ops.acquire( { title: 'C' } );
	assert.ok( third );
	third.release();
});

test( 'determinate progress needs a real total; otherwise it stays indeterminate', () => {
	const ctx = boot();
	const op = ctx.ops.acquire( { title: 'P' } );
	const track = ctx.doc.querySelector( '.wps-op-track' );
	assert.equal( track.classList.contains( 'is-indeterminate' ), true );
	assert.equal( track.hasAttribute( 'aria-valuenow' ), false, 'no value is announced without a measurement' );

	op.update( { status: 'Krok', current: 1, total: 4 } );
	assert.equal( track.classList.contains( 'is-indeterminate' ), false );
	assert.equal( track.getAttribute( 'aria-valuenow' ), '1' );
	assert.equal( track.getAttribute( 'aria-valuemax' ), '4' );
	assert.equal( track.getAttribute( 'aria-valuetext' ), 'Krok 1 z 4' );
	assert.equal( ctx.doc.querySelector( '.wps-op-bar' ).style.width, '25%' );
	assert.equal( ctx.doc.querySelector( '.wps-op-status' ).textContent, 'Krok' );

	op.update( { current: 9, total: 4 } );
	assert.equal( track.getAttribute( 'aria-valuenow' ), '4', 'never exceeds the total' );

	op.update( { status: 'Czekam', current: 2, total: 0 } );
	assert.equal( track.classList.contains( 'is-indeterminate' ), true, 'a zero total is not measurable' );
	assert.equal( ctx.doc.querySelector( '.wps-op-bar' ).style.width, '' );
	op.update( { current: NaN, total: 3 } );
	assert.equal( track.classList.contains( 'is-indeterminate' ), true );
	op.release();
});

test( 'update after release is ignored', () => {
	const ctx = boot();
	const op = ctx.ops.acquire( { title: 'P' } );
	op.release();
	assert.doesNotThrow( () => op.update( { status: 'late', current: 1, total: 2 } ) );
	assert.equal( ctx.overlay(), null );
});

test( 'untrusted text is rendered as text, never markup', () => {
	const ctx = boot();
	const op = ctx.ops.acquire( { title: '<img src=x onerror=alert(1)>', status: '<b>s</b>' } );
	assert.equal( ctx.doc.querySelector( '.wps-op img' ), null );
	assert.equal( ctx.doc.querySelector( '.wps-op b' ), null );
	op.fail( '<script>boom</script>' );
	assert.equal( ctx.doc.querySelector( '.wps-op script' ), null );
	op.release();
});

test( 'keyboard: Tab is trapped inside the dialog', () => {
	const ctx = boot();
	const op = ctx.ops.acquire( { title: 'T', cancel: () => {} } );
	const cancel = ctx.doc.querySelector( '.wps-op-cancel' );
	cancel.focus();
	const event = new ctx.window.KeyboardEvent( 'keydown', { key: 'Tab', bubbles: true, cancelable: true } );
	ctx.doc.dispatchEvent( event );
	assert.equal( event.defaultPrevented, true, 'Tab on the only control wraps instead of leaving the dialog' );
	assert.equal( ctx.doc.activeElement, cancel );
	op.release();
});

test( 'clicks that reach the page underneath are stopped (engines without inert)', () => {
	const ctx = boot();
	let clicked = false;
	ctx.doc.getElementById( 'outside' ).addEventListener( 'click', () => {
		clicked = true;
	} );
	const op = ctx.ops.acquire( { title: 'T' } );
	ctx.doc.getElementById( 'outside' ).dispatchEvent( new ctx.window.MouseEvent( 'click', { bubbles: true, cancelable: true } ) );
	assert.equal( clicked, false );
	op.release();
	ctx.doc.getElementById( 'outside' ).dispatchEvent( new ctx.window.MouseEvent( 'click', { bubbles: true, cancelable: true } ) );
	assert.equal( clicked, true, 'the page works again after release' );
});

test( 'failure shows an alert with a way out; Escape and Close both release', () => {
	const ctx = boot();
	const start = ctx.doc.getElementById( 'start' );
	let op = ctx.ops.acquire( { title: 'F', trigger: start } );
	op.fail( 'Błąd HTTP 502', { label: 'Aktualizacje WordPressa', href: '/wp-admin/update-core.php' } );
	assert.equal( op.isFailed(), true );
	const error = ctx.doc.querySelector( '.wps-op-error' );
	assert.equal( error.getAttribute( 'role' ), 'alert' );
	assert.equal( error.textContent, 'Błąd HTTP 502' );
	assert.equal( ctx.doc.querySelector( '.wps-op-recovery' ).getAttribute( 'href' ), '/wp-admin/update-core.php' );
	assert.equal( ctx.doc.activeElement, ctx.doc.querySelector( '.wps-op-close' ) );
	ctx.doc.dispatchEvent( new ctx.window.KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true, cancelable: true } ) );
	assert.equal( ctx.overlay(), null );
	assert.equal( ctx.wrap().hasAttribute( 'inert' ), false );

	op = ctx.ops.acquire( { title: 'F2' } );
	op.fail( 'again' );
	ctx.doc.querySelector( '.wps-op-close' ).click();
	assert.equal( ctx.overlay(), null );
	assert.equal( ctx.ops.active(), null );
});

test( 'Escape does not dismiss a running (not failed) operation', () => {
	const ctx = boot();
	const op = ctx.ops.acquire( { title: 'R' } );
	ctx.doc.dispatchEvent( new ctx.window.KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true, cancelable: true } ) );
	assert.ok( ctx.overlay() );
	op.release();
});

test( 'cancel calls the callback once, flags the operation and releases the lock', () => {
	const ctx = boot();
	let calls = 0;
	const op = ctx.ops.acquire( { title: 'C', cancel: () => {
		calls += 1;
	} } );
	ctx.doc.querySelector( '.wps-op-cancel' ).click();
	assert.equal( calls, 1 );
	assert.equal( op.isCancelled(), true );
	assert.equal( ctx.overlay(), null );
	assert.equal( ctx.wrap().hasAttribute( 'inert' ), false );
});

test( 'a throwing cancel callback still releases the lock', () => {
	const ctx = boot();
	ctx.ops.acquire( { title: 'C', cancel: () => {
		throw new Error( 'boom' );
	} } );
	ctx.window.addEventListener( 'error', ( e ) => e.preventDefault() );
	ctx.doc.querySelector( '.wps-op-cancel' ).click();
	assert.equal( ctx.ops.active(), null );
	assert.equal( ctx.wrap().hasAttribute( 'inert' ), false );
});

test( 'leaving the page (pagehide) releases the lock', () => {
	const ctx = boot();
	ctx.ops.acquire( { title: 'N' } );
	ctx.window.dispatchEvent( new ctx.window.Event( 'pagehide' ) );
	assert.equal( ctx.overlay(), null );
	assert.equal( ctx.wrap().hasAttribute( 'inert' ), false );
});

test( 'nodes that were already inert are left inert after release', () => {
	const ctx = boot();
	ctx.wrap().setAttribute( 'inert', '' );
	const op = ctx.ops.acquire( { title: 'N' } );
	op.release();
	assert.equal( ctx.wrap().hasAttribute( 'inert' ), true );
});

test( 'single update: overlay while running, released on success, button locked', async () => {
	let resolveReply;
	const ctx = boot( true, [
		() => new Promise( ( resolve ) => {
			resolveReply = resolve;
		} ),
		ok( { html: '' } )
	] );
	// First reply is a promise: wrap in fetch-compatible object.
	ctx.window.fetch = ( url, init ) => {
		ctx.calls.push( init.body.get( 'action' ) );
		if ( 'wp_store_update' === init.body.get( 'action' ) ) {
			return new Promise( ( resolve ) => {
				resolveReply = () => resolve( { status: 200, json: () => Promise.resolve( ok( {} ) ) } );
			} );
		}
		return Promise.resolve( { status: 200, json: () => Promise.resolve( { success: false, data: { message: 'x' } } ) } );
	};
	const btn = ctx.doc.querySelector( '[data-file="alpha/alpha.php"]' );
	btn.click();
	assert.ok( ctx.overlay(), 'overlay is shown while the request runs' );
	assert.match( ctx.doc.querySelector( '.wps-op-title' ).textContent, /Aktualizacja: Alpha/ );
	assert.equal( btn.disabled, true );
	// A second update cannot start while the first runs.
	const beta = ctx.doc.querySelector( '[data-file="beta/beta.php"]' );
	beta.click();
	assert.deepEqual( ctx.calls.filter( ( a ) => 'wp_store_update' === a ), [ 'wp_store_update' ], 'no duplicate request' );
	resolveReply();
	await settle();
	assert.equal( ctx.overlay(), null, 'success releases the lock' );
	assert.equal( ctx.wrap().hasAttribute( 'inert' ), false );
} );

test( 'single update failure keeps the error readable and the page recoverable', async () => {
	const ctx = boot( true, [ { success: false, data: { message: 'Pakiet jest uszkodzony' } } ] );
	const btn = ctx.doc.querySelector( '[data-file="alpha/alpha.php"]' );
	btn.click();
	await settle();
	assert.equal( ctx.doc.querySelector( '.wps-op-error' ).textContent, 'Pakiet jest uszkodzony' );
	assert.equal( btn.disabled, false, 'the control is usable again' );
	ctx.doc.querySelector( '.wps-op-close' ).click();
	assert.equal( ctx.overlay(), null );
	assert.equal( ctx.wrap().hasAttribute( 'inert' ), false );
} );

test( 'a rejected request (network) cannot leave the interface blocked', async () => {
	const ctx = boot( true, [ { __reject: 'offline' } ] );
	ctx.doc.querySelector( '[data-file="alpha/alpha.php"]' ).click();
	await settle();
	assert.match( ctx.doc.querySelector( '.wps-op-error' ).textContent, /Operacja nie powiodła się/ );
	ctx.doc.querySelector( '.wps-op-close' ).click();
	assert.equal( ctx.ops.active(), null );
	assert.equal( ctx.wrap().hasAttribute( 'inert' ), false );
} );

test( 'update all reports real completed/total counts and releases afterwards', async () => {
	const seen = [];
	const ctx = boot( true, [
		ok( {} ),
		ok( {} ),
		{ success: false, data: { message: 'x' } }
	] );
	const all = ctx.doc.querySelector( 'button.wps-update-all' );
	const observer = new ctx.window.MutationObserver( () => {
		const track = ctx.doc.querySelector( '.wps-op-track' );
		if ( track ) {
			seen.push( track.getAttribute( 'aria-valuenow' ) + '/' + track.getAttribute( 'aria-valuemax' ) );
		}
	} );
	observer.observe( ctx.doc.body, { attributes: true, subtree: true, childList: true } );
	all.click();
	assert.ok( ctx.overlay() );
	assert.equal( all.disabled, true, 'update-all cannot be started twice' );
	await settle( 80 );
	assert.ok( seen.includes( '1/2' ), 'one of two done: ' + JSON.stringify( seen ) );
	assert.ok( seen.includes( '2/2' ) );
	assert.equal( ctx.overlay(), null, 'the lock is released when the batch ends' );
	assert.equal( ctx.wrap().hasAttribute( 'inert' ), false );
	assert.deepEqual( ctx.calls.slice( 0, 2 ), [ 'wp_store_update', 'wp_store_update' ], 'updates run sequentially' );
} );

test( 'install: overlay during the request, error releases controls and shows recovery', async () => {
	const ctx = boot( true, [ { success: false, data: { message: 'Brak uprawnień' } } ] );
	const form = ctx.doc.querySelector( '.wps-install-form' );
	const submit = form.querySelector( 'button[type=submit]' );
	form.dispatchEvent( new ctx.window.Event( 'submit', { bubbles: true, cancelable: true } ) );
	assert.ok( ctx.overlay() );
	assert.equal( submit.disabled, true );
	await settle();
	assert.equal( ctx.doc.querySelector( '.wps-op-error' ).textContent, 'Brak uprawnień' );
	assert.equal( submit.disabled, false );
	assert.equal( form.querySelector( '.wps-form-error' ).textContent, 'Brak uprawnień' );
	ctx.doc.querySelector( '.wps-op-close' ).click();
	assert.equal( ctx.wrap().hasAttribute( 'inert' ), false );
} );

test( 'install success keeps the overlay until the page reloads', async () => {
	const ctx = boot( true, [ ok( {} ) ] );
	const form = ctx.doc.querySelector( '.wps-install-form' );
	form.dispatchEvent( new ctx.window.Event( 'submit', { bubbles: true, cancelable: true } ) );
	await settle();
	assert.equal( ctx.window.__reloaded, true );
	assert.ok( ctx.overlay(), 'no flash of an interactive page before the reload' );
	assert.equal( ctx.doc.querySelector( '.wps-op-status' ).textContent, 'Zainstalowano' );
} );

test( 'without operations.js the actions still work with their busy states', async () => {
	const dom = new JSDOM( '<!doctype html><body>' + PAGE + '</body>', { runScripts: 'outside-only', url: 'https://example.test/wp-admin/admin.php' } );
	const { window } = dom;
	window.WPStoreAdmin = { ajaxUrl: '/a', nonce: 'n', native: '', i18n: STRINGS };
	window.fetch = () => Promise.resolve( { status: 200, json: () => Promise.resolve( { success: false, data: { message: 'nie' } } ) } );
	window.eval( adminScript );
	const btn = window.document.querySelector( '[data-file="alpha/alpha.php"]' );
	btn.click();
	await settle();
	assert.equal( window.document.querySelector( '.wps-op' ), null );
	assert.equal( btn.disabled, false );
} );

test( 'a failed operation can resume, which removes the error and the retry action', () => {
	const { ops, overlay } = boot();
	let clicks = 0;
	const op = ops.acquire( { title: 'T', status: 'S' } );
	op.fail( 'Błąd', { label: 'Ponów', onClick: () => clicks++ } );
	const retry = overlay().querySelector( '.wps-op-recovery' );
	assert.equal( retry.tagName, 'BUTTON' );
	retry.click();
	assert.equal( clicks, 1 );
	op.resume( 'Znowu' );
	assert.equal( op.isFailed(), false );
	assert.equal( overlay().querySelector( '.wps-op-recovery' ), null );
	assert.equal( overlay().querySelector( '.wps-op-error' ).hidden, true );
	assert.equal( overlay().querySelector( '.wps-op-status' ).textContent, 'Znowu' );
	assert.equal( overlay().querySelector( '.wps-op-close' ).hidden, true );
} );

test( 'failing again while failed only replaces the message', () => {
	const { ops, overlay } = boot();
	const op = ops.acquire( { title: 'T' } );
	op.fail( 'Pierwszy', { label: 'Ponów', onClick: () => {} } );
	op.fail( 'Drugi' );
	assert.equal( overlay().querySelector( '.wps-op-error' ).textContent, 'Drugi' );
	assert.equal( overlay().querySelectorAll( '.wps-op-recovery' ).length, 1 );
} );

test( 'onRelease runs once, and a throwing callback still releases the lock', () => {
	const { ops, overlay, wrap } = boot();
	let runs = 0;
	const op = ops.acquire( { title: 'T', onRelease: () => { runs++; throw new Error( 'boom' ); } } );
	op.release();
	op.release();
	assert.equal( runs, 1 );
	assert.equal( overlay(), null );
	assert.equal( wrap().hasAttribute( 'inert' ), false );
	assert.ok( ops.acquire( { title: 'Again' } ), 'the lock is free again' );
} );

test( 'resume without a failure does nothing', () => {
	const { ops, overlay } = boot();
	const op = ops.acquire( { title: 'T', status: 'Praca' } );
	op.resume( 'Inne' );
	assert.equal( overlay().querySelector( '.wps-op-status' ).textContent, 'Praca' );
} );
