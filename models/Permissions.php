<?php
/**
 * Change Files permissions
 *
 * @file  The Files permissions file
 * @package HMWP/Permissions
 * @since 7.3.0
 */
defined('ABSPATH') || die('Cheating uh?');

class HMWP_Models_Permissions {

    protected $paths = array();

    public function __construct() {

	    $paths = array();

        $server_config_file = HMWP_Classes_ObjController::getClass('HMWP_Models_Rules')->getConfFile();
        $wp_config_file = HMWP_Classes_Tools::getConfigFile();
        $wp_upload_dir = $this->getUploadDir();

        //Set the main paths to check
        if(!HMWP_Classes_Tools::isWindows()){
            $paths =  array(
                ABSPATH => HMW_DIR_PERMISSION,
                ABSPATH . HMWP_Classes_Tools::getDefault('hmwp_wp-includes_url') => HMW_DIR_PERMISSION,
                ABSPATH . HMWP_Classes_Tools::getDefault('hmwp_admin_url') => HMW_DIR_PERMISSION,
                ABSPATH . HMWP_Classes_Tools::getDefault('hmwp_admin_url') . '/js' => HMW_DIR_PERMISSION,
                ABSPATH . HMWP_Classes_Tools::getDefault('hmwp_login_url')  => HMW_FILE_PERMISSION,
                WP_CONTENT_DIR => HMW_DIR_PERMISSION,
                get_theme_root() => HMW_DIR_PERMISSION,
                WP_PLUGIN_DIR => HMW_DIR_PERMISSION,
                $wp_upload_dir => HMW_DIR_PERMISSION,
                //$wp_config_file => HMW_CONFIG_PERMISSION,
               //$server_config_file => HMW_CONFIG_PERMISSION,
            );
        }else{
            $paths = [
                //$wp_config_file => HMW_CONFIG_PERMISSION,
                $server_config_file => HMW_CONFIG_PERMISSION,
            ];
        }

        $this->paths = apply_filters('hmwp_permission_paths', $paths);
    }

    /**
     * Get the uploads directory
     *
     * @return string
     */
    protected function getUploadDir() {
        //get the uploads directory
        if (HMWP_Classes_Tools::isMultisites() && defined('BLOG_ID_CURRENT_SITE') ) {
            switch_to_blog( BLOG_ID_CURRENT_SITE );
            $wp_upload_dir = wp_upload_dir();
            restore_current_blog();
        } else {
            $wp_upload_dir = wp_upload_dir();
        }

        if(isset($wp_upload_dir['basedir']) && $wp_upload_dir['basedir'] <> ''){
            return $wp_upload_dir['basedir'];
        }

        return false;
    }

    /**
     * Return all invalid paths that don't match the recommended permissions
     *
     * @return array
     */
    public function getInvalidPermissions(){

        $values = array();
        $wp_filesystem = HMWP_Classes_ObjController::initFilesystem();

		if(!empty($this->paths)){
			foreach ( $this->paths as $path => $suggested ) {
				if($wp_filesystem->exists($path)){
					$display_path = preg_replace( '/^' . preg_quote( ABSPATH, '/' ) . '/', '', $path );
					$display_path = ltrim( $display_path, '/' );

					if ( empty( $display_path ) ) {
						$display_path = '/';
					}

					//get chmod of the path
					$display_chmod = sprintf("0%d", $wp_filesystem->getchmod($path));

					if($wp_filesystem->is_file($path) ){

						if (HMWP_Classes_Tools::isWindows() ) {
							if($wp_filesystem->is_writable($path)) {
								$values[] = array(
									'path' => $path,
									'suggested' => $suggested,
									'display_path' => $display_path,
									'display_permission' => $display_chmod
								);
							}
						}else {
							$chmod = $wp_filesystem->getchmod($path);
							$suggested = sprintf('%o', $suggested);

							if($this->isTooOpen($chmod, $suggested)) {
								$values[] = array(
									'path' => $path,
									'suggested' => $suggested,
									'display_path' => $display_path,
									'display_permission' => $display_chmod
								);
							}
						}

					}else{
						$chmod = $wp_filesystem->getchmod($path);
						$suggested = sprintf('%o', $suggested);

						if($this->isTooOpen($chmod, $suggested)) {
							//if it's a directory
							$values[] = array(
								'path' => $path,
								'suggested' => $suggested,
								'display_path' => $display_path,
								'display_permission' => $display_chmod
							);
						}
					}

				}
			}
		}

        return $values;

    }

    /**
     * Check if a permission lets somebody do more than the recommended one. 557 is a smaller number than 755, but open for everybody.
     *
     * @param string $chmod
     * @param string $suggested
     *
     * @return bool
     */
    private function isTooOpen( $chmod, $suggested ) {
        return ( octdec( (string) $chmod ) & 0777 & ~octdec( (string) $suggested ) ) !== 0;
    }

