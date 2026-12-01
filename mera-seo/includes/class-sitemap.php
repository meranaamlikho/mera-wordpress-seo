<?php
defined( 'ABSPATH' ) || exit;

/**
 * XML sitemaps: /sitemap_index.xml, /{type}-sitemap{n}.xml with image entries.
 */
class VWSEO_Sitemap {

	const PER_PAGE = 1000;

	public static function init() {
		add_action( 'init', array( __CLASS__, 'rewrites' ) );
		add_action( 'init', array( __CLASS__, 'maybe_flush' ), 99 );
		add_filter( 'query_vars', function ( $v ) {
			$v[] = 'vwseo_sitemap';
			$v[] = 'vwseo_sitemap_n';
			return $v;
		} );
		add_action( 'parse_request', array( __CLASS__, 'serve' ), 1 );
		if ( vwseo_opt( 'sitemap_enabled' ) ) {
			add_filter( 'wp_sitemaps_enabled', '__return_false' );
		}
	}

	public static function rewrites() {
		add_rewrite_rule( '^sitemap_index\.xml$', 'index.php?vwseo_sitemap=index', 'top' );
		add_rewrite_rule( '^sitemap\.xml$', 'index.php?vwseo_sitemap=redirect', 'top' );
		add_rewrite_rule( '^([a-z0-9_-]+?)-sitemap([0-9]*)\.xml$', 'index.php?vwseo_sitemap=$matches[1]&vwseo_sitemap_n=$matches[2]', 'top' );
	}

	public static function maybe_flush() {
		if ( get_option( 'vwseo_flush_rewrites' ) ) {
			delete_option( 'vwseo_flush_rewrites' );
			flush_rewrite_rules( false );
		}
	}

	private static function post_types() {
		return array_values( array_intersect( (array) vwseo_opt( 'sitemap_post_types' ), array_keys( vwseo_content_post_types() ) ) );
	}

	private static function taxonomies() {
		return array_values( array_intersect( (array) vwseo_opt( 'sitemap_taxonomies' ), get_taxonomies( array( 'public' => true ) ) ) );
	}

	private static function post_query_args( $type ) {
		return array(
			'post_type'              => $type,
			'post_status'            => 'publish',
			'has_password'           => false,
			'orderby'                => 'modified',
			'order'                  => 'DESC',
			'no_found_rows'          => false,
			'update_post_term_cache' => false,
			'meta_query'             => array(
				'relation' => 'OR',
				array( 'key' => '_vwseo_noindex', 'compare' => 'NOT EXISTS' ),
				array( 'key' => '_vwseo_noindex', 'value' => '1', 'compare' => '!=' ),
			),
		);
	}

