<?php
/**
 * Per-post opt-out checkbox. Even when a post type is enabled, individual
 * posts can be hidden from the MCP surface via this meta box.
 *
 * @package WP_MCP_Discovery
 */

namespace WP_MCP_Discovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meta_Box {

	const META_KEY = '_wp_mcp_discovery_excluded';
	const NONCE    = 'wp_mcp_discovery_meta_nonce';

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'register' ) );
		add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
	}

	public static function register() {
		$enabled_types = Settings::get( 'enabled_post_types' ) ?: array();
		foreach ( $enabled_types as $post_type ) {
			add_meta_box(
				'wp-mcp-discovery-meta',
				__( 'Agent Discovery', 'wp-mcp-discovery' ),
				array( __CLASS__, 'render' ),
				$post_type,
				'side',
				'default'
			);
		}
	}

	public static function render( \WP_Post $post ) {
		wp_nonce_field( self::NONCE, self::NONCE );
		$excluded = (bool) get_post_meta( $post->ID, self::META_KEY, true );
		?>
		<p>
			<label>
				<input type="checkbox" name="wp_mcp_discovery_excluded" value="1" <?php checked( $excluded ); ?> />
				<?php esc_html_e( 'Hide this from agent-discovery surfaces (MCP, llms.txt)', 'wp-mcp-discovery' ); ?>
			</label>
		</p>
		<p class="description">
			<?php esc_html_e( 'When enabled site-wide, this post type is exposed to AI agents. Use this checkbox to hide individual posts.', 'wp-mcp-discovery' ); ?>
		</p>
		<?php
	}

	public static function save( int $post_id, \WP_Post $post ) {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$excluded = ! empty( $_POST['wp_mcp_discovery_excluded'] );
		if ( $excluded ) {
			update_post_meta( $post_id, self::META_KEY, '1' );
		} else {
			delete_post_meta( $post_id, self::META_KEY );
		}
	}
}
