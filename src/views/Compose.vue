<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { api } from '../api';
import { t, num, duration } from '../i18n';
import { app, toast } from '../store';
import PageHeader from '../components/PageHeader.vue';
import Modal from '../components/Modal.vue';

const props = defineProps( { params: Array } );
const draftId = props.params[ 1 ] && props.params[ 1 ] !== 'g' ? Number( props.params[ 1 ] ) : 0;

const title = ref( '' );
const body = ref( '' );
const groups = ref( [] );
const selected = ref( [] ); // group ids
const numbers = ref( [] ); // pasted numbers
const addText = ref( '' );
const pv = ref( null );
const error = ref( '' );
const busy = ref( false );
const confirming = ref( false );
const confirmPv = ref( null );

onMounted( async () => {
	try {
		groups.value = ( await api( '/groups' ) ).items;
		if ( props.params[ 1 ] === 'g' && props.params[ 2 ] ) selected.value = [ Number( props.params[ 2 ] ) ];
		if ( draftId ) {
			const c = await api( '/campaigns/' + draftId );
			title.value = c.title;
			body.value = c.body;
			selected.value = ( c.selection.group_ids || [] ).map( Number );
			numbers.value = c.selection.numbers || [];
		}
	} catch ( e ) {
		error.value = e.message;
	}
	refreshPreview();
} );

const when = ref( 'now' );
const at = ref( '' );
const minAt = computed( () => {
	const d = new Date( Date.now() + 5 * 60000 );
	const p = ( n ) => String( n ).padStart( 2, '0' );
	return `${ d.getFullYear() }-${ p( d.getMonth() + 1 ) }-${ p( d.getDate() ) }T${ p( d.getHours() ) }:${ p( d.getMinutes() ) }`;
} );
const scheduling = computed( () => when.value === 'schedule' );
const niceAt = computed( () => at.value ? at.value.replace( 'T', ' ' ) : '' );
const bodyEl = ref( null );

const tplOpen = ref( false );
const templates = ref( [] );
const tplName = ref( '' );
const tplError = ref( '' );
async function openTemplates() {
	tplError.value = '';
	tplName.value = title.value || '';
	tplOpen.value = true;
	try {
		templates.value = ( await api( '/templates' ) ).items;
	} catch ( e ) {
		tplError.value = e.message;
	}
}
function useTemplate( tp ) {
	body.value = tp.body;
	tplOpen.value = false;
	toast( t( 'Template inserted.' ) );
}
async function saveTemplate() {
	tplError.value = '';
	if ( ! body.value.trim() ) { tplError.value = t( 'Write a message first.' ); return; }
	try {
		const tp = await api( '/templates', { method: 'POST', body: { name: tplName.value, body: body.value } } );
		templates.value.unshift( tp );
		tplName.value = '';
		toast( t( 'Template saved.' ) );
	} catch ( e ) {
		tplError.value = e.message;
	}
}
async function deleteTemplate( tp ) {
	try {
		await api( '/templates/' + tp.id, { method: 'DELETE' } );
		templates.value = templates.value.filter( ( x ) => x.id !== tp.id );
	} catch ( e ) {
		tplError.value = e.message;
	}
}
const tags = [ '{first_name}', '{last_name}', '{name}', '{group}' ];
function insertTag( tag ) {
	const el = bodyEl.value;
	const start = el ? el.selectionStart : body.value.length;
	const end = el ? el.selectionEnd : body.value.length;
	body.value = body.value.slice( 0, start ) + tag + body.value.slice( end );
	if ( el ) {
		requestAnimationFrame( () => { el.focus(); el.setSelectionRange( start + tag.length, start + tag.length ); } );
	}
}

const payload = () => ( { title: title.value, body: body.value, group_ids: selected.value, numbers: numbers.value } );

