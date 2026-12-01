<?php
defined( 'ABSPATH' ) || exit;

/**
 * <title>, meta description, robots, canonical, Open Graph, Twitter, verification.
 */
class VWSEO_Head {

	private static $cache = array();

	public static function init() {
		if ( is_admin() ) {
			return;
		}
		add_action( 'wp', array( __CLASS__, 'boot' ) );
	}

	public static function boot() {
		if ( vwseo_conflict() ) {
			return;
		}
		add_filter( 'pre_get_document_title', array( __CLASS__, 'title' ), 99 );
		// Older themes that print wp_title() instead of supporting title-tag.
		add_filter( 'wp_title', array( __CLASS__, 'title' ), 99 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ), 99 );
		remove_action( 'wp_head', 'rel_canonical' );
		remove_action( 'wp_head', 'wp_shortlink_wp_head' );
		add_action( 'wp_head', array( __CLASS__, 'output' ), 1 );
	}

	/* ---------- Variables ---------- */

	public static function replace_vars( $str ) {
		if ( false === strpos( (string) $str, '%' ) ) {
			return $str;
		}
		$obj  = get_queried_object();
		$post = is_singular() ? get_post() : null;
		$cat  = '';
		if ( $post ) {
			$cats = get_the_category( $post->ID );
			$cat  = $cats ? $cats[0]->name : '';
		}
		$paged = max( (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
		$map   = array(
			'%title%'    => $post ? get_the_title( $post ) : ( ( is_home() && ! is_front_page() && $obj instanceof WP_Post ) ? get_the_title( $obj ) : '' ),
			'%sitename%' => get_bloginfo( 'name' ),
			'%tagline%'  => get_bloginfo( 'description' ),
			'%sep%'      => vwseo_opt( 'title_sep' ),
			'%term%'     => ( $obj instanceof WP_Term ) ? $obj->name : ( is_post_type_archive() ? post_type_archive_title( '', false ) : ( is_date() ? wp_strip_all_tags( get_the_archive_title() ) : '' ) ),
			'%author%'   => ( $obj instanceof WP_User ) ? $obj->display_name : ( $post ? get_the_author_meta( 'display_name', $post->post_author ) : '' ),
			'%search%'   => get_search_query(),
			'%page%'     => $paged > 1 ? sprintf( 'Page %d', $paged ) : '',
			'%year%'     => gmdate( 'Y' ),
			'%category%' => $cat,
			'%excerpt%'  => $post ? vwseo_trim_text( $post->post_excerpt ? $post->post_excerpt : $post->post_content, 155 ) : '',
		);
		$out = strtr( $str, $map );
		$out = preg_replace( '/%[a-z_]+%/i', '', $out ); // Drop unknown variables (e.g. from imported plugins).
		$sep = preg_quote( vwseo_opt( 'title_sep' ), '/' );
		$out = preg_replace( '/\s+/u', ' ', $out );
		$out = preg_replace( '/^(\s*' . $sep . '\s*)+|(\s*' . $sep . '\s*)+$/u', '', $out ); // Strip dangling separators.
		$out = preg_replace( '/(' . $sep . '\s*){2,}/u', vwseo_opt( 'title_sep' ) . ' ', $out );
		return trim( $out );
	}

	/* ---------- Title ---------- */

	public static function title( $title = '' ) {
		if ( isset( self::$cache['title'] ) ) {
			return self::$cache['title'];
		}
		$custom = '';
		$format = '';
		$obj    = get_queried_object();

		if ( is_front_page() ) {
			$custom = is_page() ? vwseo_meta( get_queried_object_id(), 'title' ) : '';
			$format = vwseo_opt( 'title_home' );
		} elseif ( is_home() ) {
			$custom = $obj instanceof WP_Post ? vwseo_meta( $obj->ID, 'title' ) : '';
			$format = vwseo_opt( 'title_page' );
		} elseif ( is_singular() ) {
			$custom = vwseo_meta( get_queried_object_id(), 'title' );
			$format = is_singular( 'post' ) ? vwseo_opt( 'title_post' ) : vwseo_opt( 'title_page' );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$custom = vwseo_term_meta( $obj->term_id, 'title' );
			$format = vwseo_opt( 'title_archive' );
		} elseif ( is_author() ) {
			$format = vwseo_opt( 'title_author' );
		} elseif ( is_search() ) {
			$format = vwseo_opt( 'title_search' );
		} elseif ( is_404() ) {
			$format = vwseo_opt( 'title_404' );
		} elseif ( is_archive() ) {
			$format = vwseo_opt( 'title_archive' );
		}

		$t = self::replace_vars( $custom ? $custom : $format );
		if ( '' === $t ) {
			$t = $title;
		}
		$paged = (int) get_query_var( 'paged' );
		if ( $paged > 1 && false === strpos( (string) ( $custom ? $custom : $format ), '%page%' ) ) {
			$t .= ' ' . vwseo_opt( 'title_sep' ) . ' ' . sprintf( 'Page %d', $paged );
		}
		self::$cache['title'] = wp_strip_all_tags( $t );
		return self::$cache['title'];
	}

	/* ---------- Description ---------- */

	public static function description() {
		if ( isset( self::$cache['desc'] ) ) {
			return self::$cache['desc'];
		}
		$d   = '';
		$obj = get_queried_object();
		if ( is_front_page() && ! is_page() ) {
			$d = vwseo_opt( 'home_description' ) ? vwseo_opt( 'home_description' ) : get_bloginfo( 'description' );
		} elseif ( ( is_singular() || is_home() ) && $obj instanceof WP_Post ) {
			$d = self::replace_vars( (string) vwseo_meta( $obj->ID, 'description' ) );
			if ( ! $d && is_front_page() ) {
				$d = vwseo_opt( 'home_description' );
			}
			if ( ! $d ) {
				$d = $obj->post_excerpt ? $obj->post_excerpt : vwseo_meta( $obj->ID, 'answer' );
			}
			if ( ! $d ) {
				$d = $obj->post_content;
			}
		} elseif ( $obj instanceof WP_Term ) {
			$d = vwseo_term_meta( $obj->term_id, 'description' );
			$d = $d ? $d : term_description( $obj->term_id, $obj->taxonomy );
		} elseif ( $obj instanceof WP_User ) {
			$d = get_the_author_meta( 'description', $obj->ID );
		}
		self::$cache['desc'] = vwseo_trim_text( $d, 160 );
		return self::$cache['desc'];
	}

	/* ---------- Canonical ---------- */

	public static function canonical() {
		if ( array_key_exists( 'canonical', self::$cache ) ) {
			return self::$cache['canonical'];
		}
		$url = '';
		$obj = get_queried_object();
		if ( is_search() || is_404() ) {
			$url = '';
		} elseif ( is_singular() && $obj instanceof WP_Post ) {
			$custom = vwseo_meta( $obj->ID, 'canonical' );
			$url    = $custom ? $custom : wp_get_canonical_url( $obj );
		} else {
			$paged = (int) get_query_var( 'paged' );
			if ( is_front_page() ) {
				$base = home_url( '/' );
			} elseif ( is_home() ) {
				$base = get_permalink( get_option( 'page_for_posts' ) );
			} elseif ( $obj instanceof WP_Term ) {
				$base = get_term_link( $obj );
			} elseif ( $obj instanceof WP_User ) {
				$base = get_author_posts_url( $obj->ID );
			} elseif ( is_post_type_archive() ) {
				$base = get_post_type_archive_link( get_query_var( 'post_type' ) );
			} else {
				$base = '';
			}
			if ( $base && ! is_wp_error( $base ) ) {
				$url = $paged > 1 ? get_pagenum_link( $paged, false ) : $base;
			}
		}
		self::$cache['canonical'] = is_string( $url ) ? $url : '';
		return self::$cache['canonical'];
	}

	/* ---------- Image ---------- */

	public static function image() {
		if ( array_key_exists( 'image', self::$cache ) ) {
			return self::$cache['image'];
		}
		$img = null;
		$obj = get_queried_object();
		if ( $obj instanceof WP_Post ) {
			$custom = vwseo_meta( $obj->ID, 'og_image' );
			if ( $custom ) {
				$img = array( 'url' => $custom, 'w' => 0, 'h' => 0, 'alt' => '' );
				$aid = attachment_url_to_postid( $custom );
				if ( $aid ) {
					$src = wp_get_attachment_image_src( $aid, 'full' );
					if ( $src ) {
						$img['w'] = $src[1];
						$img['h'] = $src[2];
					}
				}
			} elseif ( has_post_thumbnail( $obj ) ) {
				$aid = get_post_thumbnail_id( $obj );
				$src = wp_get_attachment_image_src( $aid, 'full' );
				if ( $src ) {
					$img = array( 'url' => $src[0], 'w' => $src[1], 'h' => $src[2], 'alt' => get_post_meta( $aid, '_wp_attachment_image_alt', true ) );
				}
			} elseif ( preg_match( '/<img[^>]+src=["\']([^"\']+)["\']/i', $obj->post_content, $mm ) ) {
				$img = array( 'url' => $mm[1], 'w' => 0, 'h' => 0, 'alt' => '' );
			}
		}
		if ( ! $img && vwseo_opt( 'default_og_image' ) ) {
			$img = array( 'url' => vwseo_opt( 'default_og_image' ), 'w' => 0, 'h' => 0, 'alt' => '' );
		}
		if ( ! $img && vwseo_opt( 'org_logo' ) ) {
			$img = array( 'url' => vwseo_opt( 'org_logo' ), 'w' => 0, 'h' => 0, 'alt' => '' );
		}
		self::$cache['image'] = $img;
		return $img;
	}

	/* ---------- Robots ---------- */

	public static function is_noindex() {
		$obj = get_queried_object();
		if ( is_search() || is_404() ) {
			return true;
		}
		if ( is_singular() && $obj instanceof WP_Post && '1' === vwseo_meta( $obj->ID, 'noindex' ) ) {
			return true;
		}
		if ( $obj instanceof WP_Term && '1' === vwseo_term_meta( $obj->term_id, 'noindex' ) ) {
			return true;
		}
		if ( is_author() && vwseo_opt( 'noindex_author' ) ) {
			return true;
		}
		if ( is_date() && vwseo_opt( 'noindex_date' ) ) {
			return true;
		}
		if ( is_tag() && vwseo_opt( 'noindex_tag' ) ) {
			return true;
		}
		if ( is_paged() && vwseo_opt( 'noindex_paged' ) ) {
			return true;
		}
		return false;
	}

	public static function robots( $robots ) {
		$obj = get_queried_object();
		if ( self::is_noindex() ) {
			$robots['noindex'] = true;
			unset( $robots['max-image-preview'], $robots['max-snippet'], $robots['max-video-preview'] );
		} elseif ( get_option( 'blog_public' ) ) {
			$robots['index']             = true;
			$robots['max-snippet']       = '-1';
			$robots['max-image-preview'] = 'large';
			$robots['max-video-preview'] = '-1';
		}
		if ( is_singular() && $obj instanceof WP_Post && '1' === vwseo_meta( $obj->ID, 'nofollow' ) ) {
			$robots['nofollow'] = true;
		} elseif ( ! isset( $robots['nofollow'] ) ) {
			$robots['follow'] = true;
		}
		return $robots;
	}

	/* ---------- Output ---------- */

	public static function output() {
		$title = self::title();
		$desc  = self::description();
		$canon = self::canonical();
		$img   = self::image();
		$obj   = get_queried_object();
		$is_post = is_singular() && $obj instanceof WP_Post && ! is_front_page();

		echo "\n<!-- Mera SEO " . esc_html( VWSEO_VERSION ) . " -->\n";
		if ( $desc ) {
			echo '<meta name="description" content="' . esc_attr( $desc ) . "\">\n";
		}
		if ( $canon && ! self::is_noindex() ) {
			echo '<link rel="canonical" href="' . esc_url( $canon ) . "\">\n";
		}
		// Pagination hints.
		if ( ! is_singular() ) {
			global $wp_query;
			$paged = max( 1, (int) get_query_var( 'paged' ) );
			if ( $paged > 1 ) {
				echo '<link rel="prev" href="' . esc_url( get_pagenum_link( $paged - 1 ) ) . "\">\n";
			}
			if ( $wp_query && $paged < (int) $wp_query->max_num_pages ) {
				echo '<link rel="next" href="' . esc_url( get_pagenum_link( $paged + 1 ) ) . "\">\n";
			}
		}

		// Verification.
		$verify = array(
			'google-site-verification' => 'verify_google',
			'msvalidate.01'            => 'verify_bing',
			'yandex-verification'      => 'verify_yandex',
			'p:domain_verify'          => 'verify_pinterest',
		);
		foreach ( $verify as $name => $key ) {
			$v = trim( (string) vwseo_opt( $key ) );
			if ( $v && ( is_front_page() ) ) {
				echo '<meta name="' . esc_attr( $name ) . '" content="' . esc_attr( $v ) . "\">\n";
			}
		}

		// Open Graph.
		$og_title = $obj instanceof WP_Post && vwseo_meta( $obj->ID, 'og_title' ) ? self::replace_vars( vwseo_meta( $obj->ID, 'og_title' ) ) : $title;
		$og_desc  = $obj instanceof WP_Post && vwseo_meta( $obj->ID, 'og_desc' ) ? vwseo_meta( $obj->ID, 'og_desc' ) : $desc;
		$og = array(
			'og:locale'    => str_replace( '-', '_', get_bloginfo( 'language' ) ),
			'og:type'      => $is_post && 'post' === $obj->post_type ? 'article' : 'website',
			'og:title'     => $og_title,
			'og:description' => $og_desc,
			'og:url'       => $canon ? $canon : home_url( add_query_arg( array() ) ),
			'og:site_name' => get_bloginfo( 'name' ),
		);
		foreach ( $og as $p => $c ) {
			if ( $c ) {
				echo '<meta property="' . esc_attr( $p ) . '" content="' . esc_attr( $c ) . "\">\n";
			}
		}
		if ( $is_post && 'post' === $obj->post_type ) {
			echo '<meta property="article:published_time" content="' . esc_attr( get_post_time( 'c', true, $obj ) ) . "\">\n";
			echo '<meta property="article:modified_time" content="' . esc_attr( get_post_modified_time( 'c', true, $obj ) ) . "\">\n";
		}
		if ( $img ) {
			echo '<meta property="og:image" content="' . esc_url( $img['url'] ) . "\">\n";
			if ( $img['w'] ) {
				echo '<meta property="og:image:width" content="' . (int) $img['w'] . "\">\n";
				echo '<meta property="og:image:height" content="' . (int) $img['h'] . "\">\n";
			}
			if ( ! empty( $img['alt'] ) ) {
				echo '<meta property="og:image:alt" content="' . esc_attr( $img['alt'] ) . "\">\n";
			}
		}
		if ( vwseo_opt( 'facebook_app_id' ) ) {
			echo '<meta property="fb:app_id" content="' . esc_attr( vwseo_opt( 'facebook_app_id' ) ) . "\">\n";
		}

		// Twitter / X.
		echo '<meta name="twitter:card" content="' . ( $img ? 'summary_large_image' : 'summary' ) . "\">\n";
		if ( vwseo_opt( 'twitter_site' ) ) {
			echo '<meta name="twitter:site" content="@' . esc_attr( ltrim( vwseo_opt( 'twitter_site' ), '@' ) ) . "\">\n";
		}
		echo '<meta name="twitter:title" content="' . esc_attr( $og_title ) . "\">\n";
		if ( $og_desc ) {
			echo '<meta name="twitter:description" content="' . esc_attr( $og_desc ) . "\">\n";
		}
		if ( $img ) {
			echo '<meta name="twitter:image" content="' . esc_url( $img['url'] ) . "\">\n";
		}
		if ( $is_post && 'post' === $obj->post_type ) {
			$mins = max( 1, (int) ceil( vwseo_word_count( $obj->post_content ) / 200 ) );
			echo '<meta name="twitter:label1" content="Written by"><meta name="twitter:data1" content="' . esc_attr( get_the_author_meta( 'display_name', $obj->post_author ) ) . "\">\n";
			echo '<meta name="twitter:label2" content="Reading time"><meta name="twitter:data2" content="' . (int) $mins . " min\">\n";
		}
		do_action( 'vwseo_head' );
		echo "<!-- /Mera SEO -->\n\n";
	}
}