	public static function serve( $wp ) {
		if ( empty( $wp->query_vars['vwseo_sitemap'] ) ) {
			return;
		}
		$which = sanitize_key( $wp->query_vars['vwseo_sitemap'] );
		if ( ! vwseo_opt( 'sitemap_enabled' ) ) {
			$wp->query_vars = array( 'error' => '404' );
			return;
		}
		if ( 'redirect' === $which ) {
			wp_safe_redirect( home_url( '/sitemap_index.xml' ), 301 );
			exit;
		}
		$n = isset( $wp->query_vars['vwseo_sitemap_n'] ) ? max( 1, absint( $wp->query_vars['vwseo_sitemap_n'] ) ) : 1;

		if ( 'index' === $which ) {
			$xml = self::index();
		} elseif ( in_array( $which, self::post_types(), true ) ) {
			$xml = self::posts( $which, $n );
		} elseif ( in_array( $which, self::taxonomies(), true ) ) {
			$xml = self::terms( $which, $n );
		} elseif ( 'author' === $which && vwseo_opt( 'sitemap_authors' ) ) {
			$xml = self::authors();
		} else {
			$xml = '';
		}
		if ( ! $xml ) {
			$wp->query_vars = array( 'error' => '404' ); // Real 404, not the homepage.
			return;
		}
		status_header( 200 );
		header( 'Content-Type: application/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, follow', true );
		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	private static function x( $s ) {
		return htmlspecialchars( (string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}

	private static function index() {
		$out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( self::post_types() as $pt ) {
			$q     = new WP_Query( array_merge( self::post_query_args( $pt ), array( 'posts_per_page' => 1, 'fields' => 'ids' ) ) );
			$pages = (int) ceil( $q->found_posts / self::PER_PAGE );
			if ( ! $pages ) {
				continue;
			}
			$last = $q->posts ? get_post_modified_time( 'c', true, $q->posts[0] ) : '';
			for ( $i = 1; $i <= $pages; $i++ ) {
				$out .= "\t<sitemap><loc>" . self::x( home_url( '/' . $pt . '-sitemap' . ( $i > 1 ? $i : '' ) . '.xml' ) ) . '</loc>' . ( $last && 1 === $i ? '<lastmod>' . self::x( $last ) . '</lastmod>' : '' ) . "</sitemap>\n";
			}
		}
		foreach ( self::taxonomies() as $tx ) {
			$count = (int) wp_count_terms( array( 'taxonomy' => $tx, 'hide_empty' => true ) );
			$pages = (int) ceil( $count / self::PER_PAGE );
			for ( $i = 1; $i <= $pages; $i++ ) {
				$out .= "\t<sitemap><loc>" . self::x( home_url( '/' . $tx . '-sitemap' . ( $i > 1 ? $i : '' ) . '.xml' ) ) . "</loc></sitemap>\n";
			}
		}
		if ( vwseo_opt( 'sitemap_authors' ) ) {
			$out .= "\t<sitemap><loc>" . self::x( home_url( '/author-sitemap.xml' ) ) . "</loc></sitemap>\n";
		}
		return $out . '</sitemapindex>';
	}

	private static function images_for( $post ) {
		$imgs = array();
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( has_post_thumbnail( $post ) ) {
			$src = wp_get_attachment_image_url( get_post_thumbnail_id( $post ), 'full' );
			if ( $src ) {
				$imgs[] = $src;
			}
		}
		if ( preg_match_all( '/<img[^>]+src=["\']([^"\']+)["\']/i', $post->post_content, $m ) ) {
			foreach ( $m[1] as $src ) {
				if ( wp_parse_url( $src, PHP_URL_HOST ) === $host ) {
					$imgs[] = $src;
				}
			}
		}
		// Elementor stores images in its own JSON.
		$el = get_post_meta( $post->ID, '_elementor_data', true );
		if ( is_string( $el ) && preg_match_all( '/"url":"(https?:[^"]+?\.(?:jpe?g|png|webp|gif|avif))"/i', $el, $m2 ) ) {
			foreach ( $m2[1] as $src ) {
				$src = stripslashes( $src );
				if ( wp_parse_url( $src, PHP_URL_HOST ) === $host ) {
					$imgs[] = $src;
				}
			}
		}
		return array_slice( array_values( array_unique( $imgs ) ), 0, 30 );
	}

	private static function posts( $type, $n ) {
		$q = new WP_Query( array_merge( self::post_query_args( $type ), array( 'posts_per_page' => self::PER_PAGE, 'paged' => $n ) ) );
		if ( ! $q->posts && $n > 1 ) {
			return '';
		}
		$images = vwseo_opt( 'sitemap_images' );
		$out    = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . ( $images ? ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"' : '' ) . ">\n";

		if ( 'page' === $type && 1 === $n && 'page' !== get_option( 'show_on_front' ) ) {
			$out .= "\t<url><loc>" . self::x( home_url( '/' ) ) . "</loc></url>\n";
		}
		$front = (int) get_option( 'page_on_front' );
		foreach ( $q->posts as $p ) {
			$canon = vwseo_meta( $p->ID, 'canonical' );
			$link  = $p->ID === $front ? home_url( '/' ) : get_permalink( $p );
			if ( $canon && untrailingslashit( $canon ) !== untrailingslashit( $link ) ) {
				continue; // Canonicalised elsewhere.
			}
			$out .= "\t<url>\n\t\t<loc>" . self::x( $link ) . "</loc>\n\t\t<lastmod>" . self::x( get_post_modified_time( 'c', true, $p ) ) . "</lastmod>\n";
			if ( $images ) {
				foreach ( self::images_for( $p ) as $img ) {
					$out .= "\t\t<image:image><image:loc>" . self::x( $img ) . "</image:loc></image:image>\n";
				}
			}
			$out .= "\t</url>\n";
		}
		return $out . '</urlset>';
	}

	private static function terms( $tax, $n ) {
		$terms = get_terms( array(
			'taxonomy'   => $tax,
			'hide_empty' => true,
			'number'     => self::PER_PAGE,
			'offset'     => ( $n - 1 ) * self::PER_PAGE,
		) );
		if ( is_wp_error( $terms ) ) {
			return '';
		}
		$out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( $terms as $t ) {
			if ( '1' === vwseo_term_meta( $t->term_id, 'noindex' ) ) {
				continue;
			}
			if ( 'post_tag' === $tax && vwseo_opt( 'noindex_tag' ) ) {
				continue;
			}
			$out .= "\t<url><loc>" . self::x( get_term_link( $t ) ) . "</loc></url>\n";
		}
		return $out . '</urlset>';
	}

	private static function authors() {
		$out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( get_users( array( 'has_published_posts' => array( 'post' ), 'fields' => array( 'ID' ) ) ) as $u ) {
			$out .= "\t<url><loc>" . self::x( get_author_posts_url( $u->ID ) ) . "</loc></url>\n";
		}
		return $out . '</urlset>';
	}
}
