<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import { app, refreshStatus, toast } from './store';
import { t, ago } from './i18n';
import { api } from './api';
import Icon from './components/Icon.vue';
import Logo from './components/Logo.vue';
import Dashboard from './views/Dashboard.vue';
import Compose from './views/Compose.vue';
import Campaigns from './views/Campaigns.vue';
import CampaignDetail from './views/CampaignDetail.vue';
import Contacts from './views/Contacts.vue';
import ImportContacts from './views/ImportContacts.vue';
import Groups from './views/Groups.vue';
import Logs from './views/Logs.vue';
import Inbox from './views/Inbox.vue';
import Health from './views/Health.vue';
import Reports from './views/Reports.vue';
import WooSync from './views/WooSync.vue';
import Settings from './views/Settings.vue';
import Setup from './views/Setup.vue';

const hash = ref( window.location.hash || '' );
function onHash() {
	hash.value = window.location.hash || '';
	window.scrollTo( 0, 0 );
}

const parts = computed( () => hash.value.replace( /^#\/?/, '' ).split( '/' ).filter( Boolean ) );
const first = computed( () => {
	if ( parts.value[ 0 ] ) return parts.value[ 0 ];
	return app.status && ! app.status.configured && ! app.status.setup_done && app.caps.settings ? 'setup' : 'dashboard';
} );
const views = { dashboard: Dashboard, compose: Compose, campaigns: Campaigns, contacts: Contacts, groups: Groups, inbox: Inbox, health: Health, reports: Reports, logs: Logs, settings: Settings, setup: Setup };
const view = computed( () => {
	if ( first.value === 'campaigns' && parts.value[ 1 ] ) return CampaignDetail;
	if ( first.value === 'contacts' && parts.value[ 1 ] === 'import' ) return ImportContacts;
	if ( first.value === 'contacts' && parts.value[ 1 ] === 'woocommerce' ) return WooSync;
	return views[ first.value ] || Dashboard;
} );
const viewKey = computed( () => parts.value.join( '/' ) || first.value );

const nav = computed( () => {
	const c = app.caps;
	return [
		{ id: 'dashboard', label: t( 'Dashboard' ), icon: 'dashboard', show: c.send },
		{ id: 'compose', label: t( 'Compose' ), icon: 'compose', show: c.send },
		{ id: 'campaigns', label: t( 'Campaigns' ), icon: 'campaigns', show: c.send, badge: app.nav.campaigns },
		{ id: 'contacts', label: t( 'Contacts' ), icon: 'contacts', show: c.contacts },
		{ id: 'groups', label: t( 'Groups' ), icon: 'groups', show: c.contacts || c.send },
		{ id: 'inbox', label: t( 'Inbox' ), icon: 'inbox', show: c.send, badge: app.status && app.status.unread_inbox },
		{ id: 'reports', label: t( 'Reports' ), icon: 'reports', show: c.send },
		{
			id: 'settings',
			label: t( 'Settings' ),
			icon: 'settings',
			children: [
				{ id: 'settings', label: t( 'General' ), show: c.settings },
				{ id: 'health', label: t( 'Health' ), show: c.settings },
				{ id: 'logs', label: t( 'Logs' ), show: c.send },
			],
		},
	]
		.map( ( n ) => ( n.children ? { ...n, children: n.children.filter( ( x ) => x.show ) } : n ) )
		.filter( ( n ) => ( n.children ? n.children.length > 0 : n.show ) )
		.map( ( n ) => ( n.children ? { ...n, href: n.children[ 0 ].id } : { ...n, href: n.id } ) );
} );

const isActive = ( n ) => ( n.children ? n.children.some( ( x ) => x.id === first.value ) : first.value === n.id );

const phone = computed( () => app.status && app.status.phone );
const phoneLabel = computed( () => {
	if ( ! phone.value ) return '';
	return { online: t( 'Phone online' ), offline: t( 'Phone offline' ), unknown: t( 'Phone not checked' ), unconfigured: t( 'Not connected' ) }[ phone.value.state ];
} );
const phoneColor = computed( () => ( { online: 'text-green-700', offline: 'text-red-700' }[ phone.value && phone.value.state ] || 'text-slate-700' ) );
const dotColor = computed( () => ( { online: 'bg-green-500', offline: 'bg-red-500' }[ phone.value && phone.value.state ] || 'bg-slate-400' ) );

const checking = ref( false );
async function checkPhone() {
	checking.value = true;
	try {
		app.status = await api( '/phone/check', { method: 'POST' } );
	} catch ( e ) {
		toast( e.message, 'error' );
	} finally {
		checking.value = false;
	}
}

async function clearAlert( resume ) {
	try {
		await api( '/sim-alert/clear', { method: 'POST', body: { resume } } );
		await refreshStatus();
	} catch ( e ) {
		toast( e.message, 'error' );
	}
}

async function pollNav() {
	if ( ! app.caps.send ) return;
	try {
		const r = await api( '/campaigns' );
		app.nav.campaigns = r.tabs.sending || 0;
	} catch ( e ) { /* ignore */ }
}
let timer;
onMounted( () => {
	window.addEventListener( 'hashchange', onHash );
	refreshStatus();
	pollNav();
	timer = setInterval( () => {
		if ( document.visibilityState === 'visible' ) { refreshStatus(); pollNav(); }
	}, 30000 );
} );
onBeforeUnmount( () => {
	window.removeEventListener( 'hashchange', onHash );
	clearInterval( timer );
} );
</script>

<template>
	<div class="flex min-h-[calc(100vh-32px)]">
		<nav class="sticky top-8 flex h-[calc(100vh-32px)] w-[232px] shrink-0 flex-col self-start overflow-y-auto border-r border-slate-200 bg-white px-3.5 py-5 max-[782px]:top-[46px] max-[782px]:h-[calc(100vh-46px)]" :aria-label="t( 'SIMPace' )">
			<div class="mb-6 px-2"><Logo /></div>
			<ul class="m-0 flex list-none flex-col gap-1 p-0">
				<li v-for="n in nav" :key="n.id">
					<a :href="'#/' + n.href" class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-[15px] font-semibold no-underline" :class="isActive( n ) ? 'bg-indigo-50 text-indigo' : 'text-slate-700 hover:bg-slate-50'" :aria-current="first === n.id ? 'page' : null">
						<Icon :name="n.icon" :size="19" />
						<span class="flex-1">{{ n.label }}</span>
						<span v-if="n.badge" class="rounded-full bg-indigo px-2 py-0.5 text-xs font-bold text-white" :aria-label="n.id === 'inbox' ? t( '%d unread', n.badge ) : t( '%d running', n.badge )">{{ n.badge }}</span>
					</a>
					<ul v-if="n.children && isActive( n )" class="m-0 mt-1 flex list-none flex-col gap-0.5 p-0 pl-9">
						<li v-for="ch in n.children" :key="ch.id"><a :href="'#/' + ch.id" class="block rounded-md px-3 py-1.5 text-sm font-semibold no-underline" :class="first === ch.id ? 'text-indigo' : 'text-slate-600 hover:text-slate-900'" :aria-current="first === ch.id ? 'page' : undefined">{{ ch.label }}</a></li>
					</ul>
				</li>
			</ul>
			<div class="mt-auto">
				<a v-if="app.caps.settings" href="#/setup" class="mb-3 block px-3 text-sm font-semibold text-slate-800 no-underline hover:underline">{{ t( 'Setup guide' ) }}</a>
				<div v-if="phone" class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs text-slate-700" role="status">
					<div class="mb-0.5 flex items-center gap-2 text-[13px] font-bold" :class="phoneColor"><span class="h-2 w-2 rounded-full" :class="dotColor"></span>{{ phoneLabel }}</div>
					<div>{{ app.status.mock ? t( 'Mock gateway (no real phone)' ) : phone.detail }}</div>
					<div v-if="app.status.last_webhook" class="mt-0.5">{{ t( 'Last report %s', ago( app.status.last_webhook ) ) }}</div>
					<div v-if="!app.status.mock && phone.checked_at" class="mt-0.5">{{ t( 'Checked %s', ago( phone.checked_at ) ) }} · <button type="button" class="cursor-pointer border-0 bg-transparent p-0 font-semibold text-indigo underline" :disabled="checking" @click="checkPhone">{{ checking ? t( 'Checking…' ) : t( 'Check now' ) }}</button></div>
				</div>
			</div>
		</nav>

		<main class="min-w-0 flex-1">
			<div v-if="app.status && app.status.mock" class="bg-amber-50 px-8 py-2 text-sm text-amber-900" role="note">
				{{ t( 'Test mode: the mock gateway is selected. No real SMS are sent.' ) }}
			</div>
			<div v-if="app.status && app.status.phone && app.status.phone.state === 'offline' && !app.status.mock" class="flex flex-wrap items-center justify-between gap-3 bg-red-50 px-8 py-3 text-sm text-red-900" role="alert">
				<span><strong>{{ t( 'The phone looks offline.' ) }}</strong> {{ app.status.phone.detail }}. {{ t( 'Messages wait in the queue until it is back. Check it is on, charged and online, and that the SMSGate app is running.' ) }}</span>
				<button type="button" class="btn btn-sm" :disabled="checking" @click="checkPhone">{{ t( 'Check now' ) }}</button>
			</div>
			<div v-if="app.status && app.status.sim_alert" class="flex flex-wrap items-center justify-between gap-3 bg-red-50 px-8 py-3 text-sm text-red-900" role="alert">
				<span><strong>{{ t( 'Sending paused: the phone may be out of airtime or have no signal.' ) }}</strong> {{ t( '%d messages in a row failed with a phone radio error. This is a guess from the failures, not a balance check.', app.status.sim_alert.count ) }}</span>
				<span class="flex gap-2"><button type="button" class="btn btn-sm" @click="clearAlert( true )">{{ t( 'I fixed it, resume' ) }}</button><button type="button" class="btn btn-sm" @click="clearAlert( false )">{{ t( 'Dismiss, keep paused' ) }}</button></span>
			</div>
			<component :is="view" :key="viewKey" :params="parts" />
		</main>

		<div class="fixed bottom-6 right-6 z-[100001] flex flex-col gap-2" aria-live="polite">
			<div v-for="x in app.toasts" :key="x.id" class="max-w-sm rounded-lg px-4 py-3 text-sm font-semibold text-white shadow-lg" :class="x.kind === 'error' ? 'bg-red-700' : 'bg-indigo'" :role="x.kind === 'error' ? 'alert' : 'status'">{{ x.message }}</div>
		</div>
	</div>
</template>
