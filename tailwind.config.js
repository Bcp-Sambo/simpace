/** Tailwind is scoped to the plugin's own root so it can never restyle wp-admin. */
module.exports = {
	content: [ './src/**/*.{vue,js}' ],
	important: '#simpace-app',
	corePlugins: { preflight: false },
	theme: {
		extend: {
			colors: {
				indigo: { DEFAULT: '#2B2A6B', 50: '#EEF0FF', 100: '#E0E3FF', 700: '#2B2A6B', 800: '#222158' },
				teal: { DEFAULT: '#14B8A6', 600: '#0F8F80' },
				ink: '#0F172A',
				canvas: '#F8FAFC',
				amber: { DEFAULT: '#F59E0B' },
			},
			fontFamily: { sans: [ '"Inter Variable"', 'Inter', 'system-ui', 'sans-serif' ] },
			boxShadow: { card: '0 1px 2px rgba(15,23,42,.04)' },
		},
	},
};
