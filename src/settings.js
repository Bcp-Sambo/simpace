import { ref, computed } from 'vue';
import { api } from './api';
import { t } from './i18n';
import { toast, refreshStatus } from './store';

/**
 * Shared state for the Settings screen and the Setup wizard.
 * Secrets are never read back from the server: the password field starts empty and is
 * only sent when the user types a new one.
 */
export function useSettings() {
	const s = ref( null );
	const drivers = ref( [] );
	const password = ref( '' );
	const signingKey = ref( '' );
	const error = ref( '' );
	const saving = ref( false );
	const testing = ref( false );
	const test = ref( null );
	const webhook = ref( '' );

	async function load() {
		try {
			const r = await api( '/settings' );
			s.value = { ...r.settings, country_code: '+' + r.settings.country_code };
			drivers.value = r.drivers;
			webhook.value = ( await api( '/settings/webhook-url' ) ).url;
		} catch ( e ) {
			error.value = e.message;
		}
	}

	function payload( extra = {} ) {
		const f = s.value;
		const body = {
			gateway_driver: f.gateway_driver,
			base_url: f.base_url,
			username: f.username,
			country_code: String( f.country_code ).replace( /\D/g, '' ),
			prefix: f.prefix,
			ttl_hours: Number( f.ttl_hours ),
			chunk_size: Number( f.chunk_size ),
			max_queued: Number( f.max_queued ),
			retries: Number( f.retries ),
			retry_delays: f.retry_delays,
			pace_seconds: Number( f.pace_seconds ),
			assumed_delay_secs: Number( f.assumed_delay_secs ),
			phone_number: f.phone_number,
			quiet_enabled: !! f.quiet_enabled,
			quiet_start: f.quiet_start,
			quiet_end: f.quiet_end,
			log_retention_days: Number( f.log_retention_days ),
			delete_on_uninstall: !! f.delete_on_uninstall,
			...extra,
		};
		if ( password.value ) body.password = password.value;
		if ( signingKey.value ) body.webhook_signing_key = signingKey.value;
		return body;
	}

	async function save( extra = {}, quiet = false ) {
		error.value = '';
		saving.value = true;
		try {
			const r = await api( '/settings', { method: 'POST', body: payload( extra ) } );
			s.value = { ...r.settings, country_code: '+' + r.settings.country_code };
			password.value = '';
			signingKey.value = '';
			if ( ! quiet ) toast( t( 'Settings saved.' ) );
			refreshStatus();
			return true;
		} catch ( e ) {
			error.value = e.message;
			return false;
		} finally {
			saving.value = false;
		}
	}

	async function testConnection() {
		test.value = null;
		testing.value = true;
		try {
			if ( ! ( await save( {}, true ) ) ) return;
			test.value = await api( '/settings/test-connection', { method: 'POST' } );
			refreshStatus();
		} catch ( e ) {
			test.value = { ok: false, message: e.message };
		} finally {
			testing.value = false;
		}
	}

	const fromConstants = computed( () => s.value && s.value.credentials_source === 'constants' );
	return { s, drivers, password, signingKey, error, saving, testing, test, webhook, load, save, testConnection, fromConstants };
}

export async function copyText( text ) {
	try {
		await navigator.clipboard.writeText( text );
		toast( t( 'Copied.' ) );
	} catch ( e ) {
		const ta = document.createElement( 'textarea' );
		ta.value = text;
		document.body.appendChild( ta );
		ta.select();
		document.execCommand( 'copy' );
		ta.remove();
		toast( t( 'Copied.' ) );
	}
}
