'use strict';

/**
 * Viewport-aware contextual menus in assets/admin.js.
 */
const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { JSDOM } = require( 'jsdom' );

const assets = path.join( __dirname, '..', '..', 'assets' );
const adminScript = fs.readFileSync( path.join( assets, 'admin.js' ), 'utf8' );
const adminCss = fs.readFileSync( path.join( assets, 'admin.css' ), 'utf8' );

const PAGE = `
<div id="wpwrap">
  <button id="outside" type="button">Outside</button>
  <div id="wps-root" class="wps">
    <div class="wps-shell" style="overflow:hidden;height:300px">
      <main class="wps-main">
        <ul class="wps-list">
          <li class="wps-list-row">
            <details class="wps-menu" id="plugin-menu">
              <summary aria-label="Plugin actions">•••</summary>
              <div class="wps-menu-pop"><p>Nie znaleziono pasującego repozytorium GitHub.</p><button type="button">Action</button><button type="button">Second action</button></div>
            </details>
          </li>
          <li class="wps-list-row">
            <details class="wps-menu" id="theme-menu">
              <summary aria-label="Theme actions">•••</summary>
              <div class="wps-menu-pop"><button type="button">Theme action</button></div>
            </details>
          </li>
        </ul>
        <details class="wps-menu wps-sortmenu" id="sort-menu">
          <summary aria-label="Sort">Sort</summary>
          <div class="wps-menu-pop wps-sortmenu-pop"><a href="#sort">Newest</a></div>
        </details>
        <details class="wps-menu wps-srcmenu" id="source-menu">
          <summary aria-label="Source">GitHub</summary>
          <div class="wps-menu-pop wps-srcmenu-pop"><a href="#source">Source</a></div>
        </details>
      </main>
    </div>
  </div>
</div>`;

function boot( height = 600, width = 800, popupHeight = 180 ) {
  const dom = new JSDOM( '<!doctype html><body><style>' + adminCss + '</style>' + PAGE + '</body>', {
    runScripts: 'outside-only',
    pretendToBeVisual: true,
    url: 'https://example.test/wp-admin/admin.php'
  } );
  const { window } = dom;
  Object.defineProperty( window, 'innerHeight', { configurable: true, value: height, writable: true } );
  Object.defineProperty( window, 'innerWidth', { configurable: true, value: width, writable: true } );
  window.WPStoreAdmin = { ajaxUrl: '/admin-ajax.php', nonce: 'n', i18n: { failed: 'Failed' } };
  window.eval( adminScript );

  const doc = window.document;
  const menu = doc.getElementById( 'plugin-menu' );
  const summary = menu.querySelector( 'summary' );
  const popup = menu.querySelector( '.wps-menu-pop' );
  let rect = { top: 250, right: 760, bottom: 282, left: 728, width: 32, height: 32 };
  summary.getBoundingClientRect = () => ( { ...rect } );
  Object.defineProperty( popup, 'scrollHeight', { configurable: true, get: () => popupHeight } );
  popup.getBoundingClientRect = () => ( {
    top: 0,
    right: 240,
    bottom: Math.min( popupHeight, parseFloat( popup.style.maxHeight ) || popupHeight ),
    left: 0,
    width: 240,
    height: Math.min( popupHeight, parseFloat( popup.style.maxHeight ) || popupHeight )
  } );

  return {
    dom,
    window,
    doc,
    menu,
    summary,
    popup,
    setRect: ( next ) => { rect = { ...next }; },
    tick: () => new Promise( ( resolve ) => window.setTimeout( resolve, 0 ) )
  };
}

test( 'menu near the viewport bottom flips upward and is portaled outside clipping ancestors', async () => {
  const ctx = boot();
  ctx.setRect( { top: 540, right: 760, bottom: 572, left: 728, width: 32, height: 32 } );
  ctx.summary.click();
  await ctx.tick();

  assert.equal( ctx.menu.open, true );
  assert.equal( ctx.popup.parentNode, ctx.doc.body );
  assert.equal( ctx.popup.classList.contains( 'is-portaled' ), true );
  assert.equal( ctx.window.getComputedStyle( ctx.popup ).position, 'fixed' );
  assert.equal( ctx.popup.style.top, '352px' );
  assert.equal( ctx.summary.getAttribute( 'aria-expanded' ), 'true' );
  assert.equal( ctx.doc.querySelector( '.wps-shell' ).contains( ctx.popup ), false );
});

