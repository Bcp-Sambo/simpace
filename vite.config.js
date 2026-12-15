import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';
import { resolve } from 'node:path';

// Builds one script and one stylesheet into assets/app/. Everything (including the
// Inter font) is bundled locally: the plugin never loads a CDN.
export default defineConfig( {
	base: './', // font URLs in app.css must be relative to the stylesheet, not the site root
	plugins: [ vue() ],
	define: { 'process.env.NODE_ENV': JSON.stringify( 'production' ), __VUE_OPTIONS_API__: false, __VUE_PROD_DEVTOOLS__: false },
	build: {
		outDir: 'assets/app',
		emptyOutDir: true,
		cssCodeSplit: false,
		assetsInlineLimit: 0,
		rollupOptions: {
			input: { app: resolve( __dirname, 'src/main.js' ) },
			output: {
				format: 'iife',
				entryFileNames: '[name].js',
				assetFileNames: ( info ) => ( /\.css$/.test( info.names?.[ 0 ] || info.name || '' ) ? 'app.css' : 'fonts/[name][extname]' ),
			},
		},
	},
} );
