<?php
defined( 'ABSPATH' ) || exit;

/**
 * One-click import from Rank Math, Yoast, All in One SEO, SEOPress and
 * The SEO Framework. Runs in batches so it works on large sites, and never
 * overwrites anything already filled in Mera SEO (safe to run twice).
 */
class VWSEO_Importer {

	const BATCH = 150;

	public static function init() {
		add_action( 'admin_post_vwseo_import', array( __CLASS__, 'run' ) );
	}

	public static function sources() {
		global $wpdb;
		$has = function ( $like ) use ( $wpdb ) {
			return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key LIKE %s LIMIT 1", $like ) );
		};
		$aioseo_table = $wpdb->prefix . 'aioseo_posts';
		return array(
			'rankmath' => array( 'Rank Math', $has( 'rank\_math\_%' ) ),
			'yoast'    => array( 'Yoast SEO', $has( '\_yoast\_wpseo\_%' ) ),
			'aioseo'   => array( 'All in One SEO', $aioseo_table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $aioseo_table ) ) ),
			'seopress' => array( 'SEOPress', $has( '\_seopress\_%' ) ),
			'tsf'      => array( 'The SEO Framework', $has( '\_genesis\_%' ) ),
		);
	}

	public static function render_panel() {
		$done = isset( $_GET['imported'] ) ? absint( $_GET['imported'] ) : null; // phpcs:ignore
		echo '<div class="vwseo-card"><h2>Import from another SEO plugin</h2>';
		if ( null !== $done ) {
			echo '<div class="notice notice-success inline"><p>Import finished — ' . (int) $done . ' items updated. Check a few pages, then deactivate the old plugin.</p></div>';
		}
		echo '<p>Copies SEO titles, descriptions, focus keywords, canonicals, noindex/nofollow, social images, FAQ blocks, category SEO and redirects. Existing Mera SEO values are never overwritten, so it\'s safe to run more than once. The old plugin can stay active while you import.</p>';
		foreach ( self::sources() as $key => $s ) {
			if ( ! $s[1] ) {
				continue;
			}
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin-right:8px">';
			wp_nonce_field( 'vwseo_import' );
			echo '<input type="hidden" name="action" value="vwseo_import"><input type="hidden" name="source" value="' . esc_attr( $key ) . '">';
			submit_button( 'Import from ' . $s[0], 'secondary', 'submit', false );
			echo '</form>';
		}
		if ( ! array_filter( wp_list_pluck( self::sources(), 1 ) ) ) {
			echo '<p><em>No data from other SEO plugins found on this site.</em></p>';
		}
		echo '</div>';
	}

	/** Convert other plugins' title variables to ours. */
	public static function vars( $s ) {
		$s = preg_replace( '/%%([a-z_]+)%%/i', '%$1%', (string) $s ); // Yoast.
		$s = preg_replace( '/#(post_title|site_title|separator_sa|tagline|post_excerpt|taxonomy_title|author_name|current_year|page_number|categories)\b/', '%$1%', $s ); // AIOSEO.
		$map = array(
			'%sitedesc%' => '%tagline%', '%currentyear%' => '%year%', '%primary_category%' => '%category%',
			'%post_title%' => '%title%', '%site_title%' => '%sitename%', '%separator_sa%' => '%sep%',
			'%tagline%' => '%tagline%', '%post_excerpt%' => '%excerpt%', '%term_title%' => '%term%',
			'%sitetitle%' => '%sitename%', '%page_title%' => '%title%', '%category_title%' => '%term%',
			'%taxonomy_title%' => '%term%', '%author_name%' => '%author%', '%current_year%' => '%year%',
			'%page_number%' => '%page%', '%categories%' => '%category%', '%name%' => '%author%',
			'%searchphrase%' => '%search%', '%search_query%' => '%search%', '%pagenumber%' => '%page%',
		);
		return strtr( $s, $map );
	}

	private static function fill( $post_id, $key, $val ) {
		$val = is_string( $val ) ? trim( $val ) : $val;
		if ( '' === $val || null === $val || false === $val ) {
			return false;
		}
		if ( '' !== (string) get_post_meta( $post_id, '_vwseo_' . $key, true ) && 'faqs' !== $key ) {
			return false;
		}
		if ( 'faqs' === $key && get_post_meta( $post_id, '_vwseo_faqs', true ) ) {
			return false;
		}
		update_post_meta( $post_id, '_vwseo_' . $key, $val );
		return true;
	}

	private static function faqs_from_blocks( $content ) {
		if ( false === strpos( $content, 'faq-block' ) || ! function_exists( 'parse_blocks' ) ) {
			return array();
		}
		$faqs  = array();
		$stack = parse_blocks( $content );
		while ( $stack ) {
			$b = array_shift( $stack );
			if ( ! empty( $b['innerBlocks'] ) ) {
				$stack = array_merge( $stack, $b['innerBlocks'] );
			}
			if ( 'rank-math/faq-block' === $b['blockName'] && ! empty( $b['attrs']['questions'] ) ) {
				foreach ( $b['attrs']['questions'] as $q ) {
					if ( ! empty( $q['title'] ) && ( ! isset( $q['visible'] ) || $q['visible'] ) ) {
						$faqs[] = array( 'q' => wp_strip_all_tags( $q['title'] ), 'a' => wp_kses_post( isset( $q['content'] ) ? $q['content'] : '' ) );
					}
				}
			}
			if ( 'yoast/faq-block' === $b['blockName'] && ! empty( $b['attrs']['questions'] ) ) {
				foreach ( $b['attrs']['questions'] as $q ) {
					if ( ! empty( $q['jsonQuestion'] ) ) {
						$faqs[] = array( 'q' => wp_strip_all_tags( $q['jsonQuestion'] ), 'a' => wp_kses_post( isset( $q['jsonAnswer'] ) ? $q['jsonAnswer'] : '' ) );
					}
				}
			}
		}
		return $faqs;
	}

	private static function import_post( $p, $source ) {
		global $wpdb;
		$id = $p->ID;
		$g  = function ( $k ) use ( $id ) {
			return get_post_meta( $id, $k, true );
		};
		$n  = 0;
		switch ( $source ) {
			case 'rankmath':
				$n += self::fill( $id, 'title', self::vars( $g( 'rank_math_title' ) ) );
				$n += self::fill( $id, 'description', self::vars( $g( 'rank_math_description' ) ) );
				$kw = explode( ',', (string) $g( 'rank_math_focus_keyword' ) );
				$n += self::fill( $id, 'focus_kw', implode( ', ', array_map( 'trim', $kw ) ) );
				$n += self::fill( $id, 'canonical', $g( 'rank_math_canonical_url' ) );
				$robots = (array) $g( 'rank_math_robots' );
				$n += self::fill( $id, 'noindex', in_array( 'noindex', $robots, true ) ? '1' : '' );
				$n += self::fill( $id, 'nofollow', in_array( 'nofollow', $robots, true ) ? '1' : '' );
				$n += self::fill( $id, 'og_title', self::vars( $g( 'rank_math_facebook_title' ) ) );
				$n += self::fill( $id, 'og_desc', self::vars( $g( 'rank_math_facebook_description' ) ) );
				$n += self::fill( $id, 'og_image', $g( 'rank_math_facebook_image' ) );
				$n += self::fill( $id, 'breadcrumb', $g( 'rank_math_breadcrumb_title' ) );
				break;
			case 'yoast':
				$n += self::fill( $id, 'title', self::vars( $g( '_yoast_wpseo_title' ) ) );
				$n += self::fill( $id, 'description', self::vars( $g( '_yoast_wpseo_metadesc' ) ) );
				$n += self::fill( $id, 'focus_kw', $g( '_yoast_wpseo_focuskw' ) );
				$n += self::fill( $id, 'canonical', $g( '_yoast_wpseo_canonical' ) );
				$n += self::fill( $id, 'noindex', '1' === (string) $g( '_yoast_wpseo_meta-robots-noindex' ) ? '1' : '' );
				$n += self::fill( $id, 'nofollow', '1' === (string) $g( '_yoast_wpseo_meta-robots-nofollow' ) ? '1' : '' );
				$n += self::fill( $id, 'og_title', self::vars( $g( '_yoast_wpseo_opengraph-title' ) ) );
				$n += self::fill( $id, 'og_desc', self::vars( $g( '_yoast_wpseo_opengraph-description' ) ) );
				$n += self::fill( $id, 'og_image', $g( '_yoast_wpseo_opengraph-image' ) );
				$n += self::fill( $id, 'breadcrumb', $g( '_yoast_wpseo_bctitle' ) );
				break;
			case 'aioseo':
				$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}aioseo_posts WHERE post_id=%d", $id ) );
				if ( $row ) {
					$n += self::fill( $id, 'title', self::vars( $row->title ) );
					$n += self::fill( $id, 'description', self::vars( $row->description ) );
					$n += self::fill( $id, 'canonical', $row->canonical_url );
					$n += self::fill( $id, 'noindex', ! empty( $row->robots_noindex ) ? '1' : '' );
					$n += self::fill( $id, 'nofollow', ! empty( $row->robots_nofollow ) ? '1' : '' );
					$n += self::fill( $id, 'og_title', self::vars( $row->og_title ) );
					$n += self::fill( $id, 'og_desc', self::vars( $row->og_description ) );
					$n += self::fill( $id, 'og_image', isset( $row->og_image_custom_url ) ? $row->og_image_custom_url : '' );
					$kp = json_decode( (string) $row->keyphrases, true );
					if ( isset( $kp['focus']['keyphrase'] ) ) {
						$n += self::fill( $id, 'focus_kw', $kp['focus']['keyphrase'] );
					}
				}
				break;
			case 'seopress':
				$n += self::fill( $id, 'title', self::vars( $g( '_seopress_titles_title' ) ) );
				$n += self::fill( $id, 'description', self::vars( $g( '_seopress_titles_desc' ) ) );
				$n += self::fill( $id, 'focus_kw', $g( '_seopress_analysis_target_kw' ) );
				$n += self::fill( $id, 'canonical', $g( '_seopress_robots_canonical' ) );
				$n += self::fill( $id, 'noindex', 'yes' === $g( '_seopress_robots_index' ) ? '1' : '' );
				$n += self::fill( $id, 'nofollow', 'yes' === $g( '_seopress_robots_follow' ) ? '1' : '' );
				$n += self::fill( $id, 'og_title', $g( '_seopress_social_fb_title' ) );
				$n += self::fill( $id, 'og_desc', $g( '_seopress_social_fb_desc' ) );
				$n += self::fill( $id, 'og_image', $g( '_seopress_social_fb_img' ) );
				break;
			case 'tsf':
				$n += self::fill( $id, 'title', $g( '_genesis_title' ) );
				$n += self::fill( $id, 'description', $g( '_genesis_description' ) );
				$n += self::fill( $id, 'canonical', $g( '_genesis_canonical_uri' ) );
				$n += self::fill( $id, 'noindex', '1' === (string) $g( '_genesis_noindex' ) ? '1' : '' );
				$n += self::fill( $id, 'nofollow', '1' === (string) $g( '_genesis_nofollow' ) ? '1' : '' );
				$n += self::fill( $id, 'og_image', $g( '_social_image_url' ) );
				break;
		}
		$faqs = self::faqs_from_blocks( $p->post_content );
		if ( $faqs ) {
			$n += self::fill( $id, 'faqs', $faqs );
		}
		return $n > 0;
	}

	private static function import_terms( $source ) {
		$count = 0;
		$terms = get_terms( array( 'taxonomy' => get_taxonomies( array( 'public' => true ) ), 'hide_empty' => false ) );
		if ( is_wp_error( $terms ) ) {
			return 0;
		}
		$yoast = 'yoast' === $source ? get_option( 'wpseo_taxonomy_meta', array() ) : array();
		foreach ( $terms as $t ) {
			$title = $desc = $noindex = '';
			if ( 'rankmath' === $source ) {
				$title   = get_term_meta( $t->term_id, 'rank_math_title', true );
				$desc    = get_term_meta( $t->term_id, 'rank_math_description', true );
				$noindex = in_array( 'noindex', (array) get_term_meta( $t->term_id, 'rank_math_robots', true ), true ) ? '1' : '';
			} elseif ( 'yoast' === $source && isset( $yoast[ $t->taxonomy ][ $t->term_id ] ) ) {
				$y       = $yoast[ $t->taxonomy ][ $t->term_id ];
				$title   = isset( $y['wpseo_title'] ) ? $y['wpseo_title'] : '';
				$desc    = isset( $y['wpseo_desc'] ) ? $y['wpseo_desc'] : '';
				$noindex = ( isset( $y['wpseo_noindex'] ) && 'noindex' === $y['wpseo_noindex'] ) ? '1' : '';
			} elseif ( 'seopress' === $source ) {
				$title   = get_term_meta( $t->term_id, '_seopress_titles_title', true );
				$desc    = get_term_meta( $t->term_id, '_seopress_titles_desc', true );
				$noindex = 'yes' === get_term_meta( $t->term_id, '_seopress_robots_index', true ) ? '1' : '';
			}
			foreach ( array( 'title' => self::vars( $title ), 'description' => self::vars( $desc ), 'noindex' => $noindex ) as $k => $v ) {
				if ( '' !== trim( (string) $v ) && '' === (string) get_term_meta( $t->term_id, '_vwseo_' . $k, true ) ) {
					update_term_meta( $t->term_id, '_vwseo_' . $k, $v );
					$count++;
				}
			}
		}
		return $count;
	}

	private static function import_redirects( $source ) {
		global $wpdb;
		$count = 0;
		if ( 'rankmath' === $source ) {
			$t = $wpdb->prefix . 'rank_math_redirections';
			if ( $t !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) ) {
				return 0;
			}
			foreach ( $wpdb->get_results( "SELECT * FROM $t WHERE status='active'" ) as $r ) { // phpcs:ignore
				foreach ( (array) maybe_unserialize( $r->sources ) as $s ) {
					if ( empty( $s['pattern'] ) ) {
						continue;
					}
					$cmp   = isset( $s['comparison'] ) ? $s['comparison'] : 'exact';
					$regex = 0;
					$pat   = $s['pattern'];
					if ( 'regex' === $cmp ) {
						$regex = 1;
					} elseif ( 'start' === $cmp ) {
						$regex = 1;
						$pat   = '^/' . preg_quote( ltrim( $pat, '/' ), '#' );
					} elseif ( 'contains' === $cmp ) {
						$regex = 1;
						$pat   = preg_quote( $pat, '#' );
					} elseif ( 'end' === $cmp ) {
						$regex = 1;
						$pat   = preg_quote( $pat, '#' ) . '$';
					}
					$count += (int) (bool) VWSEO_Redirects::add( $regex ? $pat : '/' . ltrim( $pat, '/' ), $r->url_to, (int) $r->header_code, $regex );
				}
			}
		} elseif ( 'yoast' === $source ) {
			foreach ( array( 'wpseo-premium-redirects-export-plain', 'wpseo-premium-redirects-base' ) as $opt ) {
				$list = get_option( $opt );
				if ( is_array( $list ) ) {
					foreach ( $list as $src => $r ) {
						$origin = isset( $r['origin'] ) ? $r['origin'] : $src;
						$target = isset( $r['url'] ) ? $r['url'] : '';
						$type   = isset( $r['type'] ) ? (int) $r['type'] : 301;
						$regex  = isset( $r['format'] ) && 'regex' === $r['format'];
						$count += (int) (bool) VWSEO_Redirects::add( $origin, $target, $type, $regex );
					}
					break;
				}
			}
		} elseif ( 'aioseo' === $source ) {
			$t = $wpdb->prefix . 'aioseo_redirects';
			if ( $t === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) ) {
				foreach ( $wpdb->get_results( "SELECT * FROM $t WHERE enabled=1" ) as $r ) { // phpcs:ignore
					$count += (int) (bool) VWSEO_Redirects::add( $r->source_url, $r->target_url, (int) $r->type, ! empty( $r->regex ) );
				}
			}
		}
		return $count;
	}

	public static function run() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( 'vwseo_import' );
		$source = isset( $_REQUEST['source'] ) ? sanitize_key( $_REQUEST['source'] ) : '';
		if ( ! array_key_exists( $source, self::sources() ) ) {
			wp_die( 'Unknown source.' );
		}
		$offset = isset( $_REQUEST['offset'] ) ? absint( $_REQUEST['offset'] ) : 0;
		$total  = isset( $_REQUEST['total'] ) ? absint( $_REQUEST['total'] ) : 0;
		@set_time_limit( 120 ); // phpcs:ignore

		$posts = get_posts( array(
			'post_type'        => VWSEO_Metabox::post_types(),
			'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page'   => self::BATCH,
			'offset'           => $offset,
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'suppress_filters' => true,
		) );
		foreach ( $posts as $p ) {
			$total += (int) self::import_post( $p, $source );
		}

		if ( count( $posts ) === self::BATCH ) {
			$next = wp_nonce_url( admin_url( 'admin-post.php?action=vwseo_import&source=' . $source . '&offset=' . ( $offset + self::BATCH ) . '&total=' . $total ), 'vwseo_import' );
			echo '<!doctype html><meta http-equiv="refresh" content="0;url=' . esc_attr( $next ) . '"><p style="font:16px sans-serif;padding:40px">Importing… ' . (int) ( $offset + self::BATCH ) . ' items processed. Please keep this tab open.</p>';
			exit;
		}

		$total += self::import_terms( $source );
		$total += self::import_redirects( $source );
		update_option( 'vwseo_flush_rewrites', 1 );
		wp_safe_redirect( admin_url( 'admin.php?page=vwseo-settings&tab=tools&imported=' . $total ) );
		exit;
	}
}
