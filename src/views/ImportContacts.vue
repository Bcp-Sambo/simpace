<script setup>
import { ref, computed, onMounted } from 'vue';
import { api, downloadCsv } from '../api';
import { t, num } from '../i18n';
import { toast } from '../store';
import PageHeader from '../components/PageHeader.vue';
import Icon from '../components/Icon.vue';

const step = ref( 1 );
const up = ref( null );
const mapping = ref( {} );
const mode = ref( 'skip' );
const groupId = ref( '' );
const groups = ref( [] );
const result = ref( null );
const done = ref( null );
const busy = ref( false );
const error = ref( '' );
const drag = ref( false );

onMounted( async () => {
	try {
		groups.value = ( await api( '/groups' ) ).items;
	} catch ( e ) {
		/* ignore */
	}
} );

const fields = computed( () => [
	[ 'skip', t( 'Skip this column' ) ], [ 'first_name', t( 'First name' ) ], [ 'last_name', t( 'Last name' ) ], [ 'full_name', t( 'Full name' ) ],
	[ 'phone', t( 'Phone' ) ], [ 'email', t( 'Email' ) ], [ 'group', t( 'Group' ) ],
] );

const body = () => ( { token: up.value.token, mapping: mapping.value, mode: mode.value, group_id: groupId.value ? Number( groupId.value ) : 0 } );
async function preview() {
	error.value = '';
	try {
		result.value = await api( '/contacts/import/preview', { method: 'POST', body: body() } );
	} catch ( e ) {
		result.value = null;
		error.value = e.message;
	}
}
async function upload( file ) {
	if ( ! file ) return;
	error.value = '';
	busy.value = true;
	try {
		const fd = new FormData();
		fd.append( 'file', file );
		up.value = await api( '/contacts/import/upload', { method: 'POST', form: fd } );
		mapping.value = { ...up.value.suggested };
		step.value = 2;
		await preview();
	} catch ( e ) {
		error.value = e.message;
	} finally {
		busy.value = false;
	}
}
function onPick( e ) {
	upload( e.target.files[ 0 ] );
}
function onDrop( e ) {
	drag.value = false;
	upload( e.dataTransfer.files[ 0 ] );
}
async function commit() {
	busy.value = true;
	try {
		done.value = await api( '/contacts/import/commit', { method: 'POST', body: body() } );
		step.value = 3;
		toast( t( 'Import finished.' ) );
	} catch ( e ) {
		error.value = e.message;
	} finally {
		busy.value = false;
	}
}
function problems() {
	const r = ( done.value || result.value ).problems || [];
	const q = ( s ) => '"' + String( s ).replace( /"/g, '""' ) + '"';
	downloadCsv( 'simpace-import-problems.csv', [ 'row,value,problem', ...r.map( ( p ) => [ p.row, q( p.value ), q( p.reason ) ].join( ',' ) ) ].join( '\n' ) );
}
const steps = computed( () => [ t( 'Upload file' ), t( 'Match columns' ), t( 'Review and import' ) ] );
</script>

<template>
	<div>
		<PageHeader :title="t( 'Import contacts' )" :subtitle="t( 'Match your file to SIMPace fields, then review before anything is saved' )" :show-status="false">
			<a href="#/contacts" class="btn no-underline">{{ t( 'Back to contacts' ) }}</a>
		</PageHeader>
		<div class="space-y-5 p-8">
			<ol class="sp-card m-0 flex list-none items-center gap-4 p-6" :aria-label="t( 'Import steps' )">
				<template v-for="( s, i ) in steps" :key="s">
					<li class="flex items-center gap-3 font-bold" :aria-current="step === i + 1 ? 'step' : null">
						<span class="flex h-9 w-9 items-center justify-center rounded-full border text-sm" :class="step > i + 1 ? 'border-teal bg-teal text-white' : step === i + 1 ? 'border-indigo bg-indigo text-white' : 'border-slate-300 text-slate-700'"><Icon v-if="step > i + 1" name="check" :size="18" /><template v-else>{{ i + 1 }}</template></span>{{ s }}
					</li>
					<li v-if="i < 2" class="h-0.5 flex-1" :class="step > i + 1 ? 'bg-teal' : 'bg-slate-200'" aria-hidden="true"></li>
				</template>
			</ol>
			<p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-red-800" role="alert">{{ error }}</p>

			<section v-if="step === 1" class="sp-card p-8">
				<div class="rounded-xl border-2 border-dashed p-12 text-center" :class="drag ? 'border-indigo bg-indigo-50' : 'border-slate-300'" @dragover.prevent="drag = true" @dragleave="drag = false" @drop.prevent="onDrop">
					<p class="mb-1 text-lg font-bold">{{ t( 'Drop a CSV file here' ) }}</p>
					<p class="mb-4 text-slate-600">{{ t( 'or choose one. Up to 2 MB and 5,000 rows. The first row should be column names.' ) }}</p>
					<label class="btn btn-primary cursor-pointer" :class="busy ? 'opacity-50' : ''">{{ busy ? t( 'Reading…' ) : t( 'Choose file' ) }}<input type="file" accept=".csv,.txt,text/csv,text/plain" class="sr-only" :disabled="busy" @change="onPick" /></label>
				</div>
			</section>

			<div v-if="step === 2 && up" class="grid gap-5 xl:grid-cols-[1fr_420px]">
				<section class="sp-card overflow-hidden">
					<div class="flex items-center justify-between p-5"><h2 class="text-lg font-bold">{{ up.filename }}</h2><span class="text-sm text-slate-600">{{ t( '%d rows found', up.total_rows ) }}</span></div>
					<table>
						<thead><tr><th class="th">{{ t( 'Column in your file' ) }}</th><th class="th">{{ t( 'Example' ) }}</th><th class="th">{{ t( 'Save it as' ) }}</th></tr></thead>
						<tbody>
							<tr v-for="( h, i ) in up.headers" :key="i">
								<td class="td font-semibold">{{ h || t( '(no title)' ) }}</td>
								<td class="td">{{ up.sample[ 0 ] ? up.sample[ 0 ][ i ] : '' }}</td>
								<td class="td"><label class="sr-only" :for="'map-' + i">{{ t( 'Save column %s as', h ) }}</label><select :id="'map-' + i" v-model="mapping[ i ]" class="input" @change="preview"><option v-for="f in fields" :key="f[ 0 ]" :value="f[ 0 ]">{{ f[ 1 ] }}</option></select></td>
							</tr>
						</tbody>
					</table>
				</section>
				<section class="sp-card self-start p-6" aria-live="polite">
					<h2 class="mb-3 text-lg font-bold">{{ t( 'What will happen' ) }}</h2>
					<template v-if="result">
						<dl class="m-0 space-y-2">
							<div class="flex justify-between"><dt>{{ t( 'New contacts' ) }}</dt><dd class="m-0 font-bold">{{ num( result.new ) }}</dd></div>
							<div class="flex justify-between"><dt>{{ t( 'Already in your list' ) }}</dt><dd class="m-0 font-bold">{{ num( result.existing ) }}</dd></div>
							<div class="flex justify-between"><dt>{{ t( 'Numbers that look wrong' ) }}</dt><dd class="m-0 font-bold text-red-700">{{ num( result.invalid ) }}</dd></div>
							<div v-if="result.duplicates_in_file" class="flex justify-between"><dt>{{ t( 'Repeated in the file' ) }}</dt><dd class="m-0 font-bold">{{ num( result.duplicates_in_file ) }}</dd></div>
						</dl>
						<fieldset v-if="result.existing" class="mt-4 rounded-lg border border-slate-200 p-3"><legend class="px-1 text-sm font-semibold">{{ t( 'For the %d already in your list', result.existing ) }}</legend>
							<label class="mb-2 flex items-center gap-2"><input v-model="mode" type="radio" value="skip" @change="preview" />{{ t( 'Skip them' ) }}</label>
							<label class="flex items-center gap-2"><input v-model="mode" type="radio" value="update" @change="preview" />{{ t( 'Update their details' ) }}</label>
						</fieldset>
						<div class="mt-4"><label class="label" for="imp-group">{{ t( 'Add everyone to group' ) }}</label><select id="imp-group" v-model="groupId" class="input" @change="preview"><option value="">{{ t( 'No group' ) }}</option><option v-for="g in groups" :key="g.id" :value="g.id">{{ g.name }}</option></select></div>
						<button type="button" class="btn btn-primary mt-4 w-full" :disabled="busy || ( !result.new && !( mode === 'update' && result.existing ) )" @click="commit">{{ t( 'Import %d contacts', result.new + ( mode === 'update' ? result.existing : 0 ) ) }}</button>
						<p v-if="result.problems.length" class="mt-3 text-center"><button type="button" class="link" @click="problems">{{ t( 'Download the %d rows with problems', result.problems.length ) }}</button></p>
					</template>
					<p v-else class="text-slate-600">{{ t( 'Choose which column holds the phone number.' ) }}</p>
				</section>
			</div>

			<section v-if="step === 3 && done" class="sp-card p-8 text-center">
				<h2 class="mb-2 text-2xl font-extrabold">{{ t( 'Import finished' ) }}</h2>
				<p class="mb-5 text-slate-700">{{ t( '%d contacts added, %d updated, %d skipped because of problems.', done.created, done.updated, done.problems.length ) }}</p>
				<p v-if="done.problems.length" class="mb-5"><button type="button" class="link" @click="problems">{{ t( 'Download the %d rows with problems', done.problems.length ) }}</button></p>
				<a href="#/contacts" class="btn btn-primary no-underline">{{ t( 'See contacts' ) }}</a>
			</section>
		</div>
	</div>
</template>
