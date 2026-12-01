<?php
defined( 'ABSPATH' ) || exit;

/**
 * SEO fields for categories, tags and custom taxonomies.
 */
class VWSEO_Terms {

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'hooks' ) );
	}

	public static function hooks() {
		foreach ( get_taxonomies( array( 'public' => true ) ) as $tax ) {
			add_action( "{$tax}_edit_form_fields", array( __CLASS__, 'fields' ), 20 );
			add_action( "edited_{$tax}", array( __CLASS__, 'save' ) );
		}
	}

	public static function fields( $term ) {
		wp_nonce_field( 'vwseo_term', 'vwseo_term_nonce' );
		$t = (string) vwseo_term_meta( $term->term_id, 'title' );
		$d = (string) vwseo_term_meta( $term->term_id, 'description' );
		$n = (string) vwseo_term_meta( $term->term_id, 'noindex' );
		?>
		<tr class="form-field"><th colspan="2"><h2>Mera SEO</h2></th></tr>
		<tr class="form-field"><th><label for="vwseo_term_title">SEO title</label></th>
			<td><input type="text" id="vwseo_term_title" name="vwseo_term[title]" value="<?php echo esc_attr( $t ); ?>" placeholder="<?php echo esc_attr( vwseo_opt( 'title_archive' ) ); ?>"></td></tr>
		<tr class="form-field"><th><label for="vwseo_term_desc">Meta description</label></th>
			<td><textarea id="vwseo_term_desc" name="vwseo_term[description]" rows="3"><?php echo esc_textarea( $d ); ?></textarea>
			<p class="description">Falls back to the term description.</p></td></tr>
		<tr class="form-field"><th>Indexing</th>
			<td><label><input type="checkbox" name="vwseo_term[noindex]" value="1" <?php checked( $n, '1' ); ?>> noindex this archive</label></td></tr>
		<?php
	}

	public static function save( $term_id ) {
		if ( ! isset( $_POST['vwseo_term_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['vwseo_term_nonce'] ), 'vwseo_term' ) || ! current_user_can( 'manage_categories' ) ) {
			return;
		}
		$in = isset( $_POST['vwseo_term'] ) && is_array( $_POST['vwseo_term'] ) ? wp_unslash( $_POST['vwseo_term'] ) : array(); // phpcs:ignore
		$vals = array(
			'title'       => isset( $in['title'] ) ? sanitize_text_field( $in['title'] ) : '',
			'description' => isset( $in['description'] ) ? sanitize_textarea_field( $in['description'] ) : '',
			'noindex'     => empty( $in['noindex'] ) ? '' : '1',
		);
		foreach ( $vals as $k => $v ) {
			if ( '' === $v ) {
				delete_term_meta( $term_id, '_vwseo_' . $k );
			} else {
				update_term_meta( $term_id, '_vwseo_' . $k, $v );
			}
		}
	}
}
