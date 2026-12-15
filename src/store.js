import { reactive } from 'vue';
import { api } from './api';

export const app = reactive( {
	status: null,
	toasts: [],
	nav: { campaigns: 0 },
	hint: null,
	caps: ( window.SIMPACE && window.SIMPACE.caps ) || {},
} );

let tid = 0;
export function toast( message, kind = 'ok' ) {
	const id = ++tid;
	app.toasts.push( { id, message, kind } );
	setTimeout( () => {
		app.toasts = app.toasts.filter( ( x ) => x.id !== id );
	}, kind === 'error' ? 8000 : 4000 );
}

export async function refreshStatus() {
	try {
		app.status = await api( '/status' );
	} catch ( e ) {
		/* keep the last status */
	}
}
