<?php
defined( 'ABSPATH' ) || exit;

/**
 * Breadcrumb trail (shared by the [vwseo_breadcrumbs] shortcode and schema).
 */
class VWSEO_Breadcrumbs {

	private static $trail = null;

	public static function init() {
		add_shortcode( 'vwseo_breadcrumbs', array( __CLASS__, 'shortcode' ) );
	}

	private static function crumb_title( $post ) {
		$t = vwseo_meta( $post->ID, 'breadcrumb' );
		return $t ? $t : wp_strip_all_tags( get_the_title( $post ) );
	}

	private static function term_chain( $term ) {
		$out = array();
		foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $aid ) {
			$a = get_term( $aid, $term->taxonomy );
			if ( $a && ! is_wp_error( $a ) ) {
				$out[] = array( 'title' => $a->name, 'url' => get_term_link( $a ) );
			}
		}
		$out[] = array( 'title' => $term->name, 'url' => get_term_link( $term ) );
		return $out;
	}

	public static function trail() {
		if ( null !== self::$trail ) {
			return self::$trail;
		}
		$t   = array( array( 'title' => vwseo_opt( 'breadcrumb_home', 'Home' ), 'url' => home_url( '/' ) ) );
		$obj = get_queried_object();

		if ( is_front_page() ) {
			self::$trail = $t;
			return $t;
		}
		if ( is_home() && $obj instanceof WP_Post ) {
			$t[] = array( 'title' => self::crumb_title( $obj ), 'url' => get_permalink( $obj ) );
		} elseif ( is_singular() && $obj instanceof WP_Post ) {
			if ( 'post' === $obj->post_type ) {
				$blog = (int) get_option( 'page_for_posts' );
				if ( $blog ) {
					$t[] = array( 'title' => self::crumb_title( get_post( $blog ) ), 'url' => get_permalink( $blog ) );
				}
				$cats = get_the_category( $obj->ID );
				if ( $cats ) {
					// Deepest category wins.
					usort( $cats, function ( $a, $b ) {
						return count( get_ancestors( $b->term_id, 'category' ) ) - count( get_ancestors( $a->term_id, 'category' ) );
					} );
					$t = array_merge( $t, self::term_chain( $cats[0] ) );
				}
			} elseif ( is_post_type_hierarchical( $obj->post_type ) ) {
				$pto = get_post_type_object( $obj->post_type );
				if ( 'page' !== $obj->post_type && $pto && $pto->has_archive ) {
					$t[] = array( 'title' => $pto->labels->name, 'url' => get_post_type_archive_link( $obj->post_type ) );
				}
				foreach ( array_reverse( get_post_ancestors( $obj ) ) as $aid ) {
					$t[] = array( 'title' => self::crumb_title( get_post( $aid ) ), 'url' => get_permalink( $aid ) );
				}
			} else {
				$pto = get_post_type_object( $obj->post_type );
				if ( $pto && $pto->has_archive ) {
					$t[] = array( 'title' => $pto->labels->name, 'url' => get_post_type_archive_link( $obj->post_type ) );
				} elseif ( 'product' === $obj->post_type && function_exists( 'wc_get_page_id' ) ) {
					$shop = wc_get_page_id( 'shop' );
					if ( $shop > 0 ) {
						$t[] = array( 'title' => get_the_title( $shop ), 'url' => get_permalink( $shop ) );
					}
				}
			}
			$t[] = array( 'title' => self::crumb_title( $obj ), 'url' => get_permalink( $obj ) );
		} elseif ( $obj instanceof WP_Term ) {
			$t = array_merge( $t, self::term_chain( $obj ) );
		} elseif ( is_post_type_archive() ) {
			$t[] = array( 'title' => post_type_archive_title( '', false ), 'url' => get_post_type_archive_link( get_query_var( 'post_type' ) ) );
		} elseif ( $obj instanceof WP_User ) {
			$t[] = array( 'title' => $obj->display_name, 'url' => get_author_posts_url( $obj->ID ) );
		} elseif ( is_search() ) {
			$t[] = array( 'title' => 'Search: ' . get_search_query(), 'url' => '' );
		} elseif ( is_404() ) {
			$t[] = array( 'title' => 'Page not found', 'url' => '' );
		} elseif ( is_date() ) {
			$t[] = array( 'title' => wp_strip_all_tags( get_the_archive_title() ), 'url' => '' );
		}
		foreach ( $t as &$c ) {
			if ( is_wp_error( $c['url'] ) ) {
				$c['url'] = '';
			}
		}
		self::$trail = apply_filters( 'vwseo_breadcrumbs', $t );
		return self::$trail;
	}

	public static function html() {
		$trail = self::trail();
		if ( count( $trail ) < 2 ) {
			return '';
		}
		$sep   = '<span class="vwseo-bc-sep" aria-hidden="true"> ' . esc_html( vwseo_opt( 'breadcrumb_sep', '›' ) ) . ' </span>';
		$parts = array();
		$last  = count( $trail ) - 1;
		foreach ( $trail as $i => $c ) {
			$parts[] = ( $i < $last && $c['url'] )
				? '<a href="' . esc_url( $c['url'] ) . '">' . esc_html( $c['title'] ) . '</a>'
				: '<span aria-current="page">' . esc_html( $c['title'] ) . '</span>';
		}
		return '<nav class="vwseo-breadcrumbs" aria-label="Breadcrumb">' . implode( $sep, $parts ) . '</nav>';
	}

	public static function shortcode() {
		return self::html();
	}
}

/** Template tag for theme developers. */
function vwseo_breadcrumbs( $echo = true ) {
	$h = VWSEO_Breadcrumbs::html();
	if ( $echo ) {
		echo $h; // phpcs:ignore -- escaped in html().
	}
	return $h;
}
