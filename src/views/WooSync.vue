<script setup>
import { ref, onMounted } from 'vue';
import { api } from '../api';
import { t } from '../i18n';
import { toast, refreshStatus } from '../store';
import PageHeader from '../components/PageHeader.vue';

const info = ref( null );
const error = ref( '' );
const confirm = ref( false );
const useGroup = ref( true );
const groupName = ref( t( 'WooCommerce customers' ) );
const running = ref( false );
const progress = ref( null );
const totals = ref( null );

onMounted( async () => {
	try {
		info.value = await api( '/woocommerce' );
	} catch ( e ) {
		error.value = e.message;
	}
} );

async function run() {
	error.value = '';
	if ( ! confirm.value ) { error.value = t( 'Tick the box to confirm you have permission to message these customers.' ); return; }
	running.value = true;
	totals.value = { created: 0, existing: 0, invalid: 0, no_phone: 0 };
	try {
		let page = 1;
		for ( ;; ) {
			const r = await api( '/woocommerce/sync', { method: 'POST', body: { confirm: true, page, group_name: useGroup.value ? groupName.value : '' } } );
			for ( const k of Object.keys( totals.value ) ) totals.value[ k ] += r[ k ];
			progress.value = { page: r.page, pages: r.pages };
			if ( r.done ) break;
			page++;
		}
		toast( t( 'Customers copied to your contacts.' ) );
		info.value = await api( '/woocommerce' );
		refreshStatus();
	} catch ( e ) {
		error.value = e.message;
	} finally {
		running.value = false;
	}
}
</script>

<template>
	<div>
		<PageHeader :title="t( 'Sync WooCommerce customers' )" :subtitle="t( 'Copy the billing name and phone number of your customers into your contacts' )" :show-status="false">
			<a href="#/contacts" class="btn no-underline">{{ t( 'Back to contacts' ) }}</a>
		</PageHeader>
		<div class="max-w-3xl space-y-5 p-8">
			<p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-red-800" role="alert">{{ error }}</p>
			<section v-if="info && !info.active" class="sp-card p-6">{{ t( 'WooCommerce is not active on this site.' ) }}</section>
			<section v-else-if="info" class="sp-card space-y-4 p-6">
				<p class="text-[15px]">{{ t( 'SIMPace reads the billing details of your %d paid orders (processing, completed and on hold) and adds each phone number once. Numbers already in your contacts are left alone, and anyone who opted out stays opted out.', info.orders ) }}</p>
				<p v-if="info.synced" class="text-sm text-slate-600">{{ t( '%d contacts have already come from WooCommerce.', info.synced ) }}</p>
				<label class="flex items-center gap-3"><button type="button" class="switch" role="switch" :aria-checked="useGroup" @click="useGroup = !useGroup"></button>{{ t( 'Put them in a group' ) }}</label>
				<div v-if="useGroup"><label class="label" for="w-group">{{ t( 'Group name' ) }}</label><input id="w-group" v-model="groupName" class="input" maxlength="100" /></div>
				<label class="flex items-start gap-3 rounded-lg bg-amber-50 p-3 text-[15px]"><input v-model="confirm" type="checkbox" class="mt-1" />{{ t( 'I have permission to send text messages to these customers. Buying from you does not always mean they agreed to promotional texts.' ) }}</label>
				<div class="flex items-center gap-3"><button type="button" class="btn btn-primary" :disabled="running || !info.orders" @click="run">{{ running ? t( 'Copying…' ) : t( 'Copy customers to contacts' ) }}</button><span v-if="progress && running" class="text-sm text-slate-600">{{ t( 'Page %d of %d', progress.page, progress.pages ) }}</span></div>
			</section>
			<section v-if="totals && !running" class="sp-card p-6" role="status">
				<h2 class="mb-2 text-base font-bold">{{ t( 'Done' ) }}</h2>
				<ul class="m-0 list-disc space-y-1 pl-5 text-[15px]">
					<li>{{ t( 'New contacts added: %d', totals.created ) }}</li>
					<li>{{ t( 'Already in your contacts: %d', totals.existing ) }}</li>
					<li>{{ t( 'Orders with no phone number: %d', totals.no_phone ) }}</li>
					<li>{{ t( 'Numbers that did not look valid: %d', totals.invalid ) }}</li>
				</ul>
			</section>
		</div>
	</div>
</template>
