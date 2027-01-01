<?php
/**
 * Theme classes
 * WordPress writes the theme name in the body classes (wp-theme-name, wp-child-theme-name).
 * They are taken out only when no style or script of this site uses them.
 *
 * @file The Theme Class model file
 * @package HMWP/Themeclass
 */

defined( 'ABSPATH' ) || die( 'Cheating uh?' );

class HMWP_Models_Themeclass {

	/**
	 * The longest time a check may take, in seconds. Over it, the classes stay.
	 */
	const LIMIT = 20;

	/**
	 * The classes WordPress adds for the current theme
	 *
	 * @return array
	 */
	protected function getClasses() {
		$classes = array( 'wp-theme-' . sanitize_html_class( get_template() ) );
		if ( is_child_theme() ) {
			$classes[] = 'wp-child-theme-' . sanitize_html_class( get_stylesheet() );
		}

		return $classes;
	}

	/**
	 * Active plugin files of the site and of the network
	 *
	 * @return array
	 */
	protected function getPlugins() {
		$plugins = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$plugins = array_merge( $plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$plugins = array_unique( array_filter( $plugins, 'is_string' ) );
		sort( $plugins );

		return $plugins;
	}

	/**
	 * Changes when the theme or the list of active plugins changes
	 *
	 * @return string
	 */
	protected function getKey() {
		return md5( implode( '|', array_merge( $this->getClasses(), $this->getPlugins() ) ) );
	}

	/**
	 * Take the theme classes out of the body tag. One saved answer is read, no file is opened here.
	 *
	 * @param array $classes
	 *
	 * @return array
	 */
	public function hideClasses( $classes ) {
		$state = get_option( HMWP_THEME_CLASS );

		// Not checked yet, used by a style, or something changed since the check: leave them
		if ( ! is_array( $classes ) || ! is_array( $state ) || ! empty( $state['used'] ) || ! isset( $state['key'] ) || $state['key'] !== $this->getKey() ) {
			return $classes;
		}

		// CSS added in the Customizer counts at once
		if ( $this->isUsedIn( (string) wp_get_custom_css() ) || ! apply_filters( 'hmwp_hide_theme_classes', true ) ) {
			return $classes;
		}

		return array_values( array_diff( $classes, $this->getClasses() ) );
	}

	/**
	 * Check again after an update
	 *
	 * @return void
	 */
	public function reset() {
		delete_option( HMWP_THEME_CLASS );
	}

	/**
	 * Look once a day, and after each change, if something on the site uses the classes. Runs in cron.
	 *
	 * @return void
	 */
	public function check() {
		if ( ! HMWP_Classes_Tools::getOption( 'hmwp_hide_themes' ) ) {
			return;
		}

		$state = get_option( HMWP_THEME_CLASS );
		$key   = $this->getKey();
		if ( is_array( $state ) && isset( $state['key'], $state['time'] ) && $state['key'] === $key && ( time() - (int) $state['time'] ) < DAY_IN_SECONDS ) {
			return;
		}

		// Saved first as used: a check that is cut off leaves the classes in place
		update_option( HMWP_THEME_CLASS, array( 'key' => $key, 'used' => 1, 'time' => time() ) );
		$used = $this->isUsed();
		update_option( HMWP_THEME_CLASS, array( 'key' => $key, 'used' => (int) $used, 'time' => time() ) );
	}

	/**
	 * Search the classes in a text. A rule for every theme ([class*="wp-theme-"]) counts too.
	 *
	 * @param string $text
	 *
	 * @return bool
	 */
	protected function isUsedIn( $text ) {
		if ( strpos( $text, 'theme-' ) === false ) {
			return false;
		}
		foreach ( $this->getClasses() as $class ) {
			if ( stripos( $text, $class ) !== false ) {
				return true;
			}
		}

		return (bool) preg_match( '/(?:["\'`. =]|^)wp-(?:child-)?theme-["\'`\]$(\[\\\\*+]/', $text );
	}

	/**
	 * Search the theme, the active plugins, the CSS files in uploads and the saved content
	 *
	 * @return bool
	 */
	protected function isUsed() {
		global $wpdb;

		$start   = microtime( true );
		$uploads = wp_upload_dir( null, false );
		$folders = array( get_template_directory(), get_stylesheet_directory(), WPMU_PLUGIN_DIR );
		if ( ! empty( $uploads['basedir'] ) ) {
			// Builders save the CSS of the pages here
			$folders = array_merge( $folders, (array) glob( $uploads['basedir'] . '/*/css', GLOB_ONLYDIR ), (array) glob( $uploads['basedir'] . '/*css*', GLOB_ONLYDIR ) );
		}
		foreach ( $this->getPlugins() as $plugin ) {
			if ( strpos( $plugin, '/' ) !== false && $plugin !== HMWP_BASENAME ) {
				$folders[] = WP_PLUGIN_DIR . '/' . dirname( $plugin );
			}
		}

		try {
			foreach ( array_unique( array_filter( $folders ) ) as $folder ) {
				if ( ! is_dir( $folder ) ) {
					continue;
				}
				$theme = ( strpos( $folder, get_theme_root() ) === 0 );
				$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $folder, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD );
				foreach ( $files as $file ) {
					if ( ( microtime( true ) - $start ) > self::LIMIT ) {
						return true;
					}
					if ( ! preg_match( $theme ? '/\.(?:css|js|php|json|html)$/i' : '/\.(?:css|js)$/i', $file->getFilename() ) || ! $file->isFile() || ! $file->isReadable() || $file->getSize() > 5242880 ) {
						continue;
					}
					if ( $this->isUsedIn( (string) file_get_contents( $file->getPathname() ) ) ) { //phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
						return true;
					}
				}
			}
		} catch ( Exception $e ) {
			return true;
		}

		// CSS saved by page builders and in widgets
		foreach ( $this->getClasses() as $class ) {
			$like = '%' . $wpdb->esc_like( $class ) . '%';
			if ( $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status IN ('publish','private','inherit') AND post_type <> 'revision' AND post_content LIKE %s LIMIT 1", $like ) ) //phpcs:ignore WordPress.DB.DirectDatabaseQuery
			     || $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_value LIKE %s LIMIT 1", $like ) ) //phpcs:ignore WordPress.DB.DirectDatabaseQuery
			     || $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_value LIKE %s AND option_name NOT LIKE %s LIMIT 1", $like, '%transient%' ) ) ) { //phpcs:ignore WordPress.DB.DirectDatabaseQuery
				return true;
			}
		}

		return (bool) $wpdb->last_error;
	}
}
