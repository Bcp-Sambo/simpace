<script setup>
import { onMounted, onBeforeUnmount, ref, nextTick } from 'vue';
import { t } from '../i18n';

const props = defineProps( { title: { type: String, required: true }, wide: Boolean } );
const emit = defineEmits( [ 'close' ] );
const box = ref( null );
let opener = null;

function onKey( e ) {
	if ( e.key === 'Escape' ) emit( 'close' );
	if ( e.key === 'Tab' && box.value ) {
		const f = box.value.querySelectorAll( 'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])' );
		const els = [ ...f ].filter( ( x ) => ! x.disabled && x.offsetParent !== null );
		if ( ! els.length ) return;
		const first = els[ 0 ], last = els[ els.length - 1 ];
		if ( e.shiftKey && document.activeElement === first ) { e.preventDefault(); last.focus(); }
		else if ( ! e.shiftKey && document.activeElement === last ) { e.preventDefault(); first.focus(); }
	}
}
onMounted( async () => {
	opener = document.activeElement;
	document.addEventListener( 'keydown', onKey );
	await nextTick();
	const target = box.value && box.value.querySelector( '[data-autofocus], input, select, textarea' );
	( target || box.value ).focus();
} );
onBeforeUnmount( () => {
	document.removeEventListener( 'keydown', onKey );
	if ( opener && opener.focus ) opener.focus();
} );
</script>

<template>
	<div class="fixed inset-0 z-[100000] flex items-start justify-center overflow-y-auto bg-slate-900/50 p-4 pt-[8vh]" @mousedown.self="emit( 'close' )">
		<div ref="box" role="dialog" aria-modal="true" :aria-label="title" tabindex="-1" class="w-full rounded-2xl bg-white p-7 shadow-xl" :class="wide ? 'max-w-2xl' : 'max-w-lg'">
			<div class="mb-4 flex items-start justify-between gap-4">
				<h2 class="text-2xl font-extrabold">{{ title }}</h2>
				<button type="button" class="btn btn-sm" :aria-label="t( 'Close' )" @click="emit( 'close' )">&times;</button>
			</div>
			<slot />
		</div>
	</div>
</template>
