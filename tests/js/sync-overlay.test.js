'use strict';
/**
 * Catalog synchronisation overlay of assets/admin.js: focus containment and error handling.
 */
const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { JSDOM } = require( 'jsdom' );

const script = fs.readFileSync( path.join( __dirname, '..', '..', 'assets', 'admin.js' ), 'utf8' );

const PAGE = `
<div id="wpadminbar"><a href="#">Admin</a></div>
<div class="wps" id="wps-root"><nav><a id="nav" href="#">Nav</a></nav><main><button id="main-btn">Akcja</button></main>
<div class="wps wps-sync" role="status" aria-live="polite" aria-busy="true"><div class="wps-sync-card">
  <h2 id="wps-sync-title">Synchronizacja</h2><div class="wps-progress"><span></span></div><p class="wps-sync-count"></p>
  <div class="wps-sync-alert" hidden><strong class="wps-sync-error"></strong><span class="wps-sync-retrytext"></span></div>
  <div class="wps-sync-actions" hidden><button type="button" class="wps-sync-retry">Spróbuj teraz</button><button type="button" class="wps-sync-dismiss">Zamknij</button></div>
</div></div></div>`;

function boot( reply ) {
	const dom = new JSDOM( '<!doctype html><body>' + PAGE + '</body>', { runScripts: 'outside-only', url: 'https://example.test/wp-admin/admin.php' } );
	const { window } = dom;
	window.WPStoreAdmin = { ajaxUrl: '/x', nonce: 'n', i18n: { failed: 'Operacja nie powiodła się.', syncFailed: 'Synchronizacja nie powiodła się.', retryIn: 'Ponowna próba za %s s', syncing: '%1$s z %2$s' } };
	window.setInterval = () => 1;
	window.fetch = () => Promise.resolve( { status: 200, json: () => Promise.resolve( reply ) } );
	window.eval( script.split( 'window.location.reload()' ).join( '(window.__reloaded = true)' ) );
	return window;
}

const settle = () => new Promise( ( resolve ) => setTimeout( resolve, 30 ) );

test( 'the content behind the overlay becomes inert and the overlay moves to body', () => {
	const w = boot( { success: true, data: { done: false, processed: 1, total: 4 } } );
	const sync = w.document.querySelector( '.wps-sync' );
	assert.equal( sync.parentElement, w.document.body );
	assert.ok( w.document.getElementById( 'wps-root' ).hasAttribute( 'inert' ) );
	assert.ok( w.document.getElementById( 'wpadminbar' ).hasAttribute( 'inert' ) );
	assert.equal( sync.hasAttribute( 'inert' ), false );
	assert.equal( w.document.activeElement, sync );
} );

test( 'a failure turns the overlay into an alert dialog and focuses the retry button', async () => {
	const w = boot( { success: false, data: { message: 'Błąd API' } } );
	await settle();
	const sync = w.document.querySelector( '.wps-sync' );
	assert.equal( sync.getAttribute( 'role' ), 'alertdialog' );
	assert.equal( sync.getAttribute( 'aria-modal' ), 'true' );
	assert.equal( sync.getAttribute( 'aria-labelledby' ), 'wps-sync-title' );
	assert.equal( w.document.activeElement, sync.querySelector( '.wps-sync-retry' ) );
	assert.equal( sync.querySelector( '.wps-sync-error' ).textContent, 'Błąd API' );
} );

test( 'Escape in the error state closes the overlay and restores the page', async () => {
	const w = boot( { success: false, data: { message: 'x' } } );
	await settle();
	const sync = w.document.querySelector( '.wps-sync' );
	sync.dispatchEvent( new w.KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true } ) );
	assert.equal( w.document.querySelector( '.wps-sync' ), null );
	assert.equal( w.document.getElementById( 'wps-root' ).hasAttribute( 'inert' ), false );
	assert.equal( w.document.getElementById( 'wpadminbar' ).hasAttribute( 'inert' ), false );
} );

test( 'Escape does nothing while the synchronisation is running', () => {
	const w = boot( { success: true, data: { done: false, processed: 0, total: 0 } } );
	const sync = w.document.querySelector( '.wps-sync' );
	sync.dispatchEvent( new w.KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true } ) );
	assert.ok( w.document.querySelector( '.wps-sync' ) );
} );

test( 'Tab wraps between the two buttons in the error state', async () => {
	const w = boot( { success: false, data: { message: 'x' } } );
	await settle();
	const sync = w.document.querySelector( '.wps-sync' );
	const dismiss = sync.querySelector( '.wps-sync-dismiss' );
	dismiss.focus();
	sync.dispatchEvent( new w.KeyboardEvent( 'keydown', { key: 'Tab', bubbles: true, cancelable: true } ) );
	assert.equal( w.document.activeElement, sync.querySelector( '.wps-sync-retry' ) );
} );

test( 'a completed synchronisation reloads the page', async () => {
	const w = boot( { success: true, data: { done: true, processed: 4, total: 4 } } );
	await settle();
	assert.equal( w.__reloaded, true );
} );
