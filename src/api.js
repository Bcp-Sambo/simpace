import { t } from './i18n';

const cfg = window.SIMPACE || {};

/**
 * Call the SIMPace REST API. Uses the WordPress cookie nonce, so every request is
 * authenticated as the logged-in user and checked against the route's capability.
 */
export async function api( path, { method = 'GET', body, query, form } = {} ) {
	let url = String( cfg.root || '' ).replace( /\/$/, '' ) + path;
	if ( query ) {
		const q = new URLSearchParams();
		for ( const [ k, v ] of Object.entries( query ) ) {
			if ( v !== '' && v !== null && v !== undefined ) q.append( k, v );
		}
		const s = q.toString();
		if ( s ) url += ( url.includes( '?' ) ? '&' : '?' ) + s;
	}
	const headers = { 'X-WP-Nonce': cfg.nonce };
	const init = { method, headers, credentials: 'same-origin' };
	if ( form ) init.body = form;
	else if ( body !== undefined ) {
		headers[ 'Content-Type' ] = 'application/json';
		init.body = JSON.stringify( body );
	}
	let res;
	try {
		res = await fetch( url, init );
	} catch ( e ) {
		throw Object.assign( new Error( t( 'Could not reach your site. Check your connection and try again.' ) ), { status: 0 } );
	}
	let data = null;
	try {
		data = await res.json();
	} catch ( e ) {
		/* non-JSON body */
	}
	if ( ! res.ok ) {
		throw Object.assign( new Error( ( data && data.message ) || t( 'Something went wrong.' ) ), { status: res.status, code: data && data.code, data } );
	}
	return data;
}

/** Offer CSV text (from the API) as a download. */
export function downloadCsv( filename, csv ) {
	const blob = new Blob( [ '﻿' + csv ], { type: 'text/csv;charset=utf-8' } );
	const a = document.createElement( 'a' );
	a.href = URL.createObjectURL( blob );
	a.download = filename;
	document.body.appendChild( a );
	a.click();
	a.remove();
	setTimeout( () => URL.revokeObjectURL( a.href ), 2000 );
}
