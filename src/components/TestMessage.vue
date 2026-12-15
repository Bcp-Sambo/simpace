<script setup>
import { ref } from 'vue';
import { api } from '../api';
import { t } from '../i18n';
import { toast } from '../store';
import Modal from './Modal.vue';

const emit = defineEmits( [ 'close' ] );
const phone = ref( '' );
const body = ref( t( 'Test message from SIMPace.' ) );
const busy = ref( false );
const error = ref( '' );

async function send() {
	error.value = '';
	busy.value = true;
	try {
		const c = await api( '/campaigns', { method: 'POST', body: { mode: 'send', confirmed: true, title: t( 'Test message' ), body: body.value, numbers: [ phone.value ], group_ids: [] } } );
		toast( t( 'Test message queued. It leaves with the next minute tick.' ) );
		emit( 'close' );
		window.location.hash = '#/campaigns/' + c.id;
	} catch ( e ) {
		error.value = e.message;
	} finally {
		busy.value = false;
	}
}
</script>

<template>
	<Modal :title="t( 'Send a test message' )" @close="emit( 'close' )">
		<form @submit.prevent="send">
			<p class="mb-4 text-slate-700">{{ t( 'Send one message to your own number to check that the whole chain works.' ) }}</p>
			<label class="label" for="tm-phone">{{ t( 'Phone number' ) }}</label>
			<input id="tm-phone" v-model="phone" class="input mb-3" type="tel" inputmode="tel" required autocomplete="off" :placeholder="t( 'e.g. 0803 000 0000' )" />
			<label class="label" for="tm-body">{{ t( 'Message' ) }}</label>
			<textarea id="tm-body" v-model="body" class="input" maxlength="1000" required></textarea>
			<p v-if="error" class="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">{{ error }}</p>
			<div class="mt-5 flex justify-end gap-2">
				<button type="button" class="btn" @click="emit( 'close' )">{{ t( 'Cancel' ) }}</button>
				<button type="submit" class="btn btn-primary" :disabled="busy">{{ busy ? t( 'Sending…' ) : t( 'Send test' ) }}</button>
			</div>
		</form>
	</Modal>
</template>
