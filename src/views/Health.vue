<script setup>
import { ref, onMounted, onBeforeUnmount } from 'vue';
import { api } from '../api';
import { t, ago } from '../i18n';
import { toast } from '../store';
import PageHeader from '../components/PageHeader.vue';
import CronHelp from '../components/CronHelp.vue';

const data = ref( null );
const error = ref( '' );
const busy = ref( false );
let timer;

async function load( manual ) {
	busy.value = true;
	try {
		data.value = await api( '/health', { query: manual ? { refresh: 1 } : {} } );
		error.value = '';
		if ( manual ) toast( t( 'Checks updated.' ) );
	} catch ( e ) {
		error.value = e.message;
	} finally {
		busy.value = false;
	}
}
onMounted( () => {
	load();
	timer = setInterval( () => document.visibilityState === 'visible' && load(), 30000 );
} );
onBeforeUnmount( () => clearInterval( timer ) );

const dot = { ok: 'bg-green-500', warn: 'bg-amber-500', fail: 'bg-red-500' };
const word = { ok: t( 'OK' ), warn: t( 'Needs attention' ), fail: t( 'Problem' ) };
const summary = { ok: t( 'Everything looks healthy' ), warn: t( 'Some things need attention' ), fail: t( 'Sending or tracking is not working' ) };
const summaryColor = { ok: 'bg-green-100 text-green-800', warn: 'bg-amber-100 text-amber-800', fail: 'bg-red-100 text-red-800' };
</script>

<template>
	<div>
		<PageHeader :title="t( 'Health' )" :subtitle="t( 'Is everything needed to send and track messages working?' )" :show-status="false">
			<button type="button" class="btn" :disabled="busy" @click="load( true )">{{ t( 'Run checks again' ) }}</button>
		</PageHeader>
		<div class="space-y-5 p-8">
			<p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-red-800" role="alert">{{ error }}</p>
			<template v-if="data">
				<div class="rounded-xl px-5 py-4 text-base font-bold" :class="summaryColor[ data.overall ]" role="status">{{ summary[ data.overall ] }}</div>

				<section class="sp-card p-0" :aria-label="t( 'Checks' )">
					<ul class="m-0 list-none p-0">
						<li v-for="c in data.checks" :key="c.id" class="flex items-start gap-4 border-b border-slate-100 px-5 py-4 last:border-0">
							<span class="mt-1.5 inline-block h-3 w-3 shrink-0 rounded-full" :class="dot[ c.status ]" aria-hidden="true"></span>
							<div class="min-w-0 flex-1">
								<div class="font-bold">{{ c.title }} <span class="ml-2 text-xs font-semibold text-slate-600">{{ word[ c.status ] }}</span></div>
								<p v-if="c.detail" class="mt-1 text-[15px] text-slate-700">{{ c.detail }}</p>
							</div>
						</li>
					</ul>
				</section>

				<CronHelp :cron="data.cron" />

				<section class="sp-card p-6" :aria-label="t( 'Details' )">
					<h2 class="mb-3 text-base font-bold">{{ t( 'Details' ) }}</h2>
					<dl class="m-0 grid grid-cols-[200px_1fr] gap-x-4 gap-y-2 text-[15px]">
						<dt class="text-slate-600">{{ t( 'SIMPace version' ) }}</dt><dd class="m-0 font-semibold">{{ data.env.version }}</dd>
						<dt class="text-slate-600">{{ t( 'Gateway' ) }}</dt><dd class="m-0 font-semibold">{{ data.env.driver }}</dd>
						<dt class="text-slate-600">{{ t( 'Queue last ran' ) }}</dt><dd class="m-0 font-semibold">{{ data.env.last_tick ? ago( data.env.last_tick ) : t( 'Never' ) }}</dd>
						<dt class="text-slate-600">{{ t( 'Last report from the phone' ) }}</dt><dd class="m-0 font-semibold">{{ data.env.last_webhook ? ago( data.env.last_webhook ) : t( 'Never' ) }}</dd>
						<dt class="text-slate-600">{{ t( 'Unread replies' ) }}</dt><dd class="m-0 font-semibold">{{ data.env.unread }}</dd>
						<dt class="text-slate-600">{{ t( 'WordPress / PHP' ) }}</dt><dd class="m-0 font-semibold">{{ data.env.wordpress }} / {{ data.env.php }}</dd>
						<dt class="text-slate-600">{{ t( 'Site timezone' ) }}</dt><dd class="m-0 font-semibold">{{ data.env.timezone }}</dd>
						<dt v-if="data.env.debug" class="text-slate-600">{{ t( 'Debug mode' ) }}</dt><dd v-if="data.env.debug" class="m-0 font-semibold">{{ t( 'On (turn off on a live site)' ) }}</dd>
					</dl>
				</section>
			</template>
		</div>
	</div>
</template>
