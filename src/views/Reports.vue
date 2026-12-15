<script setup>
import { ref, computed, onMounted } from 'vue';
import { api, downloadCsv } from '../api';
import { t, num } from '../i18n';
import { toast } from '../store';
import PageHeader from '../components/PageHeader.vue';

const from = ref( '' );
const to = ref( '' );
const data = ref( null );
const error = ref( '' );
const busy = ref( false );

async function load() {
	busy.value = true;
	try {
		data.value = await api( '/reports', { query: { from: from.value, to: to.value } } );
		from.value = data.value.range.from;
		to.value = data.value.range.to;
		error.value = '';
	} catch ( e ) {
		error.value = e.message;
	} finally {
		busy.value = false;
	}
}
onMounted( load );

async function exportCsv() {
	try {
		const r = await api( '/reports/export', { query: { from: from.value, to: to.value } } );
		downloadCsv( r.filename, r.csv );
	} catch ( e ) {
		toast( e.message, 'error' );
	}
}
function preset( days ) {
	const d = new Date();
	to.value = d.toLocaleDateString( 'en-CA' );
	d.setDate( d.getDate() - ( days - 1 ) );
	from.value = d.toLocaleDateString( 'en-CA' );
	load();
}
const max = computed( () => Math.max( 1, ...( data.value ? data.value.daily.map( ( d ) => d.total ) : [ 1 ] ) ) );
const pct = ( v ) => ( v === null || v === undefined ? '—' : v + '%' );
const delay = computed( () => {
	const s = data.value && data.value.totals.avg_delay;
	if ( s === null || s === undefined ) return '—';
	return s < 90 ? t( '%d seconds', s ) : t( '%d minutes', Math.round( s / 60 ) );
} );
const tiles = computed( () => ( data.value ? [
	[ t( 'Messages' ), num( data.value.totals.messages ) ],
	[ t( 'Delivered' ), num( data.value.totals.counts.delivered || 0 ) ],
	[ t( 'Delivery rate' ), pct( data.value.totals.delivery_rate ) ],
	[ t( 'Failed or expired' ), num( ( data.value.totals.counts.failed || 0 ) + ( data.value.totals.counts.expired || 0 ) ) ],
	[ t( 'Typical time to deliver' ), delay.value ],
	[ t( 'SMS segments used' ), num( data.value.totals.segments ) ],
] : [] ) );
</script>

