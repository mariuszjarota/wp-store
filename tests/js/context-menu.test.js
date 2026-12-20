'use strict';
/**
 * Contextual menu overflow and positioning tests for assets/admin.js.
 *
 * @package WP_Store
 */
const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { JSDOM } = require( 'jsdom' );

const script = fs.readFileSync( path.join( __dirname, '..', '..', 'assets', 'admin.js' ), 'utf8' );

function createFixture() {
	const dom = new JSDOM(
		'<!doctype html><body><div id="wps-root"><div class="wps-shell"><main class="wps-main">' +
		'<div id="scroll-panel" style="overflow:auto;height:300px">' +
		'<div id="before"></div><details id="context-menu" class="wps-menu"><summary aria-haspopup="true">More</summary>' +
		'<div class="wps-menu-pop"><button type="button" id="first">First action</button><button type="button" id="last">Last action</button></div>' +
		'</details><div id="after"></div></div>' +
		'<details id="source-menu" class="wps-menu wps-srcmenu"><summary>GitHub</summary><div class="wps-menu-pop"><button>Source</button></div></details>' +
		'<details id="sort-menu" class="wps-menu wps-sortmenu"><summary>Sort</summary><div class="wps-menu-pop"><button>Newest</button></div></details>' +
		'</main></div></div></body>',
		{ runScripts: 'outside-only', url: 'https://example.test/wp-admin/admin.php', pretendToBeVisual: true }
	);
	const { window } = dom;
	const { document } = window;
	window.WPStoreAdmin = { ajaxUrl: '/ajax', nonce: 'n', i18n: { failed: 'Failed' } };

	let viewport = { width: 800, height: 600, left: 0, top: 0 };
	Object.defineProperty( document.documentElement, 'clientWidth', { configurable: true, get: () => viewport.width } );
	Object.defineProperty( document.documentElement, 'clientHeight', { configurable: true, get: () => viewport.height } );
	Object.defineProperty( window, 'innerWidth', { configurable: true, get: () => viewport.width } );
	Object.defineProperty( window, 'innerHeight', { configurable: true, get: () => viewport.height } );

	const triggerRects = new WeakMap();
	const popSizes = new WeakMap();
	function setTriggerRect( element, rect ) {
		triggerRects.set( element, rect );
		element.getBoundingClientRect = () => Object.assign(
			{ x: rect.left, y: rect.top, width: rect.width, height: rect.height, right: rect.left + rect.width, bottom: rect.top + rect.height, toJSON: () => ({}) },
			rect
		);
	}
	function setPopSize( element, size ) {
		popSizes.set( element, size );
		Object.defineProperty( element, 'offsetWidth', { configurable: true, get: () => size.width } );
		Object.defineProperty( element, 'offsetHeight', { configurable: true, get: () => size.height } );
		Object.defineProperty( element, 'scrollHeight', { configurable: true, get: () => size.height } );
	}
	const contextMenu = document.getElementById( 'context-menu' );
	setTriggerRect( contextMenu.querySelector( 'summary' ), { left: 650, top: 520, width: 32, height: 32, right: 682, bottom: 552 } );
	setPopSize( contextMenu.querySelector( '.wps-menu-pop' ), { width: 260, height: 180 } );
	setTriggerRect( document.querySelector( '#source-menu summary' ), { left: 20, top: 40, width: 140, height: 32, right: 160, bottom: 72 } );
	setPopSize( document.querySelector( '#source-menu .wps-menu-pop' ), { width: 280, height: 120 } );
	setTriggerRect( document.querySelector( '#sort-menu summary' ), { left: 650, top: 40, width: 100, height: 32, right: 750, bottom: 72 } );
	setPopSize( document.querySelector( '#sort-menu .wps-menu-pop' ), { width: 240, height: 120 } );

	const raf = [];
	window.requestAnimationFrame = ( callback ) => { raf.push( callback ); return raf.length; };
	window.flushFrames = () => { while ( raf.length ) raf.shift()( 0 ); };
	window.setViewport = ( next ) => { viewport = Object.assign( {}, viewport, next ); };
	window.eval( script );

	function open( menu ) {
		menu.setAttribute( 'open', '' );
		menu.dispatchEvent( new window.Event( 'toggle', { bubbles: false } ) );
	}
	return { dom, window, document, open, contextMenu };
}

test( 'context menu portals outside an overflow-clipping ancestor and flips above a bottom-edge trigger', () => {
	const { document, open, contextMenu } = createFixture();
	const originalParent = document.getElementById( 'scroll-panel' );
	const originalNext = document.getElementById( 'after' );
	open( contextMenu );

	assert.equal( contextMenu.parentNode.classList.contains( 'wps-menu-portal' ), true );
	assert.equal( contextMenu.classList.contains( 'is-portalled' ), true );
	assert.equal( contextMenu.getAttribute( 'data-wps-menu-placement' ), 'top' );
	assert.equal( contextMenu.classList.contains( 'is-above' ), true );
	assert.ok( parseFloat( contextMenu.style.getPropertyValue( '--wps-menu-y' ) ) >= 8 );
	assert.ok( parseFloat( contextMenu.style.getPropertyValue( '--wps-menu-y' ) ) + 180 <= 592 );

	contextMenu.removeAttribute( 'open' );
	contextMenu.dispatchEvent( new contextMenu.ownerDocument.defaultView.Event( 'toggle' ) );
	assert.equal( contextMenu.parentNode, originalParent );
	assert.equal( contextMenu.nextSibling, originalNext );
	assert.equal( contextMenu.classList.contains( 'is-portalled' ), false );
} );

