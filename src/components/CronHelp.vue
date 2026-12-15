<script setup>
import { computed } from 'vue';
import { t } from '../i18n';
import { copyText } from '../settings';

const props = defineProps( { cron: { type: Object, default: null } } );

const url = computed( () => ( props.cron ? props.cron.url : 'https://your-site.com/wp-cron.php?doing_wp_cron' ) );
const path = computed( () => ( props.cron ? props.cron.path : '/path/to/wordpress' ) );
const curlLine = computed( () => `* * * * * curl -fsS "${ url.value }" > /dev/null 2>&1` );
const cliLine = computed( () => `* * * * * cd ${ path.value } && wp cron event run --due-now > /dev/null 2>&1` );
const configLine = "define( 'DISABLE_WP_CRON', true );";
</script>

<template>
	<section class="sp-card p-6" :aria-label="t( 'Set up a cron job' )">
		<h2 class="mb-1 text-base font-bold">{{ t( 'Set up a real cron job (recommended)' ) }}</h2>
		<p class="mb-4 text-slate-700">{{ t( 'SIMPace sends messages a few at a time, once a minute, and starts scheduled campaigns, through WordPress cron. By default WordPress cron only runs when someone visits your site, so on a quiet site messages and scheduled sends can run late. A real cron job calls it every minute whatever the traffic.' ) }}</p>

		<ol class="m-0 list-decimal space-y-4 pl-5">
			<li>
				<strong>{{ t( 'Turn off the visit-triggered cron.' ) }}</strong> {{ t( 'Open wp-config.php (in the main WordPress folder) and add this line above the text "That\'s all, stop editing":' ) }}
				<div class="mt-2 flex items-center gap-2"><code class="block flex-1 overflow-x-auto rounded-lg bg-slate-100 px-3 py-2 text-sm">{{ configLine }}</code><button type="button" class="btn btn-sm" @click="copyText( configLine )">{{ t( 'Copy' ) }}</button></div>
			</li>
			<li>
				<strong>{{ t( 'Add a cron job that runs every minute.' ) }}</strong> {{ t( 'In cPanel this is Cron Jobs: choose "Once Per Minute (* * * * *)" and paste the command below. On a VPS run crontab -e and paste the whole line.' ) }}
				<div class="mt-2 flex items-center gap-2"><code class="block flex-1 overflow-x-auto whitespace-nowrap rounded-lg bg-slate-100 px-3 py-2 text-sm">{{ curlLine }}</code><button type="button" class="btn btn-sm" @click="copyText( curlLine )">{{ t( 'Copy' ) }}</button></div>
				<p class="mt-2 text-sm text-slate-600">{{ t( 'If your server has WP-CLI, this does the same without a web request:' ) }}</p>
				<div class="mt-1 flex items-center gap-2"><code class="block flex-1 overflow-x-auto whitespace-nowrap rounded-lg bg-slate-100 px-3 py-2 text-sm">{{ cliLine }}</code><button type="button" class="btn btn-sm" @click="copyText( cliLine )">{{ t( 'Copy' ) }}</button></div>
			</li>
			<li><strong>{{ t( 'Check it works.' ) }}</strong> {{ t( 'Wait two minutes, then press "Run checks again". The queue check should turn green and say a real cron job is driving it.' ) }}</li>
		</ol>
		<p class="mt-4 text-sm text-slate-600">{{ t( 'If your host only allows a cron every 5 minutes, use that instead. Sending still works, and scheduled campaigns may start up to 5 minutes late. If you are not sure how to do this, send these steps to your host\'s support.' ) }}</p>
	</section>
</template>
