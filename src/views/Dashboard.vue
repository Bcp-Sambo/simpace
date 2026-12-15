<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import { api } from '../api';
import { t, num, ago, fmtDay } from '../i18n';
import { app, toast } from '../store';
import PageHeader from '../components/PageHeader.vue';
import StateChip from '../components/StateChip.vue';
import TestMessage from '../components/TestMessage.vue';

const d = ref( null );
const error = ref( '' );
const showTest = ref( false );

async function load() {
	try {
		d.value = await api( '/dashboard' );
		error.value = '';
	} catch ( e ) {
		error.value = e.message;
	}
}
let timer;
onMounted( () => {
	load();
	timer = setInterval( () => document.visibilityState === 'visible' && load(), 10000 );
} );
onBeforeUnmount( () => clearInterval( timer ) );

const max = computed( () => Math.max( 1, ...( d.value ? d.value.chart.map( ( x ) => x.delivered + x.failed ) : [ 1 ] ) ) );
const chartSummary = computed( () => ( d.value ? d.value.chart.map( ( x ) => `${ x.label }: ${ x.delivered } ${ t( 'delivered' ) }, ${ x.failed } ${ t( 'failed' ) }` ).join( '; ' ) : '' ) );
const pct = ( c ) => ( c.total > 0 ? Math.round( ( 100 * c.finished ) / c.total ) : 0 );
function seeFailed() {
	app.hint = { logsState: 'failed' };
}
</script>

