<?php
defined( 'ABSPATH' ) || exit;

/**
 * IndexNow: tells Bing (which also feeds ChatGPT search and Copilot), Yandex,
 * Seznam, Naver and Yep about new / changed / removed URLs instantly.
 */
class VWSEO_IndexNow {

	private static $queue = array();

	public static function init() {
		add_action( 'transition_post_status', array( __CLASS__, 'queue' ), 10, 3 );
		add_action( 'shutdown', array( __CLASS__, 'flush' ) );
	}

	public static function queue( $new, $old, $post ) {
		if ( ! vwseo_opt( 'indexnow_enabled' ) || ! get_option( 'blog_public' ) ) {
			return;
		}
		if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) || ! is_post_type_viewable( $post->post_type ) ) {
			return;
		}
		if ( 'publish' !== $new && 'publish' !== $old ) {
			return;
		}
		if ( 'publish' === $new && '1' === vwseo_meta( $post->ID, 'noindex' ) ) {
			return;
		}
		$url = get_permalink( $post );
		if ( $url && false === strpos( $url, '__trashed' ) ) {
			self::$queue[ $url ] = true;
		}
	}

	public static function flush() {
		if ( ! self::$queue ) {
			return;
		}
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( ! $host || in_array( $host, array( 'localhost', '127.0.0.1' ), true ) || preg_match( '/\.(local|test|localhost)$/', $host ) ) {
			return;
		}
		$key = (string) vwseo_opt( 'indexnow_key' );
		if ( ! $key ) {
			$opts                 = get_option( 'vwseo_settings', array() );
			$opts['indexnow_key'] = md5( wp_generate_password( 32, false ) . home_url() );
			update_option( 'vwseo_settings', $opts );
			$key = $opts['indexnow_key'];
		}
		wp_remote_post( 'https://api.indexnow.org/indexnow', array(
			'blocking' => false,
			'timeout'  => 3,
			'headers'  => array( 'Content-Type' => 'application/json; charset=utf-8' ),
			'body'     => wp_json_encode( array(
				'host'        => $host,
				'key'         => $key,
				'keyLocation' => home_url( '/' . $key . '.txt' ),
				'urlList'     => array_keys( self::$queue ),
			) ),
		) );
		self::$queue = array();
	}
}
