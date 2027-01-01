<?php
/**
 * Change Database prefix
 *
 * @file  The Database prefix file
 * @package HMWP/Prefix
 * @since 7.3.0
 */
defined( 'ABSPATH' ) || die( 'Cheating uh?' );

class HMWP_Models_Prefix {

	protected $prefix = 'wp_';

	/**
	 * Set the new prefix
	 *
	 * @param $value
	 *
	 * @return void
	 */
	public function setPrefix( $value ) {
		$this->prefix = $value;
	}

	/**
	 * Retrieve the current prefix
	 *
	 * @return mixed The current prefix value
	 */
	public function getPrefix() {
		return $this->prefix;
	}

	/**
	 * Validate new prefix name
	 * Check if the new table prefix already exist as database prefix
	 *
	 * @return string the new database prefix
	 */
	public function generateValidateNewPrefix() {
		global $wpdb;

		// 5 chars, the first one a letter: the database reads names like 6e6a1_options as a number
		$letters = 'abcdefghijklmnopqrstuvwxyz';
		$prefix  = $letters[ wp_rand( 0, 25 ) ] . $this->generateRandomString( 4 ) . '_';

		if ( $wpdb->get_results( $wpdb->prepare( 'SHOW TABLES LIKE %s;', $wpdb->esc_like( $prefix ) . '%' ), ARRAY_N ) ) { //phpcs:ignore
			$prefix = $this->generateValidateNewPrefix();
		}

		return $prefix;
	}


	/**
	 * Get random string for a specific length
	 *
	 * @param $length
	 *
	 * @return string
	 */
	protected function generateRandomString( $length ) {

		//limit the string to these chars
		$characters   = 'abcdefghijklmnopqrstuvwxyz0123456789';
		$randomString = '';
		$charCount    = strlen( $characters );

		for ( $i = 0; $i < $length; $i ++ ) {
			$randomString .= $characters[ wp_rand( 0, $charCount - 1 ) ];
		}

		return $randomString;
	}

