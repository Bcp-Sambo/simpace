<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import { api } from '../api';
import { t, num, fmtDay } from '../i18n';
import { toast } from '../store';
import PageHeader from '../components/PageHeader.vue';
import StateChip from '../components/StateChip.vue';

const data = ref( null );
const tab = ref( 'all' );
const error = ref( '' );

async function load() {
	try {
		data.value = await api( '/campaigns', { query: { status: tab.value === 'all' ? '' : tab.value } } );
		error.value = '';
	} catch ( e ) {
		error.value = e.message;
	}
}
let timer;
onMounted( () => {
	load();
	timer = setInterval( () => document.visibilityState === 'visible' && load(), 8000 );
} );
onBeforeUnmount( () => clearInterval( timer ) );

const tabs = computed( () => {
	const c = data.value ? data.value.tabs : {};
	return [
		[ 'all', t( 'All' ), c.all ],
		[ 'sending', t( 'Running' ), c.sending ],
		[ 'scheduled', t( 'Scheduled' ), c.scheduled ],
		[ 'paused', t( 'Paused' ), c.paused ],
		[ 'done', t( 'Completed' ), c.done ],
		[ 'draft', t( 'Drafts' ), c.draft ],
	];
} );
function pick( id ) {
	tab.value = id;
	load();
}
const pct = ( c ) => ( c.total > 0 ? Math.round( ( 100 * c.finished ) / c.total ) : 0 );
async function resume( c ) {
	try {
		await api( `/campaigns/${ c.id }/resume`, { method: 'POST' } );
		toast( t( 'Campaign resumed.' ) );
		load();
	} catch ( e ) {
		toast( e.message, 'error' );
	}
}
</script>

<template>
	<div>
		<PageHeader :title="t( 'Campaigns' )" :subtitle="t( 'Every send, with live progress and one-click pause' )" :show-status="false">
			<a href="#/compose" class="btn btn-primary no-underline">{{ t( 'New campaign' ) }}</a>
		</PageHeader>
		<div class="space-y-4 p-8">
			<p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-red-800" role="alert">{{ error }}</p>
			<div class="flex flex-wrap gap-2" role="group" :aria-label="t( 'Filter by status' )">
				<button v-for="x in tabs" :key="x[ 0 ]" type="button" class="tab" :aria-pressed="tab === x[ 0 ]" @click="pick( x[ 0 ] )">{{ x[ 1 ] }} {{ x[ 2 ] || 0 }}</button>
			</div>
			<div class="sp-card overflow-x-auto">
				<table v-if="data && data.items.length">
					<thead><tr><th class="th">{{ t( 'Campaign' ) }}</th><th class="th">{{ t( 'Status' ) }}</th><th class="th">{{ t( 'Progress' ) }}</th><th class="th text-right">{{ t( 'Recipients' ) }}</th><th class="th text-right">{{ t( 'Delivered' ) }}</th><th class="th text-right">{{ t( 'Failed' ) }}</th><th class="th">{{ t( 'Started' ) }}</th><th class="th"><span class="sr-only">{{ t( 'Actions' ) }}</span></th></tr></thead>
					<tbody>
						<tr v-for="c in data.items" :key="c.id">
							<td class="td font-semibold">{{ c.title }}</td>
							<td class="td"><StateChip :state="c.status" /></td>
							<td class="td"><div class="h-2 w-36 overflow-hidden rounded-full bg-slate-200"><div class="h-full" :class="c.status === 'paused' ? 'bg-amber' : 'bg-teal'" :style="{ width: pct( c ) + '%' }"></div></div><div class="text-xs text-slate-600">{{ pct( c ) }}%</div></td>
							<td class="td text-right">{{ num( c.total ) }}</td>
							<td class="td text-right">{{ num( c.delivered ) }}</td>
							<td class="td text-right font-semibold" :class="Number( c.failed ) ? 'text-red-700' : ''">{{ num( c.failed ) }}</td>
							<td class="td">{{ c.status === 'draft' ? t( 'Not sent' ) : ( c.status === 'scheduled' && c.scheduled_at ? t( 'Scheduled for %s', fmtDay( c.scheduled_at ) ) : fmtDay( c.started_at || c.created_at ) ) }}</td>
							<td class="td">
								<button v-if="c.status === 'paused'" type="button" class="link" @click="resume( c )">{{ t( 'Resume' ) }}</button>
								<a v-else-if="c.status === 'draft'" :href="'#/compose/' + c.id" class="link">{{ t( 'Edit' ) }}</a>
								<a v-else :href="'#/campaigns/' + c.id" class="link">{{ t( 'Open' ) }}</a>
							</td>
						</tr>
					</tbody>
				</table>
				<p v-else-if="data" class="p-8 text-center text-slate-600">{{ t( 'No campaigns here yet.' ) }}</p>
				<p v-else class="p-8 text-slate-600">{{ t( 'Loading…' ) }}</p>
			</div>
		</div>
	</div>
</template>
