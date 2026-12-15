<script setup>
import { app } from '../store';
import { t } from '../i18n';

defineProps( { title: String, subtitle: String, showStatus: { type: Boolean, default: true } } );
</script>

<template>
	<header class="flex min-h-[76px] items-center justify-between gap-4 border-b border-slate-200 bg-white px-8 py-3">
		<div>
			<h1 class="text-2xl font-extrabold leading-tight">{{ title }}</h1>
			<p v-if="subtitle" class="text-sm text-slate-600">{{ subtitle }}</p>
		</div>
		<div class="flex items-center gap-3">
			<span v-if="showStatus && app.status && app.status.phone.state === 'online'" class="pill bg-green-100 text-green-800">{{ t( 'Gateway online' ) }}</span>
			<span v-else-if="showStatus && app.status && app.status.phone.state === 'offline'" class="pill bg-red-100 text-red-800">{{ t( 'Gateway offline' ) }}</span>
			<span v-else-if="showStatus && app.status && app.status.phone.state === 'unconfigured'" class="pill bg-amber-100 text-amber-800">{{ t( 'Not connected' ) }}</span>
			<slot />
		</div>
	</header>
</template>
