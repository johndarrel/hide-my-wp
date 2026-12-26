<?php
/**
 * Rules file for Caddy and Lighttpd
 *
 * Both servers read hidemywp.conf when the owner includes it once in the site config, like on Nginx.
 *
 * @file The Server File Model
 * @package HMWP/Serverfile
 */

defined( 'ABSPATH' ) || die( 'Cheating uh?' );

class HMWP_Models_Serverfile {

	/**
	 * Rules that hide the old paths and the common files.
	 *
	 * @param array $deny Regex patterns closed for visitors. Each item: pattern, pattern that stays open.
	 * @param array $always Regex patterns closed for everyone.
	 * @param array $redirect Old and new uploads address, or empty.
	 *
	 * @return string
	 */
	public function getHideRules( $deny, $always, $redirect = array() ) {
		return HMWP_Classes_Tools::isCaddy() ? $this->getCaddyHide( $deny, $always, $redirect ) : $this->getLighttpdHide( $deny, $always, $redirect );
	}

	/**
	 * Rules that load the new paths.
	 *
	 * @param array $rewrites The path rules: from and to.
	 * @param array $mapping The URL mapping rules: from and to.
	 *
	 * @return string
	 */
	public function getPathRules( $rewrites, $mapping = array() ) {
		$home_root = HMWP_Classes_Tools::getHomeRootPath();
		$rules     = array();

		foreach ( (array) $mapping as $rewrite ) {
			$rules[] = array( '^/' . $rewrite['from'], $rewrite['to'] );
		}

		foreach ( (array) $rewrites as $rewrite ) {
			// WordPress answers the login and the pages itself, only real files and folders go here
			$target = strtok( substr( $rewrite['to'], strlen( $home_root ) ), '$?' );
			if ( strpos( $rewrite['to'], 'wp-login.php' ) !== false || strpos( $rewrite['to'], 'index.php' ) !== false || ! $target || ! file_exists( ABSPATH . $target ) ) {
				continue;
			}
			$rules[] = array( '^/' . $rewrite['from'], $rewrite['to'] );
		}

		if ( empty( $rules ) ) {
			return '';
		}

		// A mapped URL can point to a new path: use the real folder behind it, one rule runs per request
		$count = count( (array) $mapping );
		for ( $i = 0; $i < $count; $i ++ ) {
			for ( $j = $count; $j < count( $rules ); $j ++ ) {
				if ( @preg_match( '~' . $rules[ $j ][0] . '~', $rules[ $i ][1] ) ) { //phpcs:ignore
					$rules[ $i ][1] = preg_replace( '~' . $rules[ $j ][0] . '~', $rules[ $j ][1], $rules[ $i ][1] );
					break;
				}
			}
		}

		// With Text Mapping in files, WordPress has to serve CSS and JS
		$dynamic = '';
		if ( HMW_DYNAMIC_FILES || ( HMWP_Classes_Tools::getOption( 'hmwp_mapping_text_show' ) && HMWP_Classes_Tools::getOption( 'hmwp_mapping_file' ) ) ) {
			$folders = array_unique( array(
				HMWP_Classes_Tools::getOption( 'hmwp_wp-content_url' ),
				HMWP_Classes_Tools::getOption( 'hmwp_wp-includes_url' ),
				HMWP_Classes_Tools::getOption( 'hmwp_upload_url' )
			) );
			$dynamic = '^' . $home_root . '(' . join( '|', $folders ) . ')/[^?]*\.(js|css|scss)';
		}

		return HMWP_Classes_Tools::isCaddy() ? $this->getCaddyPaths( $rules, $dynamic, $home_root ) : $this->getLighttpdPaths( $rules, $dynamic, $home_root );
	}

	/**
	 * Visitors only: no login cookie and not a whitelisted IP.
	 *
	 * @return array Cookie pattern and IP list.
	 */
	private function getVisitor() {
		/** @var HMWP_Models_Rules $model */
		$model = HMWP_Classes_ObjController::getClass( 'HMWP_Models_Rules' );

		$ips = array_filter( (array) $model->whitelist_ips, function ( $ip ) {
			return is_string( $ip ) && preg_match( '/^[0-9a-fA-F:.]+(\/[0-9]{1,3})?$/', $ip );
		} );

		return array( join( '|', $model->whitelist_cookies ), array_values( $ips ) );
	}

	/**
	 * A regex between backticks, so Caddy reads it as it is.
	 */
	private function caddy( $regex ) {
		return '`' . str_replace( '`', '', $regex ) . '`';
	}

