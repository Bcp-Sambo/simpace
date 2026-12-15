import { createApp } from 'vue';
import '@fontsource-variable/inter';
import './style.css';
import App from './App.vue';

const el = document.getElementById( 'simpace-app' );
if ( el ) {
	el.innerHTML = '';
	createApp( App ).mount( el );
}