	/**
	 * Run the change prefix process.
	 * The tables are renamed in one step, then the saved names, then wp-config.php. When a step fails, the steps before it are undone.
	 *
	 * @return bool
	 */
	public function changePrefix() {
		global $wpdb;

		$old = $wpdb->base_prefix;
		$new = $this->prefix;

		if ( ! is_string( $new ) || ! preg_match( '/^[A-Za-z_][A-Za-z0-9_]*$/', $new ) || $old === '' || $new === $old ) {
			return $this->stop( '' );
		}

		// A large site needs time, and a closed browser window must not stop it halfway
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 600 ); //phpcs:ignore
		}
		ignore_user_abort( true );

		/** @var HMWP_Models_Configfile $config */
		$config = HMWP_Classes_ObjController::getClass( 'HMWP_Models_Configfile' );
		if ( ! $config->load() || ! $config->setPrefix( $old, $new ) || ! $config->canSave() ) {
			return $this->stop( __( 'Unable to update the <code>wp-config.php</code> file in order to update the Database Prefix.', 'hide-my-wp' ) );
		}

		$others = $this->getOtherSites( $old );
		$tables = $this->getTables( $old, $others );
		if ( ! $tables || ! $this->canRename( $tables, $old, $new ) ) {
			return $this->stop( __( 'Could not fix it. You need to change it manually.', 'hide-my-wp' ) );
		}

		$errors = $wpdb->suppress_errors( true );

		if ( ! $this->renameTables( $tables, $old, $new ) ) {
			$wpdb->suppress_errors( $errors );

			return $this->stop( __( 'Could not fix it. You need to change it manually.', 'hide-my-wp' ) );
		}

		// Read the new tables the way WordPress writes its queries, before wp-config.php points to them
		$done = ( $this->renameKeys( $old, $new, $new, $others ) && (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $new . 'options' ) > 0 && $config->save() ); //phpcs:ignore

		if ( ! $done ) {
			// Back to the old names
			$this->renameKeys( $new, $old, $new, array() );
			$this->renameTables( $tables, $new, $old, true );
		}

		$wpdb->suppress_errors( $errors );
		wp_cache_flush();

		return $done ? true : $this->stop( __( 'Could not fix it. You need to change it manually.', 'hide-my-wp' ) );
	}

	/**
	 * Keep the message and report that nothing was changed
	 *
	 * @param string $message
	 *
	 * @return bool
	 */
	protected function stop( $message ) {
		if ( $message !== '' ) {
			HMWP_Classes_Error::setNotification( $message, 'error', false );
		}

		return false;
	}

	/**
	 * Tables whose name starts with this text
	 *
	 * @param string $prefix
	 *
	 * @return array name => type
	 */
	protected function listTables( $prefix ) {
		global $wpdb;

		$list = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SHOW FULL TABLES LIKE %s', $wpdb->esc_like( $prefix ) . '%' ), ARRAY_N ) as $row ) { //phpcs:ignore
			if ( isset( $row[1] ) && strpos( $row[0], $prefix ) === 0 ) {
				$list[ $row[0] ] = $row[1];
			}
		}

		return $list;
	}

	/**
	 * Prefixes of other WordPress sites in the same database that start with our prefix: wp_ and wp_shop_
	 *
	 * @param string $old
	 *
	 * @return array
	 */
	protected function getOtherSites( $old ) {
		$tables = $this->listTables( $old );
		$others = array();
		foreach ( array_keys( $tables ) as $table ) {
			if ( substr( $table, - 7 ) !== 'options' ) {
				continue;
			}
			$prefix = substr( $table, 0, - 7 );
			if ( $prefix === $old || ! isset( $tables[ $prefix . 'posts' ], $tables[ $prefix . 'postmeta' ] ) ) {
				continue;
			}
			// A site of our own network has a number and no users table
			if ( is_multisite() && preg_match( '/^[0-9]+_$/', substr( $prefix, strlen( $old ) ) ) && ! isset( $tables[ $prefix . 'users' ] ) ) {
				continue;
			}
			$others[] = $prefix;
		}

		return $others;
	}

	/**
	 * The tables to rename, without the tables of other sites and the users tables set by name in wp-config.php
	 *
	 * @param string $old
	 * @param array $others
	 *
	 * @return array|false Names without the prefix
	 */
	protected function getTables( $old, $others ) {
		$keep = array();
		foreach ( array( 'CUSTOM_USER_TABLE', 'CUSTOM_USER_META_TABLE' ) as $name ) {
			if ( defined( $name ) ) {
				$keep[] = constant( $name );
			}
		}

		$names = array();
		foreach ( $this->listTables( $old ) as $table => $type ) {
			if ( in_array( $table, $keep, true ) ) {
				continue;
			}
			foreach ( $others as $other ) {
				if ( strpos( $table, $other ) === 0 ) {
					continue 2;
				}
			}
			// A view keeps the old names inside it
			if ( $type !== 'BASE TABLE' ) {
				return false;
			}
			$names[] = substr( $table, strlen( $old ) );
		}

		return in_array( 'options', $names, true ) ? $names : false;
	}

	/**
	 * Check the new names, and the triggers that hold the old ones
	 *
	 * @param array $tables
	 * @param string $old
	 * @param string $new
	 *
	 * @return bool
	 */
	protected function canRename( $tables, $old, $new ) {
		global $wpdb;

		$taken = $this->listTables( $new );
		foreach ( $tables as $table ) {
			if ( isset( $taken[ $new . $table ] ) || strlen( $new . $table ) > 64 ) {
				return false;
			}
		}

		foreach ( (array) $wpdb->get_results( 'SHOW TRIGGERS', ARRAY_A ) as $trigger ) { //phpcs:ignore
			foreach ( $tables as $table ) {
				if ( isset( $trigger['Statement'] ) && preg_match( '/(?<![A-Za-z0-9_])' . preg_quote( $old . $table, '/' ) . '(?![A-Za-z0-9_])/', $trigger['Statement'] ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Rename all tables with one command: the database does all of them or none
	 *
	 * @param array $tables
	 * @param string $from
	 * @param string $to
	 * @param bool $each Try them one by one when the command fails, used on the way back
	 *
	 * @return bool
	 */
	protected function renameTables( $tables, $from, $to, $each = false ) {
		global $wpdb;

		$parts = array();
		foreach ( $tables as $table ) {
			$parts[] = '`' . str_replace( '`', '``', $from . $table ) . '` TO `' . str_replace( '`', '``', $to . $table ) . '`';
		}

		if ( $wpdb->query( 'RENAME TABLE ' . join( ', ', $parts ) ) !== false ) { //phpcs:ignore
			return true;
		}
		if ( $each ) {
			foreach ( $parts as $part ) {
				$wpdb->query( 'RENAME TABLE ' . $part ); //phpcs:ignore
			}
		}

		return false;
	}

	/**
	 * Change the prefix in the saved names: the user roles of each site and the user settings
	 *
	 * @param string $from
	 * @param string $to
	 * @param string $tables The prefix the tables have now
	 * @param array $others Prefixes of other sites that may share the users table
	 *
	 * @return bool
	 */
	protected function renameKeys( $from, $to, $tables, $others ) {
		global $wpdb;

		$blogs = array( '' );
		if ( is_multisite() ) {
			// Every site, also private and archived ones
			foreach ( (array) $wpdb->get_col( 'SELECT blog_id FROM `' . esc_sql( $tables ) . 'blogs`' ) as $blog ) { //phpcs:ignore
				if ( (int) $blog > 1 ) {
					$blogs[] = (int) $blog . '_';
				}
			}
		}
		$list = $this->listTables( $tables );
		foreach ( $blogs as $blog ) {
			if ( ! isset( $list[ $tables . $blog . 'options' ] ) ) {
				continue;
			}
			//phpcs:ignore
			if ( $wpdb->query( $wpdb->prepare( 'UPDATE `' . esc_sql( $tables . $blog ) . 'options` SET option_name = %s WHERE option_name = %s', $to . $blog . 'user_roles', $from . $blog . 'user_roles' ) ) === false ) {
				return false;
			}
		}

		$usermeta = defined( 'CUSTOM_USER_META_TABLE' ) ? CUSTOM_USER_META_TABLE : $tables . 'usermeta';
		$sql      = $wpdb->prepare( 'UPDATE `' . esc_sql( $usermeta ) . '` SET meta_key = CONCAT( %s, SUBSTRING( meta_key, %d ) ) WHERE meta_key LIKE %s', $to, strlen( $from ) + 1, $wpdb->esc_like( $from ) . '%' ); //phpcs:ignore
		foreach ( $others as $other ) {
			$sql .= $wpdb->prepare( ' AND meta_key NOT LIKE %s', $wpdb->esc_like( $other ) . '%' );
		}

		return ( $wpdb->query( $sql ) !== false ); //phpcs:ignore
	}

}
