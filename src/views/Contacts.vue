<script setup>
import { ref, computed, onMounted } from 'vue';
import { api, downloadCsv } from '../api';
import { t, fmtDate } from '../i18n';
import { app, toast } from '../store';
import PageHeader from '../components/PageHeader.vue';
import StateChip from '../components/StateChip.vue';
import Avatar from '../components/Avatar.vue';
import Modal from '../components/Modal.vue';

const data = ref( { items: [], total: 0, counts: {} } );
const groups = ref( [] );
const search = ref( '' );
const groupId = ref( '' );
const status = ref( '' );
const page = ref( 1 );
const picked = ref( [] );
const error = ref( '' );
const form = ref( null ); // contact being edited / created
const formError = ref( '' );
const addTo = ref( false );
const addTarget = ref( '' );
const PER = 25;

async function load() {
	try {
		data.value = await api( '/contacts', { query: { search: search.value, group_id: groupId.value, status: status.value, page: page.value, per_page: PER } } );
		error.value = '';
	} catch ( e ) {
		error.value = e.message;
	}
}
onMounted( async () => {
	load();
	try {
		groups.value = ( await api( '/groups' ) ).items;
	} catch ( e ) {
		/* ignore */
	}
} );
let st;
function refilter() {
	clearTimeout( st );
	st = setTimeout( () => {
		page.value = 1;
		picked.value = [];
		load();
	}, 250 );
}
const pages = computed( () => Math.max( 1, Math.ceil( data.value.total / PER ) ) );
const allOn = computed( () => data.value.items.length > 0 && data.value.items.every( ( c ) => picked.value.includes( c.id ) ) );
function toggleAll( e ) {
	picked.value = e.target.checked ? data.value.items.map( ( c ) => c.id ) : [];
}
function go( p ) {
	page.value = p;
	load();
}

function openNew() {
	formError.value = '';
	form.value = { id: 0, first_name: '', last_name: '', phone: '', email: '', group_ids: [] };
}
function openEdit( c ) {
	formError.value = '';
	form.value = { id: c.id, first_name: c.first_name, last_name: c.last_name, phone: c.phone_e164, email: c.email || '', group_ids: ( c.groups || [] ).map( ( g ) => Number( g.id ) ) };
}
async function save() {
	formError.value = '';
	try {
		const f = form.value;
		const body = { first_name: f.first_name, last_name: f.last_name, phone: f.phone, email: f.email, group_ids: f.group_ids };
		if ( f.id ) await api( '/contacts/' + f.id, { method: 'PUT', body } );
		else await api( '/contacts', { method: 'POST', body } );
		toast( t( 'Contact saved.' ) );
		form.value = null;
		load();
	} catch ( e ) {
		formError.value = e.message;
	}
}
async function bulk( action, extra = {} ) {
	try {
		const r = await api( '/contacts/bulk', { method: 'POST', body: { action, ids: picked.value, ...extra } } );
		toast( t( '%d contacts updated.', r.affected ) );
		picked.value = [];
		addTo.value = false;
		load();
	} catch ( e ) {
		toast( e.message, 'error' );
	}
}
function del() {
	if ( window.confirm( t( 'Delete %d contacts? This cannot be undone.', picked.value.length ) ) ) bulk( 'delete' );
}
async function exportCsv() {
	try {
		const r = await api( '/contacts/export', { query: { search: search.value, group_id: groupId.value, status: status.value } } );
		downloadCsv( r.filename, r.csv );
	} catch ( e ) {
		toast( e.message, 'error' );
	}
}
const name = ( c ) => ( ( c.first_name || '' ) + ' ' + ( c.last_name || '' ) ).trim() || '—';
</script>

