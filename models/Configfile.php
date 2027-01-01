<?php
/**
 * wp-config.php editor
 * Reads the file as PHP, so comments and code around a setting stay as they are. The new text is checked
 * before it replaces the old one, and the file keeps its permission.
 *
 * @file The Config File model file
 * @package HMWP/Configfile
 */

defined( 'ABSPATH' ) || die( 'Cheating uh?' );

class HMWP_Models_Configfile {

	/**
	 * Path of wp-config.php
	 *
	 * @var string|false
	 */
	protected $file;

	/**
	 * The text with the changes made so far
	 *
	 * @var string
	 */
	protected $content = '';

	/**
	 * The text as it was read
	 *
	 * @var string
	 */
	protected $original = '';

	/**
	 * Read the file
	 *
	 * @param string|null $file
	 *
	 * @return bool
	 */
	public function load( $file = null ) {
		$this->file    = ( $file === null ? HMWP_Classes_Tools::getConfigFile() : $file );
		$this->content = $this->original = '';

		if ( ! $this->file || ! function_exists( 'token_get_all' ) ) {
			return false;
		}

		$mode    = $this->open( 0400 );
		$content = @file_get_contents( $this->file ); //phpcs:ignore
		$this->close( $mode );

		if ( ! is_string( $content ) || trim( $content ) === '' || ! $this->isValid( $content ) ) {
			return false;
		}
		$this->content = $this->original = $content;

		return true;
	}