test( 'menu stays below a top-edge trigger and clamps horizontally into a narrow viewport', () => {
	const { document, open } = createFixture();
	const menu = document.getElementById( 'context-menu' );
	menu.querySelector( 'summary' ).getBoundingClientRect = () => ({ left: -30, top: 12, right: 2, bottom: 44, width: 32, height: 32 });
	open( menu );

	assert.equal( menu.getAttribute( 'data-wps-menu-placement' ), 'bottom' );
	assert.equal( menu.style.getPropertyValue( '--wps-menu-x' ), '8px' );
	assert.equal( menu.style.getPropertyValue( '--wps-menu-y' ), '52px' );
} );

test( 'position is recalculated when the viewport is resized or a scroll container scrolls', () => {
	const { window, document, open, contextMenu } = createFixture();
	open( contextMenu );
	const initialY = contextMenu.style.getPropertyValue( '--wps-menu-y' );
	contextMenu.querySelector( 'summary' ).getBoundingClientRect = () => ({ left: 400, top: 200, right: 432, bottom: 232, width: 32, height: 32 });
	window.setViewport({ height: 280, width: 500 });
	window.dispatchEvent( new window.Event( 'resize' ) );
	window.flushFrames();
	assert.notEqual( contextMenu.style.getPropertyValue( '--wps-menu-y' ), initialY );
	assert.equal( parseFloat( contextMenu.style.getPropertyValue( '--wps-menu-x' ) ) + 260 <= 492, true );

	contextMenu.querySelector( 'summary' ).getBoundingClientRect = () => ({ left: 300, top: 80, right: 332, bottom: 112, width: 32, height: 32 });
	const beforeScroll = contextMenu.style.getPropertyValue( '--wps-menu-y' );
	document.getElementById( 'scroll-panel' ).dispatchEvent( new window.Event( 'scroll', { bubbles: false } ) );
	window.flushFrames();
	assert.notEqual( contextMenu.style.getPropertyValue( '--wps-menu-y' ), beforeScroll );
} );

test( 'Escape closes the portalled menu and restores focus to its summary', () => {
	const { window, document, open, contextMenu } = createFixture();
	const trigger = contextMenu.querySelector( 'summary' );
	open( contextMenu );
	document.getElementById( 'first' ).focus();
	document.dispatchEvent( new window.KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true } ) );

	assert.equal( contextMenu.hasAttribute( 'open' ), false );
	assert.equal( contextMenu.classList.contains( 'is-portalled' ), false );
	assert.equal( document.activeElement, trigger );
} );

test( 'clicking inside the portalled menu does not close it; outside click does', () => {
	const { window, document, open, contextMenu } = createFixture();
	open( contextMenu );
	document.getElementById( 'first' ).dispatchEvent( new window.MouseEvent( 'click', { bubbles: true } ) );
	assert.equal( contextMenu.hasAttribute( 'open' ), true );

	document.getElementById( 'after' ).dispatchEvent( new window.MouseEvent( 'click', { bubbles: true } ) );
	assert.equal( contextMenu.hasAttribute( 'open' ), false );
	assert.equal( contextMenu.classList.contains( 'is-portalled' ), false );
} );

test( 'source and sort menus use the same portal without losing their alignment variants', () => {
	const { document, open } = createFixture();
	const source = document.getElementById( 'source-menu' );
	open( source );
	assert.equal( source.classList.contains( 'is-portalled' ), true );
	assert.equal( source.style.getPropertyValue( '--wps-menu-x' ), '20px' );

	const sort = document.getElementById( 'sort-menu' );
	open( sort );
	assert.equal( source.hasAttribute( 'open' ), false );
	assert.equal( sort.classList.contains( 'is-portalled' ), true );
	assert.equal( sort.style.getPropertyValue( '--wps-menu-x' ), '510px' );
	assert.equal( sort.parentNode.classList.contains( 'wps-menu-portal' ), true );
} );

test( 'menu without a panel is left alone', () => {
	const { document, open } = createFixture();
	const menu = document.createElement( 'details' );
	menu.className = 'wps-menu';
	menu.innerHTML = '<summary>Empty</summary>';
	document.getElementById( 'wps-root' ).appendChild( menu );
	open( menu );
	assert.equal( menu.classList.contains( 'is-portalled' ), false );
} );

test( 'the native summary remains available and a second activation closes the menu', () => {
	const { window, document, open, contextMenu } = createFixture();
	const trigger = contextMenu.querySelector( 'summary' );
	open( contextMenu );
	assert.equal( contextMenu.parentNode.classList.contains( 'wps-menu-portal' ), true );

	contextMenu.removeAttribute( 'open' );
	contextMenu.dispatchEvent( new window.Event( 'toggle' ) );
	assert.equal( contextMenu.hasAttribute( 'open' ), false );
	assert.equal( contextMenu.parentNode, document.getElementById( 'scroll-panel' ) );
	assert.equal( trigger.isConnected, true );
} );

test( 'clicking the portalled summary a second time closes and restores the details element', async () => {
	const { window, document, open, contextMenu } = createFixture();
	const trigger = contextMenu.querySelector( 'summary' );
	open( contextMenu );
	assert.equal( contextMenu.parentNode.classList.contains( 'wps-menu-portal' ), true );

	trigger.dispatchEvent( new window.MouseEvent( 'click', { bubbles: true, cancelable: true } ) );
	await new Promise( ( resolve ) => window.setTimeout( resolve, 0 ) );
	assert.equal( contextMenu.hasAttribute( 'open' ), false );
	assert.equal( contextMenu.parentNode, document.getElementById( 'scroll-panel' ) );
	assert.equal( contextMenu.classList.contains( 'is-portalled' ), false );
} );
