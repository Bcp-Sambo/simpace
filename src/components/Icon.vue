<script setup>
import { computed } from 'vue';

const props = defineProps( { name: { type: String, required: true }, size: { type: Number, default: 20 } } );
// Stroke icons (24x24 grid).
const paths = {
	dashboard: 'M3 3h7v7H3zM14 3h7v7h-7zM14 14h7v7h-7zM3 14h7v7H3z',
	compose: 'M22 2 11 13M22 2l-7 20-4-9-9-4z',
	campaigns: 'M3 11v2a1 1 0 0 0 1 1h3l5 4V6L7 10H4a1 1 0 0 0-1 1zM16 8.5a5 5 0 0 1 0 7',
	contacts: 'M17 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2M10 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM21 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8',
	groups: 'm12 2 10 5-10 5L2 7zM2 12l10 5 10-5M2 17l10 5 10-5',
	inbox: 'M22 12h-6l-2 3h-4l-2-3H2M5.5 5.1 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.5-6.9A2 2 0 0 0 16.7 4H7.2a2 2 0 0 0-1.7 1.1z',
	reports: 'M18 20V10M12 20V4M6 20v-6',
	health: 'M22 12h-4l-3 9L9 3l-3 9H2',
	logs: 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h8M8 9h2',
	settings: 'M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6',
	check: 'M20 6 9 17l-5-5',
	x: 'M18 6 6 18M6 6l12 12',
	plus: 'M12 5v14M5 12h14',
};
const d = computed( () => paths[ props.name ] || '' );
</script>

<template>
	<svg :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
		<path :d="d" />
	</svg>
</template>
