<script setup>
import { ref, computed, onMounted } from 'vue';
import { api } from '../api';
import { t, ago } from '../i18n';
import { app, toast, refreshStatus } from '../store';
import { useSettings, copyText } from '../settings';
import CronHelp from '../components/CronHelp.vue';
import PageHeader from '../components/PageHeader.vue';
import Icon from '../components/Icon.vue';
import Modal from '../components/Modal.vue';

const { s, drivers, password, signingKey, error, saving, testing, test, webhook, load, save, testConnection, fromConstants } = useSettings();
const showAdvanced = ref( false );
const wipe = ref( false );
const wipeText = ref( '' );
const busy = ref( false );

const cronInfo = ref( null );
onMounted( async () => {
	load();
	refreshStatus();
	try {
		cronInfo.value = ( await api( '/health' ) ).cron;
	} catch ( e ) { /* instructions fall back to placeholders */ }
} );

const driverLabel = ( d ) => ( { smsgate: t( 'SMSGate' ), mock: t( 'Mock gateway (testing only)' ) }[ d ] || d );
const maskedUrl = computed( () => webhook.value.replace( /(webhook\/)[A-Za-z0-9]+/, '$1••••••••••••••••' ) );
const checks = computed( () => {
	const x = app.status && app.status.system;
	if ( ! x ) return [];
	return [
		[ x.https, t( 'HTTPS is on' ), t( 'HTTPS is off. The gateway can only send reports to HTTPS addresses.' ) ],
		[ ! x.wp_cron_off, t( 'WP-Cron is enabled' ), t( 'WP-Cron is disabled. Make sure a system cron calls wp-cron.php every minute.' ) ],
		[ x.cron_recent, t( 'Queue ran in the last 5 minutes' ), t( 'The queue has not run recently. Visit the site or check your cron.' ) ],
		[ true, t( 'PHP %s', x.php ), '' ],
	];
} );

async function rotate() {
	if ( ! window.confirm( t( 'Rotate the secret? The old address stops working, so you must register the new one in the gateway.' ) ) ) return;
	try {
		webhook.value = ( await api( '/settings/rotate-secret', { method: 'POST' } ) ).url;
		toast( t( 'Secret rotated. Register the new address.' ) );
	} catch ( e ) {
		toast( e.message, 'error' );
	}
}
async function registerHooks() {
	busy.value = true;
	try {
		const r = await api( '/settings/register-webhooks', { method: 'POST' } );
		const failed = ( r.results || r ).filter ? ( r.results || r ).filter( ( x ) => x && x.ok === false ) : [];
		toast( failed.length ? t( 'Some webhooks could not be registered. Check the gateway.' ) : t( 'Webhooks registered with the gateway.' ), failed.length ? 'error' : 'ok' );
	} catch ( e ) {
		toast( e.message, 'error' );
	} finally {
		busy.value = false;
	}
}
async function demo( action ) {
	busy.value = true;
	try {
		await api( '/demo/' + action, { method: 'POST' } );
		toast( action === 'load' ? t( 'Demo data loaded.' ) : t( 'Demo data removed.' ) );
		refreshStatus();
	} catch ( e ) {
		toast( e.message, 'error' );
	} finally {
		busy.value = false;
	}
}
async function wipeAll() {
	busy.value = true;
	try {
		await api( '/settings/delete-all-data', { method: 'POST', body: { confirm: wipeText.value } } );
		wipe.value = false;
		wipeText.value = '';
		toast( t( 'All data deleted.' ) );
	} catch ( e ) {
		toast( e.message, 'error' );
	} finally {
		busy.value = false;
	}
}
</script>