	private function getCaddyHide( $deny, $always, $redirect ) {
		list( $cookies, $ips ) = $this->getVisitor();

		$visitor = "\t\tnot header_regexp Cookie " . $this->caddy( '(?i)' . $cookies ) . PHP_EOL;
		if ( ! empty( $ips ) ) {
			$visitor .= "\t\tnot remote_ip " . join( ' ', $ips ) . PHP_EOL;
		}

		$rules = 'route {' . PHP_EOL;
		if ( ! empty( $redirect ) ) {
			$rules .= "\t@hmwp_media {" . PHP_EOL . $visitor;
			$rules .= "\t\tpath_regexp " . $this->caddy( '^' . $redirect[0] . '.*\.' ) . PHP_EOL . "\t}" . PHP_EOL;
			$rules .= "\troute @hmwp_media {" . PHP_EOL . "\t\turi strip_prefix " . rtrim( $redirect[0], '/' ) . PHP_EOL;
			$rules .= "\t\tredir * " . rtrim( $redirect[1], '/' ) . '{uri} 302' . PHP_EOL . "\t}" . PHP_EOL;
		}

		$plain = array();
		$n     = 0;
		foreach ( $deny as $item ) {
			if ( empty( $item[1] ) ) {
				$plain[] = $item[0];
				continue;
			}
			$n ++;
			$rules .= "\t@hmwp_old$n {" . PHP_EOL . $visitor;
			$rules .= "\t\tpath_regexp " . $this->caddy( '(?i)' . $item[0] ) . PHP_EOL;
			$rules .= "\t\tnot path_regexp " . $this->caddy( '(?i)' . $item[1] ) . PHP_EOL . "\t}" . PHP_EOL;
			$rules .= "\terror @hmwp_old$n 404" . PHP_EOL;
		}
		if ( ! empty( $plain ) ) {
			$rules .= "\t@hmwp_old {" . PHP_EOL . $visitor;
			$rules .= "\t\tpath_regexp " . $this->caddy( '(?i)(' . join( '|', $plain ) . ')' ) . PHP_EOL . "\t}" . PHP_EOL;
			$rules .= "\terror @hmwp_old 404" . PHP_EOL;
		}
		$rules .= "\t@hmwp_files path_regexp " . $this->caddy( '(?i)(' . join( '|', $always ) . ')' ) . PHP_EOL;
		$rules .= "\terror @hmwp_files 404" . PHP_EOL;

		return $rules . '}' . PHP_EOL;
	}

	private function getCaddyPaths( $paths, $dynamic, $home_root ) {
		list( $cookies ) = $this->getVisitor();

		$rules = 'route {' . PHP_EOL;
		if ( $dynamic ) {
			$rules .= "\t@hmwp_text {" . PHP_EOL . "\t\tnot header_regexp Cookie " . $this->caddy( '(?i)' . $cookies ) . PHP_EOL;
			$rules .= "\t\tpath_regexp " . $this->caddy( $dynamic . '$' ) . PHP_EOL . "\t}" . PHP_EOL;
			$rules .= "\thandle @hmwp_text {" . PHP_EOL . "\t\trewrite * " . $home_root . 'index.php?hmwp_url={path}' . PHP_EOL . "\t}" . PHP_EOL;
		}
		foreach ( $paths as $i => $path ) {
			$name = 'hmwp_p' . ( $i + 1 );
			// A real folder with the same name keeps working
			$rules .= "\t@$name {" . PHP_EOL . "\t\tpath_regexp $name " . $this->caddy( $path[0] ) . PHP_EOL . "\t\tnot file {path} {path}/" . PHP_EOL . "\t}" . PHP_EOL;
			$to    = preg_replace( '/\$(\d)/', '{re.' . $name . '.$1}', $path[1] );
			$rules .= "\thandle @$name {" . PHP_EOL . "\t\trewrite * " . $this->caddy( $to ) . PHP_EOL . "\t}" . PHP_EOL;
		}
		if ( HMWP_Classes_Tools::getOption( 'hmwp_file_cache' ) ) {
			$rules .= "\t@hmwp_cache {" . PHP_EOL . "\t\tpath_regexp " . $this->caddy( '(?i)\.(ico|css|js|gif|jpe?g|png|webp|avif|svg|ttf|otf|woff2?|mp4|webm)$' ) . PHP_EOL . "\t\tfile" . PHP_EOL . "\t}" . PHP_EOL;
			$rules .= "\theader @hmwp_cache Cache-Control \"public, max-age=31536000\"" . PHP_EOL;
		}

		return $rules . '}' . PHP_EOL;
	}

	/**
	 * A quoted Lighttpd string.
	 */
	private function lighttpd( $regex ) {
		return '"' . str_replace( '"', '', $regex ) . '"';
	}

