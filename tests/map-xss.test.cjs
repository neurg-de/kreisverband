'use strict';

const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const vm = require( 'node:vm' );

function loadGeneratorSource() {
	const file = path.join( __dirname, '..', 'theme', 'lib', 'js', 'kreiskarte-generator.js' );
	return fs.readFileSync( file, 'utf8' );
}

function extractFunction( src, fnName ) {
	const idx = src.indexOf( `function ${ fnName }(` );
	assert.notEqual( idx, -1, `Missing function ${ fnName }` );
	const bodyStart = src.indexOf( '{', idx );
	let depth = 0;
	for ( let i = bodyStart; i < src.length; i++ ) {
		if ( src[ i ] === '{' ) {
			depth++;
		} else if ( src[ i ] === '}' ) {
			depth--;
			if ( depth === 0 ) {
				return src.slice( idx, i + 1 );
			}
		}
	}
	throw new Error( `Unclosed function ${ fnName }` );
}

test( 'kreiskarte-generator.js escapes all 5 HTML special characters and sanitizes SVG/URLs', () => {
	const src = loadGeneratorSource();
	assert.doesNotMatch( src, /['"]User-Agent['"]\s*:/ );

	const names = [ 'esc', 'safeSvgPath', 'safeSvgPoints', 'safeSvgViewBox', 'safeSvgTransform', 'safeHref' ];
	const snippet = names.map( ( n ) => extractFunction( src, n ) ).join( '\n' )
		+ '\nmodule.exports = { esc, safeSvgPath, safeSvgPoints, safeSvgViewBox, safeSvgTransform, safeHref };';

	const ctx = {
		module: { exports: {} },
		URL,
		window: { location: { origin: 'https://gruene.example.org' } },
	};
	vm.runInNewContext( snippet, ctx );
	const { esc, safeSvgPath, safeSvgPoints, safeSvgViewBox, safeSvgTransform, safeHref } = ctx.module.exports;

	assert.equal( esc( `<img src="x" onerror='alert(1)&'>` ), '&lt;img src=&quot;x&quot; onerror=&#39;alert(1)&amp;&#39;&gt;' );
	assert.equal( safeSvgPath( 'M 0 0 L 10 10 Z' ), 'M 0 0 L 10 10 Z' );
	assert.equal( safeSvgPath( 'M0,0" onload="alert(1)' ), '' );
	assert.equal( safeSvgPoints( '0,0 10,20 30,40' ), '0,0 10,20 30,40' );
	assert.equal( safeSvgPoints( '0,0"><script>alert(1)</script>' ), '' );
	assert.equal( safeSvgViewBox( '0 0 800 600' ), '0 0 800 600' );
	assert.equal( safeSvgViewBox( '0 0 800 600" onclick="x()' ), '0 0 400 400' );
	assert.equal( safeSvgTransform( 'translate(10, -5)' ), 'translate(10, -5)' );
	assert.equal( safeSvgTransform( 'translate(10,0)" onload="x()' ), '' );
	assert.equal( safeHref( 'https://gruene.example.org/ov' ), 'https://gruene.example.org/ov' );
	assert.equal( safeHref( 'javascript:alert(1)' ), '' );
	assert.equal( safeHref( 'data:text/html,<script>alert(1)</script>' ), '' );
} );
