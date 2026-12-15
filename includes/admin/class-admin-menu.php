<?php
/**
 * Admin menu and SPA mount point.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the single SIMPace admin page.
 */
class SIMPace_Admin_Menu {

	const SLUG = 'simpace';

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
	}

	/**
	 * First plugin capability the current user holds, used for the menu entry.
	 *
	 * @return string
	 */
	private function menu_capability() {
		foreach ( SIMPace_Plugin::capabilities() as $cap ) {
			if ( current_user_can( $cap ) ) {
				return $cap;
			}
		}
		return 'simpace_send';
	}

	/**
	 * Add the top-level menu.
	 *
	 * @return void
	 */
	public function add_menu() {
		add_menu_page(
			__( 'SIMPace', 'simpace' ),
			__( 'SIMPace', 'simpace' ),
			$this->menu_capability(),
			self::SLUG,
			array( $this, 'render' ),
			self::menu_icon(),
			58
		);
	}

	/**
	 * Menu icon: the SIM card mark as an inline SVG (WordPress recolours it to match the admin theme).
	 *
	 * @return string Data URI.
	 */
	private static function menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="#a7aaad" d="M6 1.5h6.2L16 5.3V17a1.5 1.5 0 0 1-1.5 1.5h-8A1.5 1.5 0 0 1 5 17V3A1.5 1.5 0 0 1 6 1.5z"/><path fill="none" stroke="#1d2327" stroke-width="1.3" stroke-linecap="round" d="M7 9.5c1.2 0 1.2-1 2.4-1H13M7 12.5c1.2 0 1.2-1 2.4-1H13M7 15.5c1.2 0 1.2-1 2.4-1H13"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Standard way to pass an SVG menu icon.
	}

	/**
	 * Is the current screen the SIMPace page?
	 *
	 * @return bool
	 */
	private function is_our_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && 'toplevel_page_' . self::SLUG === $screen->id;
	}

	/**
	 * Collapse the WordPress menu to icons on our screen, for more room.
	 *
	 * @param string $classes Space separated body classes.
	 * @return string
	 */
	public function body_class( $classes ) {
		if ( $this->is_our_screen() && false === strpos( $classes, 'folded' ) ) {
			$classes .= ' folded';
		}
		return $classes;
	}


	/**
	 * Load the app's script and stylesheet, only on the SIMPace screen.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		$js  = SIMPACE_DIR . 'assets/app/app.js';
		$css = SIMPACE_DIR . 'assets/app/app.css';
		if ( ! file_exists( $js ) ) {
			return; // Not built yet: render() explains.
		}
		$ver = SIMPACE_VERSION . '-' . filemtime( $js );
		wp_enqueue_style( 'simpace-app', SIMPACE_URL . 'assets/app/app.css', array(), $ver );
		wp_add_inline_style( 'simpace-app', '#wpfooter{display:none}#wpbody-content{padding-bottom:0}' ); // Hide the WordPress footer on our screen.
		if ( file_exists( $css ) ) {
			wp_style_add_data( 'simpace-app', 'rtl', false );
		}
		wp_enqueue_script( 'simpace-app', SIMPACE_URL . 'assets/app/app.js', array(), $ver, true );
		wp_add_inline_script(
			'simpace-app',
			'window.SIMPACE = ' . wp_json_encode(
				array(
					'root'    => esc_url_raw( untrailingslashit( rest_url( SIMPACE_REST_NAMESPACE ) ) ),
					'nonce'   => wp_create_nonce( 'wp_rest' ),
					'version' => SIMPACE_VERSION,
					'locale'  => determine_locale(),
					'caps'    => array(
						'send'     => current_user_can( 'simpace_send' ),
						'contacts' => current_user_can( 'simpace_manage_contacts' ),
						'settings' => current_user_can( 'simpace_settings' ),
					),
					'i18n'    => SIMPace_Strings::all(),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Render the mount point.
	 *
	 * @return void
	 */
	public function render() {
		echo '<div id="simpace-app" class="simpace-root">';
		if ( ! file_exists( SIMPACE_DIR . 'assets/app/app.js' ) ) {
			echo '<p style="padding:24px">' . esc_html__( 'The SIMPace interface has not been built yet. Run "npm install" and "npm run build" in the plugin folder.', 'simpace' ) . '</p>';
		} else {
			echo '<noscript><p style="padding:24px">' . esc_html__( 'SIMPace needs JavaScript to run.', 'simpace' ) . '</p></noscript>';
		}
		echo '</div>';
	}
}
