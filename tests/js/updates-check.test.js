'use strict';
/**
 * Manual update-check behaviour of assets/admin.js, run against a jsdom copy of the
 * Updates status panel. fetch() is replaced by a scripted queue of backend replies.
 */
const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { JSDOM } = require( 'jsdom' );

const script = fs.readFileSync( path.join( __dirname, '..', '..', 'assets', 'admin.js' ), 'utf8' );

const PANEL = `
<div class="wrap wp-store wps" id="wps-root">
  <main class="wps-main">
    <div class="wps-toasts" role="status" aria-live="polite"></div>
    <section class="wps-status is-ok">
      <div><h2 id="wps-status-title">Wszystko jest aktualne</h2><p class="wps-status-live" role="status" aria-live="polite" aria-atomic="true"></p></div>
      <button type="button" class="wps-btn wps-btn--update wps-check-updates">Sprawdź teraz</button>
    </section>
  </main>
</div>`;

/**
 * Boot admin.js in a fresh DOM.
 *
 * @param {Array<Function|object>} replies Queue of replies; a function receives the POSTed action.
 * @return {{window: object, calls: string[], button: Element, live: Element}}
 */
function boot( replies ) {
	const dom = new JSDOM( '<!doctype html><body>' + PANEL + '</body>', { runScripts: 'outside-only', url: 'https://example.test/wp-admin/admin.php' } );
	const { window } = dom;
	const calls = [];
	window.WPStoreAdmin = {
		ajaxUrl: '/admin-ajax.php',
		nonce: 'n',
		native: '/update-core.php',
		i18n: {
			failed: 'Operacja nie powiodła się.',
			checking: 'Sprawdzanie…',
			checked: 'Sprawdzanie zakończone.',
			checkProgress: 'Sprawdzono %1$s z %2$s źródeł…'
		}
	};
	// Collapse every backend retry/poll delay so the scripted flow runs instantly.
	const realSetTimeout = window.setTimeout.bind( window );
	window.setTimeout = ( fn ) => realSetTimeout( fn, 0 );
	window.fetch = ( url, init ) => {
		const action = init.body.get( 'action' );
		calls.push( action );
		const next = replies.shift();
		if ( ! next ) {
			throw new Error( 'Unexpected request: ' + action );
		}
		const reply = 'function' === typeof next ? next( action ) : next;
		if ( reply && reply.__reject ) {
			return Promise.reject( new Error( reply.__reject ) );
		}
		if ( reply && reply.__raw !== undefined ) {
			return Promise.resolve( { status: reply.status || 200, json: () => Promise.reject( new Error( 'not json' ) ) } );
		}
		return Promise.resolve( { status: 200, json: () => Promise.resolve( reply ) } );
	};
	window.eval( script.split( 'window.location.reload()' ).join( '(window.__reloaded = true)' ) );
	return {
		window,
		calls,
		button: window.document.querySelector( '.wps-check-updates' ),
		live: window.document.querySelector( '.wps-status-live' )
	};
}

const settle = ( ms = 50 ) => new Promise( ( resolve ) => setTimeout( resolve, ms ) );
const ok = ( data ) => ( { success: true, data } );

test( 'progress shows backend counters and success clears the busy state', async () => {
	const ctx = boot( [
		ok( { job_id: 'j1' } ),
		ok( { job_id: 'j1', checked: 1, total: 4 } ),
		ok( { job_id: 'j1', checked: 3, total: 4 } ),
		ok( { done: true, job_id: 'j1' } )
	] );
	const seen = [];
	new ctx.window.MutationObserver( () => seen.push( ctx.live.textContent ) ).observe( ctx.live, { childList: true, characterData: true, subtree: true } );
	ctx.button.click();
	assert.equal( ctx.button.getAttribute( 'aria-busy' ), 'true' );
	assert.equal( ctx.button.disabled, true, 'a second click cannot start a duplicate check' );
	await settle();
	assert.ok( seen.includes( 'Sprawdzono 1 z 4 źródeł…' ) );
	assert.ok( seen.includes( 'Sprawdzono 3 z 4 źródeł…' ) );
	assert.equal( ctx.live.textContent, 'Sprawdzanie zakończone.' );
	assert.ok( ctx.live.classList.contains( 'is-success' ) );
	assert.equal( ctx.button.disabled, false );
	assert.equal( ctx.button.getAttribute( 'aria-busy' ), 'false' );
	assert.equal( ctx.window.__reloaded, true, 'the screen reloads after a finished check' );
	assert.deepEqual( ctx.calls, [ 'wp_store_check_updates', 'wp_store_check_updates_step', 'wp_store_check_updates_step', 'wp_store_check_updates_step' ] );
} );

test( 'no percentage is invented when the backend reports no total', async () => {
	const ctx = boot( [
		ok( { job_id: 'j1' } ),
		ok( { job_id: 'j1', checked: 0, total: 0 } ),
		ok( { done: true, job_id: 'j1' } )
	] );
	const seen = [];
	new ctx.window.MutationObserver( () => seen.push( ctx.live.textContent ) ).observe( ctx.live, { childList: true, characterData: true, subtree: true } );
	ctx.button.click();
	await settle();
	assert.ok( ! seen.some( ( text ) => /\d+\s*%/.test( text ) || /z 0/.test( text ) ), 'status: ' + JSON.stringify( seen ) );
} );

test( 'a rejected request releases the button and reports the error in the panel', async () => {
	const ctx = boot( [ { __reject: 'offline' }, { __reject: 'offline' }, { __reject: 'offline' }, { __reject: 'offline' }, { __reject: 'offline' }, { __reject: 'offline' }, { __reject: 'offline' }, { __reject: 'offline' }, { __reject: 'offline' } ] );
	ctx.button.click();
	await settle( 200 );
	assert.equal( ctx.button.disabled, false );
	assert.equal( ctx.button.getAttribute( 'aria-busy' ), 'false' );
	assert.ok( ctx.live.classList.contains( 'is-error' ) );
	assert.match( ctx.live.textContent, /Operacja nie powiodła się\. \(offline\)/ );
} );

test( 'a non-JSON reply (PHP fatal, proxy page) is reported, not swallowed', async () => {
	const fatal = { __raw: '<html>502</html>', status: 502 };
	const ctx = boot( [ fatal, fatal, fatal, fatal, fatal, fatal, fatal, fatal, fatal ] );
	ctx.button.click();
	await settle( 200 );
	assert.equal( ctx.button.disabled, false );
	assert.ok( ctx.live.classList.contains( 'is-error' ) );
	assert.match( ctx.live.textContent, /HTTP 502/ );
} );

test( 'a partial result is shown as an error and still releases the button', async () => {
	const ctx = boot( [
		ok( { job_id: 'j1' } ),
		{ success: false, data: { done: true, status: 'partial', message: 'Część źródeł nie odpowiedziała.' } }
	] );
	ctx.button.click();
	await settle();
	assert.equal( ctx.button.disabled, false );
	assert.ok( ctx.live.classList.contains( 'is-error' ) );
	assert.equal( ctx.live.textContent, 'Część źródeł nie odpowiedziała.' );
} );

test( 'a missing status region does not break the check', async () => {
	const ctx = boot( [ ok( { job_id: 'j1' } ), ok( { done: true, job_id: 'j1' } ) ] );
	ctx.live.remove();
	ctx.button.click();
	await settle();
	assert.equal( ctx.button.disabled, false );
} );
