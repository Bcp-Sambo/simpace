<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import { api, downloadCsv } from '../api';
import { t, num, fmtTime, fmtDay } from '../i18n';
import { toast, app } from '../store';
import PageHeader from '../components/PageHeader.vue';
import StateChip from '../components/StateChip.vue';
import Avatar from '../components/Avatar.vue';

const props = defineProps( { params: Array } );
const id = Number( props.params[ 1 ] );
const c = ref( null );
const msgs = ref( { items: [], total: 0 } );
const state = ref( '' );
const search = ref( '' );
const page = ref( 1 );
const error = ref( '' );
const busy = ref( false );
const PER = 25;

async function exportResults() {
	try {
		const r = await api( `/campaigns/${ id }/export` );
		downloadCsv( r.filename, r.csv );
	} catch ( e ) {
		toast( e.message, 'error' );
	}
}
async function loadCampaign() {
	try {
		c.value = await api( '/campaigns/' + id );
	} catch ( e ) {
		error.value = e.message;
	}
}
async function loadMessages() {
	try {
		msgs.value = await api( `/campaigns/${ id }/messages`, { query: { state: state.value, search: search.value, page: page.value, per_page: PER } } );
	} catch ( e ) {
		error.value = e.message;
	}
}
function load() {
	loadCampaign();
	loadMessages();
}
const refreshing = ref( false );
async function refresh() {
	refreshing.value = true;
	await Promise.all( [ loadCampaign(), loadMessages() ] );
	refreshing.value = false;
}
let timer, st;
onMounted( () => {
	load();
	// Keep updating while anything is still in flight (including "Sent" waiting for a delivery report).
	timer = setInterval( () => document.visibilityState === 'visible' && c.value && ( [ 'sending', 'paused', 'scheduled' ].includes( c.value.status ) || ( c.value.counts.sent || 0 ) + ( c.value.counts.queued || 0 ) > 0 ) && load(), 5000 );
} );
onBeforeUnmount( () => clearInterval( timer ) );

function pick( s ) {
	state.value = s;
	page.value = 1;
	loadMessages();
}
function onSearch() {
	clearTimeout( st );
	st = setTimeout( () => { page.value = 1; loadMessages(); }, 300 );
}
function goto( p ) {
	page.value = p;
	loadMessages();
}

async function act( action, ok ) {
	busy.value = true;
	try {
		c.value = await api( `/campaigns/${ id }/${ action }`, { method: 'POST' } );
		toast( ok );
		loadMessages();
	} catch ( e ) {
		toast( e.message, 'error' );
	} finally {
		busy.value = false;
	}
}
async function cancel() {
	if ( window.confirm( t( 'Cancel this campaign? Messages not yet sent will not be sent.' ) ) ) await act( 'cancel', t( 'Campaign cancelled.' ) );
}
async function retryOne( m ) {
	try {
		await api( `/messages/${ m.id }/retry`, { method: 'POST' } );
		toast( t( 'Message queued for another try.' ) );
		load();
	} catch ( e ) {
		toast( e.message, 'error' );
	}
}
async function remove() {
	if ( ! window.confirm( t( 'Delete this campaign and its message records?' ) ) ) return;
	try {
		await api( '/campaigns/' + id, { method: 'DELETE' } );
		window.location.hash = '#/campaigns';
	} catch ( e ) {
		toast( e.message, 'error' );
	}
}

const counts = computed( () => ( c.value ? c.value.counts : {} ) );
const waiting = computed( () => ( counts.value.pending || 0 ) + ( counts.value.queued || 0 ) );
const failedN = computed( () => ( counts.value.failed || 0 ) + ( counts.value.expired || 0 ) + ( counts.value.unknown || 0 ) );
const total = computed( () => ( c.value ? c.value.total : 0 ) );
const seg = ( n ) => ( total.value ? ( 100 * ( n || 0 ) ) / total.value : 0 );
const chips = computed( () => [
	[ '', t( 'All' ), total.value ],
	[ 'delivered', t( 'Delivered' ), counts.value.delivered ],
	[ 'sent', t( 'Sent' ), counts.value.sent ],
	[ 'queued', t( 'Queued' ), waiting.value ],
	[ 'failed', t( 'Failed' ), counts.value.failed ],
	[ 'expired', t( 'Expired' ), counts.value.expired ],
] );
const pages = computed( () => Math.max( 1, Math.ceil( msgs.value.total / PER ) ) );
const reason = ( m ) => m.last_error || '—';
const canRetry = ( m ) => [ 'failed', 'expired', 'unknown' ].includes( m.state );
</script>