test( 'popup width is constrained when the viewport is narrower than its default minimum width', async () => {
  const ctx = boot( 600, 180 );
  ctx.setRect( { top: 100, right: 150, bottom: 132, left: 118, width: 32, height: 32 } );
  ctx.summary.click();
  await ctx.tick();

  assert.equal( ctx.popup.style.maxWidth, '164px' );
  assert.equal( ctx.popup.style.minWidth, '164px' );
  assert.equal( ctx.popup.style.left, '8px' );
});

test( 'menu near the top opens downward', async () => {
  const ctx = boot();
  ctx.setRect( { top: 10, right: 760, bottom: 42, left: 728, width: 32, height: 32 } );
  ctx.summary.click();
  await ctx.tick();

  assert.equal( ctx.popup.style.top, '50px' );
});

test( 'menu in the middle prefers the space below the trigger', async () => {
  const ctx = boot();
  ctx.setRect( { top: 250, right: 760, bottom: 282, left: 728, width: 32, height: 32 } );
  ctx.summary.click();
  await ctx.tick();

  assert.equal( ctx.popup.style.top, '290px' );
});

test( 'short viewport constrains popup height and makes its contents scrollable', async () => {
  const ctx = boot( 220, 800, 360 );
  ctx.setRect( { top: 90, right: 760, bottom: 122, left: 728, width: 32, height: 32 } );
  ctx.summary.click();
  await ctx.tick();

  assert.equal( ctx.popup.style.maxHeight, '82px' );
  assert.equal( ctx.popup.style.overflowY, 'auto' );
  assert.equal( ctx.popup.style.top, '130px' );
});

test( 'open menus stay anchored after page or panel scrolling and viewport resize', async () => {
  const ctx = boot();
  ctx.summary.click();
  await ctx.tick();
  assert.equal( ctx.popup.style.top, '290px' );

  ctx.setRect( { top: 500, right: 760, bottom: 532, left: 728, width: 32, height: 32 } );
  ctx.doc.dispatchEvent( new ctx.window.Event( 'scroll' ) );
  assert.equal( ctx.popup.style.top, '312px' );

  ctx.setRect( { top: 300, right: 760, bottom: 332, left: 728, width: 32, height: 32 } );
  Object.defineProperty( ctx.window, 'innerHeight', { configurable: true, value: 400, writable: true } );
  ctx.window.dispatchEvent( new ctx.window.Event( 'resize' ) );
  assert.equal( ctx.popup.style.top, '112px' );
  assert.equal( ctx.popup.style.maxHeight, '180px' );
});

test( 'menu closes when scrolling moves its trigger completely outside the viewport', async () => {
  const ctx = boot();
  ctx.summary.click();
  await ctx.tick();
  ctx.setRect( { top: -50, right: 760, bottom: -18, left: 728, width: 32, height: 32 } );
  ctx.window.dispatchEvent( new ctx.window.Event( 'scroll' ) );

  assert.equal( ctx.menu.open, false );
  assert.equal( ctx.popup.parentNode, ctx.menu );
});

test( 'activating the native summary again closes and restores its popup', async () => {
  const ctx = boot();
  ctx.summary.click();
  await ctx.tick();
  assert.equal( ctx.popup.parentNode, ctx.doc.body );

  ctx.summary.click();
  await ctx.tick();
  assert.equal( ctx.menu.open, false );
  assert.equal( ctx.popup.parentNode, ctx.menu );
  assert.equal( ctx.popup.classList.contains( 'is-portaled' ), false );
});

test( 'clicking outside closes the menu and restores its original DOM position', async () => {
  const ctx = boot();
  ctx.summary.click();
  await ctx.tick();
  ctx.doc.getElementById( 'outside' ).click();
  await ctx.tick();

  assert.equal( ctx.menu.open, false );
  assert.equal( ctx.popup.parentNode, ctx.menu );
  assert.equal( ctx.popup.classList.contains( 'is-portaled' ), false );
  assert.equal( ctx.summary.getAttribute( 'aria-expanded' ), 'false' );
});