<template>
	<div>
		<PageHeader :title="t( 'Contacts' )" :subtitle="t( '%d people. Numbers are cleaned to international format automatically.', data.counts.total || 0 )" :show-status="false">
			<a v-if="app.status && app.status.woocommerce" href="#/contacts/woocommerce" class="btn no-underline">{{ t( 'Sync WooCommerce' ) }}</a>
			<a href="#/contacts/import" class="btn no-underline">{{ t( 'Import CSV' ) }}</a>
			<button type="button" class="btn btn-primary" @click="openNew">{{ t( 'Add contact' ) }}</button>
		</PageHeader>
		<div class="p-8">
			<p v-if="error" class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-red-800" role="alert">{{ error }}</p>
			<section class="sp-card overflow-hidden">
				<div class="grid gap-3 p-5 md:grid-cols-[1fr_200px_200px]">
					<div><label class="sr-only" for="ct-search">{{ t( 'Search name or number' ) }}</label><input id="ct-search" v-model="search" class="input" type="search" :placeholder="t( 'Search name or number' )" @input="refilter" /></div>
					<div><label class="sr-only" for="ct-group">{{ t( 'Group' ) }}</label><select id="ct-group" v-model="groupId" class="input" @change="refilter"><option value="">{{ t( 'All groups' ) }}</option><option v-for="g in groups" :key="g.id" :value="g.id">{{ g.name }}</option></select></div>
					<div><label class="sr-only" for="ct-status">{{ t( 'Status' ) }}</label><select id="ct-status" v-model="status" class="input" @change="refilter"><option value="">{{ t( 'Any status' ) }}</option><option value="active">{{ t( 'Active' ) }}</option><option value="opted_out">{{ t( 'Opted out' ) }}</option><option value="invalid">{{ t( 'Invalid number' ) }}</option></select></div>
				</div>
				<div v-if="picked.length" class="flex flex-wrap items-center gap-2 bg-indigo-50 px-5 py-3" role="region" :aria-label="t( 'Bulk actions' )">
					<strong class="mr-2 text-sm">{{ t( '%d selected', picked.length ) }}</strong>
					<button type="button" class="btn btn-sm" @click="addTo = true">{{ t( 'Add to group' ) }}</button>
					<button type="button" class="btn btn-sm" @click="bulk( 'opt_out' )">{{ t( 'Opt out' ) }}</button>
					<button type="button" class="btn btn-sm" @click="bulk( 'opt_in' )">{{ t( 'Opt back in' ) }}</button>
					<button type="button" class="btn btn-sm" @click="exportCsv">{{ t( 'Export' ) }}</button>
					<button type="button" class="btn btn-sm btn-danger" @click="del">{{ t( 'Delete' ) }}</button>
				</div>
				<div class="overflow-x-auto">
					<table>
						<thead><tr>
							<th class="th w-10"><input type="checkbox" :checked="allOn" :aria-label="t( 'Select all on this page' )" @change="toggleAll" /></th>
							<th class="th">{{ t( 'Name' ) }}</th><th class="th">{{ t( 'Phone' ) }}</th><th class="th">{{ t( 'Groups' ) }}</th><th class="th">{{ t( 'Status' ) }}</th><th class="th">{{ t( 'Added' ) }}</th>
						</tr></thead>
						<tbody>
							<tr v-for="c in data.items" :key="c.id">
								<td class="td"><input v-model="picked" type="checkbox" :value="c.id" :aria-label="t( 'Select %s', name( c ) )" /></td>
								<td class="td"><button type="button" class="flex cursor-pointer items-center gap-3 border-0 bg-transparent p-0 text-left font-semibold" @click="openEdit( c )"><Avatar :first="c.first_name" :last="c.last_name" />{{ name( c ) }}</button></td>
								<td class="td">{{ c.phone_e164 }}</td>
								<td class="td"><span v-for="g in c.groups" :key="g.id" class="mr-1 inline-block rounded-md bg-indigo-50 px-2 py-0.5 text-xs font-semibold text-indigo">{{ g.name }}</span></td>
								<td class="td"><StateChip :state="c.status" /></td>
								<td class="td">{{ fmtDate( c.created_at ) }}</td>
							</tr>
							<tr v-if="!data.items.length"><td class="td py-10 text-center text-slate-600" colspan="6">{{ search || groupId || status ? t( 'No contacts match your filters.' ) : t( 'No contacts yet. Add one, or import a CSV file.' ) }}</td></tr>
						</tbody>
					</table>
				</div>
				<div class="flex items-center justify-between p-5 text-sm text-slate-600">
					<span>{{ data.total ? t( 'Showing %d to %d of %d contacts', ( page - 1 ) * PER + 1, Math.min( page * PER, data.total ), data.total ) : '' }}</span>
					<span class="flex gap-2"><button type="button" class="btn btn-sm" :disabled="page <= 1" @click="go( page - 1 )">{{ t( 'Previous' ) }}</button><button type="button" class="btn btn-sm" :disabled="page >= pages" @click="go( page + 1 )">{{ t( 'Next' ) }}</button></span>
				</div>
			</section>
		</div>

		<Modal v-if="form" :title="form.id ? t( 'Edit contact' ) : t( 'Add contact' )" @close="form = null">
			<form @submit.prevent="save">
				<div class="mb-3 grid grid-cols-2 gap-3">
					<div><label class="label" for="f-first">{{ t( 'First name' ) }}</label><input id="f-first" v-model="form.first_name" class="input" maxlength="100" /></div>
					<div><label class="label" for="f-last">{{ t( 'Last name' ) }}</label><input id="f-last" v-model="form.last_name" class="input" maxlength="100" /></div>
				</div>
				<div class="mb-3"><label class="label" for="f-phone">{{ t( 'Phone number' ) }}</label><input id="f-phone" v-model="form.phone" class="input" type="tel" required :placeholder="t( 'e.g. 0803 123 4567' )" /><p class="hint">{{ t( 'Saved in international format, for example +2348031234567.' ) }}</p></div>
				<div class="mb-3"><label class="label" for="f-email">{{ t( 'Email (optional)' ) }}</label><input id="f-email" v-model="form.email" class="input" type="email" /></div>
				<fieldset v-if="groups.length" class="mb-3 border-0 p-0"><legend class="label">{{ t( 'Groups' ) }}</legend>
					<label v-for="g in groups" :key="g.id" class="mr-4 inline-flex items-center gap-2"><input v-model="form.group_ids" type="checkbox" :value="Number( g.id )" />{{ g.name }}</label>
				</fieldset>
				<p v-if="formError" class="mb-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">{{ formError }}</p>
				<div class="flex justify-end gap-2"><button type="button" class="btn" @click="form = null">{{ t( 'Cancel' ) }}</button><button type="submit" class="btn btn-primary">{{ t( 'Save' ) }}</button></div>
			</form>
		</Modal>

		<Modal v-if="addTo" :title="t( 'Add to group' )" @close="addTo = false">
			<label class="label" for="at-g">{{ t( 'Group' ) }}</label>
			<select id="at-g" v-model="addTarget" class="input"><option value="">{{ t( 'Choose a group' ) }}</option><option v-for="g in groups" :key="g.id" :value="g.id">{{ g.name }}</option></select>
			<div class="mt-5 flex justify-end gap-2"><button type="button" class="btn" @click="addTo = false">{{ t( 'Cancel' ) }}</button><button type="button" class="btn btn-primary" :disabled="!addTarget" @click="bulk( 'add_group', { group_id: Number( addTarget ) } )">{{ t( 'Add' ) }}</button></div>
		</Modal>
	</div>
</template>