let timer, seq = 0;
async function refreshPreview() {
	const mine = ++seq;
	try {
		const r = await api( '/campaigns/preview', { method: 'POST', body: payload() } );
		if ( mine === seq ) pv.value = r;
	} catch ( e ) { /* keep the previous preview */ }
}
function schedule() {
	clearTimeout( timer );
	timer = setTimeout( refreshPreview, 300 );
}
watch( [ body, selected, numbers ], schedule, { deep: true } );
onBeforeUnmount( () => clearTimeout( timer ) );

const chosen = computed( () => selected.value.map( ( id ) => groups.value.find( ( g ) => Number( g.id ) === id ) ).filter( Boolean ) );
const available = computed( () => groups.value.filter( ( g ) => ! selected.value.includes( Number( g.id ) ) ) );
function addGroup( e ) {
	const v = Number( e.target.value );
	if ( v ) selected.value = [ ...selected.value, v ];
	e.target.value = '';
}
function addNumbers() {
	const parts = addText.value.split( /[\s,;]+/ ).map( ( s ) => s.trim() ).filter( Boolean );
	if ( parts.length ) numbers.value = [ ...new Set( [ ...numbers.value, ...parts ] ) ];
	addText.value = '';
}
const fill = computed( () => ( pv.value && pv.value.per_segment ? Math.min( 100, Math.round( 100 * ( 1 - pv.value.remaining / pv.value.per_segment ) ) ) : 0 ) );
const peopleNote = computed( () => {
	if ( ! pv.value ) return '';
	const bits = [];
	if ( pv.value.opted_out ) bits.push( t( '%d opted out', pv.value.opted_out ) );
	if ( pv.value.invalid ) bits.push( t( '%d invalid numbers', pv.value.invalid ) );
	if ( pv.value.duplicates ) bits.push( t( '%d duplicates', pv.value.duplicates ) );
	return bits.length ? t( '%d people after removing %s.', pv.value.recipients, bits.join( ', ' ) ) : t( '%d people.', pv.value.recipients );
} );
const ready = computed( () => app.status && app.status.configured );
const canSend = computed( () => ready.value && body.value.trim() && title.value.trim() && pv.value && pv.value.recipients > 0 );

async function review() {
	error.value = '';
	if ( ! title.value.trim() ) { error.value = t( 'Give the campaign a name.' ); return; }
	if ( ! body.value.trim() ) { error.value = t( 'Write a message first.' ); return; }
	if ( scheduling.value && ! at.value ) { error.value = t( 'Pick the date and time to send.' ); return; }
	busy.value = true;
	try {
		confirmPv.value = await api( '/campaigns/preview', { method: 'POST', body: payload() } );
		if ( ! confirmPv.value.recipients ) { error.value = t( 'No one to send to. Add a group or a number.' ); return; }
		confirming.value = true;
	} catch ( e ) {
		error.value = e.message;
	} finally {
		busy.value = false;
	}
}
async function send() {
	busy.value = true;
	try {
		const c = await api( '/campaigns', { method: 'POST', body: { ...payload(), mode: 'send', confirmed: true, id: draftId || undefined, scheduled_at: scheduling.value ? new Date( at.value ).toISOString().slice( 0, 19 ) + 'Z' : undefined } } );
		toast( scheduling.value ? t( 'Campaign scheduled.' ) : t( 'Campaign started.' ) );
		window.location.hash = '#/campaigns/' + c.id;
	} catch ( e ) {
		confirming.value = false;
		error.value = e.message;
	} finally {
		busy.value = false;
	}
}
async function saveDraft() {
	error.value = '';
	if ( ! title.value.trim() ) { error.value = t( 'Give the campaign a name.' ); return; }
	busy.value = true;
	try {
		await api( '/campaigns', { method: 'POST', body: { ...payload(), mode: 'draft', id: draftId || undefined } } );
		toast( t( 'Draft saved.' ) );
		window.location.hash = '#/campaigns';
	} catch ( e ) {
		error.value = e.message;
	} finally {
		busy.value = false;
	}
}
</script>

