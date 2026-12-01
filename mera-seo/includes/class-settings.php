<?php
defined( 'ABSPATH' ) || exit;

/**
 * Admin menu, settings tabs and dashboard.
 */
class VWSEO_Settings {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( VWSEO_FILE ), function ( $links ) {
			array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=vwseo' ) ) . '">Settings</a>' );
			return $links;
		} );
	}

	public static function tabs() {
		return array(
			'titles'   => 'Titles & Meta',
			'entity'   => 'Business / Schema',
			'social'   => 'Social & Verification',
			'sitemaps' => 'Sitemaps',
			'robots'   => 'Robots & AI Bots',
			'llms'     => 'llms.txt (GEO)',
			'tools'    => 'Tools & Import',
		);
	}

	/** Field schema: key => [tab, type, label, extra]. */
	public static function fields() {
		$pts = array();
		foreach ( vwseo_content_post_types() as $pt ) {
			$pts[ $pt->name ] = $pt->labels->name;
		}
		$taxes = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tx ) {
			if ( 'post_format' !== $tx->name ) {
				$taxes[ $tx->name ] = $tx->labels->name;
			}
		}
		$vars = 'Variables: %title% %sitename% %tagline% %sep% %term% %author% %search% %page% %year% %category% %excerpt%';

		return array(
			// Titles.
			'title_sep'            => array( 'titles', 'select', 'Title separator', array( 'options' => array( '–' => '–', '-' => '-', '|' => '|', '•' => '•', '·' => '·', '»' => '»', '/' => '/' ) ) ),
			'title_home'           => array( 'titles', 'text', 'Homepage title', array( 'desc' => $vars ) ),
			'home_description'     => array( 'titles', 'textarea', 'Homepage meta description', array( 'desc' => 'Used when the homepage shows latest posts. A static front page uses its own SEO box.' ) ),
			'title_post'           => array( 'titles', 'text', 'Post title format' ),
			'title_page'           => array( 'titles', 'text', 'Page / custom post title format' ),
			'title_archive'        => array( 'titles', 'text', 'Category / tag / archive title format' ),
			'title_author'         => array( 'titles', 'text', 'Author archive title format' ),
			'title_search'         => array( 'titles', 'text', 'Search results title format' ),
			'title_404'            => array( 'titles', 'text', '404 title format' ),
			'noindex_author'       => array( 'titles', 'checkbox', 'Noindex author archives', array( 'desc' => 'Recommended for single-author or business sites (avoids thin duplicate pages).' ) ),
			'noindex_date'         => array( 'titles', 'checkbox', 'Noindex date archives' ),
			'noindex_tag'          => array( 'titles', 'checkbox', 'Noindex tag archives' ),
			'noindex_paged'        => array( 'titles', 'checkbox', 'Noindex page 2+ of archives' ),
			'redirect_attachments' => array( 'titles', 'checkbox', 'Redirect attachment pages to the parent post / file', array( 'desc' => 'Stops thousands of thin "image pages" being indexed.' ) ),

			// Entity.
			'org_type'             => array( 'entity', 'select', 'This website represents', array( 'options' => array( 'Organization' => 'Organization / Company', 'LocalBusiness' => 'Local Business', 'ProfessionalService' => 'Professional Service (agency, studio)', 'Person' => 'Person' ) ) ),
			'org_name'             => array( 'entity', 'text', 'Name' ),
			'org_description'      => array( 'entity', 'textarea', 'One-paragraph description', array( 'desc' => 'AI engines quote this. Say plainly who you are, what you do, where, and since when.' ) ),
			'org_logo'             => array( 'entity', 'url', 'Logo URL', array( 'media' => 1 ) ),
			'org_founded'          => array( 'entity', 'text', 'Founding year' ),
			'org_phone'            => array( 'entity', 'text', 'Phone (with country code)' ),
			'org_email'            => array( 'entity', 'text', 'Email' ),
			'org_street'           => array( 'entity', 'text', 'Street address' ),
			'org_city'             => array( 'entity', 'text', 'City' ),
			'org_region'           => array( 'entity', 'text', 'State / region' ),
			'org_postal'           => array( 'entity', 'text', 'Postal code' ),
			'org_country'          => array( 'entity', 'text', 'Country code (e.g. IN)' ),
			'org_area_served'      => array( 'entity', 'text', 'Areas served (comma separated)', array( 'desc' => 'e.g. London, Manchester, Birmingham' ) ),
			'org_sameas'           => array( 'entity', 'textarea', 'Official profiles (one URL per line)', array( 'desc' => 'Instagram, YouTube, LinkedIn, Facebook, X, Wikipedia, Google Business Profile… This is how Google and AI engines connect your brand entity.' ) ),

			// Social.
			'default_og_image'     => array( 'social', 'url', 'Default share image (1200×630)', array( 'media' => 1 ) ),
			'twitter_site'         => array( 'social', 'text', 'X / Twitter username', array( 'desc' => 'Without @' ) ),
			'facebook_app_id'      => array( 'social', 'text', 'Facebook App ID (optional)' ),
			'verify_google'        => array( 'social', 'text', 'Google Search Console verification code', array( 'desc' => 'Only the content="…" value.' ) ),
			'verify_bing'          => array( 'social', 'text', 'Bing Webmaster verification code' ),
			'verify_yandex'        => array( 'social', 'text', 'Yandex verification code' ),
			'verify_pinterest'     => array( 'social', 'text', 'Pinterest verification code' ),

			// Sitemaps.
			'sitemap_enabled'      => array( 'sitemaps', 'checkbox', 'Enable XML sitemaps', array( 'desc' => 'Replaces the WordPress core sitemap. Index: <code>' . esc_html( home_url( '/sitemap_index.xml' ) ) . '</code>' ) ),
			'sitemap_post_types'   => array( 'sitemaps', 'multicheck', 'Include post types', array( 'options' => $pts ) ),
			'sitemap_taxonomies'   => array( 'sitemaps', 'multicheck', 'Include taxonomies', array( 'options' => $taxes ) ),
			'sitemap_images'       => array( 'sitemaps', 'checkbox', 'Include images (image sitemap)' ),
			'sitemap_authors'      => array( 'sitemaps', 'checkbox', 'Include author archives' ),

			// Robots.
			'ai_bots'              => array( 'robots', 'aibots', 'AI crawlers' ),
			'robots_extra'         => array( 'robots', 'textarea', 'Extra robots.txt rules', array( 'desc' => 'Appended as-is. Your sitemap line is added automatically.', 'rows' => 6 ) ),

			// llms.txt.
			'llms_enabled'         => array( 'llms', 'checkbox', 'Serve /llms.txt and /llms-full.txt', array( 'desc' => 'A Markdown map of your best content for AI assistants (llmstxt.org standard).' ) ),
			'llms_summary'         => array( 'llms', 'textarea', 'One-line summary (blockquote)', array( 'desc' => 'Falls back to the business description.' ) ),
			'llms_details'         => array( 'llms', 'textarea', 'Extra context for AI', array( 'desc' => 'Services, pricing approach, cities, notable clients, how to contact — Markdown allowed.', 'rows' => 6 ) ),
			'llms_post_types'      => array( 'llms', 'multicheck', 'Content to list', array( 'options' => $pts ) ),
			'llms_limit'           => array( 'llms', 'number', 'Max items per type' ),

			// Tools.
			'indexnow_enabled'     => array( 'tools', 'checkbox', 'IndexNow: instantly notify Bing, Yandex, Seznam, Naver on publish/update' ),
			'auto_redirect_slug'   => array( 'tools', 'checkbox', 'Auto-create 301 redirect when a published URL changes' ),
			'log_404'              => array( 'tools', 'checkbox', 'Log 404 errors' ),
			'aeo_auto_answer'      => array( 'tools', 'checkbox', 'Auto-show the Quick answer at the top of posts/pages', array( 'desc' => 'Or place <code>[vwseo_answer]</code> anywhere yourself (Gutenberg, Elementor, Divi, any builder).' ) ),
			'aeo_auto_faq'         => array( 'tools', 'checkbox', 'Auto-show FAQs at the end of posts/pages', array( 'desc' => 'Or place <code>[vwseo_faq]</code> yourself.' ) ),
			'image_alt_auto'       => array( 'tools', 'checkbox','Auto-fill missing image alt text from the image title' ),
			'breadcrumb_home'      => array( 'tools', 'text', 'Breadcrumb home label' ),
			'breadcrumb_sep'       => array( 'tools', 'text', 'Breadcrumb separator' ),
		);
	}

	public static function menu() {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><circle cx="10" cy="10" r="9" fill="none" stroke="#a7aaad" stroke-width="2"/><path d="M5.5 6.5l2.6 7h.9l1.5-4.4 1.5 4.4h.9l2.6-7" fill="none" stroke="#a7aaad" stroke-width="1.6"/></svg>' );
		add_menu_page( 'Mera SEO', 'Mera SEO', 'manage_options', 'vwseo', array( __CLASS__, 'page_dashboard' ), $icon, 80 );
		add_submenu_page( 'vwseo', 'Dashboard', 'Dashboard', 'manage_options', 'vwseo', array( __CLASS__, 'page_dashboard' ) );
		add_submenu_page( 'vwseo', 'Settings', 'Settings', 'manage_options', 'vwseo-settings', array( __CLASS__, 'page_settings' ) );
	}

	public static function register() {
		register_setting( 'vwseo', 'vwseo_settings', array( 'sanitize_callback' => array( __CLASS__, 'sanitize' ) ) );
	}

	/** Merge only the submitted tab into stored options. */
	public static function sanitize( $input ) {
		$stored = get_option( 'vwseo_settings', array() );
		$stored = is_array( $stored ) ? $stored : array();
		if ( ! is_array( $input ) ) {
			return $stored;
		}
		$tab = isset( $input['_tab'] ) ? sanitize_key( $input['_tab'] ) : '';
		foreach ( self::fields() as $key => $f ) {
			if ( $f[0] !== $tab ) {
				continue;
			}
			$type = $f[1];
			$raw  = isset( $input[ $key ] ) ? $input[ $key ] : null;
			switch ( $type ) {
				case 'checkbox':
					$stored[ $key ] = $raw ? 1 : 0;
					break;
				case 'multicheck':
					$stored[ $key ] = is_array( $raw ) ? array_values( array_map( 'sanitize_key', $raw ) ) : array();
					break;
				case 'aibots':
					$clean = array();
					if ( is_array( $raw ) ) {
						foreach ( vwseo_ai_bots() as $bot => $label ) {
							$clean[ $bot ] = ( isset( $raw[ $bot ] ) && 'block' === $raw[ $bot ] ) ? 'block' : 'allow';
						}
					}
					$stored[ $key ] = $clean;
					break;
				case 'url':
					$stored[ $key ] = esc_url_raw( (string) $raw );
					break;
				case 'number':
					$stored[ $key ] = max( 1, min( 1000, absint( $raw ) ) );
					break;
				case 'textarea':
					$stored[ $key ] = sanitize_textarea_field( wp_unslash( (string) $raw ) );
					break;
				case 'select':
					$opts           = array_keys( $f[3]['options'] );
					$stored[ $key ] = in_array( (string) $raw, array_map( 'strval', $opts ), true ) ? (string) $raw : $opts[0];
					break;
				default:
					$stored[ $key ] = sanitize_text_field( wp_unslash( (string) $raw ) );
			}
		}
		if ( 'sitemaps' === $tab || 'llms' === $tab ) {
			update_option( 'vwseo_flush_rewrites', 1 );
		}
		delete_transient( 'vwseo_llms_1' );
		delete_transient( 'vwseo_llms_2' );
		return $stored;
	}

	public static function assets( $hook ) {
		$screen = get_current_screen();
		$is_ours = false !== strpos( $hook, 'vwseo' );
		$is_edit = $screen && in_array( $screen->base, array( 'post', 'term', 'edit-tags' ), true );
		if ( ! $is_ours && ! $is_edit ) {
			return;
		}
		wp_enqueue_style( 'vwseo-admin', VWSEO_URL . 'assets/admin.css', array(), VWSEO_VERSION );
		wp_enqueue_media();
		$deps = array( 'jquery' );
		if ( $screen && 'post' === $screen->base && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
			$deps = array_merge( $deps, array( 'wp-plugins', 'wp-element', 'wp-editor', 'wp-data' ) );
		}
		wp_enqueue_script( 'vwseo-admin', VWSEO_URL . 'assets/admin.js', $deps, VWSEO_VERSION, true );
	}

	public static function notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$c = vwseo_conflict();
		if ( $c ) {
			echo '<div class="notice notice-warning"><p><strong>Mera SEO:</strong> ' . esc_html( $c ) . ' is active, so Mera SEO is not printing any tags yet (to avoid duplicates). Go to <a href="' . esc_url( admin_url( 'admin.php?page=vwseo-settings&tab=tools' ) ) . '">Mera SEO → Tools</a>, import your data, then deactivate ' . esc_html( $c ) . '.</p></div>';
		}
		if ( ! get_option( 'blog_public' ) ) {
			echo '<div class="notice notice-error"><p><strong>Mera SEO:</strong> Search engines are blocked (Settings → Reading → "Discourage search engines"). Fine on staging — turn it off on the live site.</p></div>';
		}
	}

	/* ---------------- Rendering ---------------- */

	public static function page_settings() {
		$tabs = self::tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'titles'; // phpcs:ignore
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'titles';
		}
		echo '<div class="wrap vwseo-wrap"><h1>Mera SEO Settings</h1><nav class="nav-tab-wrapper">';
		foreach ( $tabs as $k => $label ) {
			printf( '<a href="%s" class="nav-tab %s">%s</a>', esc_url( admin_url( 'admin.php?page=vwseo-settings&tab=' . $k ) ), $k === $tab ? 'nav-tab-active' : '', esc_html( $label ) );
		}
		echo '</nav>';

		if ( 'tools' === $tab ) {
			VWSEO_Importer::render_panel();
		}
		if ( 'robots' === $tab ) {
			VWSEO_Robots::render_status();
		}
		if ( 'llms' === $tab ) {
			echo '<p class="vwseo-links">Preview: <a target="_blank" href="' . esc_url( home_url( '/llms.txt' ) ) . '">/llms.txt</a> · <a target="_blank" href="' . esc_url( home_url( '/llms-full.txt' ) ) . '">/llms-full.txt</a></p>';
		}
		if ( 'sitemaps' === $tab ) {
			echo '<p class="vwseo-links">Open: <a target="_blank" href="' . esc_url( home_url( '/sitemap_index.xml' ) ) . '">/sitemap_index.xml</a> — submit this URL in Google Search Console and Bing Webmaster Tools.</p>';
		}

		echo '<form method="post" action="options.php">';
		settings_fields( 'vwseo' );
		echo '<input type="hidden" name="vwseo_settings[_tab]" value="' . esc_attr( $tab ) . '"><table class="form-table" role="presentation">';
		foreach ( self::fields() as $key => $f ) {
			if ( $f[0] === $tab ) {
				self::render_field( $key, $f );
			}
		}
		echo '</table>';
		submit_button();
		echo '</form></div>';
	}

	private static function render_field( $key, $f ) {
		$type  = $f[1];
		$label = $f[2];
		$x     = isset( $f[3] ) ? $f[3] : array();
		$val   = vwseo_opt( $key );
		$name  = 'vwseo_settings[' . $key . ']';
		$id    = 'vwseo_' . $key;
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
		switch ( $type ) {
			case 'checkbox':
				printf( '<label><input type="checkbox" id="%s" name="%s" value="1" %s> Enabled</label>', esc_attr( $id ), esc_attr( $name ), checked( $val, 1, false ) );
				break;
			case 'textarea':
				printf( '<textarea id="%s" name="%s" rows="%d" class="large-text">%s</textarea>', esc_attr( $id ), esc_attr( $name ), isset( $x['rows'] ) ? (int) $x['rows'] : 3, esc_textarea( (string) $val ) );
				break;
			case 'select':
				printf( '<select id="%s" name="%s">', esc_attr( $id ), esc_attr( $name ) );
				foreach ( $x['options'] as $ov => $ol ) {
					printf( '<option value="%s" %s>%s</option>', esc_attr( $ov ), selected( (string) $val, (string) $ov, false ), esc_html( $ol ) );
				}
				echo '</select>';
				break;
			case 'multicheck':
				$val = (array) $val;
				foreach ( $x['options'] as $ov => $ol ) {
					printf( '<label class="vwseo-inline"><input type="checkbox" name="%s[]" value="%s" %s> %s</label>', esc_attr( $name ), esc_attr( $ov ), checked( in_array( $ov, $val, true ), true, false ), esc_html( $ol ) );
				}
				break;
			case 'aibots':
				$val = (array) $val;
				echo '<p class="description">For GEO, <strong>allow</strong> search/answer bots so ChatGPT, Claude, Perplexity and Gemini can find and cite you. Block training-only bots if you don\'t want your content used to train models.</p><table class="widefat striped vwseo-bots"><thead><tr><th>Bot</th><th>Purpose</th><th>Allow</th><th>Block</th></tr></thead><tbody>';
				foreach ( vwseo_ai_bots() as $bot => $purpose ) {
					$cur = isset( $val[ $bot ] ) ? $val[ $bot ] : 'allow';
					printf(
						'<tr><td><code>%1$s</code></td><td>%2$s</td><td><input type="radio" name="%3$s[%1$s]" value="allow" %4$s></td><td><input type="radio" name="%3$s[%1$s]" value="block" %5$s></td></tr>',
						esc_html( $bot ), esc_html( $purpose ), esc_attr( $name ), checked( $cur, 'allow', false ), checked( $cur, 'block', false )
					);
				}
				echo '</tbody></table>';
				break;
			case 'number':
				printf( '<input type="number" id="%s" name="%s" value="%s" class="small-text" min="1" max="1000">', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $val ) );
				break;
			default:
				printf( '<input type="%s" id="%s" name="%s" value="%s" class="regular-text">', 'url' === $type ? 'url' : 'text', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $val ) );
				if ( ! empty( $x['media'] ) ) {
					echo ' <button type="button" class="button vwseo-media" data-target="' . esc_attr( $id ) . '">Choose image</button>';
				}
		}
		if ( ! empty( $x['desc'] ) ) {
			echo '<p class="description">' . wp_kses( $x['desc'], array( 'code' => array(), 'strong' => array() ) ) . '</p>';
		}
		echo '</td></tr>';
	}

	/** Dashboard: health checks + content audit. */
	public static function page_dashboard() {
		global $wpdb;
		$checks = array();
		$checks[] = array( (bool) get_option( 'blog_public' ), 'Search engines allowed to index the site', 'Settings → Reading → untick "Discourage search engines".' );
		$checks[] = array( '' !== get_option( 'permalink_structure' ), 'Pretty permalinks enabled', 'Settings → Permalinks → choose "Post name".' );
		$checks[] = array( is_ssl() || 0 === strpos( home_url(), 'https' ), 'Site uses HTTPS', 'Install an SSL certificate (most hosts offer one free) and update the site URL.' );
		$checks[] = array( ! vwseo_conflict(), 'No other SEO plugin active', 'Import from ' . vwseo_conflict() . ' in Tools, then deactivate it.' );
		$checks[] = array( ! file_exists( ABSPATH . 'robots.txt' ), 'No physical robots.txt overriding Mera SEO', 'Delete robots.txt from the site root so Mera SEO can manage it.' );
		$checks[] = array( '' !== trim( (string) vwseo_opt( 'org_description' ) ), 'Business description filled (used by AI engines)', 'Mera SEO → Settings → Business / Schema.' );
		$checks[] = array( '' !== trim( (string) vwseo_opt( 'org_sameas' ) ), 'Social profiles linked (entity signals)', 'Add official profile URLs in Business / Schema.' );
		$checks[] = array( '' !== trim( (string) vwseo_opt( 'org_logo' ) ), 'Logo set for schema', 'Add a logo URL in Business / Schema.' );
		$checks[] = array( '' !== trim( (string) vwseo_opt( 'verify_google' ) ), 'Google Search Console verification added', 'Optional if verified by DNS.' );

		$types   = array_values( array_intersect( (array) vwseo_opt( 'sitemap_post_types' ), array_keys( vwseo_content_post_types() ) ) );
		$types   = $types ? $types : array( 'post', 'page' );
		$in      = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:disable WordPress.DB.PreparedSQL
		$total   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status='publish' AND post_type IN ($in)", $types ) );
		$no_desc = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='_vwseo_description' WHERE p.post_status='publish' AND p.post_type IN ($in) AND (m.meta_value IS NULL OR m.meta_value='')", $types ) );
		$no_kw   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='_vwseo_focus_kw' WHERE p.post_status='publish' AND p.post_type IN ($in) AND (m.meta_value IS NULL OR m.meta_value='')", $types ) );
		$low     = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_title, m.meta_value AS score FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='_vwseo_score' WHERE p.post_status='publish' AND p.post_type IN ($in) AND CAST(m.meta_value AS UNSIGNED) < 60 ORDER BY CAST(m.meta_value AS UNSIGNED) ASC LIMIT 15", $types ) );
		$r404    = $wpdb->get_results( "SELECT url, hits FROM {$wpdb->prefix}vwseo_404 ORDER BY hits DESC LIMIT 5" );
		// phpcs:enable

		echo '<div class="wrap vwseo-wrap"><h1>Mera SEO — Dashboard</h1><div class="vwseo-grid">';

		echo '<div class="vwseo-card"><h2>Site health</h2><ul class="vwseo-checks">';
		foreach ( $checks as $c ) {
			printf( '<li class="%s"><span class="dashicons %s"></span> %s%s</li>', $c[0] ? 'ok' : 'bad', $c[0] ? 'dashicons-yes-alt' : 'dashicons-warning', esc_html( $c[1] ), $c[0] ? '' : '<br><small>' . esc_html( $c[2] ) . '</small>' );
		}
		echo '</ul></div>';

		echo '<div class="vwseo-card"><h2>Content audit</h2>';
		printf( '<p class="vwseo-stat"><b>%d</b> published URLs in sitemap types</p>', $total );
		printf( '<p class="vwseo-stat"><b>%d</b> missing a custom meta description</p>', $no_desc );
		printf( '<p class="vwseo-stat"><b>%d</b> without a focus keyword</p>', $no_kw );
		if ( $low ) {
			echo '<h3>Lowest scores</h3><ol>';
			foreach ( $low as $row ) {
				printf( '<li><a href="%s">%s</a> — %d/100</li>', esc_url( get_edit_post_link( $row->ID ) ), esc_html( $row->post_title ), (int) $row->score );
			}
			echo '</ol>';
		}
		echo '</div>';

		echo '<div class="vwseo-card"><h2>Quick links</h2><ul>';
		echo '<li><a target="_blank" href="' . esc_url( home_url( '/sitemap_index.xml' ) ) . '">XML sitemap</a></li>';
		echo '<li><a target="_blank" href="' . esc_url( home_url( '/robots.txt' ) ) . '">robots.txt</a></li>';
		echo '<li><a target="_blank" href="' . esc_url( home_url( '/llms.txt' ) ) . '">llms.txt</a></li>';
		echo '<li><a target="_blank" href="https://search.google.com/test/rich-results?url=' . rawurlencode( home_url( '/' ) ) . '">Test homepage schema (Google)</a></li>';
		echo '<li><a target="_blank" href="https://pagespeed.web.dev/analysis?url=' . rawurlencode( home_url( '/' ) ) . '">PageSpeed Insights</a></li>';
		echo '</ul>';
		if ( $r404 ) {
			echo '<h3>Top 404s</h3><ul>';
			foreach ( $r404 as $r ) {
				printf( '<li><code>%s</code> × %d</li>', esc_html( $r->url ), (int) $r->hits );
			}
			echo '</ul><a class="button" href="' . esc_url( admin_url( 'admin.php?page=vwseo-404' ) ) . '">Fix 404s</a>';
		}
		echo '</div></div></div>';
	}
}
