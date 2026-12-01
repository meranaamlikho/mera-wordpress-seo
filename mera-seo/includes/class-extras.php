<?php
defined( 'ABSPATH' ) || exit;

/**
 * List-table score columns, image alt automation, misc.
 */
class VWSEO_Extras {

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'columns' ) );
		add_action( 'add_attachment', array( __CLASS__, 'auto_alt' ) );
		add_filter( 'wp_get_attachment_image_attributes', array( __CLASS__, 'alt_fallback' ), 10, 2 );
	}

	public static function columns() {
		foreach ( VWSEO_Metabox::post_types() as $pt ) {
			add_filter( "manage_{$pt}_posts_columns", function ( $cols ) {
				$cols['vwseo'] = 'SEO / GEO';
				return $cols;
			} );
			add_action( "manage_{$pt}_posts_custom_column", array( __CLASS__, 'column' ), 10, 2 );
		}
	}

	private static function dot( $score ) {
		if ( '' === $score ) {
			return '<span class="vwseo-dot na" title="Not analysed yet — open and update the post">–</span>';
		}
		$s = (int) $score;
		$c = $s >= 80 ? 'good' : ( $s >= 50 ? 'ok' : 'bad' );
		return '<span class="vwseo-dot ' . $c . '">' . $s . '</span>';
	}

	public static function column( $col, $post_id ) {
		if ( 'vwseo' !== $col ) {
			return;
		}
		echo self::dot( (string) vwseo_meta( $post_id, 'score' ) ) . ' ' . self::dot( (string) vwseo_meta( $post_id, 'geo_score' ) ); // phpcs:ignore
		$kw = vwseo_meta( $post_id, 'focus_kw' );
		if ( $kw ) {
			echo '<br><small>' . esc_html( $kw ) . '</small>';
		}
		if ( '1' === vwseo_meta( $post_id, 'noindex' ) ) {
			echo '<br><small style="color:#b32d2e">noindex</small>';
		}
	}

	private static function humanize( $name ) {
		$name = preg_replace( '/\.[a-z0-9]{2,5}$/i', '', (string) $name );
		$name = preg_replace( '/[-_]+/', ' ', $name );
		$name = preg_replace( '/\b(img|dsc|image|screenshot|scaled|copy|final|\d{2,}x\d{2,}|\d{6,})\b/i', '', $name );
		return trim( ucfirst( preg_replace( '/\s+/', ' ', $name ) ) );
	}

	public static function auto_alt( $id ) {
		if ( ! vwseo_opt( 'image_alt_auto' ) || ! wp_attachment_is_image( $id ) ) {
			return;
		}
		if ( '' !== (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) {
			return;
		}
		$alt = self::humanize( get_the_title( $id ) );
		if ( mb_strlen( $alt ) > 2 ) {
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
		}
	}

	public static function alt_fallback( $attr, $attachment ) {
		if ( vwseo_opt( 'image_alt_auto' ) && empty( $attr['alt'] ) ) {
			$alt = self::humanize( $attachment->post_title );
			if ( mb_strlen( $alt ) > 2 ) {
				$attr['alt'] = $alt;
			}
		}
		return $attr;
	}
}
