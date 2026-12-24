<?php
/**
 * Rules watch
 * Notices when something else removes or changes the WP Ghost rules in the config file
 *
 * @file The Rules Watch model file
 * @package HMWP/Ruleswatch
 */

defined( 'ABSPATH' ) || die( 'Cheating uh?' );

class HMWP_Models_Ruleswatch {

	/**
	 * Seconds a difference has to last before it counts. Cache plugins rewrite the file in steps.
	 */
	const GRACE = 300;

	/**
	 * The blocks WP Ghost writes in the config file.
	 *
	 * @var array
	 */
	protected $markers = array( 'HMWP_VULNERABILITY', 'HMWP_RULES' );

	/**
	 * Read the saved state. A network has one config file, so it keeps one state.
	 *
	 * @return array
	 */
	public function getState() {
		if ( HMWP_Classes_Tools::isMultisites() && defined( 'BLOG_ID_CURRENT_SITE' ) ) {
			$state = get_blog_option( BLOG_ID_CURRENT_SITE, HMWP_RULES_STATE );
		} else {
			$state = get_option( HMWP_RULES_STATE );
		}

		$state = is_array( $state ) ? $state : array();

		return array_merge( array( 'file' => '', 'hash' => array(), 'since' => 0, 'alert' => array() ), $state );
	}

	/**
	 * Save the state
	 *
	 * @param array $state
	 *
	 * @return void
	 */
	protected function saveState( $state ) {
		if ( HMWP_Classes_Tools::isMultisites() && defined( 'BLOG_ID_CURRENT_SITE' ) ) {
			update_blog_option( BLOG_ID_CURRENT_SITE, HMWP_RULES_STATE, $state );
		} else {
			update_option( HMWP_RULES_STATE, $state, false );
		}
	}

	/**
	 * Get the fingerprint of each WP Ghost block in the config file.
	 *
	 * @param string $file
	 *
	 * @return array|false False when the file can't be read
	 */
	protected function readBlocks( $file ) {
		$blocks = array();

		clearstatcache( true, $file );
		if ( ! @file_exists( $file ) ) { //phpcs:ignore
			// A folder that can't be read says nothing about the file
			return @is_readable( dirname( $file ) ) ? $blocks : false; //phpcs:ignore
		}

		$content = @is_readable( $file ) ? @file_get_contents( $file ) : false; //phpcs:ignore
		if ( $content === false ) {
			return false;
		}

		foreach ( $this->markers as $marker ) {
			if ( preg_match( '/# BEGIN ' . $marker . '\b(.*?)# END ' . $marker . '\b/s', $content, $found ) ) {
				// Blank lines and line endings don't change what the server does
				$lines             = array_filter( array_map( 'trim', explode( "\n", $found[1] ) ), 'strlen' );
				$blocks[ $marker ] = md5( implode( "\n", $lines ) );
			}
		}

		return $blocks;
	}

	/**
	 * Remember a block right after WP Ghost wrote or removed it.
	 *
	 * @param string $marker
	 *
	 * @return void
	 */
	public function remember( $marker ) {

		if ( ! in_array( $marker, $this->markers, true ) ) {
			return;
		}

		$file   = $this->getFile();
		$blocks = $file ? $this->readBlocks( $file ) : false;
		if ( $blocks === false ) {
			return;
		}

		$old = $state = $this->getState();
		if ( $state['file'] !== $file ) {
			$state = array( 'file' => $file, 'hash' => array(), 'since' => 0, 'alert' => array() );
		}

		unset( $state['hash'][ $marker ], $state['alert'][ $marker ] );
		if ( isset( $blocks[ $marker ] ) ) {
			$state['hash'][ $marker ] = $blocks[ $marker ];
		}
		if ( empty( $state['alert'] ) ) {
			$state['since'] = 0;
		}

		if ( $state !== $old ) {
			$this->saveState( $state );
		}
	}

	/**
	 * Compare the config file with what WP Ghost wrote. Runs from cron and on the WP Ghost pages.
	 *
	 * @return array The differences: marker => removed|changed
	 */
	public function check() {

		$old = $state = $this->getState();

		// IIS rules are XML and written another way
		if ( ! HMWP_Classes_Tools::getOption( 'hmwp_rules_alert' ) || HMWP_Classes_Tools::isIIS() ) {
			return array();
		}

		$file   = $this->getFile();
		$blocks = $file ? $this->readBlocks( $file ) : false;
		if ( $blocks === false ) {
			return $state['alert'];
		}

		// First run after an update, or the site moved: start from what is there now
		if ( $state['file'] !== $file ) {
			$this->saveState( array( 'file' => $file, 'hash' => $blocks, 'since' => 0, 'alert' => array() ) );

			return array();
		}

		$diff = array();
		foreach ( $state['hash'] as $marker => $hash ) {
			if ( ! isset( $blocks[ $marker ] ) ) {
				$diff[ $marker ] = 'removed';
			} elseif ( $blocks[ $marker ] !== $hash ) {
				$diff[ $marker ] = 'changed';
			}
		}

		if ( empty( $diff ) ) {
			$state['since'] = 0;
			$state['alert'] = array();
		} elseif ( ! $state['since'] ) {
			$state['since'] = time();
		} elseif ( $diff !== $state['alert'] && time() - (int) $state['since'] >= self::GRACE ) {
			// Save before sending, so two cron runs don't send the same email
			$state['alert'] = $diff;
			$this->saveState( $state );
			$this->sendEmail( $diff, $file );

			return $diff;
		}

		if ( $state !== $old ) {
			$this->saveState( $state );
		}

		return $state['alert'];
	}

