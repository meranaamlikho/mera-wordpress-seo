<?php
/**
 * Plugin Name:       Mera SEO — SEO, AEO & GEO Suite
 * Plugin URI:        https://vigyapanwaale.com
 * Description:       All-in-one SEO, Answer Engine Optimization and Generative Engine Optimization: meta tags, schema graph, XML sitemaps, robots.txt & AI-bot control, llms.txt, FAQ/answer blocks, redirects, 404 monitor, IndexNow, breadcrumbs and Rank Math / Yoast import. No subscriptions.
 * Version:           1.0.2
 * Author:            Vigyapan Waale
 * Author URI:        https://vigyapanwaale.com
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       vwseo
 */

defined( 'ABSPATH' ) || exit;

define( 'VWSEO_VERSION', '1.0.2' );
define( 'VWSEO_DB_VERSION', '1' );
define( 'VWSEO_FILE', __FILE__ );
define( 'VWSEO_DIR', plugin_dir_path( __FILE__ ) );
define( 'VWSEO_URL', plugin_dir_url( __FILE__ ) );

/* ------------------------------------------------------------------ */
/* Helpers                                                             */
/* ------------------------------------------------------------------ */

/** Default settings. */
function vwseo_defaults() {
	return array(
		// General / titles.
		'title_sep'            => '–',
		'title_post'           => '%title% %sep% %sitename%',
		'title_page'           => '%title% %sep% %sitename%',
		'title_home'           => '%sitename% %sep% %tagline%',
		'title_archive'        => '%term% %sep% %sitename%',
		'title_author'         => '%author% %sep% %sitename%',
		'title_search'         => 'Search: %search% %sep% %sitename%',
		'title_404'            => 'Page not found %sep% %sitename%',
		'home_description'     => '',
		'noindex_author'       => 1,
		'noindex_date'         => 1,
		'noindex_tag'          => 0,
		'noindex_paged'        => 0,
		'redirect_attachments' => 1,
		// Entity / schema.
		'org_type'             => 'Organization',
		'org_name'             => '',
		'org_logo'             => '',
		'org_description'      => '',
		'org_phone'            => '',
		'org_email'            => '',
		'org_street'           => '',
		'org_city'             => '',
		'org_region'           => '',
		'org_postal'           => '',
		'org_country'          => '',
		'org_area_served'      => '',
		'org_founded'          => '',
		'org_sameas'           => '',
		// Social.
		'default_og_image'     => '',
		'twitter_site'         => '',
		'facebook_app_id'      => '',
		// Verification.
		'verify_google'        => '',
		'verify_bing'          => '',
		'verify_yandex'        => '',
		'verify_pinterest'     => '',
		// Sitemaps.
		'sitemap_enabled'      => 1,
		'sitemap_post_types'   => array( 'post', 'page' ),
		'sitemap_taxonomies'   => array( 'category' ),
		'sitemap_images'       => 1,
		'sitemap_authors'      => 0,
		// Robots & AI.
		'ai_bots'              => array(),
		'robots_extra'         => '',
		// llms.txt.
		'llms_enabled'         => 1,
		'llms_summary'         => '',
		'llms_details'         => '',
		'llms_post_types'      => array( 'page', 'post' ),
		'llms_limit'           => 50,
		// Tools.
		'indexnow_enabled'     => 1,
		'indexnow_key'         => '',
		'log_404'              => 1,
		'auto_redirect_slug'   => 1,
		'image_alt_auto'       => 1,
		'aeo_auto_answer'      => 0,
		'aeo_auto_faq'         => 0,
		'breadcrumb_home'      => 'Home',
		'breadcrumb_sep'       => '›',
	);
}

/** Read a setting. */
function vwseo_opt( $key, $fallback = null ) {
	if ( ! isset( $GLOBALS['vwseo_opts'] ) || null === $GLOBALS['vwseo_opts'] ) {
		$saved               = get_option( 'vwseo_settings', array() );
		$GLOBALS['vwseo_opts'] = wp_parse_args( is_array( $saved ) ? $saved : array(), vwseo_defaults() );
	}
	return array_key_exists( $key, $GLOBALS['vwseo_opts'] ) ? $GLOBALS['vwseo_opts'][ $key ] : $fallback;
}
add_action( 'update_option_vwseo_settings', function () { $GLOBALS['vwseo_opts'] = null; } );
add_action( 'add_option_vwseo_settings', function () { $GLOBALS['vwseo_opts'] = null; } );

/** Read post SEO meta. */
function vwseo_meta( $post_id, $key ) {
	return get_post_meta( $post_id, '_vwseo_' . $key, true );
}

/** Read term SEO meta. */
function vwseo_term_meta( $term_id, $key ) {
	return get_term_meta( $term_id, '_vwseo_' . $key, true );
}

/** Known AI / answer-engine crawlers. */
function vwseo_ai_bots() {
	return array(
		'GPTBot'             => 'OpenAI — model training',
		'OAI-SearchBot'      => 'OpenAI — ChatGPT Search results',
		'ChatGPT-User'       => 'OpenAI — live browsing for users',
		'ClaudeBot'          => 'Anthropic — model training',
		'Claude-SearchBot'   => 'Anthropic — Claude search results',
		'Claude-User'        => 'Anthropic — live fetching for users',
		'PerplexityBot'      => 'Perplexity — search index',
		'Perplexity-User'    => 'Perplexity — live fetching for users',
		'Google-Extended'    => 'Google — Gemini training (does NOT affect Google Search)',
		'Applebot-Extended'  => 'Apple — Apple Intelligence training',
		'Meta-ExternalAgent' => 'Meta — AI training',
		'Bytespider'         => 'ByteDance — AI training',
		'CCBot'              => 'Common Crawl — open dataset used by many AI labs',
		'Amazonbot'          => 'Amazon — Alexa / AI answers',
		'DuckAssistBot'      => 'DuckDuckGo — AI answers',
		'cohere-ai'          => 'Cohere — AI training',
	);
}

