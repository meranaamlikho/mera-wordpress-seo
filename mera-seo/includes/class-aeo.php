<?php
defined( 'ABSPATH' ) || exit;

/**
 * Answer-engine blocks: [vwseo_answer] and [vwseo_faq], optional auto-insert.
 */
class VWSEO_AEO {

	private static $css_done = false;

	public static function init() {
		add_shortcode( 'vwseo_answer', array( __CLASS__, 'answer' ) );
		add_shortcode( 'vwseo_faq', array( __CLASS__, 'faq' ) );
		add_filter( 'the_content', array( __CLASS__, 'auto_insert' ), 20 );
	}

	private static function post_id( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts );
		return $atts['id'] ? absint( $atts['id'] ) : get_the_ID();
	}

	private static function css() {
		if ( self::$css_done ) {
			return '';
		}
		self::$css_done = true;
		return '<style id="vwseo-aeo-css">.vwseo-answer{border-left:4px solid currentColor;padding:14px 18px;margin:0 0 1.5em;background:rgba(127,127,127,.08);border-radius:4px}.vwseo-answer-label{display:block;font-size:.75em;font-weight:700;letter-spacing:.08em;text-transform:uppercase;opacity:.7;margin-bottom:4px}.vwseo-faq{margin:1.5em 0}.vwseo-faq details{border-bottom:1px solid rgba(127,127,127,.25);padding:12px 0}.vwseo-faq summary{cursor:pointer;font-weight:600;list-style:none}.vwseo-faq summary::-webkit-details-marker{display:none}.vwseo-faq summary:after{content:"+";float:right}.vwseo-faq details[open] summary:after{content:"−"}.vwseo-faq-a{margin-top:8px}</style>';
	}

	public static function answer( $atts = array() ) {
		$id  = self::post_id( $atts );
		$ans = $id ? vwseo_meta( $id, 'answer' ) : '';
		if ( ! $ans ) {
			return '';
		}
		$label = isset( $atts['label'] ) ? $atts['label'] : 'Quick answer';
		return self::css() . '<div class="vwseo-answer"><span class="vwseo-answer-label">' . esc_html( $label ) . '</span>' . wpautop( esc_html( $ans ) ) . '</div>';
	}

	public static function faq( $atts = array() ) {
		$id   = self::post_id( $atts );
		$faqs = $id ? vwseo_meta( $id, 'faqs' ) : array();
		if ( ! is_array( $faqs ) || ! $faqs ) {
			return '';
		}
		$title = isset( $atts['title'] ) ? $atts['title'] : 'Frequently asked questions';
		$tag   = isset( $atts['heading'] ) && in_array( $atts['heading'], array( 'h2', 'h3', 'h4' ), true ) ? $atts['heading'] : 'h2';
		$out   = self::css() . '<section class="vwseo-faq">';
		if ( $title ) {
			$out .= '<' . $tag . '>' . esc_html( $title ) . '</' . $tag . '>';
		}
		foreach ( $faqs as $i => $f ) {
			$out .= '<details' . ( 0 === $i ? ' open' : '' ) . '><summary>' . esc_html( $f['q'] ) . '</summary><div class="vwseo-faq-a">' . wpautop( wp_kses_post( $f['a'] ) ) . '</div></details>';
		}
		return $out . '</section>';
	}

	public static function auto_insert( $content ) {
		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		if ( vwseo_opt( 'aeo_auto_answer' ) && false === strpos( $content, 'vwseo-answer' ) ) {
			$content = self::answer() . $content;
		}
		if ( vwseo_opt( 'aeo_auto_faq' ) && false === strpos( $content, 'vwseo-faq' ) ) {
			$content .= self::faq();
		}
		return $content;
	}
}