<template>
	<div>
		<PageHeader :title="t( 'Campaign' )" :subtitle="t( 'Per-recipient delivery, updated as the phone reports back' )" :show-status="false">
			<button type="button" class="btn" :disabled="refreshing" @click="refresh">{{ refreshing ? t( 'Refreshing…' ) : t( 'Refresh' ) }}</button>
			<a href="#/campaigns" class="btn no-underline">{{ t( 'All campaigns' ) }}</a>
		</PageHeader>
		<div class="space-y-5 p-8">
			<p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-red-800" role="alert">{{ error }}</p>
			<template v-if="c">
				<section class="sp-card flex flex-wrap items-center justify-between gap-4 p-5">
					<div>
						<div class="flex items-center gap-3"><h2 class="text-xl font-extrabold">{{ c.title }}</h2><StateChip :state="c.status" /></div>
						<p class="mt-1 text-sm text-slate-600">{{ c.status === 'scheduled' && c.scheduled_at ? t( 'Scheduled for %s', fmtDay( c.scheduled_at ) ) + ' · ' : ( c.started_at ? t( 'Started %s', fmtDay( c.started_at ) ) + ' · ' : '' ) }}{{ t( '%d recipients', c.total ) }} · {{ t( 'groups of %d', ( app.status && app.status.chunk_size ) || 20 ) }}</p>
					</div>
					<div class="flex flex-wrap gap-2">
						<button v-if="c.status !== 'draft'" type="button" class="btn" @click="exportResults">{{ t( 'Export results' ) }}</button>
						<button v-if="c.status === 'sending'" type="button" class="btn" :disabled="busy" @click="act( 'pause', t( 'Campaign paused.' ) )">{{ t( 'Pause' ) }}</button>
						<button v-if="c.status === 'paused'" type="button" class="btn" :disabled="busy" @click="act( 'resume', t( 'Campaign resumed.' ) )">{{ t( 'Resume' ) }}</button>
						<button v-if="c.status === 'scheduled'" type="button" class="btn" :disabled="busy" @click="act( 'resume', t( 'Campaign started.' ) )">{{ t( 'Send now' ) }}</button>
						<button v-if="[ 'sending', 'paused', 'scheduled' ].includes( c.status )" type="button" class="btn btn-danger" :disabled="busy" @click="cancel">{{ t( 'Cancel' ) }}</button>
						<button v-if="failedN && c.status !== 'draft'" type="button" class="btn btn-primary" :disabled="busy" @click="act( 'retry-failed', t( 'Failed messages queued for another try.' ) )">{{ t( 'Retry %d failed', failedN ) }}</button>
						<button v-if="![ 'sending' ].includes( c.status )" type="button" class="btn btn-danger" @click="remove">{{ t( 'Delete' ) }}</button>
					</div>
				</section>

				<section class="sp-card p-5" :aria-label="t( 'Progress' )">
					<div class="mb-3 flex justify-between"><h2 class="text-base font-bold">{{ t( 'Progress' ) }}</h2><span class="text-sm text-slate-600">{{ waiting ? t( '%d still waiting', waiting ) : t( 'Nothing waiting' ) }}</span></div>
					<div class="flex h-3.5 overflow-hidden rounded-full bg-slate-200" role="img" :aria-label="t( '%d delivered, %d sent, %d waiting, %d failed', counts.delivered || 0, counts.sent || 0, waiting, failedN )">
						<div class="bg-teal" :style="{ width: seg( counts.delivered ) + '%' }"></div>
						<div class="bg-blue-500" :style="{ width: seg( counts.sent ) + '%' }"></div>
						<div class="bg-slate-300" :style="{ width: seg( waiting ) + '%' }"></div>
						<div class="bg-amber" :style="{ width: seg( ( counts.expired || 0 ) + ( counts.unknown || 0 ) ) + '%' }"></div>
						<div class="bg-red-500" :style="{ width: seg( counts.failed ) + '%' }"></div>
					</div>
					<div class="mt-4 grid grid-cols-2 gap-4 md:grid-cols-4">
						<div class="flex items-center gap-3"><StateChip state="delivered" /><span class="text-2xl font-extrabold">{{ num( counts.delivered ) }}</span></div>
						<div class="flex items-center gap-3"><StateChip state="sent" /><span class="text-2xl font-extrabold">{{ num( counts.sent ) }}</span></div>
						<div class="flex items-center gap-3"><StateChip state="queued" /><span class="text-2xl font-extrabold">{{ num( waiting ) }}</span></div>
						<div class="flex items-center gap-3"><StateChip state="failed" /><span class="text-2xl font-extrabold">{{ num( counts.failed ) }}</span></div>
					</div>
				</section>

				<section class="sp-card overflow-hidden">
					<div class="flex flex-wrap items-center justify-between gap-3 p-5">
						<div class="flex flex-wrap gap-2" role="group" :aria-label="t( 'Filter by state' )">
							<button v-for="x in chips" :key="x[ 0 ]" type="button" class="tab" :aria-pressed="state === x[ 0 ]" @click="pick( x[ 0 ] )">{{ x[ 1 ] }} {{ num( x[ 2 ] ) }}</button>
						</div>
						<div class="w-72"><label class="sr-only" for="cd-search">{{ t( 'Search name or number' ) }}</label><input id="cd-search" v-model="search" class="input" type="search" :placeholder="t( 'Search name or number' )" @input="onSearch" /></div>
					</div>
					<div class="overflow-x-auto">
						<table>
							<thead><tr><th class="th">{{ t( 'Recipient' ) }}</th><th class="th">{{ t( 'Number' ) }}</th><th class="th">{{ t( 'State' ) }}</th><th class="th text-right">{{ t( 'Attempts' ) }}</th><th class="th">{{ t( 'Updated' ) }}</th><th class="th">{{ t( 'Reason' ) }}</th><th class="th"></th></tr></thead>
							<tbody>
								<tr v-for="m in msgs.items" :key="m.id">
									<td class="td"><div class="flex items-center gap-3 font-semibold"><Avatar :first="m.first_name" :last="m.last_name" />{{ ( ( m.first_name || '' ) + ' ' + ( m.last_name || '' ) ).trim() || '—' }}</div></td>
									<td class="td">{{ m.phone_e164 }}</td>
									<td class="td"><StateChip :state="m.state" /></td>
									<td class="td text-right">{{ m.attempts }}</td>
									<td class="td">{{ [ 'pending', 'queued' ].includes( m.state ) ? t( 'Waiting' ) : fmtTime( m.updated_at ) }}</td>
									<td class="td">{{ reason( m ) }}<span v-if="m.next_attempt_at" class="block text-xs text-slate-600">{{ t( 'Retry scheduled %s', fmtTime( m.next_attempt_at ) ) }}</span></td>
									<td class="td"><button v-if="canRetry( m )" type="button" class="link" @click="retryOne( m )">{{ t( 'Retry' ) }}</button></td>
								</tr>
								<tr v-if="!msgs.items.length"><td class="td text-center text-slate-600" colspan="7">{{ t( 'No messages match.' ) }}</td></tr>
							</tbody>
						</table>
					</div>
					<div v-if="pages > 1" class="flex items-center justify-between p-4 text-sm text-slate-600">
						<span>{{ t( 'Page %d of %d', page, pages ) }}</span>
						<span class="flex gap-2"><button type="button" class="btn btn-sm" :disabled="page <= 1" @click="goto( page - 1 )">{{ t( 'Previous' ) }}</button><button type="button" class="btn btn-sm" :disabled="page >= pages" @click="goto( page + 1 )">{{ t( 'Next' ) }}</button></span>
					</div>
				</section>
			</template>
		</div>
	</div>
</template>
