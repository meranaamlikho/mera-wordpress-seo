<?php
defined( 'ABSPATH' ) || exit;

/**
 * Redirect manager (301/302/307/410/451, exact or regex), auto slug-change
 * redirects, attachment redirects and a 404 monitor.
 */
class VWSEO_Redirects {

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'run' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'log_404' ), 999 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_vwseo_redirect_add', array( __CLASS__, 'handle_add' ) );
		add_action( 'admin_post_vwseo_redirect_delete', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_vwseo_404_clear', array( __CLASS__, 'handle_clear' ) );
		add_action( 'admin_post_vwseo_redirect_export', array( __CLASS__, 'handle_export' ) );
		add_action( 'post_updated', array( __CLASS__, 'slug_change' ), 10, 3 );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'vwseo_redirects';
	}

	public static function table_404() {
		global $wpdb;
		return $wpdb->prefix . 'vwseo_404';
	}

	public static function install_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source varchar(191) NOT NULL,
			target text NOT NULL,
			code smallint(3) NOT NULL DEFAULT 301,
			is_regex tinyint(1) NOT NULL DEFAULT 0,
			hits bigint(20) unsigned NOT NULL DEFAULT 0,
			last_hit datetime NULL DEFAULT NULL,
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY source (source)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::table_404() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			url varchar(191) NOT NULL,
			referrer varchar(191) NOT NULL DEFAULT '',
			agent varchar(191) NOT NULL DEFAULT '',
			hits bigint(20) unsigned NOT NULL DEFAULT 1,
			last_seen datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY url (url)
		) $c;" );
		update_option( 'vwseo_db_version', VWSEO_DB_VERSION );
	}

	/** Normalise a path: leading slash, no trailing slash, lower-case host stripped. */
	public static function normalize( $url ) {
		$url  = trim( (string) $url );
		$home = untrailingslashit( home_url() );
		if ( 0 === stripos( $url, $home ) ) {
			$url = substr( $url, strlen( $home ) );
		}
		$path = wp_parse_url( $url, PHP_URL_PATH );
		$q    = wp_parse_url( $url, PHP_URL_QUERY );
		$path = '/' . ltrim( (string) $path, '/' );
		$path = '/' === $path ? '/' : untrailingslashit( $path );
		$path = rawurldecode( $path );
		return $q ? $path . '?' . $q : $path;
	}

	public static function add( $source, $target, $code = 301, $regex = 0 ) {
		global $wpdb;
		$source = $regex ? trim( (string) $source ) : self::normalize( $source );
		if ( '' === $source || ( ! $regex && '/' === $source ) ) {
			return false;
		}
		if ( $regex && false === @preg_match( '#' . str_replace( '#', '\#', $source ) . '#i', '' ) ) { // phpcs:ignore
			return false;
		}
		$wpdb->delete( self::table(), array( 'source' => $source ) );
		return $wpdb->insert( self::table(), array(
			'source'   => $source,
			'target'   => $target,
			'code'     => (int) $code,
			'is_regex' => $regex ? 1 : 0,
			'created'  => current_time( 'mysql', true ),
		) );
	}

	public static function run() {
		if ( is_admin() ) {
			return;
		}
		// Attachment pages.
		if ( vwseo_opt( 'redirect_attachments' ) && is_attachment() ) {
			$att    = get_queried_object();
			$target = ( $att && $att->post_parent && 'publish' === get_post_status( $att->post_parent ) ) ? get_permalink( $att->post_parent ) : wp_get_attachment_url( get_queried_object_id() );
			if ( $target ) {
				wp_safe_redirect( $target, 301, 'Mera SEO' );
				exit;
			}
		}

		global $wpdb;
		$req  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore
		$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( '/' !== $home_path && 0 === strpos( $req, $home_path ) ) {
			$req = '/' . substr( $req, strlen( $home_path ) );
		}
		$full = self::normalize( $req );
		$path = strtok( $full, '?' );

		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE is_regex=0 AND source IN (%s,%s) ORDER BY CHAR_LENGTH(source) DESC LIMIT 1", $full, $path ) );
		$target = '';
		if ( $row ) {
			$target = $row->target;
		} else {
			$regexes = wp_cache_get( 'vwseo_regex' );
			if ( false === $regexes ) {
				$regexes = $wpdb->get_results( "SELECT * FROM $table WHERE is_regex=1" ); // phpcs:ignore
				wp_cache_set( 'vwseo_regex', $regexes );
			}
			foreach ( (array) $regexes as $r ) {
				$pattern = '#' . str_replace( '#', '\#', $r->source ) . '#i';
				if ( @preg_match( $pattern, $full ) ) { // phpcs:ignore
					$row    = $r;
					$target = preg_replace( $pattern, $r->target, $full );
					break;
				}
			}
		}
		if ( ! $row ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( "UPDATE $table SET hits=hits+1, last_hit=%s WHERE id=%d", current_time( 'mysql', true ), $row->id ) ); // phpcs:ignore

		$code = (int) $row->code;
		if ( in_array( $code, array( 410, 451 ), true ) ) {
			status_header( $code );
			nocache_headers();
			header( 'X-Robots-Tag: noindex' );
			echo '<!doctype html><title>' . ( 410 === $code ? 'Gone' : 'Unavailable' ) . '</title><p>' . ( 410 === $code ? 'This content has been permanently removed.' : 'This content is unavailable for legal reasons.' ) . '</p>';
			exit;
		}
		if ( 0 === strpos( $target, '/' ) ) {
			if ( false === strpos( $target, '?' ) && ! preg_match( '#\.[a-z0-9]{2,5}$#i', $target ) ) {
				$target = user_trailingslashit( $target );
			}
			$target = home_url( $target );
		}
		if ( $target && self::normalize( $target ) !== $full ) {
			// Allow external targets added by admins.
			add_filter( 'allowed_redirect_hosts', function ( $hosts ) use ( $target ) {
				$hosts[] = wp_parse_url( $target, PHP_URL_HOST );
				return $hosts;
			} );
			wp_safe_redirect( $target, in_array( $code, array( 301, 302, 307, 308 ), true ) ? $code : 301, 'Mera SEO' );
			exit;
		}
	}

	public static function log_404() {
		if ( ! is_404() || ! vwseo_opt( 'log_404' ) ) {
			return;
		}
		global $wpdb;
		$url = isset( $_SERVER['REQUEST_URI'] ) ? self::normalize( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : ''; // phpcs:ignore
		if ( '' === $url || preg_match( '#\.(css|js|map|ico|woff2?|ttf)$#i', strtok( $url, '?' ) ) ) {
			return;
		}
		$url   = mb_substr( $url, 0, 190 );
		$ref   = isset( $_SERVER['HTTP_REFERER'] ) ? mb_substr( esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ), 0, 190 ) : ''; // phpcs:ignore
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 190 ) : ''; // phpcs:ignore
		$t     = self::table_404();
		// phpcs:ignore WordPress.DB.PreparedSQL
		$wpdb->query( $wpdb->prepare( "INSERT INTO $t (url, referrer, agent, hits, last_seen) VALUES (%s,%s,%s,1,%s) ON DUPLICATE KEY UPDATE hits=hits+1, last_seen=VALUES(last_seen), referrer=IF(VALUES(referrer)='',referrer,VALUES(referrer)), agent=VALUES(agent)", $url, $ref, $agent, current_time( 'mysql', true ) ) );
		if ( 1 === wp_rand( 1, 50 ) ) {
			$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" ); // phpcs:ignore
			if ( $count > 2000 ) {
				$wpdb->query( "DELETE FROM $t ORDER BY hits ASC, last_seen ASC LIMIT " . ( $count - 2000 ) ); // phpcs:ignore
			}
		}
	}

	public static function slug_change( $post_id, $after, $before ) {
		if ( ! vwseo_opt( 'auto_redirect_slug' ) || 'publish' !== $before->post_status || 'publish' !== $after->post_status ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || ! is_post_type_viewable( $after->post_type ) ) {
			return;
		}
		$old = get_permalink( $before ); // Built from the old post object (old slug/date/parent).
		$new = get_permalink( $after );
		if ( $old && $new && self::normalize( $old ) !== self::normalize( $new ) ) {
			self::add( $old, self::normalize( $new ), 301 );
		}
	}

	/* ---------------- Admin ---------------- */

	public static function menu() {
		add_submenu_page( 'vwseo', 'Redirects', 'Redirects', 'manage_options', 'vwseo-redirects', array( __CLASS__, 'page' ) );
		add_submenu_page( 'vwseo', '404 Monitor', '404 Monitor', 'manage_options', 'vwseo-404', array( __CLASS__, 'page_404' ) );
	}

	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( $action );
	}

	public static function handle_add() {
		self::guard( 'vwseo_redirect_add' );
		$src   = isset( $_POST['source'] ) ? sanitize_text_field( wp_unslash( $_POST['source'] ) ) : '';
		$tgt   = isset( $_POST['target'] ) ? esc_url_raw( wp_unslash( $_POST['target'] ) ) : '';
		$raw_t = isset( $_POST['target'] ) ? sanitize_text_field( wp_unslash( $_POST['target'] ) ) : '';
		if ( 0 === strpos( $raw_t, '/' ) ) {
			$tgt = $raw_t; // Relative target keeps $1 back-references for regex.
		}
		$code  = isset( $_POST['code'] ) ? absint( $_POST['code'] ) : 301;
		$code  = in_array( $code, array( 301, 302, 307, 308, 410, 451 ), true ) ? $code : 301;
		$regex = ! empty( $_POST['is_regex'] );
		$ok    = ( $tgt || in_array( $code, array( 410, 451 ), true ) ) && self::add( $src, $tgt, $code, $regex );
		if ( $ok && ! empty( $_POST['from_404'] ) ) {
			global $wpdb;
			$wpdb->delete( self::table_404(), array( 'url' => self::normalize( $src ) ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=vwseo-redirects&msg=' . ( $ok ? 'added' : 'error' ) ) );
		exit;
	}

	public static function handle_delete() {
		self::guard( 'vwseo_redirect_delete' );
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0 ) );
		wp_safe_redirect( admin_url( 'admin.php?page=vwseo-redirects&msg=deleted' ) );
		exit;
	}

	public static function handle_clear() {
		self::guard( 'vwseo_404_clear' );
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . self::table_404() ); // phpcs:ignore
		wp_safe_redirect( admin_url( 'admin.php?page=vwseo-404' ) );
		exit;
	}

	public static function handle_export() {
		self::guard( 'vwseo_redirect_export' );
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT source, target, code, is_regex, hits FROM ' . self::table(), ARRAY_A ); // phpcs:ignore
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename=redirects.csv' );
		$fh = fopen( 'php://output', 'w' );
		fputcsv( $fh, array( 'source', 'target', 'code', 'is_regex', 'hits' ) );
		foreach ( $rows as $r ) {
			fputcsv( $fh, $r );
		}
		exit;
	}

	public static function page() {
		global $wpdb;
		$pre_src = isset( $_GET['source'] ) ? sanitize_text_field( wp_unslash( $_GET['source'] ) ) : ''; // phpcs:ignore
		$msg     = isset( $_GET['msg'] ) ? sanitize_key( $_GET['msg'] ) : ''; // phpcs:ignore
		$rows    = $wpdb->get_results( 'SELECT * FROM ' . self::table() . ' ORDER BY id DESC LIMIT 1000' ); // phpcs:ignore
		echo '<div class="wrap vwseo-wrap"><h1>Redirects</h1>';
		if ( 'added' === $msg ) {
			echo '<div class="notice notice-success is-dismissible"><p>Redirect saved.</p></div>';
		} elseif ( 'error' === $msg ) {
			echo '<div class="notice notice-error is-dismissible"><p>Could not save — check the source path, target URL and regex.</p></div>';
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="vwseo-card vwseo-redirect-form">
			<?php wp_nonce_field( 'vwseo_redirect_add' ); ?>
			<input type="hidden" name="action" value="vwseo_redirect_add">
			<?php if ( $pre_src ) : ?><input type="hidden" name="from_404" value="1"><?php endif; ?>
			<p><label>From (old path)<br><input type="text" name="source" class="regular-text" required value="<?php echo esc_attr( $pre_src ); ?>" placeholder="/old-page"></label></p>
			<p><label>To (new URL or path)<br><input type="text" name="target" class="regular-text" placeholder="/new-page or https://…"></label></p>
			<p><label>Type<br><select name="code">
				<option value="301">301 Permanent</option><option value="302">302 Temporary</option><option value="307">307 Temporary (keep method)</option><option value="308">308 Permanent (keep method)</option><option value="410">410 Gone (deleted content)</option><option value="451">451 Legal removal</option>
			</select></label></p>
			<p><label><input type="checkbox" name="is_regex" value="1"> Regex (e.g. <code>^/blog/(.*)</code> → <code>/news/$1</code>)</label></p>
			<?php submit_button( 'Add redirect', 'primary', 'submit', false ); ?>
		</form>
		<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=vwseo_redirect_export' ), 'vwseo_redirect_export' ) ); ?>">Export CSV</a></p>
		<table class="widefat striped"><thead><tr><th>From</th><th>To</th><th>Type</th><th>Hits</th><th>Last hit</th><th></th></tr></thead><tbody>
		<?php
		if ( ! $rows ) {
			echo '<tr><td colspan="6">No redirects yet.</td></tr>';
		}
		foreach ( $rows as $r ) {
			printf(
				'<tr><td><code>%s</code>%s</td><td>%s</td><td>%d</td><td>%d</td><td>%s</td><td><a class="vwseo-del" href="%s">Delete</a></td></tr>',
				esc_html( $r->source ), $r->is_regex ? ' <em>regex</em>' : '', esc_html( $r->target ), (int) $r->code, (int) $r->hits,
				esc_html( $r->last_hit ? $r->last_hit : '—' ),
				esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=vwseo_redirect_delete&id=' . (int) $r->id ), 'vwseo_redirect_delete' ) )
			);
		}
		echo '</tbody></table></div>';
	}

	public static function page_404() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . self::table_404() . ' ORDER BY hits DESC, last_seen DESC LIMIT 500' ); // phpcs:ignore
		echo '<div class="wrap vwseo-wrap"><h1>404 Monitor</h1><p>Broken URLs visitors and bots hit. Redirect the ones with real traffic or backlinks; ignore obvious bot probes (wp-login, .env, etc.).</p>';
		echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=vwseo_404_clear' ), 'vwseo_404_clear' ) ) . '">Clear log</a></p>';
		echo '<table class="widefat striped"><thead><tr><th>URL</th><th>Hits</th><th>Last seen (UTC)</th><th>Referrer</th><th></th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="5">No 404s logged. 🎉</td></tr>';
		}
		foreach ( $rows as $r ) {
			printf(
				'<tr><td><code>%s</code></td><td>%d</td><td>%s</td><td>%s</td><td><a class="button button-small" href="%s">Redirect</a></td></tr>',
				esc_html( $r->url ), (int) $r->hits, esc_html( $r->last_seen ), esc_html( $r->referrer ),
				esc_url( admin_url( 'admin.php?page=vwseo-redirects&source=' . rawurlencode( $r->url ) ) )
			);
		}
		echo '</tbody></table></div>';
	}
}