/** Public post types that are real content (skips page-builder templates like Elementor's library). */
function vwseo_content_post_types() {
	$skip = array( 'attachment', 'elementor_library', 'e-floating-buttons', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation', 'fl-builder-template', 'et_pb_layout', 'bricks_template', 'ct_template', 'oxy_user_library', 'brizy_template', 'tbuilder_layout', 'kadence_element', 'astra-advanced-hook', 'jet-theme-core', 'jet-engine', 'ae_global_templates' );
	$out  = array();
	foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) {
		if ( in_array( $pt->name, $skip, true ) || ( $pt->exclude_from_search && ! in_array( $pt->name, array( 'post', 'page' ), true ) ) ) {
			continue;
		}
		$out[ $pt->name ] = $pt;
	}
	return apply_filters( 'vwseo_content_post_types', $out );
}

/** Is another SEO plugin printing head tags? */
function vwseo_conflict() {
	if ( defined( 'WPSEO_VERSION' ) ) {
		return 'Yoast SEO';
	}
	if ( defined( 'RANK_MATH_VERSION' ) ) {
		return 'Rank Math';
	}
	if ( defined( 'AIOSEO_VERSION' ) ) {
		return 'All in One SEO';
	}
	if ( defined( 'SEOPRESS_VERSION' ) ) {
		return 'SEOPress';
	}
	if ( defined( 'THE_SEO_FRAMEWORK_VERSION' ) ) {
		return 'The SEO Framework';
	}
	if ( defined( 'SLIM_SEO_VER' ) ) {
		return 'Slim SEO';
	}
	if ( defined( 'SQ_VERSION' ) ) {
		return 'Squirrly SEO';
	}
	return (string) apply_filters( 'vwseo_conflict', '' );
}

/** Plain-text trim for descriptions. */
function vwseo_trim_text( $text, $len = 155 ) {
	$text = preg_replace( '#<[^>]*>#', ' ', strip_shortcodes( (string) $text ) ); // Keep word boundaries between blocks.
	$text = wp_strip_all_tags( $text, true );
	$text = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) ) );
	if ( mb_strlen( $text ) <= $len ) {
		return $text;
	}
	$cut = mb_substr( $text, 0, $len );
	$sp  = mb_strrpos( $cut, ' ' );
	return rtrim( $sp ? mb_substr( $cut, 0, $sp ) : $cut, " ,.;:-–" ) . '…';
}

/** Unicode-safe word count (works for Hindi, Arabic, etc.). */
function vwseo_word_count( $html ) {
	$text = trim( wp_strip_all_tags( preg_replace( '#<[^>]*>#', ' ', strip_shortcodes( (string) $html ) ) ) );
	return '' === $text ? 0 : count( preg_split( '/\s+/u', $text ) );
}

/* ------------------------------------------------------------------ */
/* Load modules                                                        */
/* ------------------------------------------------------------------ */

$vwseo_modules = array(
	'class-settings', 'class-metabox', 'class-terms', 'class-head', 'class-schema',
	'class-sitemap', 'class-robots', 'class-redirects', 'class-breadcrumbs',
	'class-aeo', 'class-importer', 'class-indexnow', 'class-extras',
);
foreach ( $vwseo_modules as $vwseo_m ) {
	require_once VWSEO_DIR . 'includes/' . $vwseo_m . '.php';
}

add_action( 'plugins_loaded', function () {
	VWSEO_Settings::init();
	VWSEO_Metabox::init();
	VWSEO_Terms::init();
	VWSEO_Head::init();
	VWSEO_Schema::init();
	VWSEO_Sitemap::init();
	VWSEO_Robots::init();
	VWSEO_Redirects::init();
	VWSEO_Breadcrumbs::init();
	VWSEO_AEO::init();
	VWSEO_Importer::init();
	VWSEO_IndexNow::init();
	VWSEO_Extras::init();

	if ( get_option( 'vwseo_db_version' ) !== VWSEO_DB_VERSION ) {
		VWSEO_Redirects::install_tables();
	}
} );

/* ------------------------------------------------------------------ */
/* Activation                                                          */
/* ------------------------------------------------------------------ */

register_activation_hook( __FILE__, function () {
	VWSEO_Redirects::install_tables();
	$opts = get_option( 'vwseo_settings', array() );
	if ( ! is_array( $opts ) ) {
		$opts = array();
	}
	if ( empty( $opts['indexnow_key'] ) ) {
		$opts['indexnow_key'] = md5( wp_generate_password( 32, false ) . home_url() );
	}
	if ( empty( $opts['org_name'] ) ) {
		$opts['org_name'] = get_bloginfo( 'name' );
	}
	update_option( 'vwseo_settings', $opts );
	VWSEO_Sitemap::rewrites();
	VWSEO_Robots::rewrites();
	flush_rewrite_rules();
} );

register_deactivation_hook( __FILE__, function () {
	flush_rewrite_rules();
} );
