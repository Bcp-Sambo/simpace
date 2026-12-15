<script setup>
import { ref, computed, onMounted } from 'vue';
import { api } from '../api';
import { t } from '../i18n';
import { app, toast } from '../store';
import { useSettings, copyText } from '../settings';
import PageHeader from '../components/PageHeader.vue';
import Icon from '../components/Icon.vue';
import TestMessage from '../components/TestMessage.vue';

const { s, drivers, password, error, saving, testing, test, webhook, load, save, testConnection, fromConstants } = useSettings();
const step = ref( 1 );
const checklist = ref( [ false, false, false, false ] );
const showTest = ref( false );
const registered = ref( false );

onMounted( load );

const steps = computed( () => [ t( 'Install the app' ), t( 'Connect' ), t( 'Set safe limits' ), t( 'Send a test' ) ] );
const items = computed( () => [
	t( 'SMSGate app installed on the phone' ),
	t( 'Cloud server on, Local server off' ),
	t( 'Start on boot is on' ),
	t( 'Battery set to unrestricted' ),
	t( 'RCS chat features off in the phone\'s Messages app (so replies arrive as SMS)' ),
] );
const driverLabel = ( d ) => ( { smsgate: t( 'SMSGate cloud (api.sms-gate.app)' ), mock: t( 'Mock gateway (testing only)' ) }[ d ] || d );

async function next() {
	if ( step.value === 3 && ! ( await save( {}, true ) ) ) return;
	step.value++;
}
async function registerHooks() {
	try {
		await api( '/settings/register-webhooks', { method: 'POST' } );
		registered.value = true;
		toast( t( 'Webhooks registered with the gateway.' ) );
	} catch ( e ) {
		toast( e.message, 'error' );
	}
}
async function finish() {
	if ( await save( { setup_done: true }, true ) ) window.location.hash = '#/dashboard';
}
const mock = computed( () => s.value && s.value.gateway_driver === 'mock' );
</script>

