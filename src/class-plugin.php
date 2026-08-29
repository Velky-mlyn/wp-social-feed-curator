<?php

namespace MSFC;

use QuadLayers\IGG\Api\Fetch\Business\User_Media\Get as Business_User_Media;
use QuadLayers\IGG\Api\Fetch\Personal\User_Media\Get as Personal_User_Media;
use QuadLayers\IGG\Models\Accounts;
use WP_HTTP_Response;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {
	private const SETTINGS_OPTION = 'msfc_settings';
	private const ROUTE           = '/quadlayers/instagram/frontend/user-media';
	private const MAX_ITEMS       = 33;

	private static $instance;
	private $admin_page_hook = '';

	public static function instance(): self {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'admin_menu', array( $this, 'register_admin_page' ), 30 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_post_msfc_save_settings', array( $this, 'save_settings' ) );
		add_action( 'admin_post_msfc_refresh_media', array( $this, 'refresh_media' ) );
		add_action( 'admin_notices', array( $this, 'render_dependency_notice' ) );

		if ( $this->is_compatible() ) {
			add_filter( 'rest_request_before_callbacks', array( $this, 'prepare_media_request' ), 10, 3 );
			add_filter( 'rest_post_dispatch', array( $this, 'curate_media_response' ), 10, 3 );
		}
	}

	/** Register a native wrapper block for Social Feed Gallery. */
	public function register_block(): void {
		$script_path = MSFC_DIR . 'assets/block-editor.js';
		wp_register_script(
			'msfc-social-feed-block-editor',
			plugins_url( 'assets/block-editor.js', MSFC_FILE ),
			array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n' ),
			file_exists( $script_path ) ? filemtime( $script_path ) : MSFC_VERSION,
			true
		);

		register_block_type(
			'mlyn/social-feed',
			array(
				'api_version'     => 2,
				'title'           => __( 'Mlýn social feed', 'mlyn-social-feed-curator' ),
				'description'     => __( 'Displays a curated Social Feed Gallery feed.', 'mlyn-social-feed-curator' ),
				'category'        => 'widgets',
				'icon'            => 'instagram',
				'editor_script'   => 'msfc-social-feed-block-editor',
				'render_callback' => array( $this, 'render_block' ),
				'attributes'      => array(
					'feedId' => array(
						'type'    => 'number',
						'default' => 0,
					),
				),
				'supports'        => array(
					'align'           => false,
					'customClassName' => false,
					'html'            => false,
					'reusable'        => false,
				),
			)
		);
	}

	/** Render the Social Feed Gallery shortcode behind the block. */
	public function render_block( array $attributes ): string {
		if ( ! shortcode_exists( 'insta-gallery' ) ) {
			return current_user_can( 'edit_posts' )
				? '<p class="homepage-integration-notice">' . esc_html__( 'Social Feed Gallery is unavailable.', 'mlyn-social-feed-curator' ) . '</p>'
				: '';
		}

		$feed_id = isset( $attributes['feedId'] ) ? absint( $attributes['feedId'] ) : 0;
		$html    = do_shortcode( sprintf( '[insta-gallery id="%d"]', $feed_id ) );
		return '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}

	public function is_compatible(): bool {
		return defined( 'QLIGG_PLUGIN_VERSION' )
			&& version_compare( QLIGG_PLUGIN_VERSION, '5.0.0', '>=' )
			&& version_compare( QLIGG_PLUGIN_VERSION, '6.0.0', '<' )
			&& class_exists( Accounts::class );
	}

	public function register_admin_page(): void {
		$parent = defined( 'QLIGG_PLUGIN_VERSION' ) ? 'qligg_backend' : 'options-general.php';

		$this->admin_page_hook = add_submenu_page(
			$parent,
			__( 'Social Feed Curation', 'mlyn-social-feed-curator' ),
			__( 'Feed Curation', 'mlyn-social-feed-curator' ),
			'manage_options',
			'mlyn-social-feed-curator',
			array( $this, 'render_admin_page' )
		);
	}

	public function enqueue_admin_assets( string $hook ): void {
		if ( $hook !== $this->admin_page_hook ) {
			return;
		}

		wp_enqueue_style(
			'msfc-admin',
			plugins_url( 'assets/admin.css', MSFC_FILE ),
			array(),
			MSFC_VERSION
		);
		wp_enqueue_script(
			'msfc-admin',
			plugins_url( 'assets/admin.js', MSFC_FILE ),
			array(),
			MSFC_VERSION,
			true
		);
		wp_localize_script(
			'msfc-admin',
			'msfcAdmin',
			array(
				'add'    => __( 'Add', 'mlyn-social-feed-curator' ),
				'remove' => __( 'Remove', 'mlyn-social-feed-curator' ),
			)
		);
	}

	public function render_dependency_notice(): void {
		if ( $this->is_compatible() || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$message = __( 'Mlýn Social Feed Curator requires an active Social Feed Gallery 5.x plugin. Curation is currently disabled.', 'mlyn-social-feed-curator' );
		printf( '<div class="notice notice-warning"><p>%s</p></div>', esc_html( $message ) );
	}

	public function render_admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings   = $this->get_settings();
		$accounts   = $this->get_accounts();
		$media      = array();
		$media_error = '';
		if ( ! $settings['account_id'] && 1 === count( $accounts ) && ! empty( $accounts[0]['id'] ) ) {
			$settings['account_id'] = (string) $accounts[0]['id'];
		}

		if ( $this->is_compatible() && $settings['account_id'] ) {
			$result = $this->get_candidate_media( $settings['account_id'] );
			if ( is_wp_error( $result ) ) {
				$media_error = $result->get_error_message();
			} else {
				$media = $result;
			}
		}

		$media_by_id = array();
		foreach ( $media as $item ) {
			if ( ! empty( $item['id'] ) ) {
				$media_by_id[ (string) $item['id'] ] = $item;
			}
		}
		?>
		<div class="wrap msfc-wrap">
			<h1><?php esc_html_e( 'Social Feed Curation', 'mlyn-social-feed-curator' ); ?></h1>
			<p><?php esc_html_e( 'Keep the newest Instagram posts by default, or curate selected posts without changing Social Feed Gallery.', 'mlyn-social-feed-curator' ); ?></p>

			<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Curation settings saved.', 'mlyn-social-feed-curator' ); ?></p></div>
			<?php endif; ?>

			<?php if ( ! $accounts ) : ?>
				<div class="notice notice-info inline"><p>
					<?php esc_html_e( 'First connect an Instagram account and create a feed under Social Feed Gallery → Accounts / Feeds. Then return here to choose the account and posts.', 'mlyn-social-feed-curator' ); ?>
				</p></div>
			<?php endif; ?>

			<?php if ( $media_error ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( $media_error ); ?></p></div>
			<?php endif; ?>

			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="msfc_save_settings">
				<?php wp_nonce_field( 'msfc_save_settings' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="msfc-account-id"><?php esc_html_e( 'Instagram account', 'mlyn-social-feed-curator' ); ?></label></th>
						<td>
							<select id="msfc-account-id" name="account_id">
								<option value=""><?php esc_html_e( '— Select an account —', 'mlyn-social-feed-curator' ); ?></option>
								<?php foreach ( $accounts as $account ) : ?>
									<?php
									$account_id = isset( $account['id'] ) ? (string) $account['id'] : '';
									$username   = trim( (string) ( $account['username'] ?? '' ) );
									$nickname   = trim( (string) ( $account['nickname'] ?? '' ) );
									if ( $username ) {
										$label = '@' . ltrim( $username, '@' );
									} elseif ( $nickname ) {
										$label = $nickname;
									} else {
										$label = sprintf( __( 'Instagram account (%s)', 'mlyn-social-feed-curator' ), $account_id );
									}
									?>
									<option value="<?php echo esc_attr( $account_id ); ?>" <?php selected( $settings['account_id'], $account_id ); ?>>
										<?php echo esc_html( $label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Changing the account saves the current form and reloads its recent posts.', 'mlyn-social-feed-curator' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Display mode', 'mlyn-social-feed-curator' ); ?></th>
						<td>
							<fieldset class="msfc-mode-options">
								<?php
								$modes = array(
									'latest' => __( 'Newest posts', 'mlyn-social-feed-curator' ),
									'curated' => __( 'Selected posts only', 'mlyn-social-feed-curator' ),
									'pinned' => __( 'Selected first, then newest', 'mlyn-social-feed-curator' ),
								);
								foreach ( $modes as $value => $label ) :
									?>
									<label><input type="radio" name="mode" value="<?php echo esc_attr( $value ); ?>" <?php checked( $settings['mode'], $value ); ?>> <?php echo esc_html( $label ); ?></label>
								<?php endforeach; ?>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="msfc-limit"><?php esc_html_e( 'Number of posts', 'mlyn-social-feed-curator' ); ?></label></th>
						<td><input id="msfc-limit" name="limit" type="number" min="1" max="33" value="<?php echo esc_attr( (string) $settings['limit'] ); ?>" class="small-text"></td>
					</tr>
				</table>

				<input id="msfc-selected-ids" type="hidden" name="selected_ids" value="<?php echo esc_attr( wp_json_encode( $settings['selected_ids'] ) ); ?>">

				<div class="msfc-picker" data-empty-label="<?php esc_attr_e( 'No posts selected yet.', 'mlyn-social-feed-curator' ); ?>">
					<section>
						<h2><?php esc_html_e( 'Selected order', 'mlyn-social-feed-curator' ); ?></h2>
						<p class="description"><?php esc_html_e( 'Drag selected posts into the desired order. This order is used by both curated modes.', 'mlyn-social-feed-curator' ); ?></p>
						<div id="msfc-selected-list" class="msfc-media-list msfc-selected-list" data-empty-label="<?php esc_attr_e( 'No posts selected yet.', 'mlyn-social-feed-curator' ); ?>">
							<?php foreach ( $settings['selected_ids'] as $selected_id ) : ?>
								<?php $this->render_media_card( $media_by_id[ $selected_id ] ?? array( 'id' => $selected_id ), true ); ?>
							<?php endforeach; ?>
						</div>
					</section>

					<section>
						<h2><?php esc_html_e( 'Recent Instagram posts', 'mlyn-social-feed-curator' ); ?></h2>
						<p class="description">
							<?php esc_html_e( 'Choose from up to 33 recent posts retrieved through Social Feed Gallery.', 'mlyn-social-feed-curator' ); ?>
							<?php if ( $settings['account_id'] ) : ?>
								<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=msfc_refresh_media' ), 'msfc_refresh_media' ) ); ?>"><?php esc_html_e( 'Refresh posts', 'mlyn-social-feed-curator' ); ?></a>
							<?php endif; ?>
						</p>
						<div id="msfc-available-list" class="msfc-media-list">
							<?php foreach ( $media as $item ) : ?>
								<?php if ( ! in_array( (string) $item['id'], $settings['selected_ids'], true ) ) : ?>
									<?php $this->render_media_card( $item, false ); ?>
								<?php endif; ?>
							<?php endforeach; ?>
						</div>
					</section>
				</div>

				<?php submit_button( __( 'Save curation', 'mlyn-social-feed-curator' ) ); ?>
			</form>
		</div>
		<?php
	}

	private function render_media_card( array $item, bool $selected ): void {
		$id          = isset( $item['id'] ) ? (string) $item['id'] : '';
		$media       = isset( $item['media'] ) && is_array( $item['media'] ) ? $item['media'] : array();
		$image_url   = ! empty( $media['thumbnail'] ) ? $media['thumbnail'] : ( $media['url'] ?? '' );
		$description = isset( $item['media_description'] ) ? wp_strip_all_tags( $item['media_description'] ) : '';
		?>
		<article class="msfc-media-card<?php echo $selected ? ' is-selected' : ''; ?>" data-media-id="<?php echo esc_attr( $id ); ?>" <?php echo $selected ? 'draggable="true"' : ''; ?>>
			<div class="msfc-media-preview">
				<?php if ( $image_url ) : ?>
					<img src="<?php echo esc_url( $image_url ); ?>" alt="" loading="lazy">
				<?php else : ?>
					<span class="dashicons dashicons-format-image" aria-hidden="true"></span>
				<?php endif; ?>
			</div>
			<div class="msfc-media-meta">
				<strong><?php echo esc_html( $description ? wp_html_excerpt( $description, 55, '…' ) : sprintf( __( 'Post %s', 'mlyn-social-feed-curator' ), $id ) ); ?></strong>
				<code><?php echo esc_html( $id ); ?></code>
			</div>
			<button type="button" class="button msfc-toggle-item"><?php echo esc_html( $selected ? __( 'Remove', 'mlyn-social-feed-curator' ) : __( 'Add', 'mlyn-social-feed-curator' ) ); ?></button>
		</article>
		<?php
	}

	public function save_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage these settings.', 'mlyn-social-feed-curator' ) );
		}

		check_admin_referer( 'msfc_save_settings' );

		$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'latest';
		if ( ! in_array( $mode, array( 'latest', 'curated', 'pinned' ), true ) ) {
			$mode = 'latest';
		}

		$account_id = isset( $_POST['account_id'] ) ? sanitize_text_field( wp_unslash( $_POST['account_id'] ) ) : '';
		$valid_ids  = wp_list_pluck( $this->get_accounts(), 'id' );
		$valid_ids  = array_map( 'strval', $valid_ids );
		if ( $account_id && ! in_array( $account_id, $valid_ids, true ) ) {
			$account_id = '';
		}

		$limit = isset( $_POST['limit'] ) ? absint( $_POST['limit'] ) : 5;
		$limit = max( 1, min( self::MAX_ITEMS, $limit ) );

		$selected_json = isset( $_POST['selected_ids'] ) ? wp_unslash( $_POST['selected_ids'] ) : '[]';
		$selected_ids  = json_decode( $selected_json, true );
		$selected_ids  = $this->sanitize_ids( is_array( $selected_ids ) ? $selected_ids : array() );

		update_option(
			self::SETTINGS_OPTION,
			array(
				'mode'         => $mode,
				'account_id'   => $account_id,
				'limit'        => $limit,
				'selected_ids' => $selected_ids,
			),
			false
		);

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => 'mlyn-social-feed-curator',
					'updated' => 1,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public function refresh_media(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to refresh these posts.', 'mlyn-social-feed-curator' ) );
		}

		check_admin_referer( 'msfc_refresh_media' );
		$settings = $this->get_settings();
		if ( $settings['account_id'] ) {
			delete_transient( $this->candidate_cache_key( $settings['account_id'] ) );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=mlyn-social-feed-curator' ) );
		exit;
	}

	public function prepare_media_request( $response, array $handler, WP_REST_Request $request ) {
		if ( ! $this->should_curate_request( $request ) || $response ) {
			return $response;
		}

		$settings = $this->get_settings();
		$current  = max( 1, absint( $request->get_param( 'limit' ) ) );
		$needed   = 'latest' === $settings['mode'] ? $settings['limit'] : self::MAX_ITEMS;
		$request->set_param( 'limit', max( $current, $needed ) );

		return $response;
	}

	public function curate_media_response( $response, $server, WP_REST_Request $request ) {
		if ( ! $this->should_curate_request( $request ) || ! $response instanceof WP_HTTP_Response ) {
			return $response;
		}

		$payload = $response->get_data();
		if ( ! is_array( $payload ) || ! isset( $payload['data'] ) || ! is_array( $payload['data'] ) ) {
			return $response;
		}

		$settings = $this->get_settings();
		$items    = array_values( $payload['data'] );
		$by_id    = array();
		foreach ( $items as $item ) {
			if ( isset( $item['id'] ) ) {
				$by_id[ (string) $item['id'] ] = $item;
			}
		}

		$selected = array();
		foreach ( $settings['selected_ids'] as $id ) {
			if ( isset( $by_id[ $id ] ) ) {
				$selected[] = $by_id[ $id ];
			}
		}

		switch ( $settings['mode'] ) {
			case 'curated':
				$curated = $selected ?: array_slice( $items, 0, $settings['limit'] );
				break;
			case 'pinned':
				$curated = $selected;
				$used    = array_fill_keys( $settings['selected_ids'], true );
				foreach ( $items as $item ) {
					$id = isset( $item['id'] ) ? (string) $item['id'] : '';
					if ( ! isset( $used[ $id ] ) ) {
						$curated[] = $item;
					}
					if ( count( $curated ) >= $settings['limit'] ) {
						break;
					}
				}
				break;
			case 'latest':
			default:
				$curated = array_slice( $items, 0, $settings['limit'] );
				break;
		}

		$curated = array_slice( $curated, 0, $settings['limit'] );
		$curated = apply_filters( 'mlyn_social_feed_curator_media', $curated, $items, $settings, $request );
		$payload['data'] = is_array( $curated ) ? array_values( $curated ) : array();

		if ( isset( $payload['paging'] ) && is_array( $payload['paging'] ) ) {
			$payload['paging']['next'] = '';
		}

		$response->set_data( $payload );
		return $response;
	}

	private function should_curate_request( WP_REST_Request $request ): bool {
		if ( self::ROUTE !== $request->get_route() || $request->get_param( 'after' ) ) {
			return false;
		}

		$settings = $this->get_settings();
		return '' !== $settings['account_id']
			&& $settings['account_id'] === (string) $request->get_param( 'account_id' );
	}

	private function get_settings(): array {
		$defaults = array(
			'mode'         => 'latest',
			'account_id'   => '',
			'limit'        => 5,
			'selected_ids' => array(),
		);
		$settings = wp_parse_args( get_option( self::SETTINGS_OPTION, array() ), $defaults );
		$settings['limit']        = max( 1, min( self::MAX_ITEMS, absint( $settings['limit'] ) ) );
		$settings['account_id']   = (string) $settings['account_id'];
		$settings['selected_ids'] = $this->sanitize_ids( (array) $settings['selected_ids'] );

		return apply_filters( 'mlyn_social_feed_curator_settings', $settings );
	}

	private function sanitize_ids( array $ids ): array {
		$clean = array();
		foreach ( $ids as $id ) {
			$id = trim( (string) $id );
			if ( preg_match( '/^[0-9]+$/', $id ) ) {
				$clean[] = $id;
			}
		}

		return array_values( array_unique( $clean ) );
	}

	private function get_accounts(): array {
		if ( ! $this->is_compatible() ) {
			return array();
		}

		$accounts = Accounts::instance()->get_all();
		return is_array( $accounts ) ? $accounts : array();
	}

	private function get_candidate_media( string $account_id ) {
		$cache_key = $this->candidate_cache_key( $account_id );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$account = Accounts::instance()->get( $account_id );
		if ( ! is_array( $account ) || empty( $account['access_token'] ) ) {
			return new \WP_Error( 'msfc_missing_account', __( 'The selected Social Feed Gallery account is unavailable.', 'mlyn-social-feed-curator' ) );
		}

		if ( 'PERSONAL' === ( $account['access_token_type'] ?? '' ) ) {
			$result = ( new Personal_User_Media() )->get_data( $account['access_token'], self::MAX_ITEMS, '', false, false );
		} else {
			$result = ( new Business_User_Media() )->get_data( $account['access_token'], $account_id, self::MAX_ITEMS, '', false, false );
		}

		if ( isset( $result['code'], $result['message'] ) ) {
			return new \WP_Error( 'msfc_instagram_error', sanitize_text_field( $result['message'] ) );
		}

		$items = isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : array();
		set_transient( $cache_key, $items, 10 * MINUTE_IN_SECONDS );
		return $items;
	}

	private function candidate_cache_key( string $account_id ): string {
		return 'msfc_candidates_' . md5( $account_id );
	}
}