	/**
	 * A Lighttpd condition. Lighttpd allows only a few captures, so the groups don't capture.
	 */
	private function lighttpdUrl( $regex ) {
		return '$HTTP["url"] =~ ' . $this->lighttpd( preg_replace( '/(?<!\\\\)\\((?!\\?)/', '(?:', $regex ) );
	}

	/**
	 * Put the rules inside the visitor conditions.
	 */
	private function lighttpdVisitor( $rules, $ips_too = true ) {
		list( $cookies, $ips ) = $this->getVisitor();

		$open  = '$HTTP["cookie"] !~ ' . $this->lighttpd( '(?i)(?:' . $cookies . ')' ) . ' {' . PHP_EOL;
		$close = '}' . PHP_EOL;
		if ( $ips_too ) {
			foreach ( $ips as $ip ) {
				$open  .= '$HTTP["remoteip"] != "' . $ip . '" {' . PHP_EOL;
				$close .= '}' . PHP_EOL;
			}
		}

		return $open . $rules . $close;
	}

	private function getLighttpdHide( $deny, $always, $redirect ) {
		$inside = '';
		$media = '';
		if ( ! empty( $redirect ) ) {
			// Through a name of its own: the new uploads path becomes the old one inside the server and would redirect again
			$inside .= $this->lighttpdUrl( '^' . $redirect[0] . '.*\.' ) . ' { url.rewrite-once = ( ' . $this->lighttpd( '^' . $redirect[0] . '(.*)$' ) . ' => "/hmwp-media/$1" ) }' . PHP_EOL;
			$media   = '$HTTP["url"] =~ "^/hmwp-media/" { url.redirect-code = 302' . PHP_EOL . 'url.redirect = ( "^/hmwp-media/(.*)$" => ' . $this->lighttpd( $redirect[1] . '$1' ) . ' ) }' . PHP_EOL;
		}

		$plain = array();
		foreach ( $deny as $item ) {
			// What stays open is matched first, so it can't reach the rule behind it
			$plain[] = empty( $item[1] ) ? $item[0] : '(?!' . $item[1] . ')' . $item[0];
		}
		if ( ! empty( $plain ) ) {
			$inside .= $this->lighttpdUrl( '(?i)(' . join( '|', $plain ) . ')' ) . ' { url.rewrite-once = ( "" => "/hmwp-404" ) }' . PHP_EOL;
		}

		$rules = ( $inside ? $this->lighttpdVisitor( $inside ) : '' ) . $media;

		return $rules . $this->lighttpdUrl( '(?i)(' . join( '|', $always ) . ')' ) . ' { url.rewrite-once = ( "" => "/hmwp-404" ) }' . PHP_EOL;
	}

	private function getLighttpdPaths( $paths, $dynamic, $home_root ) {
		$from = $list = array();
		foreach ( $paths as $path ) {
			// The rule sees the query too: a name that ends the path can be followed by one
			$regex = $path[0];
			$to    = $path[1];
			if ( substr( $regex, - 1 ) === '$' ) {
				$regex = substr( $regex, 0, - 1 ) . '(\?.*)?$';
				$to    .= '${qsa}';
			}
			$from[] = str_replace( '(.*)', '', $path[0] );
			$list[] = "\t\t" . $this->lighttpd( $regex ) . ' => ' . $this->lighttpd( $to );
		}

		$rules = $this->lighttpdUrl( '(' . join( '|', $from ) . ')' ) . ' {' . PHP_EOL;
		$rules .= "\turl.rewrite-once = (" . PHP_EOL . join( ',' . PHP_EOL, $list ) . PHP_EOL . "\t)" . PHP_EOL . '}' . PHP_EOL;

		if ( $dynamic ) {
			$rules .= $this->lighttpdVisitor( $this->lighttpdUrl( $dynamic . '$' ) . ' { url.rewrite-once = ( ' . $this->lighttpd( '^([^?]*)' ) . ' => "' . $home_root . 'index.php?hmwp_url=$1" ) }' . PHP_EOL, false );
		}

		if ( HMWP_Classes_Tools::getOption( 'hmwp_file_cache' ) ) {
			$rules .= '# Browser cache, needs "mod_expire" in server.modules' . PHP_EOL . 'expire.mimetypes = (' . PHP_EOL;
			$types = array();
			foreach ( array( 'text/css', 'text/javascript', 'application/javascript', 'image/', 'font/', 'video/' ) as $type ) {
				$types[] = "\t\"$type\" => \"access plus 1 years\"";
			}
			$rules .= join( ',' . PHP_EOL, $types ) . PHP_EOL . ')' . PHP_EOL;
		}

		return $rules;
	}

}
