<script setup>
import { computed } from 'vue';

const props = defineProps( { first: String, last: String, phone: String } );
const initials = computed( () => {
	const s = ( ( props.first || '' )[ 0 ] || '' ) + ( ( props.last || '' )[ 0 ] || '' );
	return ( s || '#' ).toUpperCase();
} );
</script>

<template>
	<span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-xs font-bold text-indigo" aria-hidden="true">{{ initials }}</span>
</template>