<template>
	<div>
		<PageHeader :title="t( 'Settings' )" :subtitle="t( 'Gateway, sending defaults and data' )" :show-status="false">
			<button type="button" class="btn btn-primary" :disabled="saving || !s" @click="save()">{{ saving ? t( 'Saving…' ) : t( 'Save changes' ) }}</button>
		</PageHeader>
		<div v-if="s" class="grid gap-5 p-8 xl:grid-cols-[1fr_400px]">
			<div class="space-y-5">
				<p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-red-800" role="alert">{{ error }}</p>

				<section class="sp-card p-6">
					<h2 class="text-lg font-bold">{{ t( 'Gateway' ) }}</h2>
					<p class="mb-4 text-sm text-slate-600">{{ t( 'Where SIMPace sends messages. The default is the free SMSGate cloud server.' ) }}</p>
					<div class="grid gap-4 md:grid-cols-2">
						<div><label class="label" for="s-driver">{{ t( 'Gateway driver' ) }}</label><select id="s-driver" v-model="s.gateway_driver" class="input"><option v-for="d in drivers" :key="d" :value="d">{{ driverLabel( d ) }}</option></select></div>
						<div><label class="label" for="s-url">{{ t( 'Base URL' ) }}</label><input id="s-url" v-model="s.base_url" class="input" type="url" /></div>
						<div><label class="label" for="s-user">{{ t( 'Username' ) }}</label><input id="s-user" v-model="s.username" class="input" autocomplete="off" :disabled="fromConstants" /></div>
						<div><label class="label" for="s-pass">{{ t( 'Password' ) }}</label><input id="s-pass" v-model="password" class="input" type="password" autocomplete="new-password" :disabled="fromConstants" :placeholder="s.password_set ? t( 'Saved. Type to replace.' ) : ''" /></div>
					</div>
					<p v-if="fromConstants" class="hint">{{ t( 'The username and password come from SIMPACE_GATEWAY_USER and SIMPACE_GATEWAY_PASS in wp-config.php.' ) }}</p>
					<p v-else class="hint">{{ t( 'Stored encrypted on your site and never shown again. You can define SIMPACE_GATEWAY_USER and SIMPACE_GATEWAY_PASS in wp-config.php instead.' ) }}</p>
					<div class="mt-5 flex items-center justify-between border-t border-slate-100 pt-4">
						<div><div class="font-semibold">{{ t( 'End-to-end encryption' ) }}</div><div class="text-sm text-slate-600">{{ t( 'Not available yet. Message text is sent to the gateway as plain text over HTTPS.' ) }}</div></div>
						<button type="button" class="switch" role="switch" aria-checked="false" disabled :aria-label="t( 'End-to-end encryption' )"></button>
					</div>
					<div class="mt-4 flex flex-wrap items-center gap-3">
						<button type="button" class="btn" :disabled="testing" @click="testConnection">{{ testing ? t( 'Testing…' ) : t( 'Test connection' ) }}</button>
						<span v-if="test" class="pill" :class="test.ok ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'" role="status">{{ test.ok ? t( 'Connected' ) : t( 'Not connected' ) }}</span>
						<span v-if="test" class="text-sm text-slate-700">{{ test.message }}</span>
					</div>
				</section>

				<section class="sp-card p-6">
					<h2 class="text-lg font-bold">{{ t( 'Sending' ) }}</h2>
					<p class="mb-4 text-sm text-slate-600">{{ t( 'Safe defaults that protect the SIM from carrier limits.' ) }}</p>
					<div class="grid gap-4 md:grid-cols-3">
						<div><label class="label" for="s-cc">{{ t( 'Default country code' ) }}</label><input id="s-cc" v-model="s.country_code" class="input" /></div>
						<div class="md:col-span-1"><label class="label" for="s-prefix">{{ t( 'Message prefix' ) }}</label><input id="s-prefix" v-model="s.prefix" class="input" maxlength="60" /><p class="hint">{{ t( 'Added before every message' ) }}</p></div>
						<div><label class="label" for="s-ttl">{{ t( 'Message expiry (hours)' ) }}</label><input id="s-ttl" v-model="s.ttl_hours" class="input" type="number" min="1" max="72" /></div>
						<div><label class="label" for="s-chunk">{{ t( 'Messages released at a time' ) }}</label><input id="s-chunk" v-model="s.chunk_size" class="input" type="number" min="1" max="100" /></div>
						<div><label class="label" for="s-max">{{ t( 'Maximum queued at gateway' ) }}</label><input id="s-max" v-model="s.max_queued" class="input" type="number" min="1" max="1000" /></div>
						<div class="md:col-span-3"><label class="label" for="s-stop">{{ t( 'Opt-out words' ) }}</label><input id="s-stop" v-model="s.stop_keywords" class="input" /><p class="hint">{{ t( 'A reply that is exactly one of these words opts the person out. Separate with commas.' ) }}</p></div>
						<div><label class="label" for="s-watch">{{ t( 'Pause after radio failures in a row' ) }}</label><input id="s-watch" v-model="s.sim_watch_threshold" class="input" type="number" min="0" max="20" /><p class="hint">{{ t( 'Catches an empty SIM or no signal. 0 turns it off.' ) }}</p></div>
						<div><label class="label" for="s-offline">{{ t( 'Phone offline after (minutes)' ) }}</label><input id="s-offline" v-model="s.phone_offline_minutes" class="input" type="number" min="5" max="1440" /><p class="hint">{{ t( 'SIMPace checks the phone every 5 minutes. If the gateway has not seen it for this long you get a warning and an email.' ) }}</p></div>
						<div><label class="label" for="s-retries">{{ t( 'Retry attempts' ) }}</label><input id="s-retries" v-model="s.retries" class="input" type="number" min="0" max="5" /></div>
						<div class="md:col-span-3"><label class="inline-flex items-center gap-3 font-semibold"><button type="button" class="switch" role="switch" :aria-checked="!!s.quiet_enabled" @click="s.quiet_enabled = !s.quiet_enabled"></button>{{ t( 'Quiet hours' ) }}</label></div>
						<div><label class="label" for="s-qs">{{ t( 'Quiet hours start' ) }}</label><input id="s-qs" v-model="s.quiet_start" class="input" type="time" :disabled="!s.quiet_enabled" /></div>
						<div><label class="label" for="s-qe">{{ t( 'Quiet hours end' ) }}</label><input id="s-qe" v-model="s.quiet_end" class="input" type="time" :disabled="!s.quiet_enabled" /></div>
					</div>
					<button type="button" class="link mt-4" :aria-expanded="showAdvanced" @click="showAdvanced = !showAdvanced">{{ showAdvanced ? t( 'Hide advanced sending options' ) : t( 'Show advanced sending options' ) }}</button>
					<div v-if="showAdvanced" class="mt-3 grid gap-4 md:grid-cols-2">
						<div><label class="label" for="s-delays">{{ t( 'Retry delays (minutes)' ) }}</label><input id="s-delays" v-model="s.retry_delays" class="input" /><p class="hint">{{ t( 'Comma separated, for example 5,30. The last value repeats.' ) }}</p></div>
						<div><label class="label" for="s-pace">{{ t( 'Pause between messages (seconds)' ) }}</label><input id="s-pace" v-model="s.pace_seconds" class="input" type="number" min="0" max="600" /><p class="hint">{{ t( 'Used for time estimates and to limit how many go out per minute.' ) }}</p></div>
						<div><label class="label" for="s-assumed">{{ t( 'Phone delay per message (seconds)' ) }}</label><input id="s-assumed" v-model="s.assumed_delay_secs" class="input" type="number" min="0" max="120" /><p class="hint">{{ t( 'The random pause set in the phone app. Only used for estimates.' ) }}</p></div>
						<div><label class="label" for="s-phone">{{ t( 'Phone number shown in the confirm dialog' ) }}</label><input id="s-phone" v-model="s.phone_number" class="input" type="tel" /></div>
					</div>
				</section>

				<section class="sp-card p-6">
					<h2 class="text-lg font-bold">{{ t( 'Data' ) }}</h2>
					<p class="mb-4 text-sm text-slate-600">{{ t( 'How long records are kept and what happens when you remove the plugin.' ) }}</p>
					<div class="mb-4"><label class="label" for="s-ret">{{ t( 'Keep event logs for (days)' ) }}</label><input id="s-ret" v-model="s.log_retention_days" class="input" type="number" min="1" max="365" /></div>
					<div class="flex items-center justify-between"><label class="font-semibold" for="s-del">{{ t( 'Delete all data when the plugin is deleted' ) }}</label><button id="s-del" type="button" class="switch" role="switch" :aria-checked="!!s.delete_on_uninstall" @click="s.delete_on_uninstall = !s.delete_on_uninstall"></button></div>
					<div class="mt-5 flex items-center justify-between gap-4 rounded-xl border border-red-300 bg-red-50 p-4"><div><div class="font-bold text-red-800">{{ t( 'Danger zone' ) }}</div><div class="text-sm text-red-800">{{ t( 'Permanently delete every contact, campaign and log.' ) }}</div></div><button type="button" class="btn btn-danger" @click="wipe = true">{{ t( 'Delete all data' ) }}</button></div>
				</section>
			</div>

			<div class="space-y-5 self-start">
				<section class="sp-card p-6">
					<h2 class="mb-1 text-lg font-bold">{{ t( 'Webhook' ) }}</h2>
					<p class="mb-3 text-sm text-slate-600">{{ t( 'Add this address in the SMSGate app so delivery reports reach your site.' ) }}</p>
					<code class="block break-all rounded-lg bg-slate-100 p-3 text-xs">{{ maskedUrl }}</code>
					<div class="mt-3 flex flex-wrap gap-2"><button type="button" class="btn btn-sm" @click="copyText( webhook )">{{ t( 'Copy address' ) }}</button><button type="button" class="btn btn-sm" @click="rotate">{{ t( 'Rotate secret' ) }}</button><button type="button" class="btn btn-sm" :disabled="busy" @click="registerHooks">{{ t( 'Register with gateway' ) }}</button></div>
					<div v-if="!( app.status && app.status.last_webhook )" class="mt-3 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">
						<strong>{{ t( 'Delivery reports are not set up yet.' ) }}</strong>
						{{ t( 'Press "Register with gateway" once. This tells SMSGate to report sent, delivered and failed back to your site. Until then, messages go out but stay at "Sent".' ) }}
					</div>
					<p class="mt-3 text-sm" :class="app.status && app.status.last_webhook ? 'text-green-700' : 'text-slate-600'">{{ app.status && app.status.last_webhook ? t( 'Last webhook received %s', ago( app.status.last_webhook ) ) : t( 'No webhook received yet.' ) }}</p>
					<div class="mt-4"><label class="label" for="s-sign">{{ t( 'Signing key (optional)' ) }}</label><input id="s-sign" v-model="signingKey" class="input" type="password" autocomplete="new-password" :placeholder="s.webhook_signing_key_set ? t( 'Saved. Type to replace.' ) : ''" /><p class="hint">{{ t( 'If your gateway signs webhooks, enter the key to reject unsigned requests.' ) }}</p></div>
				</section>
				<section class="sp-card p-6">
					<h2 class="mb-3 text-lg font-bold">{{ t( 'System check' ) }}</h2>
					<ul class="m-0 list-none space-y-2 p-0">
						<li v-for="( c, i ) in checks" :key="i" class="flex items-start gap-3"><span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-white" :class="c[ 0 ] ? 'bg-teal' : 'bg-amber'"><Icon :name="c[ 0 ] ? 'check' : 'x'" :size="14" /></span><span>{{ c[ 0 ] ? c[ 1 ] : c[ 2 ] }}</span></li>
					</ul>
					<p class="mt-3 text-sm"><a href="#/health">{{ t( 'Open the full health check' ) }}</a></p>
				</section>
				<CronHelp :cron="cronInfo" />
				<section class="sp-card p-6">
					<h2 class="mb-1 text-lg font-bold">{{ t( 'Demo data' ) }}</h2>
					<p class="mb-3 text-sm text-slate-600">{{ t( 'Fake contacts and campaigns, handy for looking around. Demo messages are never sent to a real gateway.' ) }}</p>
					<div class="flex gap-2"><button type="button" class="btn btn-sm" :disabled="busy" @click="demo( 'load' )">{{ t( 'Load demo data' ) }}</button><button type="button" class="btn btn-sm btn-danger" :disabled="busy" @click="demo( 'remove' )">{{ t( 'Remove demo data' ) }}</button></div>
				</section>
			</div>
		</div>
		<p v-else-if="!error" class="p-8 text-slate-600">{{ t( 'Loading…' ) }}</p>
		<p v-else class="m-8 rounded-lg bg-red-50 px-4 py-3 text-red-800" role="alert">{{ error }}</p>

		<Modal v-if="wipe" :title="t( 'Delete all data?' )" @close="wipe = false">
			<p class="mb-3">{{ t( 'This permanently deletes every contact, group, campaign and log. Your settings are kept. It cannot be undone.' ) }}</p>
			<label class="label" for="wipe-confirm">{{ t( 'Type DELETE to confirm' ) }}</label>
			<input id="wipe-confirm" v-model="wipeText" class="input" autocomplete="off" />
			<div class="mt-5 flex justify-end gap-2"><button type="button" class="btn" @click="wipe = false">{{ t( 'Cancel' ) }}</button><button type="button" class="btn btn-danger" :disabled="wipeText !== 'DELETE' || busy" @click="wipeAll">{{ t( 'Delete everything' ) }}</button></div>
		</Modal>
	</div>
</template>
