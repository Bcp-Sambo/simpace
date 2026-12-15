<script setup>
import { ref, onMounted, onBeforeUnmount } from 'vue';
import { api } from '../api';
import { t, fmtTime } from '../i18n';
import { app, toast, refreshStatus } from '../store';
import PageHeader from '../components/PageHeader.vue';
import Avatar from '../components/Avatar.vue';
import StateChip from '../components/StateChip.vue';
import Modal from '../components/Modal.vue';

const threads = ref( { items: [], total: 0 } );
const selected = ref( '' );
const thread = ref( null );
const error = ref( '' );
const loading = ref( true );
const confirmDelete = ref( false );
let timer;

const label = ( x ) => x.name || x.phone;

async function loadThreads() {
	try {
		threads.value = await api( '/inbox' );
		error.value = '';
	} catch ( e ) {
		error.value = e.message;
	} finally {
		loading.value = false;
	}
}
async function open( phone ) {
	selected.value = phone;
	try {
		thread.value = await api( '/inbox/thread', { query: { phone } } );
		await api( '/inbox/read', { method: 'POST', body: { phone } } );
		await Promise.all( [ loadThreads(), refreshStatus() ] );
		requestAnimationFrame( () => {
			const el = document.getElementById( 'sp-thread' );
			if ( el ) el.scrollTop = el.scrollHeight;
		} );
	} catch ( e ) {
		error.value = e.message;
	}
}
async function removeThread() {
	try {
		await api( '/inbox/delete', { method: 'POST', body: { phone: selected.value } } );
		confirmDelete.value = false;
		thread.value = null;
		selected.value = '';
		toast( t( 'Conversation deleted.' ) );
		await Promise.all( [ loadThreads(), refreshStatus() ] );
	} catch ( e ) {
		toast( e.message, 'error' );
	}
}

onMounted( async () => {
	await loadThreads();
	timer = setInterval( () => document.visibilityState === 'visible' && loadThreads(), 15000 );
} );
onBeforeUnmount( () => clearInterval( timer ) );
</script>

<template>
	<div>
		<PageHeader :title="t( 'Inbox' )" :subtitle="t( 'Replies from your contacts. A reply of STOP opts the person out automatically.' )" :show-status="false" />
		<div class="p-8">
			<p v-if="error" class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-red-800" role="alert">{{ error }}</p>
			<p class="mb-4 rounded-lg bg-slate-100 px-4 py-3 text-sm text-slate-700">{{ t( 'Not seeing a reply you know was sent? Open the Messages app on the SIM phone and turn off RCS chat features (Settings, RCS chats), so that people\'s texts arrive as normal SMS. Pictures and RCS chats that arrive as MMS are shown too, but only the text part.' ) }}</p>
			<div v-if="!loading && !threads.items.length" class="sp-card p-8 text-center">
				<h2 class="mb-2 text-lg font-bold">{{ t( 'No replies yet' ) }}</h2>
				<p class="mx-auto max-w-xl text-slate-600">{{ t( 'Replies appear here once the phone reports them to your site. If you set up SIMPace before this version, open Settings and press "Register with gateway" once so the gateway also sends received messages.' ) }}</p>
			</div>
			<div v-else class="grid gap-5 lg:grid-cols-[340px_1fr]">
				<section class="sp-card max-h-[70vh] overflow-y-auto p-0" :aria-label="t( 'Conversations' )">
					<ul class="m-0 list-none p-0">
						<li v-for="x in threads.items" :key="x.phone">
							<button type="button" class="flex w-full cursor-pointer items-start gap-3 border-0 border-b border-slate-100 px-4 py-3 text-left" :class="selected === x.phone ? 'bg-indigo-50' : 'bg-white hover:bg-slate-50'" :aria-current="selected === x.phone" @click="open( x.phone )">
								<Avatar :first="x.name || '#'" :last="''" />
								<span class="min-w-0 flex-1">
									<span class="flex items-center justify-between gap-2"><span class="truncate" :class="x.unread ? 'font-extrabold' : 'font-semibold'">{{ label( x ) }}</span><span class="shrink-0 text-xs text-slate-600">{{ fmtTime( x.last_at ) }}</span></span>
									<span class="flex items-center justify-between gap-2"><span class="truncate text-sm text-slate-600">{{ x.last_body }}</span><span v-if="x.unread" class="shrink-0 rounded-full bg-indigo px-2 py-0.5 text-xs font-bold text-white" :aria-label="t( '%d unread', x.unread )">{{ x.unread }}</span></span>
									<span v-if="x.is_stop" class="mt-1 inline-block rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">{{ t( 'Opted out' ) }}</span>
								</span>
							</button>
						</li>
					</ul>
				</section>

				<section class="sp-card flex max-h-[70vh] min-h-[320px] flex-col p-0" :aria-label="t( 'Conversation' )">
					<div v-if="!thread" class="m-auto p-8 text-slate-600">{{ t( 'Pick a conversation.' ) }}</div>
					<template v-else>
						<div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
							<div><div class="text-lg font-extrabold">{{ label( thread ) }}</div><div class="text-sm text-slate-600">{{ thread.phone }} <StateChip v-if="thread.status" :state="thread.status" class="ml-2" /></div></div>
							<button type="button" class="btn btn-danger btn-sm" @click="confirmDelete = true">{{ t( 'Delete conversation' ) }}</button>
						</div>
						<div id="sp-thread" class="flex-1 space-y-3 overflow-y-auto px-5 py-4">
							<div v-for="( m, i ) in thread.items" :key="i" class="flex" :class="m.dir === 'out' ? 'justify-end' : 'justify-start'">
								<div class="max-w-[75%] whitespace-pre-wrap break-words rounded-2xl px-3.5 py-2.5 text-[14px] leading-snug" :class="m.dir === 'out' ? 'rounded-tr-sm bg-indigo text-white' : 'rounded-tl-sm bg-slate-100'">
									{{ m.body }}
									<div class="mt-1 text-xs" :class="m.dir === 'out' ? 'text-indigo-100' : 'text-slate-600'">{{ fmtTime( m.at ) }}<span v-if="m.dir === 'out'"> · {{ m.state }}</span><span v-if="m.is_stop"> · {{ t( 'Opted out' ) }}</span></div>
								</div>
							</div>
						</div>
					</template>
				</section>
			</div>
		</div>

		<Modal v-if="confirmDelete" :title="t( 'Delete this conversation?' )" @close="confirmDelete = false">
			<p class="mb-5 text-[15px]">{{ t( 'The replies received from this number are deleted for good. The contact and the messages you sent stay.' ) }}</p>
			<div class="flex justify-end gap-3"><button type="button" class="btn" @click="confirmDelete = false">{{ t( 'Cancel' ) }}</button><button type="button" class="btn btn-danger" data-autofocus @click="removeThread">{{ t( 'Delete' ) }}</button></div>
		</Modal>
	</div>
</template>