test( 'Tab and Shift+Tab preserve the menu position in the original keyboard order', async () => {
  const ctx = boot();
  ctx.summary.click();
  await ctx.tick();

  ctx.summary.focus();
  ctx.summary.dispatchEvent( new ctx.window.KeyboardEvent( 'keydown', { key: 'Tab', bubbles: true, cancelable: true } ) );
  assert.equal( ctx.doc.activeElement, ctx.popup.querySelector( 'button' ) );

  ctx.popup.querySelector( 'button' ).dispatchEvent( new ctx.window.KeyboardEvent( 'keydown', { key: 'Tab', shiftKey: true, bubbles: true, cancelable: true } ) );
  assert.equal( ctx.doc.activeElement, ctx.summary );

  const last = ctx.popup.querySelectorAll( 'button' )[1];
  last.focus();
  last.dispatchEvent( new ctx.window.KeyboardEvent( 'keydown', { key: 'Tab', bubbles: true, cancelable: true } ) );
  assert.equal( ctx.doc.activeElement, ctx.doc.querySelector( '#theme-menu summary' ) );
  assert.equal( ctx.summary.getAttribute( 'aria-controls' ), ctx.popup.id );
});

test( 'clicks inside a portaled menu do not trigger outside-click dismissal', async () => {
  const ctx = boot();
  ctx.summary.click();
  await ctx.tick();
  ctx.popup.querySelector( 'button' ).click();
  await ctx.tick();

  assert.equal( ctx.menu.open, true );
  assert.equal( ctx.popup.parentNode, ctx.doc.body );
});

test( 'Escape closes the menu and returns focus to its trigger', async () => {
  const ctx = boot();
  ctx.summary.click();
  await ctx.tick();
  ctx.doc.dispatchEvent( new ctx.window.KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true, cancelable: true } ) );

  assert.equal( ctx.menu.open, false );
  assert.equal( ctx.doc.activeElement, ctx.summary );
  assert.equal( ctx.popup.parentNode, ctx.menu );
});

test( 'theme and sort menus use the same portal positioning behavior', async () => {
  const ctx = boot();
  const theme = ctx.doc.getElementById( 'theme-menu' );
  const sort = ctx.doc.getElementById( 'sort-menu' );
  const themePopup = theme.querySelector( '.wps-menu-pop' );
  const sortPopup = sort.querySelector( '.wps-menu-pop' );
  theme.querySelector( 'summary' ).getBoundingClientRect = () => ( {
    top: 550, right: 760, bottom: 582, left: 728, width: 32, height: 32
  } );
  sort.querySelector( 'summary' ).getBoundingClientRect = () => ( {
    top: 550, right: 760, bottom: 582, left: 728, width: 32, height: 32
  } );

  theme.querySelector( 'summary' ).click();
  await ctx.tick();
  assert.equal( theme.querySelector( 'summary' ).getAttribute( 'aria-expanded' ), 'true' );
  assert.equal( themePopup.parentNode, ctx.doc.body );

  sort.querySelector( 'summary' ).click();
  await ctx.tick();
  assert.equal( sort.querySelector( 'summary' ).getAttribute( 'aria-expanded' ), 'true' );
  assert.equal( sortPopup.parentNode, ctx.doc.body );
});

test( 'source menus retain their left alignment after being portaled', async () => {
  const ctx = boot();
  const menu = ctx.doc.getElementById( 'source-menu' );
  const summary = menu.querySelector( 'summary' );
  const popup = menu.querySelector( '.wps-menu-pop' );
  summary.getBoundingClientRect = () => ( { top: 100, right: 360, bottom: 132, left: 320, width: 40, height: 32 } );
  summary.click();
  await ctx.tick();

  assert.equal( popup.parentNode, ctx.doc.body );
  assert.equal( popup.style.left, '320px' );
});

test( 'menus added after an asynchronous list refresh are initialized', async () => {
  const ctx = boot();
  const list = ctx.doc.querySelector( '.wps-list' );
  const row = ctx.doc.createElement( 'li' );
  row.innerHTML = '<details class="wps-menu" id="refreshed-menu"><summary>More</summary><div class="wps-menu-pop"><button>New action</button></div></details>';
  list.appendChild( row );
  await ctx.tick();

  const menu = ctx.doc.getElementById( 'refreshed-menu' );
  const summary = menu.querySelector( 'summary' );
  const popup = menu.querySelector( '.wps-menu-pop' );
  summary.getBoundingClientRect = () => ( { top: 540, right: 760, bottom: 572, left: 728, width: 32, height: 32 } );
  summary.click();
  await ctx.tick();

  assert.equal( popup.parentNode, ctx.doc.body );
  assert.equal( summary.getAttribute( 'aria-expanded' ), 'true' );
});