	/**
	 * Write the WP Ghost rules again
	 *
	 * @return bool
	 * @throws Exception
	 */
	public function restore() {
		HMWP_Classes_ObjController::getClass( 'HMWP_Models_Settings' )->saveRules();
		HMWP_Classes_ObjController::getClass( 'HMWP_Models_Rewrite' )->clearRedirect()->setRewriteRules()->flushRewrites();

		$state = $this->getState();

		return empty( $state['alert'] );
	}

	/**
	 * Keep the config file as it is now and stop warning about it
	 *
	 * @return void
	 */
	public function accept() {
		$file   = $this->getFile();
		$blocks = $file ? $this->readBlocks( $file ) : false;
		if ( $blocks !== false ) {
			$this->saveState( array( 'file' => $file, 'hash' => $blocks, 'since' => 0, 'alert' => array() ) );
		}
	}

	/**
	 * Show the notice on the WP Ghost pages
	 *
	 * @return void
	 */
	public function showNotice() {

		if ( ! HMWP_Classes_Tools::userCan( HMWP_CAPABILITY ) ) {
			return;
		}

		$alert = $this->check();
		if ( empty( $alert ) ) {
			return;
		}

		$links = '';
		foreach ( array(
			'hmwp_rules_restore' => esc_html__( 'Write the server rules again', 'hide-my-wp' ),
			'hmwp_rules_keep'    => esc_html__( 'Keep it like this', 'hide-my-wp' ),
		) as $action => $label ) {
			$links .= ' <a href="' . esc_url( add_query_arg( array( 'hmwp_nonce' => wp_create_nonce( $action ), 'action' => $action ) ) ) . '" class="btn btn-default btn-sm ml-3">' . $label . '</a>';
		}

		HMWP_Classes_Error::setNotification( esc_html( $this->getMessage( $alert ) ) . $links, 'notice', false );
	}

	/**
	 * The text for the notice and the email
	 *
	 * @param array $alert
	 *
	 * @return string
	 */
	protected function getMessage( $alert ) {
		$file = basename( (string) $this->getFile() );
		$name = $this->getPluginName();

		if ( in_array( 'removed', $alert, true ) ) {
			/* translators: 1: Plugin name, 2: Config file name. */
			return sprintf( __( 'The %1$s rules were removed from the %2$s file by another plugin or by hand.', 'hide-my-wp' ), $name, $file );
		}

		/* translators: 1: Plugin name, 2: Config file name. */
		return sprintf( __( 'The %1$s rules in the %2$s file were changed by another plugin or by hand.', 'hide-my-wp' ), $name, $file );
	}

	/**
	 * Email the site owner once per change
	 *
	 * @param array $alert
	 * @param string $file
	 *
	 * @return void
	 */
	protected function sendEmail( $alert, $file ) {

		$to = HMWP_Classes_Tools::getOption( 'hmwp_notification_email' );
		if ( ! $to || ! is_email( $to ) ) {
			$to = get_option( 'admin_email' );
		}
		if ( ! $to ) {
			return;
		}

		$lines   = array();
		$lines[] = $this->getMessage( $alert );
		$lines[] = '';
		/* translators: 1: Website address. */
		$lines[] = sprintf( __( 'Website: %1$s', 'hide-my-wp' ), home_url() );
		$mtime   = @filemtime( $file ); //phpcs:ignore
		if ( $mtime ) {
			/* translators: 1: Date and time. */
			$lines[] = sprintf( __( 'File last changed: %1$s', 'hide-my-wp' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $mtime ) );
		}
		$lines[] = '';
		/* translators: 1: Settings page URL. */
		$lines[] = sprintf( __( 'Open this page to write the rules again or keep the file as it is: %1$s', 'hide-my-wp' ), HMWP_Classes_Tools::getSettingsUrl( 'hmwp_settings' ) );
		/* translators: 1: Settings page URL. */
		$lines[] = sprintf( __( 'Turn it off here: %1$s', 'hide-my-wp' ), HMWP_Classes_Tools::getSettingsUrl( 'hmwp_advanced' ) . '&tab=notifications' );

		$site    = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
		$subject = __( 'The security rules in your config file have changed', 'hide-my-wp' );

		wp_mail( $to, $site ? $site . ': ' . $subject : $subject, implode( "\n", $lines ) );
	}

	/**
	 * The name shown to the user, also on white label sites
	 *
	 * @return string
	 */
	protected function getPluginName() {
		$name = HMWP_Classes_Tools::getOption( 'hmwp_plugin_name' );

		return is_string( $name ) && trim( $name ) !== '' ? wp_strip_all_tags( $name ) : _HMWP_PLUGIN_FULL_NAME_;
	}

	/**
	 * The config file WP Ghost writes to
	 *
	 * @return string
	 */
	protected function getFile() {
		return (string) HMWP_Classes_ObjController::getClass( 'HMWP_Models_Rules' )->getConfFile();
	}
}
