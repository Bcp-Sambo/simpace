<script setup>
import { computed } from 'vue';
import { t } from '../i18n';

const props = defineProps( { state: { type: String, required: true } } );
// Colour plus a text label: the state is never conveyed by colour alone.
const map = computed( () => ( {
	pending: [ t( 'Waiting' ), 'bg-slate-100 text-slate-700' ],
	queued: [ t( 'Queued' ), 'bg-slate-100 text-slate-700' ],
	sent: [ t( 'Sent' ), 'bg-blue-100 text-blue-800' ],
	delivered: [ t( 'Delivered' ), 'bg-green-100 text-green-800' ],
	failed: [ t( 'Failed' ), 'bg-red-100 text-red-800' ],
	expired: [ t( 'Expired' ), 'bg-amber-100 text-amber-800' ],
	unknown: [ t( 'Unconfirmed' ), 'bg-amber-100 text-amber-800' ],
	cancelled: [ t( 'Cancelled' ), 'bg-slate-100 text-slate-700' ],
	sending: [ t( 'Running' ), 'bg-indigo-100 text-indigo' ],
	done: [ t( 'Completed' ), 'bg-green-100 text-green-800' ],
	paused: [ t( 'Paused' ), 'bg-amber-100 text-amber-800' ],
	draft: [ t( 'Draft' ), 'bg-slate-100 text-slate-700' ],
	scheduled: [ t( 'Scheduled' ), 'bg-blue-100 text-blue-800' ],
	active: [ t( 'Active' ), 'bg-green-100 text-green-800' ],
	opted_out: [ t( 'Opted out' ), 'bg-slate-100 text-slate-700' ],
	invalid: [ t( 'Invalid number' ), 'bg-red-100 text-red-800' ],
} ) );
const info = computed( () => map.value[ props.state ] || [ props.state, 'bg-slate-100 text-slate-700' ] );
</script>

<template>
	<span class="pill" :class="info[1]">{{ info[0] }}</span>
</template>
