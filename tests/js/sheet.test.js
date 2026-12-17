'use strict';
/**
 * App details sheet of assets/admin.js, run against a jsdom copy of the catalog markup.
 */
const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { JSDOM } = require( 'jsdom' );

const script = fs.readFileSync( path.join( __dirname, '..', '..', 'assets', 'admin.js' ), 'utf8' );

const SHEET = `
<dialog id="wps-sheet"><div>
  <div data-slot="icon"></div><h2 data-slot="name"></h2><p data-slot="author"></p><p data-slot="badge"></p>
  <div data-slot="action"></div><ul data-slot="stats"></ul><p data-slot="desc"></p>
  <section data-slot="tagsection"><div data-slot="tags"></div></section>
  <dl data-slot="facts"></dl><p data-slot="links"></p>
</div></dialog>`;

function boot( app ) {
	const html = '<!doctype html><body><div id="wps-root"><main>' + SHEET +
		'<article id="card" data-wps-app=\'' + JSON.stringify( app ).replace( /'/g, '&#39;' ) + '\'><form><button data-wps-primary>Pobierz</button></form></article></main></div></body>';
	const dom = new JSDOM( html, { runScripts: 'outside-only', url: 'https://example.test/wp-admin/admin.php' } );
	const { window } = dom;
	window.WPStoreAdmin = {
		ajaxUrl: '/x', nonce: 'n',
		i18n: { notGiven: 'Nie podano', version: 'Wersja', source: 'Źródło', installs: 'Instalacje', rating: 'Ocena', githubStars: 'Gwiazdki', ratings: 'ocen', updatedOn: 'Aktualizacja', requires: 'Wymaga WP', tested: 'Testowane do', noDesc: 'Brak opisu.', fromGithub: 'GitHub', fromWporg: 'WordPress.org', privateRepo: 'Prywatne', openRepo: 'Projekt' }
	};
	let opened = 0;
	window.HTMLDialogElement.prototype.showModal = function () { opened++; };
	window.eval( script );
	window.document.getElementById( 'card' ).dispatchEvent( new window.MouseEvent( 'click', { bubbles: true } ) );
	return { doc: window.document, opened: () => opened };
}

const text = ( doc, name ) => doc.querySelector( '[data-slot="' + name + '"]' ).textContent;

test( 'shows only the statistics the source reports', () => {
	const { doc, opened } = boot( { name: 'A', description: 'd', sourceKind: 'github', source: 'Org/a', stars: 12, version: '1.2.0', tags: [], url: '' } );
	assert.equal( opened(), 1 );
	const stats = [ ...doc.querySelectorAll( '[data-slot="stats"] li' ) ].map( ( li ) => li.textContent );
	assert.equal( stats.length, 2 );
	assert.match( stats[ 0 ], /12.*Gwiazdki/ );
	assert.match( stats[ 1 ], /v1\.2\.0/ );
	assert.equal( doc.querySelector( '[data-slot="badge"]' ).textContent, 'GitHub' );
} );

test( 'hides the statistics strip and categories when there is nothing to show', () => {
	const { doc } = boot( { name: 'A', description: '', sourceKind: 'github', source: 'Org/a', tags: [] } );
	assert.equal( doc.querySelector( '[data-slot="stats"]' ).hidden, true );
	assert.equal( doc.querySelector( '[data-slot="tagsection"]' ).hidden, true );
	assert.equal( text( doc, 'desc' ), 'Brak opisu.' );
} );

test( 'missing update date and requirement read "Nie podano"', () => {
	const { doc } = boot( { name: 'A', description: 'd', sourceKind: 'github', source: 'Org/a', tags: [] } );
	const facts = text( doc, 'facts' );
	assert.match( facts, /AktualizacjaNie podano/ );
	assert.match( facts, /Wymaga WPNie podano/ );
	assert.doesNotMatch( facts, /Testowane/ );
} );

test( 'rating is scaled to five and installs are shown for WordPress.org', () => {
	const { doc } = boot( { name: 'A', description: 'd', sourceKind: 'wordpress.org', source: 'WordPress.org', rating: 90, numRatings: 1200, installs: 400000, tags: [] } );
	const stats = text( doc, 'stats' );
	assert.match( stats, /4\.5 ★/ );
	assert.match( stats, /400.?000\+/ );
	assert.equal( doc.querySelector( '[data-slot="badge"]' ).textContent, 'WordPress.org' );
} );

test( 'tags are links, but only to http(s) addresses, and text is never parsed as HTML', () => {
	const { doc } = boot( { name: '<img src=x onerror=alert(1)>', description: '<b>d</b>', sourceKind: 'github', source: 'Org/a', tags: [ { label: 'seo', url: 'https://example.test/?tag=seo' }, { label: 'bad', url: 'javascript:alert(1)' } ] } );
	const links = [ ...doc.querySelectorAll( '[data-slot="tags"] a' ) ];
	assert.equal( links.length, 2 );
	assert.equal( links[ 0 ].getAttribute( 'href' ), 'https://example.test/?tag=seo' );
	assert.equal( links[ 1 ].hasAttribute( 'href' ), false );
	assert.equal( doc.querySelector( '[data-slot="name"] img' ), null );
	assert.equal( doc.querySelector( '[data-slot="desc"] b' ), null );
} );

test( 'the install form is cloned into the sheet', () => {
	const { doc } = boot( { name: 'A', description: 'd', sourceKind: 'github', source: 'Org/a', tags: [] } );
	assert.ok( doc.querySelector( '[data-slot="action"] [data-wps-primary]' ) );
} );
