<script setup>
import { ref, computed, onMounted } from 'vue';
import { api } from '../api';
import { t, num, fmtDate } from '../i18n';
import { app, toast } from '../store';
import PageHeader from '../components/PageHeader.vue';
import Modal from '../components/Modal.vue';

const items = ref( [] );
const error = ref( '' );
const form = ref( null );
const formError = ref( '' );
const members = ref( null ); // { group, items, total }
const canManage = app.caps.contacts;

async function load() {
	try {
		items.value = ( await api( '/groups' ) ).items;
	} catch ( e ) {
		error.value = e.message;
	}
}
onMounted( load );

function openNew() {
	formError.value = '';
	form.value = { id: 0, name: '', description: '' };
}
function openManage( g ) {
	formError.value = '';
	form.value = { id: g.id, name: g.name, description: g.description || '' };
}
async function save() {
	formError.value = '';
	try {
		const f = form.value;
		const body = { name: f.name, description: f.description };
		if ( f.id ) await api( '/groups/' + f.id, { method: 'PUT', body } );
		else await api( '/groups', { method: 'POST', body } );
		form.value = null;
		toast( t( 'Group saved.' ) );
		load();
	} catch ( e ) {
		formError.value = e.message;
	}
}
async function remove() {
	if ( ! window.confirm( t( 'Delete the group "%s"? The people in it are kept.', form.value.name ) ) ) return;
	try {
		await api( '/groups/' + form.value.id, { method: 'DELETE' } );
		form.value = null;
		toast( t( 'Group deleted.' ) );
		load();
	} catch ( e ) {
		formError.value = e.message;
	}
}
async function openMembers() {
	const g = form.value;
	try {
		const r = await api( '/contacts', { query: { group_id: g.id, per_page: 100 } } );
		members.value = { group: g, items: r.items, total: r.total };
	} catch ( e ) {
		formError.value = e.message;
	}
}
async function removeMember( c ) {
	try {
		await api( `/groups/${ members.value.group.id }/members`, { method: 'POST', body: { remove: [ c.id ] } } );
		members.value.items = members.value.items.filter( ( x ) => x.id !== c.id );
		members.value.total--;
		load();
	} catch ( e ) {
		toast( e.message, 'error' );
	}
}
const q = ref( '' );
const found = ref( [] );
let st;
function onSearch() {
	clearTimeout( st );
	st = setTimeout( async () => {
		const term = parsed.value.phone || q.value.trim();
		if ( ! term ) {
			found.value = [];
			return;
		}
		try {
			found.value = ( await api( '/contacts', { query: { search: term, per_page: 8 } } ) ).items;
		} catch ( e ) {
			toast( e.message, 'error' );
		}
	}, 250 );
}
// "Kabiru Sambo 08012345678" becomes a name and a number.
const parsed = computed( () => {
	const m = q.value.match( /\+?\d[\d\s\-().]{5,}\d/ );
	const phone = m ? m[ 0 ].trim() : '';
	const name = q.value.replace( phone, '' ).replace( /\s+/g, ' ' ).trim();
	const parts = name ? name.split( ' ' ) : [];
	return { phone, name, first: parts.shift() || '', last: parts.join( ' ' ) };
} );
const looksLikeNumber = computed( () => parsed.value.phone.replace( /\D/g, '' ).length >= 7 );
async function addNew() {
	try {
		const p = parsed.value;
		const c = await api( '/contacts', { method: 'POST', body: { phone: p.phone, first_name: p.first, last_name: p.last } } );
		await addMember( c );
		q.value = '';
		found.value = [];
	} catch ( e ) {
		toast( e.message, 'error' );
	}
}
const isMember = ( c ) => members.value.items.some( ( x ) => x.id === c.id );
async function addMember( c ) {
	try {
		await api( `/groups/${ members.value.group.id }/members`, { method: 'POST', body: { add: [ c.id ] } } );
		members.value.items.unshift( c );
		members.value.total++;
		load();
	} catch ( e ) {
		toast( e.message, 'error' );
	}
}
const lastMsg = ( g ) => ( g.last_messaged ? t( 'Last messaged %s', fmtDate( g.last_messaged ) ) : t( 'Not messaged yet' ) );
</script>

