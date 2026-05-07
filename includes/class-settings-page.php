<?php
/**
 * Admin settings page (Settings → Agent Discovery).
 *
 * Single master toggle, per-post-type opt-in checklist, rate limit field,
 * and a preview link to test the discovery loop.
 *
 * @package WP_MCP_Discovery
 */

namespace WP_MCP_Discovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Settings_Page {

	const SLUG  = 'wp-mcp-discovery';
	const NONCE = 'wp_mcp_discovery_settings_save';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_post_wp_mcp_discovery_save', array( __CLASS__, 'handle_save' ) );
		add_filter(
			'plugin_action_links_' . plugin_basename( WP_MCP_DISCOVERY_PLUGIN_FILE ),
			array( __CLASS__, 'add_plugins_link' )
		);
	}

	public static function register_menu() {
		add_options_page(
			__( 'Agent Discovery', 'wp-mcp-discovery' ),
			__( 'Agent Discovery', 'wp-mcp-discovery' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	public static function add_plugins_link( array $links ): array {
		$url            = admin_url( 'options-general.php?page=' . self::SLUG );
		$links['settings'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'wp-mcp-discovery' ) . '</a>';
		return $links;
	}

	public static function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'wp-mcp-discovery' ) );
		}
		check_admin_referer( self::NONCE );

		$patch = array(
			'enabled'             => ! empty( $_POST['enabled'] ),
			'enabled_post_types'  => isset( $_POST['enabled_post_types'] ) ? (array) $_POST['enabled_post_types'] : array(),
			'rate_limit_per_hour' => isset( $_POST['rate_limit_per_hour'] ) ? (int) $_POST['rate_limit_per_hour'] : 60,
		);
		Settings::update( $patch );

		// Flush rewrites so the .well-known and llms.txt routes (un)bind correctly.
		flush_rewrite_rules();

		wp_safe_redirect( add_query_arg( 'updated', 'true', admin_url( 'options-general.php?page=' . self::SLUG ) ) );
		exit;
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings   = Settings::get_all();
		$post_types = self::candidate_post_types();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Agent Discovery', 'wp-mcp-discovery' ); ?></h1>

			<?php if ( ! empty( $_GET['updated'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'wp-mcp-discovery' ); ?></p></div>
			<?php endif; ?>

			<p class="description" style="max-width:780px;">
				<?php esc_html_e( 'Make this site discoverable to AI agents. When enabled, this plugin serves /.well-known/mcp.json, an MCP endpoint at /wp-json/wp-mcp-discovery/v1/mcp, and an llms.txt index. Public content from the post types you opt in becomes queryable as MCP tools — not just crawlable.', 'wp-mcp-discovery' ); ?>
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="wp_mcp_discovery_save" />
				<?php wp_nonce_field( self::NONCE ); ?>

				<table class="form-table" role="presentation">
					<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable agent discovery', 'wp-mcp-discovery' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="enabled" value="1" <?php checked( $settings['enabled'] ); ?> />
								<?php esc_html_e( 'Serve /.well-known/mcp.json, the MCP endpoint, and llms.txt.', 'wp-mcp-discovery' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Off by default. When off, all three surfaces return 404 — discovery never leaks the endpoint exists.', 'wp-mcp-discovery' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Public post types', 'wp-mcp-discovery' ); ?></th>
						<td>
							<?php if ( empty( $post_types ) ) : ?>
								<p class="description"><?php esc_html_e( 'No public post types found.', 'wp-mcp-discovery' ); ?></p>
							<?php else : ?>
								<?php foreach ( $post_types as $pt ) :
									$checked = in_array( $pt->name, (array) $settings['enabled_post_types'], true );
								?>
									<p>
										<label>
											<input type="checkbox" name="enabled_post_types[]" value="<?php echo esc_attr( $pt->name ); ?>" <?php checked( $checked ); ?> />
											<strong><?php echo esc_html( $pt->labels->name ); ?></strong>
											<code><?php echo esc_html( $pt->name ); ?></code>
										</label>
									</p>
								<?php endforeach; ?>
								<p class="description"><?php esc_html_e( 'Each opted-in post type exposes list_<post_type> and get_<post_type> as MCP tools, plus rolls into a cross-type search tool.', 'wp-mcp-discovery' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="wp-mcp-discovery-rate"><?php esc_html_e( 'Rate limit (requests / hour / IP)', 'wp-mcp-discovery' ); ?></label></th>
						<td>
							<input type="number" id="wp-mcp-discovery-rate" name="rate_limit_per_hour" value="<?php echo esc_attr( (int) $settings['rate_limit_per_hour'] ); ?>" min="0" max="10000" class="small-text" />
							<p class="description"><?php esc_html_e( 'AI clients route many users through one egress IP. 60/hour is a reasonable default; raise if real users hit the limit. 0 disables rate limiting.', 'wp-mcp-discovery' ); ?></p>
						</td>
					</tr>
					</tbody>
				</table>

				<?php submit_button( __( 'Save settings', 'wp-mcp-discovery' ) ); ?>
			</form>

			<?php if ( $settings['enabled'] ) : ?>
				<h2><?php esc_html_e( 'Verify the discovery loop', 'wp-mcp-discovery' ); ?></h2>
				<p><?php esc_html_e( 'Click each link to confirm the surface is responding:', 'wp-mcp-discovery' ); ?></p>
				<ul style="list-style:disc;padding-left:20px;">
					<li><a href="<?php echo esc_url( home_url( '/.well-known/mcp.json' ) ); ?>" target="_blank">/.well-known/mcp.json</a></li>
					<li><a href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank">/llms.txt</a></li>
					<li><a href="<?php echo esc_url( rest_url( REST_Controller::NAMESPACE_V1 . '/mcp' ) ); ?>" target="_blank">MCP endpoint (GET → service info)</a></li>
				</ul>
				<p class="description">
					<?php esc_html_e( 'To test a tool call from the terminal:', 'wp-mcp-discovery' ); ?>
				</p>
				<pre style="background:#f5f5f5;padding:12px;overflow-x:auto;"><code>curl -X POST <?php echo esc_html( rest_url( REST_Controller::NAMESPACE_V1 . '/mcp' ) ); ?> \
  -H "Content-Type: application/json" \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'</code></pre>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function candidate_post_types(): array {
		$args = array( 'public' => true, 'show_in_rest' => true );
		$objs = get_post_types( $args, 'objects' );
		// Drop attachments — usually not what people want exposed.
		unset( $objs['attachment'] );
		return $objs;
	}
}
