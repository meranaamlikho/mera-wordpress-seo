<?php
defined( 'ABSPATH' ) || exit;

/**
 * Virtual robots.txt with AI-bot control, plus /llms.txt and /llms-full.txt.
 */
class VWSEO_Robots {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'rewrites' ) );
		add_filter( 'query_vars', function ( $v ) {
			$v[] = 'vwseo_llms';
			$v[] = 'vwseo_inkey';
			return $v;
		} );
		add_filter( 'robots_txt', array( __CLASS__, 'robots_txt' ), 99, 2 );
		add_action( 'parse_request', array( __CLASS__, 'serve' ), 1 );
		add_filter( 'redirect_canonical', function ( $redirect, $requested ) {
			return preg_match( '#/(llms(-full)?\.txt|[a-f0-9]{32}\.txt|[a-z0-9_-]*sitemap[a-z0-9_-]*\.xml)$#', (string) $requested ) ? false : $redirect;
		}, 10, 2 );
	}

	public static function rewrites() {
		add_rewrite_rule( '^llms\.txt$', 'index.php?vwseo_llms=1', 'top' );
		add_rewrite_rule( '^llms-full\.txt$', 'index.php?vwseo_llms=2', 'top' );
		add_rewrite_rule( '^([a-f0-9]{32})\.txt$', 'index.php?vwseo_inkey=$matches[1]', 'top' );
	}

	public static function robots_txt( $output, $public ) {
		if ( ! $public || vwseo_conflict() ) {
			return $output;
		}
		$lines   = array();
		$lines[] = 'User-agent: *';
		$lines[] = 'Disallow: /wp-admin/';
		$lines[] = 'Allow: /wp-admin/admin-ajax.php';
		$lines[] = 'Disallow: /?s=';
		$lines[] = 'Disallow: /search/';
		$lines[] = '';
		$blocked = array();
		foreach ( (array) vwseo_opt( 'ai_bots' ) as $bot => $mode ) {
			if ( 'block' === $mode ) {
				$blocked[] = $bot;
			}
		}
		if ( $blocked ) {
			$lines[] = '# AI crawlers blocked in Mera SEO';
			foreach ( $blocked as $bot ) {
				$lines[] = 'User-agent: ' . $bot;
			}
			$lines[] = 'Disallow: /';
			$lines[] = '';
		}
		$extra = trim( (string) vwseo_opt( 'robots_extra' ) );
		if ( $extra ) {
			$lines[] = $extra;
			$lines[] = '';
		}
		if ( vwseo_opt( 'sitemap_enabled' ) ) {
			$lines[] = 'Sitemap: ' . home_url( '/sitemap_index.xml' );
		}
		return implode( "\n", $lines ) . "\n";
	}

	public static function render_status() {
		if ( file_exists( ABSPATH . 'robots.txt' ) ) {
			echo '<div class="notice notice-error inline"><p>A physical <code>robots.txt</code> file exists in your site root, so the rules below are ignored. Delete it (via your host\'s File Manager or FTP) to let Mera SEO manage robots.txt.</p></div>';
		}
		echo '<p class="vwseo-links">Preview: <a target="_blank" href="' . esc_url( home_url( '/robots.txt' ) ) . '">/robots.txt</a></p>';
	}

	public static function serve( $wp ) {
		if ( ! empty( $wp->query_vars['vwseo_inkey'] ) ) {
			$key = (string) vwseo_opt( 'indexnow_key' );
			if ( $key && hash_equals( $key, (string) $wp->query_vars['vwseo_inkey'] ) && vwseo_opt( 'indexnow_enabled' ) ) {
				status_header( 200 );
				header( 'Content-Type: text/plain; charset=UTF-8' );
				echo esc_html( $key );
				exit;
			}
			$wp->query_vars = array( 'error' => '404' );
			return;
		}
		if ( empty( $wp->query_vars['vwseo_llms'] ) ) {
			return;
		}
		if ( ! vwseo_opt( 'llms_enabled' ) || ! get_option( 'blog_public' ) ) {
			$wp->query_vars = array( 'error' => '404' );
			return;
		}
		$full = 2 === (int) $wp->query_vars['vwseo_llms'];
		$key  = 'vwseo_llms_' . ( $full ? 2 : 1 );
		$txt  = get_transient( $key );
		if ( false === $txt ) {
			$txt = self::build_llms( $full );
			set_transient( $key, $txt, DAY_IN_SECONDS );
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex', true );
		echo $txt; // phpcs:ignore WordPress.Security.EscapeOutput -- plain text.
		exit;
	}

	private static function clean( $html ) {
		$html = preg_replace( '#<(script|style)[^>]*>.*?</\1>#is', '', (string) $html );
		$html = preg_replace( '#</(p|h[1-6]|li|div|br|tr)>#i', "\n", $html );
		$txt  = wp_strip_all_tags( strip_shortcodes( $html ) );
		$txt  = html_entity_decode( $txt, ENT_QUOTES, 'UTF-8' );
		$txt  = preg_replace( "/[ \t]+/", ' ', $txt );
		return trim( preg_replace( "/\n\s*\n+/", "\n\n", $txt ) );
	}

	public static function build_llms( $full = false ) {
		$name    = vwseo_opt( 'org_name' ) ? vwseo_opt( 'org_name' ) : get_bloginfo( 'name' );
		$summary = vwseo_opt( 'llms_summary' ) ? vwseo_opt( 'llms_summary' ) : ( vwseo_opt( 'org_description' ) ? vwseo_opt( 'org_description' ) : get_bloginfo( 'description' ) );
		$out     = '# ' . $name . "\n\n";
		if ( $summary ) {
			$out .= '> ' . preg_replace( '/\s+/', ' ', $summary ) . "\n\n";
		}
		if ( vwseo_opt( 'llms_details' ) ) {
			$out .= trim( vwseo_opt( 'llms_details' ) ) . "\n\n";
		}
		$facts = array();
		if ( vwseo_opt( 'org_founded' ) ) {
			$facts[] = '- Founded: ' . vwseo_opt( 'org_founded' );
		}
		if ( vwseo_opt( 'org_city' ) ) {
			$facts[] = '- Location: ' . implode( ', ', array_filter( array( vwseo_opt( 'org_city' ), vwseo_opt( 'org_region' ), vwseo_opt( 'org_country' ) ) ) );
		}
		if ( vwseo_opt( 'org_area_served' ) ) {
			$facts[] = '- Serves: ' . vwseo_opt( 'org_area_served' );
		}
		if ( vwseo_opt( 'org_phone' ) ) {
			$facts[] = '- Phone: ' . vwseo_opt( 'org_phone' );
		}
		if ( vwseo_opt( 'org_email' ) ) {
			$facts[] = '- Email: ' . vwseo_opt( 'org_email' );
		}
		$facts[] = '- Website: ' . home_url( '/' );
		$out    .= "## Key facts\n\n" . implode( "\n", $facts ) . "\n\n";

		$limit = max( 1, (int) vwseo_opt( 'llms_limit' ) );
		foreach ( (array) vwseo_opt( 'llms_post_types' ) as $pt ) {
			$types = vwseo_content_post_types();
			$obj   = isset( $types[ $pt ] ) ? $types[ $pt ] : null;
			if ( ! $obj ) {
				continue;
			}
			$q = new WP_Query( array(
				'post_type'      => $pt,
				'post_status'    => 'publish',
				'has_password'   => false,
				'posts_per_page' => $limit,
				'orderby'        => 'page' === $pt ? array( 'menu_order' => 'ASC', 'title' => 'ASC' ) : 'date',
				'order'          => 'page' === $pt ? 'ASC' : 'DESC',
				'no_found_rows'  => true,
				'meta_query'     => array(
					'relation' => 'OR',
					array( 'key' => '_vwseo_noindex', 'compare' => 'NOT EXISTS' ),
					array( 'key' => '_vwseo_noindex', 'value' => '1', 'compare' => '!=' ),
				),
			) );
			if ( ! $q->posts ) {
				continue;
			}
			$out .= '## ' . $obj->labels->name . "\n\n";
			foreach ( $q->posts as $p ) {
				$title = wp_strip_all_tags( get_the_title( $p ) );
				$url   = get_permalink( $p );
				$desc  = vwseo_meta( $p->ID, 'answer' ) ? vwseo_meta( $p->ID, 'answer' ) : vwseo_meta( $p->ID, 'description' );
				$desc  = $desc ? $desc : vwseo_trim_text( $p->post_excerpt ? $p->post_excerpt : $p->post_content, 160 );
				if ( ! $full ) {
					$out .= '- [' . $title . '](' . $url . ')' . ( $desc ? ': ' . preg_replace( '/\s+/', ' ', $desc ) : '' ) . "\n";
					continue;
				}
				$out .= '### ' . $title . "\n\nURL: " . $url . "\nUpdated: " . get_post_modified_time( 'Y-m-d', true, $p ) . "\n\n";
				if ( vwseo_meta( $p->ID, 'answer' ) ) {
					$out .= '**Summary:** ' . vwseo_meta( $p->ID, 'answer' ) . "\n\n";
				}
				$out .= mb_substr( self::clean( $p->post_content ), 0, 15000 ) . "\n\n";
				$faqs = vwseo_meta( $p->ID, 'faqs' );
				if ( is_array( $faqs ) && $faqs ) {
					$out .= "**FAQs**\n\n";
					foreach ( $faqs as $f ) {
						$out .= '- Q: ' . $f['q'] . "\n  A: " . self::clean( $f['a'] ) . "\n";
					}
					$out .= "\n";
				}
				$out .= "---\n\n";
			}
			$out .= "\n";
		}
		if ( ! $full ) {
			$out .= "## Optional\n\n- [Full content for AI](" . home_url( '/llms-full.txt' ) . ")\n- [XML sitemap](" . home_url( '/sitemap_index.xml' ) . ")\n";
		}
		return apply_filters( 'vwseo_llms_txt', $out, $full );
	}
}