<template>
	<div>
		<PageHeader :title="t( 'Set up SIMPace' )" :subtitle="t( 'Four short steps. You can finish them in about ten minutes.' )" :show-status="false" />
		<div v-if="s" class="space-y-5 p-8">
			<ol class="sp-card m-0 flex list-none items-center gap-4 p-6" :aria-label="t( 'Setup steps' )">
				<template v-for="( label, i ) in steps" :key="label">
					<li class="flex items-center gap-3 font-bold" :aria-current="step === i + 1 ? 'step' : null">
						<span class="flex h-9 w-9 items-center justify-center rounded-full border text-sm" :class="step > i + 1 ? 'border-teal bg-teal text-white' : step === i + 1 ? 'border-indigo bg-indigo text-white' : 'border-slate-300 text-slate-700'"><Icon v-if="step > i + 1" name="check" :size="18" /><template v-else>{{ i + 1 }}</template></span>{{ label }}
					</li>
					<li v-if="i < 3" class="h-0.5 flex-1" :class="step > i + 1 ? 'bg-teal' : 'bg-slate-200'" aria-hidden="true"></li>
				</template>
			</ol>
			<p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-red-800" role="alert">{{ error }}</p>

			<div class="grid gap-5 xl:grid-cols-[1fr_400px]">
				<section class="sp-card p-7">
					<template v-if="step === 1">
						<h2 class="text-xl font-extrabold">{{ t( 'Install the app on your phone' ) }}</h2>
						<p class="mb-4 mt-1 text-slate-600">{{ t( 'SIMPace sends through the free, open-source SMSGate app on a spare Android phone with a SIM card. Install it, then tick each item once done.' ) }}</p>
						<ul class="m-0 list-none space-y-3 p-0">
							<li v-for="( label, i ) in items" :key="i"><label class="flex items-center gap-3"><input v-model="checklist[ i ]" type="checkbox" class="h-5 w-5" />{{ label }}</label></li>
						</ul>
					</template>

					<template v-if="step === 2">
						<h2 class="text-xl font-extrabold">{{ t( 'Connect to your gateway' ) }}</h2>
						<p class="mb-4 mt-1 text-slate-600">{{ t( 'Enter the SMSGate login you created in the phone app. It is stored encrypted on your site and never leaves it except to reach the gateway.' ) }}</p>
						<div class="grid gap-4 md:grid-cols-2">
							<div><label class="label" for="w-driver">{{ t( 'Gateway' ) }}</label><select id="w-driver" v-model="s.gateway_driver" class="input"><option v-for="d in drivers" :key="d" :value="d">{{ driverLabel( d ) }}</option></select></div>
							<div><label class="label" for="w-url">{{ t( 'Base URL' ) }}</label><input id="w-url" v-model="s.base_url" class="input" type="url" /></div>
							<div><label class="label" for="w-user">{{ t( 'Username' ) }}</label><input id="w-user" v-model="s.username" class="input" autocomplete="off" :disabled="fromConstants" /></div>
							<div><label class="label" for="w-pass">{{ t( 'Password' ) }}</label><input id="w-pass" v-model="password" class="input" type="password" autocomplete="new-password" :disabled="fromConstants" :placeholder="s.password_set ? t( 'Saved. Type to replace.' ) : ''" /><p class="hint">{{ t( 'Prefer wp-config.php? Define SIMPACE_GATEWAY_USER and SIMPACE_GATEWAY_PASS instead.' ) }}</p></div>
						</div>
						<div v-if="test" class="mt-4 rounded-lg border px-4 py-3" :class="test.ok ? 'border-green-300 bg-green-50 text-green-900' : 'border-red-300 bg-red-50 text-red-900'" role="status"><strong>{{ test.ok ? t( 'Connected.' ) : t( 'Not connected.' ) }}</strong> {{ test.message }}</div>
						<div class="mt-4"><button type="button" class="btn" :disabled="testing" @click="testConnection">{{ testing ? t( 'Testing…' ) : t( 'Test connection' ) }}</button></div>
					</template>

					<template v-if="step === 3">
						<h2 class="text-xl font-extrabold">{{ t( 'Set safe limits' ) }}</h2>
						<p class="mb-4 mt-1 text-slate-600">{{ t( 'These defaults protect the SIM from carrier limits. You can change them later in Settings.' ) }}</p>
						<div class="grid gap-4 md:grid-cols-3">
							<div><label class="label" for="l-cc">{{ t( 'Default country code' ) }}</label><input id="l-cc" v-model="s.country_code" class="input" /></div>
							<div><label class="label" for="l-prefix">{{ t( 'Message prefix' ) }}</label><input id="l-prefix" v-model="s.prefix" class="input" maxlength="60" /></div>
							<div><label class="label" for="l-chunk">{{ t( 'Messages released at a time' ) }}</label><input id="l-chunk" v-model="s.chunk_size" class="input" type="number" min="1" max="100" /></div>
							<div><label class="label" for="l-qs">{{ t( 'Quiet hours start' ) }}</label><input id="l-qs" v-model="s.quiet_start" class="input" type="time" /></div>
							<div><label class="label" for="l-qe">{{ t( 'Quiet hours end' ) }}</label><input id="l-qe" v-model="s.quiet_end" class="input" type="time" /></div>
							<div><label class="label" for="l-ttl">{{ t( 'Message expiry (hours)' ) }}</label><input id="l-ttl" v-model="s.ttl_hours" class="input" type="number" min="1" max="72" /></div>
						</div>
					</template>

					<template v-if="step === 4">
						<h2 class="text-xl font-extrabold">{{ t( 'Send a test' ) }}</h2>
						<p class="mb-4 mt-1 text-slate-600">{{ t( 'First tell the gateway where to send delivery reports, then send one message to your own number.' ) }}</p>
						<code class="mb-3 block break-all rounded-lg bg-slate-100 p-3 text-xs">{{ webhook.replace( /(webhook\/)[A-Za-z0-9]+/, '$1••••••••••••••••' ) }}</code>
						<div class="mb-5 flex flex-wrap gap-2"><button type="button" class="btn btn-sm" @click="copyText( webhook )">{{ t( 'Copy address' ) }}</button><button type="button" class="btn btn-sm" @click="registerHooks">{{ registered ? t( 'Registered' ) : t( 'Register with gateway' ) }}</button></div>
						<p v-if="!( app.status && app.status.system.https ) && !mock" class="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ t( 'This site is not on HTTPS, so the gateway cannot deliver reports to it. Messages will still send, but delivery status will not update.' ) }}</p>
						<button type="button" class="btn btn-primary" @click="showTest = true">{{ t( 'Send a test message' ) }}</button>
					</template>

					<div class="mt-7 flex justify-between">
						<button type="button" class="btn" :disabled="step === 1" @click="step--">{{ t( 'Back' ) }}</button>
						<button v-if="step < 4" type="button" class="btn btn-primary" :disabled="saving" @click="next">{{ step === 2 ? t( 'Continue to limits' ) : t( 'Continue' ) }}</button>
						<button v-else type="button" class="btn btn-primary" @click="finish">{{ t( 'Finish setup' ) }}</button>
					</div>
				</section>

				<div class="space-y-5 self-start">
					<section class="sp-card p-6">
						<h2 class="mb-3 text-lg font-bold">{{ t( 'Phone checklist' ) }}</h2>
						<ul class="m-0 list-none space-y-2 p-0"><li v-for="( label, i ) in items" :key="i" class="flex items-center gap-3"><span class="flex h-6 w-6 items-center justify-center rounded-full text-white" :class="checklist[ i ] ? 'bg-teal' : 'bg-slate-300'"><Icon name="check" :size="14" /></span>{{ label }}</li></ul>
					</section>
					<section class="sp-card p-6">
						<h2 class="mb-2 text-lg font-bold">{{ t( 'Live phone status' ) }}</h2>
						<p v-if="app.status" class="pill" :class="app.status.phone.state === 'online' ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-700'">{{ app.status.phone.state === 'online' ? t( 'Phone online' ) : app.status.phone.detail }}</p>
						<p class="mt-3 text-sm text-slate-600">{{ t( 'Sending speed uses the random pause set in the phone app, usually 8 to 20 seconds between messages.' ) }}</p>
					</section>
				</div>
			</div>
		</div>
		<TestMessage v-if="showTest" @close="showTest = false" />
	</div>
</template>
