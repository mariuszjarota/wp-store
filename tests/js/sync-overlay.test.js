'use strict';
/**
 * Catalog synchronisation running in the shared operation overlay (operations.js + admin.js).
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
<div id="wpadminbar"><a href="#">Admin</a></div>
<div class="wrap wps" id="wps-root"><nav><a id="nav" href="#">Nav</a></nav><main><button id="main-btn">Akcja</button></main>
<div class="wps-sync-boot" hidden data-title="Pobieranie katalogu" data-text="Przygotowujemy źródła."></div></div>`;

const I18N = { failed: 'Operacja nie powiodła się.', syncFailed: 'Synchronizacja nie powiodła się.', retryIn: 'Ponowienie za %s s…', syncing: 'Pobrano %1$s z %2$s', syncRetry: 'Spróbuj teraz', opClose: 'Zamknij', opStep: '%1$s z %2$s' };

/**
 * Boot both scripts; replies is a queue of backend answers, after which requests stay pending.
 *
 * @param {Array<object>} replies Backend replies.
 * @return {object} window with a calls counter.
 */
function boot( replies ) {
	const dom = new JSDOM( '<!doctype html><body>' + PAGE + '</body>', { runScripts: 'outside-only', url: 'https://example.test/wp-admin/admin.php' } );
	const { window } = dom;
	window.WPStoreAdmin = { ajaxUrl: '/x', nonce: 'n', i18n: I18N };
	window.intervals = [];
	window.setInterval = ( fn ) => { window.intervals.push( fn ); return window.intervals.length; };
	window.clearInterval = () => {};
	window.calls = 0;
	window.fetch = () => {
		window.calls++;
		if ( ! replies.length ) {
			return new Promise( () => {} );
		}
		const reply = replies.shift();
		return Promise.resolve( { status: 200, json: () => Promise.resolve( reply ) } );
	};
	window.eval( opsScript );
	window.eval( adminScript.split( 'window.location.reload()' ).join( '(window.__reloaded = true)' ) );
	return window;
}

const settle = () => new Promise( ( resolve ) => setTimeout( resolve, 30 ) );
const overlay = ( w ) => w.document.querySelector( '.wps-op' );

test( 'synchronisation opens the shared overlay and makes the page inert', async () => {
	const w = boot( [ { success: true, data: { done: false, processed: 1, total: 4 } } ] );
	await settle();
	const op = overlay( w );
	assert.ok( op, 'overlay is shown' );
	assert.equal( op.parentElement, w.document.body );
	assert.equal( op.querySelector( '.wps-op-title' ).textContent, 'Pobieranie katalogu' );
	assert.ok( w.document.getElementById( 'wps-root' ).hasAttribute( 'inert' ) );
	assert.ok( w.document.getElementById( 'wpadminbar' ).hasAttribute( 'inert' ) );
} );

test( 'determinate progress comes only from the reported counters', async () => {
	const w = boot( [ { success: true, data: { done: false, processed: 1, total: 4 } } ] );
	await settle();
	const track = overlay( w ).querySelector( '.wps-op-track' );
	assert.equal( track.getAttribute( 'aria-valuenow' ), '1' );
	assert.equal( track.getAttribute( 'aria-valuemax' ), '4' );
	assert.equal( overlay( w ).querySelector( '.wps-op-status' ).textContent, 'Pobrano 1 z 4' );
} );

test( 'a failure shows the error with a retry button that resumes the work', async () => {
	const w = boot( [ { success: false, data: { message: 'Błąd API' } }, { success: true, data: { done: false, processed: 2, total: 4 } } ] );
	await settle();
	const op = overlay( w );
	assert.match( op.querySelector( '.wps-op-error' ).textContent, /^Błąd API Ponowienie za 3 s…/ );
	const retry = op.querySelector( '.wps-op-recovery' );
	assert.equal( retry.textContent, 'Spróbuj teraz' );
	assert.equal( w.document.activeElement, retry );
	retry.click();
	await settle();
	assert.equal( op.classList.contains( 'is-error' ), false );
	assert.equal( op.querySelector( '.wps-op-error' ).hidden, true );
	assert.equal( op.querySelector( '.wps-op-track' ).getAttribute( 'aria-valuenow' ), '2' );
} );

test( 'the countdown updates the same message without stacking retry buttons', async () => {
	const w = boot( [ { success: false, data: { message: 'x' } } ] );
	await settle();
	w.intervals[ 0 ]();
	assert.match( overlay( w ).querySelector( '.wps-op-error' ).textContent, /Ponowienie za 2 s…/ );
	assert.equal( overlay( w ).querySelectorAll( '.wps-op-recovery' ).length, 1 );
} );

test( 'Escape in the failed state releases the page and stops the retry timer', async () => {
	const w = boot( [ { success: false, data: { message: 'x' } } ] );
	await settle();
	const before = w.calls;
	overlay( w ).dispatchEvent( new w.KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true } ) );
	assert.equal( overlay( w ), null );
	assert.equal( w.document.getElementById( 'wps-root' ).hasAttribute( 'inert' ), false );
	// A stale timer tick after closing must not start another request.
	w.intervals.forEach( ( tick ) => tick() );
	await settle();
	assert.equal( w.calls, before );
} );

test( 'Escape does nothing while the synchronisation runs', async () => {
	const w = boot( [ { success: true, data: { done: false, processed: 0, total: 0 } } ] );
	await settle();
	w.document.dispatchEvent( new w.KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true } ) );
	assert.ok( overlay( w ) );
} );

test( 'a completed synchronisation releases the overlay and reloads', async () => {
	const w = boot( [ { success: true, data: { done: true, processed: 4, total: 4 } } ] );
	await settle();
	assert.equal( w.__reloaded, true );
	assert.equal( overlay( w ), null );
} );

test( 'a non-JSON backend answer is treated as a recoverable failure', async () => {
	const dom = new JSDOM( '<!doctype html><body>' + PAGE + '</body>', { runScripts: 'outside-only', url: 'https://example.test/' } );
	const w = dom.window;
	w.WPStoreAdmin = { ajaxUrl: '/x', nonce: 'n', i18n: I18N };
	w.setInterval = () => 1;
	w.fetch = () => Promise.resolve( { status: 502, json: () => Promise.reject( new Error( 'not json' ) ) } );
	w.eval( opsScript );
	w.eval( adminScript );
	await settle();
	assert.ok( w.document.querySelector( '.wps-op.is-error' ) );
} );