    /**
     * Change the invalid permissions with the recommended ones
     *
     * @param string $value quick|complete
     *
     * @return bool False when a file or folder could not be changed
     */
    public function changePermissions( $value ) {

        if ( ! in_array( $value, array( 'quick', 'complete' ), true ) ) {
            return false;
        }

        // Windows has no such permissions, only the read-only mark
        if ( HMWP_Classes_Tools::isWindows() ) {
            $done = true;
            foreach ( $this->getInvalidPermissions() as $row ) {
                $done = @chmod( $row['path'], HMW_CONFIG_PERMISSION ) && $done; //phpcs:ignore
            }

            return $done;
        }

        $done = true;
        foreach ( $this->getInvalidPermissions() as $row ) {
            $done = $this->setMode( $row['path'], octdec( $row['suggested'] ) ) && $done;
        }

        if ( $value === 'complete' ) {
            if ( function_exists( 'set_time_limit' ) ) {
                @set_time_limit( 600 ); //phpcs:ignore
            }
            ignore_user_abort( true );

            // The content folders can be outside the WordPress folder
            $roots = array();
            foreach ( array( ABSPATH, WP_CONTENT_DIR, WP_PLUGIN_DIR, get_theme_root(), $this->getUploadDir() ) as $folder ) {
                $folder = $folder ? @realpath( $folder ) : false; //phpcs:ignore
                foreach ( $roots as $root ) {
                    if ( $folder && strpos( $folder . '/', rtrim( $root, '/' ) . '/' ) === 0 ) {
                        continue 2;
                    }
                }
                if ( $folder && $folder !== '/' ) {
                    $roots[] = $folder;
                }
            }
            foreach ( $roots as $root ) {
                $done = $this->changePermissionsAll( $root ) && $done;
            }
        }

        clearstatcache();

        return $done;
    }

    /**
     * Files with passwords or keys, server access files and the quarantine of the Malware Scan
     *
     * @param string $file Path to the file.
     *
     * @return bool
     */
    private function isPrivate( $file ) {
        return ( strpos( $file, '/wp-ghost-quarantine/' ) !== false || preg_match( '/^(?:wp-config.*|\.ht.+|\.user\.ini|php\.ini|\.env.*|.+\.(?:key|pem))$/i', basename( $file ) ) );
    }

    /**
     * Check if the file is a program, like the image tools some plugins bring. It has to stay executable.
     *
     * @param string $file
     *
     * @return bool
     */
    private function isProgram( $file ) {
        $uploads = $this->getUploads();
        if ( $uploads && strpos( $file, $uploads ) === 0 ) {
            return false;
        }
        $start = (string) @file_get_contents( $file, false, null, 0, 4 ); //phpcs:ignore

        return ( $start === "\x7fELF" || substr( $start, 0, 2 ) === '#!' || $start === "\xcf\xfa\xed\xfe" );
    }

    /**
     * The uploads folder, read once
     *
     * @return string
     */
    private function getUploads() {
        static $folder = null;
        if ( $folder === null ) {
            $folder = (string) @realpath( (string) $this->getUploadDir() ); //phpcs:ignore
            $folder = ( $folder !== '' ? $folder . '/' : '' );
        }

        return $folder;
    }

    /**
     * Take away what is too much. Nothing is opened more than it is now, and the group and sticky marks stay.
     *
     * @param string $path
     * @param int $allowed
     *
     * @return bool
     */
    private function setMode( $path, $allowed ) {
        $mode = @fileperms( $path ); //phpcs:ignore
        if ( ! $mode ) {
            return false;
        }
        $new = ( $mode & $allowed ) | ( $mode & 07000 );

        return ( ( $mode & 07777 ) === $new || @chmod( $path, $new ) ); //phpcs:ignore
    }

    /**
     * Changes the permissions of a folder and everything in it. Links are not followed.
     *
     * @param string $root
     *
     * @return bool False when a file or folder could not be changed
     */
    private function changePermissionsAll( $root ) {

        $done = $this->setMode( $root, HMW_DIR_PERMISSION );

        try {
            $list = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST, RecursiveIteratorIterator::CATCH_GET_CHILD );

            foreach ( $list as $item ) {
                $path = $item->getPathname();
                if ( $item->isLink() ) {
                    continue;
                }

                if ( $item->isDir() ) {
                    $done = $this->setMode( $path, HMW_DIR_PERMISSION ) && $done;
                    continue;
                }
                if ( ! $item->isFile() ) {
                    continue;
                }

                $mode = $item->getPerms() & 07777;
                if ( $this->isPrivate( $path ) || preg_match( '/\.(?:php[0-9]?|phtml|inc)$/i', $path ) ) {
                    // Only stricter: the owner may have closed them for other users of the server
                    $done = $this->setMode( $path, HMW_FILE_PERMISSION ) && $done;
                } elseif ( $mode !== 0644 ) {
                    // Pictures, styles and scripts are read by the web server
                    $new  = ( ( $mode & 0100 ) && $this->isProgram( $path ) ) ? 0755 : 0644;
                    $done = ( $mode === $new || @chmod( $path, $new ) ) && $done; //phpcs:ignore
                }
            }
        } catch ( Exception $e ) {
            return false;
        }

        return $done;
    }

}
