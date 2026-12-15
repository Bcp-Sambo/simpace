<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import { api, downloadCsv } from '../api';
import { t, fmtTime } from '../i18n';
import { app, toast } from '../store';
import PageHeader from '../components/PageHeader.vue';
import StateChip from '../components/StateChip.vue';

const tab = ref( 'messages' );
const state = ref( '' );
const search = ref( '' );
const page = ref( 1 );
const data = ref( { items: [], total: 0 } );
const error = ref( '' );
const PER = 25;
let timer, st;

if ( app.hint && app.hint.logsState ) {
	state.value = app.hint.logsState;
	app.hint = null;
}
async function load() {
	try {
		data.value = await api( tab.value === 'messages' ? '/logs/messages' : '/logs/events', { query: { state: state.value, search: search.value, page: page.value, per_page: PER } } );
		error.value = '';
	} catch ( e ) {
		error.value = e.message;
	}
}
onMounted( () => {
	load();
	timer = setInterval( () => document.visibilityState === 'visible' && load(), 10000 );
} );
onBeforeUnmount( () => clearInterval( timer ) );
function setTab( x ) {
	tab.value = x;
	page.value = 1;
	load();
}
function setState( s ) {
	state.value = s;
	page.value = 1;
	load();
}
function onSearch() {
	clearTimeout( st );
	st = setTimeout( () => {
		page.value = 1;
		load();
	}, 300 );
}
function go( p ) {
	page.value = p;
	load();
}
async function exportCsv() {
	try {
		const r = await api( '/logs/export', { query: { state: state.value, search: search.value } } );
		downloadCsv( r.filename, r.csv );
	} catch ( e ) {
		toast( e.message, 'error' );
	}
}
const states = computed( () => [ [ '', t( 'All' ) ], [ 'delivered', t( 'Delivered' ) ], [ 'sent', t( 'Sent' ) ], [ 'queued', t( 'Queued' ) ], [ 'failed', t( 'Failed' ) ], [ 'expired', t( 'Expired' ) ] ] );
const pages = computed( () => Math.max( 1, Math.ceil( data.value.total / PER ) ) );
const days = computed( () => ( app.status && app.status.retention_days ) || 30 );
function detail( m ) {
	if ( m.last_error ) return m.last_error;
	return { delivered: t( 'Delivery report received' ), sent: t( 'Accepted by the SIM' ), queued: t( 'Waiting for next group' ), pending: t( 'Waiting for next group' ), expired: t( 'Not delivered in time' ), unknown: t( 'No confirmation from the phone' ) }[ m.state ] || '';
}
function eventText( e ) {
	try {
		const p = JSON.parse( e.payload_json );
		return p.reason || p.event || '';
	} catch ( x ) {
		return '';
	}
}
</script>

<template>
	<div>
		<PageHeader :title="t( 'Logs' )" :subtitle="t( 'Every message and gateway event, kept for %d days', days )" :show-status="false">
			<button v-if="tab === 'messages'" type="button" class="btn" @click="exportCsv">{{ t( 'Export CSV' ) }}</button>
		</PageHeader>
		<div class="space-y-4 p-8">
			<div class="flex gap-2" role="group" :aria-label="t( 'Log type' )"><button type="button" class="tab" :aria-pressed="tab === 'messages'" @click="setTab( 'messages' )">{{ t( 'Messages' ) }}</button><button type="button" class="tab" :aria-pressed="tab === 'events'" @click="setTab( 'events' )">{{ t( 'Events' ) }}</button></div>
			<p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-red-800" role="alert">{{ error }}</p>
			<section class="sp-card overflow-hidden">
				<div v-if="tab === 'messages'" class="flex flex-wrap items-center justify-between gap-3 p-5">
					<div class="flex flex-wrap gap-2" role="group" :aria-label="t( 'Filter by state' )"><button v-for="s in states" :key="s[ 0 ]" type="button" class="tab" :aria-pressed="state === s[ 0 ]" @click="setState( s[ 0 ] )">{{ s[ 1 ] }}</button></div>
					<div class="w-72"><label class="sr-only" for="lg-search">{{ t( 'Search number or campaign' ) }}</label><input id="lg-search" v-model="search" class="input" type="search" :placeholder="t( 'Search number or campaign' )" @input="onSearch" /></div>
				</div>
				<div class="overflow-x-auto">
					<table v-if="tab === 'messages'">
						<thead><tr><th class="th">{{ t( 'Time' ) }}</th><th class="th">{{ t( 'Recipient' ) }}</th><th class="th">{{ t( 'Campaign' ) }}</th><th class="th">{{ t( 'State' ) }}</th><th class="th text-right">{{ t( 'Tries' ) }}</th><th class="th">{{ t( 'Detail' ) }}</th></tr></thead>
						<tbody>
							<tr v-for="m in data.items" :key="m.id"><td class="td">{{ fmtTime( m.updated_at ) }}</td><td class="td font-semibold">{{ m.phone_e164 }}</td><td class="td">{{ m.campaign || ( m.source === 'api' ? t( 'Developer API' ) : '—' ) }}</td><td class="td"><StateChip :state="m.state" /></td><td class="td text-right">{{ m.attempts }}</td><td class="td">{{ detail( m ) }}</td></tr>
							<tr v-if="!data.items.length"><td class="td py-10 text-center text-slate-600" colspan="6">{{ t( 'No messages yet.' ) }}</td></tr>
						</tbody>
					</table>
					<table v-else>
						<thead><tr><th class="th">{{ t( 'Time' ) }}</th><th class="th">{{ t( 'Event' ) }}</th><th class="th">{{ t( 'Message' ) }}</th><th class="th">{{ t( 'Detail' ) }}</th></tr></thead>
						<tbody>
							<tr v-for="e in data.items" :key="e.id"><td class="td">{{ fmtTime( e.received_at ) }}</td><td class="td font-semibold">{{ e.type }}</td><td class="td">{{ e.message_id || '—' }}</td><td class="td">{{ eventText( e ) }}</td></tr>
							<tr v-if="!data.items.length"><td class="td py-10 text-center text-slate-600" colspan="4">{{ t( 'No events yet.' ) }}</td></tr>
						</tbody>
					</table>
				</div>
				<div class="flex items-center justify-between p-4 text-sm text-slate-600"><span>{{ t( 'Page %d of %d', page, pages ) }}</span><span class="flex gap-2"><button type="button" class="btn btn-sm" :disabled="page <= 1" @click="go( page - 1 )">{{ t( 'Previous' ) }}</button><button type="button" class="btn btn-sm" :disabled="page >= pages" @click="go( page + 1 )">{{ t( 'Next' ) }}</button></span></div>
			</section>
		</div>
	</div>
</template>
