<?php
defined( 'ABSPATH' ) || exit;

/**
 * Per-post SEO / AEO / GEO box with live analysis.
 */
class VWSEO_Metabox {

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add' ) );
		add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
	}

	public static function post_types() {
		return array_keys( vwseo_content_post_types() );
	}

	public static function add() {
		foreach ( self::post_types() as $pt ) {
			add_meta_box( 'vwseo_box', 'Mera SEO — SEO · AEO · GEO', array( __CLASS__, 'render' ), $pt, 'normal', 'high' );
		}
	}

	public static function render( $post ) {
		wp_nonce_field( 'vwseo_save', 'vwseo_nonce' );
		$m = function ( $k ) use ( $post ) {
			return (string) vwseo_meta( $post->ID, $k );
		};
		$faqs = vwseo_meta( $post->ID, 'faqs' );
		$faqs = is_array( $faqs ) ? $faqs : array();

		$format = 'page' === $post->post_type ? vwseo_opt( 'title_page' ) : ( 'post' === $post->post_type ? vwseo_opt( 'title_post' ) : vwseo_opt( 'title_page' ) );
		$data   = array(
			'siteName'  => get_bloginfo( 'name' ),
			'tagline'   => get_bloginfo( 'description' ),
			'sep'       => vwseo_opt( 'title_sep' ),
			'format'    => $format,
			'permalink' => get_permalink( $post ),
			'home'      => home_url( '/' ),
			'host'      => wp_parse_url( home_url(), PHP_URL_HOST ),
			'content'   => $post->post_content,
			'modified'  => get_post_modified_time( 'U', true, $post ),
			'hasThumb'  => has_post_thumbnail( $post ),
		);
		echo '<script>window.vwseoPost=' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ) . ';</script>';

		$schema_types = array(
			''              => 'Auto (Blog post for posts, Web page for pages)',
			'Article'       => 'Article',
			'BlogPosting'   => 'Blog post',
			'NewsArticle'   => 'News article',
			'Service'       => 'Service (for service pages)',
			'AboutPage'     => 'About page',
			'ContactPage'   => 'Contact page',
			'CollectionPage'=> 'Collection / portfolio page',
			'none'          => 'No page-specific schema',
		);
		?>
		<div class="vwseo-box">
			<div class="vwseo-scores">
				<div class="vwseo-score" id="vwseo-score-seo"><span>–</span><small>SEO</small></div>
				<div class="vwseo-score" id="vwseo-score-geo"><span>–</span><small>AEO / GEO</small></div>
				<div class="vwseo-serp">
					<div class="vwseo-serp-url" id="vwseo-serp-url"></div>
					<div class="vwseo-serp-title" id="vwseo-serp-title"></div>
					<div class="vwseo-serp-desc" id="vwseo-serp-desc"></div>
				</div>
			</div>

			<nav class="vwseo-tabs">
				<a href="#" data-tab="seo" class="active">SEO</a>
				<a href="#" data-tab="aeo">AEO / GEO</a>
				<a href="#" data-tab="social">Social</a>
				<a href="#" data-tab="advanced">Advanced</a>
			</nav>

			<div class="vwseo-tab" data-tab="seo">
				<p><label><b>Focus keyword</b> <small>(add secondary keywords after commas)</small><br>
				<input type="text" name="vwseo[focus_kw]" id="vwseo-kw" value="<?php echo esc_attr( $m( 'focus_kw' ) ); ?>" class="widefat" placeholder="e.g. best running shoes for beginners"></label></p>
				<p><label><b>SEO title</b> <span class="vwseo-count" data-for="vwseo-title" data-min="35" data-max="60"></span><br>
				<input type="text" name="vwseo[title]" id="vwseo-title" value="<?php echo esc_attr( $m( 'title' ) ); ?>" class="widefat" placeholder="<?php echo esc_attr( $format ); ?>"></label>
				<small>Leave blank to use the default format. Variables like %title% %sep% %sitename% work.</small></p>
				<p><label><b>Meta description</b> <span class="vwseo-count" data-for="vwseo-desc" data-min="120" data-max="160"></span><br>
				<textarea name="vwseo[description]" id="vwseo-desc" rows="3" class="widefat"><?php echo esc_textarea( $m( 'description' ) ); ?></textarea></label></p>
				<div class="vwseo-checklist"><h4>SEO checks</h4><ul id="vwseo-checks-seo"></ul></div>
			</div>

			<div class="vwseo-tab" data-tab="aeo" hidden>
				<p><label><b>Quick answer / key takeaway</b> <span class="vwseo-count" data-for="vwseo-answer" data-min="120" data-max="320"></span><br>
				<textarea name="vwseo[answer]" id="vwseo-answer" rows="3" class="widefat" placeholder="Answer the page's main question in 2–3 sentences. Lead with the answer, include a number or fact."><?php echo esc_textarea( $m( 'answer' ) ); ?></textarea></label>
				<small>Show it on the page with the <code>[vwseo_answer]</code> shortcode (works in Elementor's Shortcode widget). Marked as <em>speakable</em> for voice assistants and fed to llms.txt.</small></p>

				<h4>FAQs <small>— rendered with <code>[vwseo_faq]</code>, output as FAQPage schema</small></h4>
				<div id="vwseo-faqs">
					<?php
					if ( ! $faqs ) {
						$faqs = array( array( 'q' => '', 'a' => '' ) );
					}
					foreach ( $faqs as $f ) {
						self::faq_row( isset( $f['q'] ) ? $f['q'] : '', isset( $f['a'] ) ? $f['a'] : '' );
					}
					?>
				</div>
				<p><button type="button" class="button" id="vwseo-faq-add">+ Add question</button></p>
				<script type="text/template" id="vwseo-faq-tpl"><?php self::faq_row( '', '' ); ?></script>
				<div class="vwseo-checklist"><h4>AEO / GEO checks <small>(how likely AI engines are to quote this page)</small></h4><ul id="vwseo-checks-geo"></ul></div>
			</div>

			<div class="vwseo-tab" data-tab="social" hidden>
				<p><label><b>Social title</b><br><input type="text" name="vwseo[og_title]" value="<?php echo esc_attr( $m( 'og_title' ) ); ?>" class="widefat" placeholder="Defaults to SEO title"></label></p>
				<p><label><b>Social description</b><br><textarea name="vwseo[og_desc]" rows="2" class="widefat" placeholder="Defaults to meta description"><?php echo esc_textarea( $m( 'og_desc' ) ); ?></textarea></label></p>
				<p><label><b>Social image</b> <small>(1200×630; defaults to featured image)</small><br>
				<input type="url" name="vwseo[og_image]" id="vwseo-og-image" value="<?php echo esc_attr( $m( 'og_image' ) ); ?>" class="widefat" style="max-width:80%">
				<button type="button" class="button vwseo-media" data-target="vwseo-og-image">Choose</button></label></p>
			</div>

			<div class="vwseo-tab" data-tab="advanced" hidden>
				<p><label><b>Schema type</b><br><select name="vwseo[schema_type]">
				<?php foreach ( $schema_types as $k => $l ) : ?>
					<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $m( 'schema_type' ), $k ); ?>><?php echo esc_html( $l ); ?></option>
				<?php endforeach; ?>
				</select></label></p>
				<p><label><input type="checkbox" name="vwseo[noindex]" value="1" <?php checked( $m( 'noindex' ), '1' ); ?>> <b>noindex</b> — hide this page from search results (also removed from sitemap &amp; llms.txt)</label></p>
				<p><label><input type="checkbox" name="vwseo[nofollow]" value="1" <?php checked( $m( 'nofollow' ), '1' ); ?>> <b>nofollow</b> — don't pass link value from this page</label></p>
				<p><label><b>Canonical URL</b><br><input type="url" name="vwseo[canonical]" value="<?php echo esc_attr( $m( 'canonical' ) ); ?>" class="widefat" placeholder="<?php echo esc_attr( get_permalink( $post ) ); ?>"></label></p>
				<p><label><b>Breadcrumb title</b><br><input type="text" name="vwseo[breadcrumb]" value="<?php echo esc_attr( $m( 'breadcrumb' ) ); ?>" class="widefat" placeholder="Defaults to page title"></label></p>
				<p><label><b>Custom JSON-LD</b> <small>(optional, valid JSON object — added to the schema graph)</small><br>
				<textarea name="vwseo[schema_custom]" rows="5" class="widefat code"><?php echo esc_textarea( $m( 'schema_custom' ) ); ?></textarea></label></p>
			</div>
			<input type="hidden" name="vwseo[score]" id="vwseo-score-input" value="<?php echo esc_attr( $m( 'score' ) ); ?>">
			<input type="hidden" name="vwseo[geo_score]" id="vwseo-geo-input" value="<?php echo esc_attr( $m( 'geo_score' ) ); ?>">
		</div>
		<?php
	}

	private static function faq_row( $q, $a ) {
		?>
		<div class="vwseo-faq">
			<input type="text" name="vwseo_faq_q[]" value="<?php echo esc_attr( $q ); ?>" class="widefat" placeholder="Question (phrase it how people ask it)">
			<textarea name="vwseo_faq_a[]" rows="2" class="widefat" placeholder="Answer (40–60 words, direct)"><?php echo esc_textarea( $a ); ?></textarea>
			<button type="button" class="button-link vwseo-faq-del">Remove</button>
		</div>
		<?php
	}

	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['vwseo_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['vwseo_nonce'] ), 'vwseo_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$in = isset( $_POST['vwseo'] ) && is_array( $_POST['vwseo'] ) ? wp_unslash( $_POST['vwseo'] ) : array(); // phpcs:ignore

		$text = array( 'focus_kw', 'title', 'og_title', 'breadcrumb' );
		foreach ( $text as $k ) {
			self::put( $post_id, $k, isset( $in[ $k ] ) ? sanitize_text_field( $in[ $k ] ) : '' );
		}
		foreach ( array( 'description', 'og_desc', 'answer' ) as $k ) {
			self::put( $post_id, $k, isset( $in[ $k ] ) ? sanitize_textarea_field( $in[ $k ] ) : '' );
		}
		foreach ( array( 'canonical', 'og_image' ) as $k ) {
			self::put( $post_id, $k, isset( $in[ $k ] ) ? esc_url_raw( $in[ $k ] ) : '' );
		}
		foreach ( array( 'noindex', 'nofollow' ) as $k ) {
			self::put( $post_id, $k, empty( $in[ $k ] ) ? '' : '1' );
		}
		$allowed = array( '', 'Article', 'BlogPosting', 'NewsArticle', 'Service', 'AboutPage', 'ContactPage', 'CollectionPage', 'none' );
		self::put( $post_id, 'schema_type', isset( $in['schema_type'] ) && in_array( $in['schema_type'], $allowed, true ) ? $in['schema_type'] : '' );
		self::put( $post_id, 'score', isset( $in['score'] ) && '' !== $in['score'] ? (string) min( 100, absint( $in['score'] ) ) : '' );
		self::put( $post_id, 'geo_score', isset( $in['geo_score'] ) && '' !== $in['geo_score'] ? (string) min( 100, absint( $in['geo_score'] ) ) : '' );

		$custom = isset( $in['schema_custom'] ) ? trim( $in['schema_custom'] ) : '';
		if ( '' !== $custom && ! is_array( json_decode( $custom, true ) ) ) {
			$custom = ''; // Invalid JSON is discarded.
		}
		if ( '' !== $custom && ! current_user_can( 'unfiltered_html' ) ) {
			$custom = '';
		}
		self::put( $post_id, 'schema_custom', $custom );

		$faqs = array();
		$qs   = isset( $_POST['vwseo_faq_q'] ) ? (array) wp_unslash( $_POST['vwseo_faq_q'] ) : array(); // phpcs:ignore
		$as   = isset( $_POST['vwseo_faq_a'] ) ? (array) wp_unslash( $_POST['vwseo_faq_a'] ) : array(); // phpcs:ignore
		foreach ( $qs as $i => $q ) {
			$q = sanitize_text_field( $q );
			$a = isset( $as[ $i ] ) ? wp_kses_post( $as[ $i ] ) : '';
			if ( '' !== $q && '' !== trim( $a ) ) {
				$faqs[] = array( 'q' => $q, 'a' => $a );
			}
		}
		if ( $faqs ) {
			update_post_meta( $post_id, '_vwseo_faqs', $faqs );
		} else {
			delete_post_meta( $post_id, '_vwseo_faqs' );
		}
		delete_transient( 'vwseo_llms_1' );
		delete_transient( 'vwseo_llms_2' );
	}

	private static function put( $post_id, $key, $val ) {
		if ( '' === $val || null === $val ) {
			delete_post_meta( $post_id, '_vwseo_' . $key );
		} else {
			update_post_meta( $post_id, '_vwseo_' . $key, $val );
		}
	}
}
