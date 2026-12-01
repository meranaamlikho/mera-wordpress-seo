<?php
defined( 'ABSPATH' ) || exit;

/**
 * One connected JSON-LD @graph per page (Organization, WebSite, WebPage,
 * Article / Service, Person, BreadcrumbList, FAQ, Speakable).
 */
class VWSEO_Schema {

	public static function init() {
		add_action( 'vwseo_head', array( __CLASS__, 'output' ) );
		add_action( 'show_user_profile', array( __CLASS__, 'user_fields' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'user_fields' ) );
		add_action( 'personal_options_update', array( __CLASS__, 'save_user' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'save_user' ) );
	}

	public static function org_id() {
		return home_url( '/' ) . ( 'Person' === vwseo_opt( 'org_type' ) ? '#person' : '#organization' );
	}

	private static function lines( $text ) {
		return array_values( array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', (string) $text ) ), function ( $u ) {
			return (bool) filter_var( $u, FILTER_VALIDATE_URL );
		} ) );
	}

	public static function org_node() {
		$type = vwseo_opt( 'org_type' );
		$name = vwseo_opt( 'org_name' ) ? vwseo_opt( 'org_name' ) : get_bloginfo( 'name' );
		$node = array(
			'@type' => $type,
			'@id'   => self::org_id(),
			'name'  => $name,
			'url'   => home_url( '/' ),
		);
		if ( vwseo_opt( 'org_description' ) ) {
			$node['description'] = vwseo_opt( 'org_description' );
		}
		if ( vwseo_opt( 'org_logo' ) ) {
			$logo = array( '@type' => 'ImageObject', '@id' => home_url( '/' ) . '#logo', 'url' => vwseo_opt( 'org_logo' ), 'contentUrl' => vwseo_opt( 'org_logo' ), 'caption' => $name );
			if ( 'Person' === $type ) {
				$node['image'] = $logo;
			} else {
				$node['logo']  = $logo;
				$node['image'] = array( '@id' => home_url( '/' ) . '#logo' );
			}
		}
		$same = self::lines( vwseo_opt( 'org_sameas' ) );
		if ( $same ) {
			$node['sameAs'] = $same;
		}
		if ( vwseo_opt( 'org_email' ) ) {
			$node['email'] = vwseo_opt( 'org_email' );
		}
		if ( vwseo_opt( 'org_phone' ) ) {
			$node['telephone'] = vwseo_opt( 'org_phone' );
			if ( 'Person' !== $type ) {
				$node['contactPoint'] = array( '@type' => 'ContactPoint', 'telephone' => vwseo_opt( 'org_phone' ), 'contactType' => 'customer service' );
			}
		}
		if ( vwseo_opt( 'org_founded' ) && 'Person' !== $type ) {
			$node['foundingDate'] = vwseo_opt( 'org_founded' );
		}
		if ( vwseo_opt( 'org_city' ) || vwseo_opt( 'org_street' ) ) {
			$node['address'] = array_filter( array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => vwseo_opt( 'org_street' ),
				'addressLocality' => vwseo_opt( 'org_city' ),
				'addressRegion'   => vwseo_opt( 'org_region' ),
				'postalCode'      => vwseo_opt( 'org_postal' ),
				'addressCountry'  => vwseo_opt( 'org_country' ),
			) );
		}
		if ( vwseo_opt( 'org_area_served' ) && 'Person' !== $type ) {
			$node['areaServed'] = array_values( array_filter( array_map( 'trim', explode( ',', vwseo_opt( 'org_area_served' ) ) ) ) );
		}
		if ( in_array( $type, array( 'LocalBusiness', 'ProfessionalService' ), true ) && empty( $node['address'] ) ) {
			unset( $node['address'] );
		}
		return $node;
	}

	private static function author_node( $user_id ) {
		$u = get_userdata( $user_id );
		if ( ! $u ) {
			return null;
		}
		$node = array(
			'@type' => 'Person',
			'@id'   => home_url( '/' ) . '#/person/' . md5( $u->user_login ),
			'name'  => $u->display_name,
			'url'   => get_author_posts_url( $u->ID ),
			'image' => array( '@type' => 'ImageObject', 'url' => get_avatar_url( $u->ID, array( 'size' => 256 ) ) ),
		);
		if ( $u->description ) {
			$node['description'] = $u->description;
		}
		$job = get_user_meta( $u->ID, 'vwseo_job_title', true );
		if ( $job ) {
			$node['jobTitle'] = $job;
		}
		$same = self::lines( get_user_meta( $u->ID, 'vwseo_sameas', true ) );
		if ( $u->user_url ) {
			$same[] = $u->user_url;
		}
		if ( $same ) {
			$node['sameAs'] = array_values( array_unique( $same ) );
		}
		if ( 'Person' !== vwseo_opt( 'org_type' ) ) {
			$node['worksFor'] = array( '@id' => self::org_id() );
		}
		return $node;
	}

	public static function graph() {
		$home    = home_url( '/' );
		$obj     = get_queried_object();
		$canon   = VWSEO_Head::canonical();
		$url     = $canon ? $canon : home_url( add_query_arg( array() ) );
		$lang    = get_bloginfo( 'language' );
		$graph   = array();
		$graph[] = self::org_node();

		$website = array(
			'@type'      => 'WebSite',
			'@id'        => $home . '#website',
			'url'        => $home,
			'name'       => get_bloginfo( 'name' ),
			'publisher'  => array( '@id' => self::org_id() ),
			'inLanguage' => $lang,
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => array( '@type' => 'EntryPoint', 'urlTemplate' => $home . '?s={search_term_string}' ),
				'query-input' => 'required name=search_term_string',
			),
		);
		if ( get_bloginfo( 'description' ) ) {
			$website['description'] = get_bloginfo( 'description' );
		}
		$graph[] = $website;

		if ( is_404() ) {
			return $graph;
		}

		$type = 'WebPage';
		if ( is_search() ) {
			$type = 'SearchResultsPage';
		} elseif ( is_archive() || ( is_home() && ! is_front_page() ) ) {
			$type = 'CollectionPage';
		}
		$post        = ( is_singular() && $obj instanceof WP_Post ) ? $obj : null;
		$schema_type = $post ? (string) vwseo_meta( $post->ID, 'schema_type' ) : '';
		if ( in_array( $schema_type, array( 'AboutPage', 'ContactPage', 'CollectionPage' ), true ) ) {
			$type = $schema_type;
		}

		$page = array(
			'@type'      => $type,
			'@id'        => $url . '#webpage',
			'url'        => $url,
			'name'       => VWSEO_Head::title(),
			'isPartOf'   => array( '@id' => $home . '#website' ),
			'inLanguage' => $lang,
		);
		if ( VWSEO_Head::description() ) {
			$page['description'] = VWSEO_Head::description();
		}
		if ( is_front_page() ) {
			$page['about'] = array( '@id' => self::org_id() );
		}
		$img = VWSEO_Head::image();
		if ( $img && $post ) {
			$image_node = array( '@type' => 'ImageObject', '@id' => $url . '#primaryimage', 'url' => $img['url'], 'contentUrl' => $img['url'] );
			if ( $img['w'] ) {
				$image_node['width']  = (int) $img['w'];
				$image_node['height'] = (int) $img['h'];
			}
			if ( ! empty( $img['alt'] ) ) {
				$image_node['caption'] = $img['alt'];
			}
			$graph[]                    = $image_node;
			$page['primaryImageOfPage'] = array( '@id' => $url . '#primaryimage' );
			$page['image']              = array( '@id' => $url . '#primaryimage' );
		}
		if ( $post ) {
			$page['datePublished'] = get_post_time( 'c', true, $post );
			$page['dateModified']  = get_post_modified_time( 'c', true, $post );

			if ( vwseo_meta( $post->ID, 'answer' ) ) {
				$page['speakable'] = array( '@type' => 'SpeakableSpecification', 'cssSelector' => array( '.vwseo-answer', 'h1' ) );
			}
			$faqs = vwseo_meta( $post->ID, 'faqs' );
			if ( is_array( $faqs ) && $faqs ) {
				$page['@type']      = array( $type, 'FAQPage' );
				$page['mainEntity'] = array();
				foreach ( $faqs as $f ) {
					$page['mainEntity'][] = array(
						'@type'          => 'Question',
						'name'           => $f['q'],
						'acceptedAnswer' => array( '@type' => 'Answer', 'text' => wp_kses( $f['a'], array( 'a' => array( 'href' => array() ), 'b' => array(), 'strong' => array(), 'em' => array(), 'br' => array(), 'p' => array(), 'ul' => array(), 'ol' => array(), 'li' => array() ) ) ),
					);
				}
			}
		}

		$crumbs = VWSEO_Breadcrumbs::trail();
		if ( count( $crumbs ) > 1 ) {
			$items = array();
			foreach ( $crumbs as $i => $c ) {
				$item = array( '@type' => 'ListItem', 'position' => $i + 1, 'name' => $c['title'] );
				if ( ! empty( $c['url'] ) && $i < count( $crumbs ) - 1 ) {
					$item['item'] = $c['url'];
				}
				$items[] = $item;
			}
			$graph[]            = array( '@type' => 'BreadcrumbList', '@id' => $url . '#breadcrumb', 'itemListElement' => $items );
			$page['breadcrumb'] = array( '@id' => $url . '#breadcrumb' );
		}
		$graph[] = $page;

		if ( $post && 'none' !== $schema_type ) {
			$article_type = '';
			if ( in_array( $schema_type, array( 'Article', 'BlogPosting', 'NewsArticle' ), true ) ) {
				$article_type = $schema_type;
			} elseif ( '' === $schema_type && 'post' === $post->post_type ) {
				$article_type = 'BlogPosting';
			}

			if ( $article_type ) {
				$author  = self::author_node( $post->post_author );
				if ( $author ) {
					$graph[] = $author;
				}
				$article = array(
					'@type'            => $article_type,
					'@id'              => $url . '#article',
					'isPartOf'         => array( '@id' => $url . '#webpage' ),
					'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
					'headline'         => mb_substr( wp_strip_all_tags( get_the_title( $post ) ), 0, 110 ),
					'datePublished'    => get_post_time( 'c', true, $post ),
					'dateModified'     => get_post_modified_time( 'c', true, $post ),
					'publisher'        => array( '@id' => self::org_id() ),
					'wordCount'        => vwseo_word_count( $post->post_content ),
					'inLanguage'       => $lang,
				);
				if ( $author ) {
					$article['author'] = array( '@id' => $author['@id'] );
				}
				if ( VWSEO_Head::description() ) {
					$article['description'] = VWSEO_Head::description();
				}
				if ( isset( $page['image'] ) ) {
					$article['image'] = $page['image'];
				}
				$cats = get_the_category( $post->ID );
				if ( $cats ) {
					$article['articleSection'] = wp_list_pluck( $cats, 'name' );
				}
				$tags = get_the_tags( $post->ID );
				$kw   = array_filter( array_map( 'trim', explode( ',', (string) vwseo_meta( $post->ID, 'focus_kw' ) ) ) );
				if ( $tags ) {
					$kw = array_merge( $kw, wp_list_pluck( $tags, 'name' ) );
				}
				if ( $kw ) {
					$article['keywords'] = implode( ', ', array_unique( $kw ) );
				}
				$graph[] = $article;
			} elseif ( 'Service' === $schema_type ) {
				$service = array(
					'@type'            => 'Service',
					'@id'              => $url . '#service',
					'name'             => wp_strip_all_tags( get_the_title( $post ) ),
					'url'              => $url,
					'provider'         => array( '@id' => self::org_id() ),
					'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
				);
				if ( VWSEO_Head::description() ) {
					$service['description'] = VWSEO_Head::description();
				}
				if ( vwseo_opt( 'org_area_served' ) ) {
					$service['areaServed'] = array_values( array_filter( array_map( 'trim', explode( ',', vwseo_opt( 'org_area_served' ) ) ) ) );
				}
				if ( isset( $page['image'] ) ) {
					$service['image'] = $page['image'];
				}
				$graph[] = $service;
			}
		}

		if ( $post ) {
			$custom = json_decode( (string) vwseo_meta( $post->ID, 'schema_custom' ), true );
			if ( is_array( $custom ) ) {
				if ( isset( $custom['@graph'] ) && is_array( $custom['@graph'] ) ) {
					$graph = array_merge( $graph, $custom['@graph'] );
				} else {
					unset( $custom['@context'] );
					$graph[] = $custom;
				}
			}
		}

		return apply_filters( 'vwseo_schema_graph', $graph );
	}

	public static function output() {
		$data = array( '@context' => 'https://schema.org', '@graph' => self::graph() );
		echo '<script type="application/ld+json" class="vwseo-schema">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . "</script>\n";
	}

	/* ---------- Author E-E-A-T fields ---------- */

	public static function user_fields( $user ) {
		?>
		<h2>Mera SEO — author profile (E-E-A-T)</h2>
		<table class="form-table">
			<tr><th><label for="vwseo_job_title">Job title / expertise</label></th>
				<td><input type="text" name="vwseo_job_title" id="vwseo_job_title" class="regular-text" value="<?php echo esc_attr( get_user_meta( $user->ID, 'vwseo_job_title', true ) ); ?>" placeholder="e.g. Senior Editor, Head of Marketing"></td></tr>
			<tr><th><label for="vwseo_sameas">Profile links</label></th>
				<td><textarea name="vwseo_sameas" id="vwseo_sameas" rows="4" class="large-text"><?php echo esc_textarea( get_user_meta( $user->ID, 'vwseo_sameas', true ) ); ?></textarea>
				<p class="description">One URL per line — LinkedIn, Instagram, YouTube, X. Proves to Google and AI engines the author is a real expert.</p></td></tr>
		</table>
		<?php
	}

	public static function save_user( $user_id ) {
		if ( ! current_user_can( 'edit_user', $user_id ) || ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['_wpnonce'] ), 'update-user_' . $user_id ) ) {
			return;
		}
		update_user_meta( $user_id, 'vwseo_job_title', isset( $_POST['vwseo_job_title'] ) ? sanitize_text_field( wp_unslash( $_POST['vwseo_job_title'] ) ) : '' );
		update_user_meta( $user_id, 'vwseo_sameas', isset( $_POST['vwseo_sameas'] ) ? sanitize_textarea_field( wp_unslash( $_POST['vwseo_sameas'] ) ) : '' );
	}
}