<template>
	<div>
		<PageHeader :title="t( 'Reports' )" :subtitle="t( 'How your messages were delivered' )" :show-status="false">
			<button type="button" class="btn" :disabled="!data" @click="exportCsv">{{ t( 'Export CSV' ) }}</button>
		</PageHeader>
		<div class="space-y-5 p-8">
			<section class="sp-card flex flex-wrap items-end gap-3 p-4">
				<div><label class="label" for="r-from">{{ t( 'From' ) }}</label><input id="r-from" v-model="from" type="date" class="input" /></div>
				<div><label class="label" for="r-to">{{ t( 'To' ) }}</label><input id="r-to" v-model="to" type="date" class="input" /></div>
				<button type="button" class="btn btn-primary" :disabled="busy" @click="load">{{ t( 'Show report' ) }}</button>
				<span class="ml-auto flex gap-2"><button type="button" class="btn btn-sm" @click="preset( 7 )">{{ t( 'Last 7 days' ) }}</button><button type="button" class="btn btn-sm" @click="preset( 30 )">{{ t( 'Last 30 days' ) }}</button><button type="button" class="btn btn-sm" @click="preset( 90 )">{{ t( 'Last 90 days' ) }}</button></span>
			</section>
			<p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-red-800" role="alert">{{ error }}</p>

			<template v-if="data">
				<div class="grid grid-cols-3 gap-4 max-[1100px]:grid-cols-2">
					<div v-for="tile in tiles" :key="tile[ 0 ]" class="sp-card p-5"><div class="text-sm text-slate-600">{{ tile[ 0 ] }}</div><div class="mt-1 text-2xl font-extrabold">{{ tile[ 1 ] }}</div></div>
				</div>
				<p class="text-sm text-slate-600">{{ t( 'Delivery rate is delivered messages out of those that finished (delivered, failed, expired or unconfirmed). Cancelled messages are not counted.' ) }}</p>

				<section class="sp-card p-6" :aria-label="t( 'Messages per day' )">
					<h2 class="mb-3 text-base font-bold">{{ t( 'Messages per day' ) }}</h2>
					<p v-if="!data.totals.messages" class="text-slate-600">{{ t( 'No messages in this period.' ) }}</p>
					<div v-else class="flex h-40 items-end gap-[2px]" role="img" :aria-label="t( 'Bar chart of messages per day' )">
						<div v-for="d in data.daily" :key="d.day" class="flex h-full flex-1 flex-col justify-end" :title="d.day + ': ' + d.total + ' (' + d.delivered + ' ' + t( 'delivered' ) + ')'">
							<div class="bg-red-300" :style="{ height: ( 100 * d.failed / max ) + '%' }"></div>
							<div class="bg-teal" :style="{ height: ( 100 * d.delivered / max ) + '%' }"></div>
							<div class="bg-slate-300" :style="{ height: ( 100 * Math.max( 0, d.total - d.delivered - d.failed ) / max ) + '%' }"></div>
						</div>
					</div>
					<div v-if="data.totals.messages" class="mt-2 flex gap-4 text-xs text-slate-600"><span><i class="mr-1 inline-block h-2 w-2 bg-teal"></i>{{ t( 'Delivered' ) }}</span><span><i class="mr-1 inline-block h-2 w-2 bg-red-300"></i>{{ t( 'Failed or expired' ) }}</span><span><i class="mr-1 inline-block h-2 w-2 bg-slate-300"></i>{{ t( 'Other' ) }}</span></div>
				</section>

				<section v-if="data.reasons.length" class="sp-card p-6">
					<h2 class="mb-3 text-base font-bold">{{ t( 'Why messages failed' ) }}</h2>
					<ul class="m-0 list-none space-y-2 p-0"><li v-for="r in data.reasons" :key="r.reason" class="flex justify-between gap-4 text-[15px]"><span>{{ r.reason }}</span><strong>{{ r.count }}</strong></li></ul>
				</section>

				<section class="sp-card overflow-x-auto p-0" :aria-label="t( 'Campaigns' )">
					<table class="w-full text-left text-[15px]">
						<thead><tr class="border-b border-slate-200 text-sm text-slate-600"><th class="px-4 py-3">{{ t( 'Campaign' ) }}</th><th class="px-4 py-3">{{ t( 'Messages' ) }}</th><th class="px-4 py-3">{{ t( 'Delivered' ) }}</th><th class="px-4 py-3">{{ t( 'Failed or expired' ) }}</th><th class="px-4 py-3">{{ t( 'Delivery rate' ) }}</th></tr></thead>
						<tbody>
							<tr v-for="c in data.campaigns" :key="c.id" class="border-b border-slate-100 last:border-0">
								<td class="px-4 py-3"><a :href="'#/campaigns/' + c.id" class="font-semibold">{{ c.title }}</a></td>
								<td class="px-4 py-3">{{ num( c.total ) }}</td><td class="px-4 py-3">{{ num( c.delivered ) }}</td><td class="px-4 py-3">{{ num( c.failed ) }}</td><td class="px-4 py-3">{{ pct( c.delivery_rate ) }}</td>
							</tr>
							<tr v-if="!data.campaigns.length"><td colspan="5" class="px-4 py-6 text-slate-600">{{ t( 'No campaigns in this period.' ) }}</td></tr>
						</tbody>
					</table>
				</section>
			</template>
		</div>
	</div>
</template>