	/**
	 * Split the text in pieces: type, text, position. Spaces and comments are left out.
	 *
	 * @return array
	 */
	protected function getTokens() {
		$tokens = array();
		$at     = 0;
		foreach ( token_get_all( $this->content ) as $token ) {
			$text = is_array( $token ) ? $token[1] : $token;
			$type = is_array( $token ) ? $token[0] : 0;
			if ( ! in_array( $type, array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				$tokens[] = array( $type, $text, $at );
			}
			$at += strlen( $text );
		}

		return $tokens;
	}

	/**
	 * Find where the value of a constant is written: define( 'NAME', value ) or const NAME = value;
	 *
	 * @param string $name
	 *
	 * @return array List of array( start, length, is plain text )
	 */
	protected function findConstant( $name ) {
		$found  = array();
		$tokens = $this->getTokens();
		$count  = count( $tokens );

		for ( $i = 0; $i < $count - 3; $i ++ ) {
			$first = false;
			if ( strtolower( ltrim( $tokens[ $i ][1], '\\' ) ) === 'define' && $tokens[ $i + 1 ][1] === '(' && $tokens[ $i + 2 ][0] === T_CONSTANT_ENCAPSED_STRING && substr( $tokens[ $i + 2 ][1], 1, - 1 ) === $name && $tokens[ $i + 3 ][1] === ',' ) {
				$first = $i + 4;
			} elseif ( $tokens[ $i ][0] === T_CONST && $tokens[ $i + 1 ][1] === $name && $tokens[ $i + 2 ][1] === '=' ) {
				$first = $i + 3;
			}
			if ( ! $first ) {
				continue;
			}

			// The value ends at the comma, bracket or semicolon that closes it
			$deep = 0;
			for ( $last = $first; $last < $count; $last ++ ) {
				$text = $tokens[ $last ][1];
				if ( $deep === 0 && in_array( $text, array( ')', ',', ';' ), true ) ) {
					break;
				}
				if ( in_array( $text, array( '(', '[', '{' ), true ) ) {
					$deep ++;
				} elseif ( in_array( $text, array( ')', ']', '}' ), true ) ) {
					$deep --;
				}
			}
			if ( $last === $first || $last >= $count ) {
				continue;
			}

			$end     = $tokens[ $last - 1 ][2] + strlen( $tokens[ $last - 1 ][1] );
			$found[] = array( $tokens[ $first ][2], $end - $tokens[ $first ][2], ( $last - $first === 1 && $tokens[ $first ][0] === T_CONSTANT_ENCAPSED_STRING ) );
		}

		return $found;
	}

	/**
	 * Set a constant, or add it when the file does not have it
	 *
	 * @param string $name
	 * @param string $value PHP code of the value: true, false or a quoted text
	 * @param bool $plain Change only a value that is written in the file, not one that is read from elsewhere
	 *
	 * @return bool
	 */
	public function setConstant( $name, $value, $plain = false ) {
		$found = $this->findConstant( $name );

		if ( ! $found ) {
			// Set by another file or by WordPress: a second define here would only give a warning
			if ( defined( $name ) ) {
				return ( var_export( constant( $name ), true ) === strtolower( $value ) );
			}

			return $this->addLine( "define( '" . $name . "', " . $value . ' );' );
		}

		foreach ( $found as $place ) {
			if ( $plain && ! $place[2] ) {
				return false;
			}
		}
		foreach ( array_reverse( $found ) as $place ) {
			$this->content = substr_replace( $this->content, $value, $place[0], $place[1] );
		}

		return true;
	}

	/**
	 * Add a line before WordPress is loaded
	 *
	 * @param string $line
	 *
	 * @return bool
	 */
	protected function addLine( $line ) {
		$end = ( strpos( $this->content, "\r\n" ) !== false ? "\r\n" : "\n" );
		$at  = false;

		// Before the line that loads wp-settings.php, else right after the table prefix
		$tokens = $this->getTokens();
		foreach ( $tokens as $i => $token ) {
			if ( in_array( $token[0], array( T_REQUIRE, T_REQUIRE_ONCE, T_INCLUDE, T_INCLUDE_ONCE ), true ) ) {
				for ( $j = $i + 1; isset( $tokens[ $j ] ) && $tokens[ $j ][1] !== ';'; $j ++ ) {
					if ( strpos( $tokens[ $j ][1], 'wp-settings.php' ) !== false ) {
						$at = $token[2];
						break 2;
					}
				}
			}
		}
		if ( $at !== false ) {
			$this->content = substr_replace( $this->content, $line . $end, $at, 0 );

			return true;
		}

		$prefix = $this->findPrefix();
		if ( count( $prefix ) === 1 ) {
			$at            = $prefix[0][3];
			$this->content = substr_replace( $this->content, $end . $line, $at, 0 );

			return true;
		}

		return false;
	}

	/**
	 * Find the lines that set $table_prefix
	 *
	 * @return array List of array( start, length, value or false, position after the semicolon )
	 */
	protected function findPrefix() {
		$found  = array();
		$tokens = $this->getTokens();
		foreach ( $tokens as $i => $token ) {
			if ( $token[0] === T_VARIABLE && $token[1] === '$table_prefix' && isset( $tokens[ $i + 3 ] ) && $tokens[ $i + 1 ][1] === '=' ) {
				$plain   = ( $tokens[ $i + 2 ][0] === T_CONSTANT_ENCAPSED_STRING && $tokens[ $i + 3 ][1] === ';' );
				$found[] = array( $tokens[ $i + 2 ][2], strlen( $tokens[ $i + 2 ][1] ), $plain ? substr( $tokens[ $i + 2 ][1], 1, - 1 ) : false, $tokens[ $i + 3 ][2] + 1 );
			}
		}

		return $found;
	}

	/**
	 * Change the table prefix. Only when the file holds the prefix in use, once, as plain text.
	 *
	 * @param string $old
	 * @param string $new
	 *
	 * @return bool
	 */
	public function setPrefix( $old, $new ) {
		$found = $this->findPrefix();
		if ( count( $found ) !== 1 || $found[0][2] !== $old || ! preg_match( '/^[A-Za-z0-9_]+$/', $new ) ) {
			return false;
		}
		$this->content = substr_replace( $this->content, "'" . $new . "'", $found[0][0], $found[0][1] );

		return true;
	}

	/**
	 * Write a text as PHP code
	 *
	 * @param string $text
	 *
	 * @return string
	 */
	public function quote( $text ) {
		return "'" . str_replace( array( '\\', "'" ), array( '\\\\', "\\'" ), $text ) . "'";
	}

	/**
	 * Check that a text is PHP code without errors
	 *
	 * @param string $content
	 *
	 * @return bool
	 */
	protected function isValid( $content ) {
		if ( strpos( $content, '<?' ) === false ) {
			return false;
		}
		try {
			token_get_all( $content, TOKEN_PARSE );
		} catch ( Throwable $e ) {
			return false;
		}

		return true;
	}

	/**
	 * Give the owner the permission that is missing
	 *
	 * @param int $need 0400 to read, 0600 to write
	 *
	 * @return int|false The permission to put back, false when nothing was changed
	 */
	protected function open( $need ) {
		clearstatcache( true, $this->file );
		$ready = ( $need === 0400 ) ? @is_readable( $this->file ) : ( @is_readable( $this->file ) && @is_writable( $this->file ) ); //phpcs:ignore
		if ( $ready ) {
			return false;
		}
		$mode = @fileperms( $this->file ); //phpcs:ignore

		return ( $mode && @chmod( $this->file, ( $mode & 07777 ) | $need ) ) ? ( $mode & 07777 ) : false; //phpcs:ignore
	}

	/**
	 * Put the permission back
	 *
	 * @param int|false $mode
	 *
	 * @return void
	 */
	protected function close( $mode ) {
		if ( $mode !== false ) {
			@chmod( $this->file, $mode ); //phpcs:ignore
		}
		clearstatcache( true, $this->file );
	}

	/**
	 * Check if the changes can be saved, without saving them
	 *
	 * @return bool
	 */
	public function canSave() {
		if ( ! $this->file || $this->original === '' || ! $this->isValid( $this->content ) ) {
			return false;
		}
		$mode = $this->open( 0600 );
		$can  = @is_writable( $this->file ); //phpcs:ignore
		$this->close( $mode );

		return $can;
	}

	/**
	 * Save the changes. When the new text is not complete in the file, the old one is put back.
	 *
	 * @return bool
	 */
	public function save() {
		if ( $this->content === $this->original ) {
			return ( $this->original !== '' );
		}
		if ( ! $this->file || $this->original === '' || ! $this->isValid( $this->content ) ) {
			return false;
		}

		$mode = $this->open( 0600 );

		// Somebody else changed the file in the meantime
		if ( @file_get_contents( $this->file ) !== $this->original ) { //phpcs:ignore
			$this->close( $mode );

			return false;
		}

		$saved = $this->write( $this->content );
		if ( ! $saved ) {
			$this->write( $this->original );
		}
		$this->close( $mode );

		if ( function_exists( 'opcache_invalidate' ) ) {
			@opcache_invalidate( $this->file, true ); //phpcs:ignore
		}
		if ( $saved ) {
			$this->original = $this->content;
		}

		return $saved;
	}

	/**
	 * Write the text in the same file, so its owner and access rules stay. The file is not emptied first:
	 * on a full disk the old text is still there.
	 *
	 * @param string $content
	 *
	 * @return bool
	 */
	protected function write( $content ) {
		$file = @fopen( $this->file, 'c+b' ); //phpcs:ignore
		if ( ! $file ) {
			return false;
		}
		@flock( $file, LOCK_EX ); //phpcs:ignore

		// Take the space for a longer text first
		$stat  = fstat( $file );
		$size  = (int) $stat['size'];
		$extra = strlen( $content ) - $size;
		$ready = true;
		if ( $extra > 0 ) {
			fseek( $file, 0, SEEK_END );
			$ready = ( @fwrite( $file, str_repeat( "\n", $extra ) ) === $extra && fflush( $file ) ); //phpcs:ignore
			if ( ! $ready ) {
				ftruncate( $file, $size );
			}
		}
		if ( $ready ) {
			rewind( $file );
			$ready = ( @fwrite( $file, $content ) === strlen( $content ) && fflush( $file ) && ftruncate( $file, strlen( $content ) ) ); //phpcs:ignore
		}
		@flock( $file, LOCK_UN ); //phpcs:ignore
		fclose( $file ); //phpcs:ignore
		clearstatcache( true, $this->file );

		return ( $ready && @file_get_contents( $this->file ) === $content ); //phpcs:ignore
	}

	/**
	 * Put the file back as it was before the last save
	 *
	 * @param string $content
	 *
	 * @return bool
	 */
	public function restore( $content ) {
		$this->content = $content;

		return $this->save();
	}

	/**
	 * The text as it is in the file now
	 *
	 * @return string
	 */
	public function getOriginal() {
		return $this->original;
	}
}
