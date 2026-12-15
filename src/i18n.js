const dict = ( window.SIMPACE && window.SIMPACE.i18n ) || {};

/**
 * Translate an English string. %s / %d placeholders are replaced in order.
 * @param {string} s    English source string (must be a plain string literal).
 * @param {...any} args Replacement values.
 */
export function t( s, ...args ) {
	let out = dict[ s ] || s;
	let i = 0;
	out = out.replace( /%(\d+)\$[sd]|%[sd]/g, ( m, pos ) => {
		const v = pos ? args[ Number( pos ) - 1 ] : args[ i++ ];
		return v === undefined ? m : String( v );
	} );
	return out;
}

/** Locale for number/date formatting (WordPress locale, e.g. en_US -> en-US). */
export const locale = ( ( window.SIMPACE && window.SIMPACE.locale ) || 'en-US' ).replace( '_', '-' );
export const num = ( n ) => new Intl.NumberFormat( locale ).format( n ?? 0 );

/** Parse a UTC "Y-m-d H:i:s" string from the server. */
export function parseUtc( s ) {
	if ( ! s ) return null;
	const d = new Date( String( s ).replace( ' ', 'T' ) + ( /[zZ]|[+-]\d\d:?\d\d$/.test( s ) ? '' : 'Z' ) );
	return isNaN( d ) ? null : d;
}
export function fmtTime( s ) {
	const d = parseUtc( s );
	if ( ! d ) return '';
	const now = new Date();
	const sameDay = d.toDateString() === now.toDateString();
	const time = d.toLocaleTimeString( locale, { hour: '2-digit', minute: '2-digit' } );
	if ( sameDay ) return time;
	return d.toLocaleDateString( locale, { weekday: 'short', day: 'numeric', month: 'short' } ) + ' ' + time;
}
export function fmtDate( s ) {
	const d = parseUtc( s );
	return d ? d.toLocaleDateString( locale, { day: 'numeric', month: 'short' } ) : '';
}
export function fmtDay( s ) {
	const d = parseUtc( s );
	if ( ! d ) return '';
	const sameDay = d.toDateString() === new Date().toDateString();
	const time = d.toLocaleTimeString( locale, { hour: '2-digit', minute: '2-digit' } );
	return sameDay ? t( 'Today, %s', time ) : d.toLocaleDateString( locale, { weekday: 'short', day: 'numeric', month: 'short' } );
}
export function ago( iso ) {
	if ( ! iso ) return '';
	const secs = Math.max( 0, Math.round( ( Date.now() - new Date( iso ).getTime() ) / 1000 ) );
	if ( secs < 60 ) return t( '%d seconds ago', secs );
	if ( secs < 3600 ) return t( '%d minutes ago', Math.round( secs / 60 ) );
	if ( secs < 86400 ) return t( '%d hours ago', Math.round( secs / 3600 ) );
	return t( '%d days ago', Math.round( secs / 86400 ) );
}
export function duration( secs ) {
	if ( secs < 90 ) return t( 'under a minute' );
	if ( secs < 5400 ) return t( 'about %d min', Math.round( secs / 60 ) );
	return t( 'about %s hours', ( secs / 3600 ).toFixed( 1 ) );
}