<template>
	<div>
		<PageHeader :title="t( 'Groups' )" :subtitle="t( 'Send to a group instead of picking people one by one' )" :show-status="false">
			<button v-if="canManage" type="button" class="btn btn-primary" @click="openNew">{{ t( 'New group' ) }}</button>
		</PageHeader>
		<div class="p-8">
			<p v-if="error" class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-red-800" role="alert">{{ error }}</p>
			<div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
				<article v-for="g in items" :key="g.id" class="sp-card p-5">
					<div class="mb-2 flex items-center justify-between"><h2 class="text-base font-bold">{{ g.name }}</h2><span class="flex h-8 w-8 items-center justify-center rounded-full bg-indigo-100 text-xs font-bold text-indigo" aria-hidden="true">{{ g.name.charAt( 0 ).toUpperCase() }}</span></div>
					<p><span class="text-4xl font-extrabold">{{ num( g.members ) }}</span> <span class="text-sm text-slate-600">{{ t( 'members' ) }}</span></p>
					<p class="mb-4 mt-1 text-sm text-slate-600">{{ lastMsg( g ) }}</p>
					<div class="flex gap-2">
						<a :href="'#/compose/g/' + g.id" class="btn btn-primary flex-1 no-underline">{{ t( 'Message group' ) }}</a>
						<button v-if="canManage" type="button" class="btn" @click="openManage( g )">{{ t( 'Manage' ) }}</button>
					</div>
				</article>
				<article v-if="canManage" class="flex flex-col items-center justify-center rounded-xl border border-dashed border-slate-300 p-6 text-center">
					<h2 class="mb-1 text-base font-bold">{{ t( 'New group' ) }}</h2>
					<p class="mb-3 max-w-[260px] text-sm text-slate-600">{{ t( 'Create a group, then add people from your contacts or a CSV file.' ) }}</p>
					<button type="button" class="btn" @click="openNew">{{ t( 'Create group' ) }}</button>
				</article>
			</div>
		</div>

		<Modal v-if="form && !members" :title="form.id ? t( 'Manage group' ) : t( 'New group' )" @close="form = null">
			<form @submit.prevent="save">
				<div class="mb-3"><label class="label" for="g-name">{{ t( 'Group name' ) }}</label><input id="g-name" v-model="form.name" class="input" maxlength="100" required /></div>
				<div class="mb-3"><label class="label" for="g-desc">{{ t( 'Description (optional)' ) }}</label><input id="g-desc" v-model="form.description" class="input" maxlength="255" /></div>
				<p v-if="formError" class="mb-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">{{ formError }}</p>
				<div class="flex flex-wrap justify-between gap-2">
					<span class="flex gap-2"><button v-if="form.id" type="button" class="btn btn-danger" @click="remove">{{ t( 'Delete group' ) }}</button><button v-if="form.id" type="button" class="btn" @click="openMembers">{{ t( 'Members and add people' ) }}</button></span>
					<span class="flex gap-2"><button type="button" class="btn" @click="form = null">{{ t( 'Cancel' ) }}</button><button type="submit" class="btn btn-primary">{{ t( 'Save' ) }}</button></span>
				</div>
			</form>
		</Modal>

		<Modal v-if="members" :title="t( 'Members of %s', members.group.name )" wide @close="members = null; form = null">
			<label class="label" for="gm-search">{{ t( 'Add people to this group' ) }}</label>
			<input id="gm-search" v-model="q" class="input" type="search" :placeholder="t( 'Search name or number' )" @input="onSearch" />
			<p class="hint">{{ t( 'To add someone new, type their name and number together, for example: Ada Obi 08012345678.' ) }}</p>
			<ul v-if="found.length" class="m-0 mb-4 mt-2 list-none rounded-lg border border-slate-200 p-0">
				<li v-for="c in found" :key="c.id" class="flex items-center justify-between border-b border-slate-100 px-3 py-2 last:border-0"><span>{{ ( ( c.first_name || '' ) + ' ' + ( c.last_name || '' ) ).trim() || '—' }} <span class="text-slate-600">{{ c.phone_e164 }}</span></span><span v-if="isMember( c )" class="text-sm text-slate-600">{{ t( 'In this group' ) }}</span><button v-else type="button" class="btn btn-sm" @click="addMember( c )">{{ t( 'Add' ) }}</button></li>
			</ul>
			<p v-else-if="q.trim()" class="mb-3 mt-2 text-sm text-slate-600">{{ t( 'No contacts match.' ) }} <button v-if="looksLikeNumber" type="button" class="link" @click="addNew">{{ parsed.name ? t( 'Add %1$s (%2$s) as a new contact and to this group', parsed.name, parsed.phone ) : t( 'Add %s as a new contact and to this group', parsed.phone ) }}</button></p>
			<h3 class="mb-1 mt-3 text-sm font-bold">{{ t( 'Members (%d)', members.total ) }}</h3>
			<ul class="m-0 max-h-[50vh] list-none overflow-y-auto p-0">
				<li v-for="c in members.items" :key="c.id" class="flex items-center justify-between border-b border-slate-100 py-2"><span>{{ ( ( c.first_name || '' ) + ' ' + ( c.last_name || '' ) ).trim() || '—' }} <span class="text-slate-600">{{ c.phone_e164 }}</span></span><button type="button" class="link" @click="removeMember( c )">{{ t( 'Remove' ) }}</button></li>
				<li v-if="!members.items.length" class="py-4 text-center text-slate-600">{{ t( 'No members yet.' ) }}</li>
			</ul>
			<div class="mt-4 flex justify-end"><button type="button" class="btn" @click="members = null; form = null">{{ t( 'Done' ) }}</button></div>
		</Modal>
	</div>
</template>