<template>
	<div>
		<PageHeader :title="t( 'Compose' )" :subtitle="t( 'Write a message, pick who gets it, see exactly how it will look' )" />
		<div class="space-y-5 p-8">
			<p v-if="app.status && !app.status.configured" class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-amber-900" role="alert">
				{{ t( 'Connect your gateway before sending.' ) }} <a href="#/settings" class="link">{{ t( 'Open settings' ) }}</a>
			</p>
			<div class="grid gap-8 xl:grid-cols-[1fr_330px]">
				<form class="sp-card space-y-6 p-6" @submit.prevent="review">
					<div>
						<label class="label" for="c-title">{{ t( 'Campaign name' ) }}</label>
						<input id="c-title" v-model="title" class="input" maxlength="150" required />
					</div>

					<div>
						<label class="label" for="c-add-group">{{ t( 'Recipients' ) }}</label>
						<div class="flex flex-wrap items-center gap-2 rounded-lg border border-slate-300 bg-white p-2.5">
							<span v-for="g in chosen" :key="g.id" class="inline-flex items-center gap-2 rounded-full bg-indigo-50 px-3 py-1.5 text-sm font-semibold text-indigo">
								{{ g.name }} <span class="font-normal">{{ g.members }}</span>
								<button type="button" class="cursor-pointer border-0 bg-transparent p-0 text-base leading-none text-indigo" :aria-label="t( 'Remove group %s', g.name )" @click="selected = selected.filter( ( x ) => x !== Number( g.id ) )">&times;</button>
							</span>
							<span v-for="n in numbers" :key="n" class="inline-flex items-center gap-2 rounded-full bg-slate-100 px-3 py-1.5 text-sm font-semibold">
								{{ n }}
								<button type="button" class="cursor-pointer border-0 bg-transparent p-0 text-base leading-none" :aria-label="t( 'Remove number %s', n )" @click="numbers = numbers.filter( ( x ) => x !== n )">&times;</button>
							</span>
							<select id="c-add-group" class="input w-auto min-w-[160px] flex-none" :aria-label="t( 'Add a group' )" @change="addGroup">
								<option value="">{{ available.length ? t( 'Add a group…' ) : t( 'No more groups' ) }}</option>
								<option v-for="g in available" :key="g.id" :value="g.id">{{ g.name }} ({{ g.members }})</option>
							</select>
							<input v-model="addText" class="input min-w-[200px] flex-1 border-0" type="text" :placeholder="t( 'or paste a number, press Enter' )" :aria-label="t( 'Paste a phone number' )" @keydown.enter.prevent="addNumbers" @blur="addNumbers" />
						</div>
						<p class="hint" aria-live="polite">{{ peopleNote }}</p>
					</div>

					<div>
						<label class="label" for="c-body">{{ t( 'Message' ) }}</label>
						<textarea id="c-body" ref="bodyEl" v-model="body" class="input" style="min-height: 130px" required></textarea>
						<div class="mt-2 flex flex-wrap items-center gap-2 text-sm"><span class="text-slate-600">{{ t( 'Insert:' ) }}</span><button v-for="tg in tags" :key="tg" type="button" class="btn btn-sm" @click="insertTag( tg )">{{ tg }}</button><span class="flex-1"></span><button type="button" class="btn btn-sm" @click="openTemplates">{{ t( 'Templates' ) }}</button></div>
						<p class="hint">{{ t( 'Personalise each message. Add a fallback with a bar, for example {first_name|friend}.' ) }}</p>
						<p v-if="pv && pv.unknown_tags && pv.unknown_tags.length" class="mt-1 text-sm text-red-700" role="alert">{{ t( 'Unknown tag: %s. It will be sent as written.', pv.unknown_tags.join( ', ' ) ) }}</p>
						<div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-sm text-slate-600">
							<span v-if="app.status && app.status.mock === false && pv && pv.text !== body" class="text-xs">{{ t( 'Your signature prefix is added automatically.' ) }}</span><span v-else></span>
							<span v-if="pv" aria-live="polite">{{ t( '%d characters', pv.chars ) }} · {{ pv.segments_each === 1 ? t( '1 segment' ) : t( '%d segments', pv.segments_each ) }} · {{ pv.encoding }}</span>
						</div>
						<div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-200" aria-hidden="true"><div class="h-full bg-teal transition-all" :style="{ width: fill + '%' }"></div></div>
						<p v-if="pv && pv.encoding === 'UCS-2' && pv.non_gsm.length" class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">
							{{ t( 'The character %s switches this message to Unicode, so each part holds only %d characters. Replacing it keeps the message cheaper.', pv.non_gsm.slice( 0, 4 ).join( ' ' ), pv.per_segment ) }}
						</p>
					</div>

					<div>
						<span class="label">{{ t( 'When to send' ) }}</span>
						<div class="grid gap-2 sm:grid-cols-2">
							<label class="flex cursor-pointer items-center gap-2 rounded-lg border px-4 py-3 font-semibold" :class="!scheduling ? 'border-indigo bg-indigo-50' : 'border-slate-200'"><input v-model="when" type="radio" value="now" class="accent-indigo" />{{ t( 'Send now, paced' ) }}</label>
							<label class="flex cursor-pointer items-center gap-2 rounded-lg border px-4 py-3 font-semibold" :class="scheduling ? 'border-indigo bg-indigo-50' : 'border-slate-200'"><input v-model="when" type="radio" value="schedule" class="accent-indigo" />{{ t( 'Schedule for later' ) }}</label>
						</div>
						<div v-if="scheduling" class="mt-3">
							<label class="label" for="c-at">{{ t( 'Send on' ) }}</label>
							<input id="c-at" v-model="at" class="input" type="datetime-local" :min="minAt" />
							<p class="hint">{{ t( 'Uses your computer clock. Recipients who opt out before then are skipped.' ) }}</p>
						</div>
						<p v-if="app.status && app.status.quiet.enabled" class="hint">{{ t( 'Quiet hours are on: nothing is sent between %s and %s.', app.status.quiet.start, app.status.quiet.end ) }}</p>
					</div>

					<p v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">{{ error }}</p>
					<div class="flex justify-end gap-3">
						<button type="button" class="btn" :disabled="busy" @click="saveDraft">{{ t( 'Save draft' ) }}</button>
						<button type="submit" class="btn btn-primary" :disabled="busy || !canSend">{{ scheduling ? t( 'Review and schedule' ) : t( 'Review and send' ) }}</button>
					</div>
				</form>

				<aside aria-label="Preview">
					<div class="mx-auto h-[430px] w-[290px] rounded-[44px] border-[9px] border-ink bg-white p-4">
						<div class="mb-3 text-center text-xs text-slate-600"><div>{{ pv && pv.sender_number ? pv.sender_number : t( 'Your phone' ) }}</div><div>{{ t( 'Text message · Now' ) }}</div></div>
						<div v-if="body.trim()" class="break-words rounded-2xl rounded-tl-sm bg-slate-100 px-3.5 py-3 text-[14px] leading-snug">{{ pv ? pv.text : body }}</div>
					</div>
					<p class="mx-auto mt-3 max-w-[290px] text-center text-xs text-slate-600">{{ t( 'Preview of the text as it will be sent. Your signature prefix is added automatically.' ) }}</p>
				</aside>
			</div>

			<section class="sp-card flex flex-wrap items-center gap-x-10 gap-y-3 p-5" aria-live="polite">
				<div><div class="text-sm text-slate-600">{{ t( 'Recipients' ) }}</div><div class="text-2xl font-extrabold">{{ pv ? num( pv.recipients ) : '—' }}</div></div>
				<div><div class="text-sm text-slate-600">{{ t( 'Estimated segments' ) }}</div><div class="text-2xl font-extrabold">{{ pv ? num( pv.segments_total ) : '—' }}</div></div>
				<div><div class="text-sm text-slate-600">{{ t( 'Estimated time at your pacing' ) }}</div><div class="text-2xl font-extrabold">{{ pv && pv.recipients ? duration( pv.eta_seconds ) : '—' }}</div></div>
				<p class="ml-auto max-w-sm text-sm text-slate-600">{{ t( 'Messages are released in groups of %d so the SIM is not flooded. You can pause at any time.', pv ? pv.chunk_size : 20 ) }}</p>
			</section>
		</div>

		<Modal v-if="tplOpen" :title="t( 'Message templates' )" wide @close="tplOpen = false">
			<p v-if="tplError" class="mb-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">{{ tplError }}</p>
			<form class="mb-5" @submit.prevent="saveTemplate">
				<label class="label" for="tpl-name">{{ t( 'Save the message above as a template' ) }}</label>
				<div class="flex gap-2"><input id="tpl-name" v-model="tplName" class="input" maxlength="80" :placeholder="t( 'Template name' )" /><button type="submit" class="btn btn-primary" :disabled="!body.trim()">{{ t( 'Save' ) }}</button></div>
			</form>
			<h3 class="mb-1 text-sm font-bold">{{ t( 'Saved templates (%d)', templates.length ) }}</h3>
			<p v-if="!templates.length" class="text-sm text-slate-600">{{ t( 'No templates yet.' ) }}</p>
			<ul class="m-0 max-h-[320px] list-none overflow-y-auto p-0">
				<li v-for="tp in templates" :key="tp.id" class="flex items-start justify-between gap-3 border-b border-slate-100 py-3">
					<div class="min-w-0"><div class="font-semibold">{{ tp.name }}</div><div class="truncate text-sm text-slate-600">{{ tp.body }}</div></div>
					<div class="flex shrink-0 gap-3"><button type="button" class="link" @click="useTemplate( tp )">{{ t( 'Use' ) }}</button><button type="button" class="link" @click="deleteTemplate( tp )">{{ t( 'Delete' ) }}</button></div>
				</li>
			</ul>
			<div class="mt-4 flex justify-end"><button type="button" class="btn" @click="tplOpen = false">{{ t( 'Done' ) }}</button></div>
		</Modal>
		<Modal v-if="confirming && confirmPv" :title="scheduling ? t( 'Schedule for %d people?', confirmPv.recipients ) : t( 'Send to %d people?', confirmPv.recipients )" @close="confirming = false">
			<p class="mb-4 text-[15px] text-slate-800">{{ t( 'About %d SMS segments, released in groups of %d. At your current pacing this takes %s.', confirmPv.segments_total, confirmPv.chunk_size, duration( confirmPv.eta_seconds ) ) }}</p>
			<div class="mb-4 whitespace-pre-wrap break-words rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm">{{ confirmPv.text }}</div>
			<ul class="mb-5 list-disc space-y-1 pl-5 text-[15px]">
				<li v-if="confirmPv.sender_number">{{ t( 'Sending from the phone at %s', confirmPv.sender_number ) }}</li>
				<li v-if="confirmPv.opted_out">{{ t( 'Opted-out contacts excluded: %d', confirmPv.opted_out ) }}</li>
				<li v-if="confirmPv.invalid">{{ t( 'Contacts with invalid numbers excluded: %d', confirmPv.invalid ) }}</li>
				<li v-if="scheduling">{{ t( 'Sending starts at %s and pauses automatically during quiet hours. You can cancel until then.', niceAt ) }}</li>
				<li v-else>{{ confirmPv.quiet_enabled ? t( 'Sending starts now and pauses automatically during quiet hours' ) : t( 'Sending starts now. You can pause at any time.' ) }}</li>
			</ul>
			<div class="flex justify-end gap-3">
				<button type="button" class="btn" @click="confirming = false">{{ t( 'Go back' ) }}</button>
				<button type="button" class="btn btn-primary" :disabled="busy" data-autofocus @click="send">{{ busy ? t( 'Starting…' ) : ( scheduling ? t( 'Schedule campaign' ) : t( 'Send campaign' ) ) }}</button>
			</div>
		</Modal>
	</div>
</template>