<template>
	<div>
		<PageHeader :title="t( 'Dashboard' )" :subtitle="t( 'Gateway status, queue and the last 7 days' )">
			<a href="#/compose" class="btn btn-primary no-underline">{{ t( 'New campaign' ) }}</a>
		</PageHeader>
		<div class="space-y-5 p-8">
			<p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-red-800" role="alert">{{ error }}</p>
			<template v-if="d">
				<div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
					<div class="sp-card p-5"><div class="text-sm text-slate-600">{{ t( 'Sent today' ) }}</div><div class="text-3xl font-extrabold">{{ num( d.sent_today ) }}</div><div class="truncate text-sm text-slate-600">{{ d.last_campaign || t( 'No campaigns yet' ) }}</div></div>
					<div class="sp-card p-5"><div class="text-sm text-slate-600">{{ t( 'Delivered' ) }}</div><div class="text-3xl font-extrabold">{{ num( d.delivered_today ) }}</div><div class="text-sm text-green-700">{{ d.delivered_pct === null ? '—' : t( '%s% of sent', d.delivered_pct ) }}</div></div>
					<div class="sp-card p-5"><div class="text-sm text-slate-600">{{ t( 'Failed' ) }}</div><div class="text-3xl font-extrabold">{{ num( d.failed_today ) }}</div><div class="text-sm" :class="d.failed_today ? 'text-red-700' : 'text-slate-600'">{{ d.failed_today ? t( 'Retry available' ) : t( 'Nothing failed today' ) }}</div></div>
					<div class="sp-card p-5"><div class="text-sm text-slate-600">{{ t( 'In queue' ) }}</div><div class="text-3xl font-extrabold">{{ num( d.queued ) }}</div><div class="text-sm text-slate-600">{{ t( 'of %d allowed at the gateway', d.max_queued ) }}</div></div>
				</div>

				<div class="grid gap-5 xl:grid-cols-[1fr_420px]">
					<section class="sp-card p-6" :aria-label="t( 'Last 7 days' )">
						<div class="mb-4 flex items-center justify-between">
							<h2 class="text-base font-bold">{{ t( 'Last 7 days' ) }}</h2>
							<div class="flex gap-4 text-sm text-slate-600"><span class="flex items-center gap-1.5"><i class="inline-block h-2.5 w-2.5 rounded-sm bg-teal"></i>{{ t( 'Delivered' ) }}</span><span class="flex items-center gap-1.5"><i class="inline-block h-2.5 w-2.5 rounded-sm bg-red-500"></i>{{ t( 'Failed' ) }}</span></div>
						</div>
						<div class="flex h-[200px] items-end gap-5" role="img" :aria-label="chartSummary">
							<div v-for="c in d.chart" :key="c.label" class="flex h-full flex-1 flex-col justify-end text-center">
								<div class="flex flex-col justify-end" :style="{ height: ( 100 * ( c.delivered + c.failed ) ) / max * 0.88 + '%' }">
									<div v-if="c.failed" class="bg-red-500" :style="{ flex: c.failed }"></div>
									<div v-if="c.delivered" class="bg-teal" :style="{ flex: c.delivered }"></div>
								</div>
								<div class="mt-2 text-xs text-slate-600">{{ c.label }}</div>
							</div>
						</div>
					</section>
					<section class="sp-card p-6">
						<div class="mb-3 flex items-center justify-between"><h2 class="text-base font-bold">{{ t( 'Gateway health' ) }}</h2>
							<span v-if="app.status" class="pill" :class="app.status.phone.state === 'online' ? 'bg-green-100 text-green-800' : app.status.phone.state === 'offline' ? 'bg-red-100 text-red-800' : 'bg-slate-100 text-slate-700'">{{ { online: t( 'Online' ), offline: t( 'Offline' ), unknown: t( 'Unknown' ), unconfigured: t( 'Not connected' ) }[ app.status.phone.state ] }}</span></div>
						<dl class="m-0 text-sm">
							<div class="flex justify-between border-b border-slate-200 py-2.5"><dt class="text-slate-600">{{ t( 'Last webhook' ) }}</dt><dd class="m-0 font-semibold">{{ d.last_webhook ? ago( d.last_webhook ) : t( 'None yet' ) }}</dd></div>
							<div class="flex justify-between border-b border-slate-200 py-2.5"><dt class="text-slate-600">{{ t( 'Queue at gateway' ) }}</dt><dd class="m-0 font-semibold">{{ t( '%d of %d', d.queued, d.max_queued ) }}</dd></div>
							<div class="flex justify-between py-2.5"><dt class="text-slate-600">{{ t( 'Failure rate, 7 days' ) }}</dt><dd class="m-0 font-semibold">{{ d.failure_rate_7d === null ? '—' : d.failure_rate_7d + '%' }}</dd></div>
						</dl>
						<button type="button" class="btn mt-3 w-full" @click="showTest = true">{{ t( 'Send a test message' ) }}</button>
					</section>
				</div>

				<div class="grid gap-5 xl:grid-cols-[1fr_420px]">
					<section class="sp-card overflow-hidden">
						<div class="flex items-center justify-between p-5"><h2 class="text-base font-bold">{{ t( 'Recent campaigns' ) }}</h2><a href="#/campaigns" class="link">{{ t( 'View all' ) }}</a></div>
						<table v-if="d.recent.length">
							<thead><tr><th class="th">{{ t( 'Campaign' ) }}</th><th class="th">{{ t( 'Status' ) }}</th><th class="th">{{ t( 'Progress' ) }}</th><th class="th text-right">{{ t( 'Recipients' ) }}</th><th class="th">{{ t( 'Started' ) }}</th></tr></thead>
							<tbody>
								<tr v-for="c in d.recent" :key="c.id">
									<td class="td font-semibold"><a :href="'#/campaigns/' + c.id" class="text-ink no-underline hover:underline">{{ c.title }}</a></td>
									<td class="td"><StateChip :state="c.status" /></td>
									<td class="td"><div class="h-2 w-32 overflow-hidden rounded-full bg-slate-200" role="progressbar" :aria-valuenow="pct( c )" aria-valuemin="0" aria-valuemax="100" :aria-label="t( 'Progress' )"><div class="h-full bg-teal" :style="{ width: pct( c ) + '%' }"></div></div></td>
									<td class="td text-right">{{ num( c.total ) }}</td>
									<td class="td">{{ fmtDay( c.started_at || c.created_at ) }}</td>
								</tr>
							</tbody>
						</table>
						<p v-else class="px-5 pb-6 text-slate-600">{{ t( 'No campaigns yet. Write your first message in Compose.' ) }}</p>
					</section>
					<section class="sp-card p-6">
						<h2 class="mb-3 text-base font-bold">{{ t( 'Needs attention' ) }}</h2>
						<div v-if="d.failed_today" class="rounded-lg border border-amber-300 bg-amber-50 p-3.5 text-sm text-amber-900">
							<div class="font-bold">{{ t( '%d messages failed today', d.failed_today ) }}</div>
							<p class="my-1">{{ t( 'Most failures are one-off network errors. Retrying usually works.' ) }}</p>
							<a href="#/logs" class="link" @click="seeFailed">{{ t( 'Review and retry' ) }}</a>
						</div>
						<p v-else class="text-sm text-slate-600">{{ t( 'Nothing needs your attention right now.' ) }}</p>
					</section>
				</div>
			</template>
			<p v-else-if="!error" class="text-slate-600">{{ t( 'Loading…' ) }}</p>
		</div>
		<TestMessage v-if="showTest" @close="showTest = false" />
	</div>
</template>
