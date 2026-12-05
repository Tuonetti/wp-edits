<?php
/**
 * Settings → WP-Edits by Tuonetti.
 *
 * @package WP_Edits_By_Tuonetti
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The settings screen, with settings export and import.
 */
class WPE_Tuo_Settings_Page {
	const PAGE_SLUG = 'wpe-tuo-settings';

	/** Largest settings file that import accepts, in bytes. */
	const IMPORT_MAX_BYTES = 262144;

	public static function init() {
		add_action( 'admin_menu',             [ __CLASS__, 'menu' ] );
		add_action( 'admin_init',             [ __CLASS__, 'register_settings' ] );
		add_action( 'admin_enqueue_scripts',  [ __CLASS__, 'enqueue_assets' ], 5 );
		add_action( 'admin_post_wpe_tuo_export', [ __CLASS__, 'handle_export' ] );
		add_action( 'admin_post_wpe_tuo_import', [ __CLASS__, 'handle_import' ] );
		add_action( 'admin_notices',          [ __CLASS__, 'access_key_notice' ] );
	}

	/**
	 * Tell administrators once that the Coming Soon access key was replaced.
	 */
	public static function access_key_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! get_option( WPE_Tuo_Upgrade::KEY_NOTICE_OPTION ) ) {
			return;
		}
		delete_option( WPE_Tuo_Upgrade::KEY_NOTICE_OPTION );
		$url = admin_url( 'options-general.php?page=' . self::PAGE_SLUG );
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'WP-Edits by Tuonetti: the Coming Soon access key was the old shared default, so it has been replaced with a random one. Preview links that used the old key no longer work. The new key is in the settings.', 'wpe-tuo' ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Open settings', 'wpe-tuo' ) . '</a></p></div>';
	}

	public static function menu() {
		add_options_page(
			'WP-Edits by Tuonetti',
			'WP-Edits by Tuonetti',
			'manage_options',
			self::PAGE_SLUG,
			[ __CLASS__, 'render' ]
		);
	}

	/** Register a shared admin stylesheet handle so features can attach inline styles. */
	public static function enqueue_assets( $hook ) {
		wp_register_style( 'wpe-tuo-admin', false, [], WPE_TUO_VERSION );
		wp_enqueue_style( 'wpe-tuo-admin' );
	}

	public static function register_settings() {
		register_setting(
			'wpe_tuo_group',
			WPE_Tuo_Features::OPTION_KEY,
			[
				'type'              => 'array',
				'sanitize_callback' => [ __CLASS__, 'sanitize' ],
				'default'           => [ 'features' => [], 'feature_settings' => [] ],
			]
		);
	}

	public static function sanitize( $input ) {
		$clean = [ 'features' => [], 'feature_settings' => [] ];
		$all   = WPE_Tuo_Features::all();
		if ( ! is_array( $input ) ) {
			return $clean;
		}

		// --- Feature toggles ---
		if ( isset( $input['features'] ) && is_array( $input['features'] ) ) {
			foreach ( $all as $id => $def ) {
				$clean['features'][ $id ] = ! empty( $input['features'][ $id ] ) ? 1 : 0;
			}
		}

		// --- Feature-specific field values ---
		if ( isset( $input['feature_settings'] ) && is_array( $input['feature_settings'] ) ) {
			foreach ( $all as $id => $def ) {
				$raw = isset( $input['feature_settings'][ $id ] ) && is_array( $input['feature_settings'][ $id ] )
					? $input['feature_settings'][ $id ] : [];

				$clean['feature_settings'][ $id ] = [];

				foreach ( $def['fields'] as $field ) {
					$fid  = sanitize_key( $field['id'] ?? '' );
					if ( ! $fid ) continue;

					$val      = $raw[ $fid ] ?? null;
					$type     = $field['type'] ?? 'text';
					$sanitize = $field['sanitize'] ?? null;

					switch ( $type ) {
						case 'number':
							$num = is_numeric( $val ) ? (int) $val : (int) ( $field['default'] ?? 0 );
							if ( isset( $field['min'] ) ) {
								$num = max( (int) $field['min'], $num );
							}
							if ( isset( $field['max'] ) ) {
								$num = min( (int) $field['max'], $num );
							}
							$clean['feature_settings'][ $id ][ $fid ] = $num;
							break;

						case 'checkbox':
							$clean['feature_settings'][ $id ][ $fid ] = ! empty( $val ) ? 1 : 0;
							break;

						case 'select':
							// Whitelist against declared options
							$options = array_keys( (array) ( $field['options'] ?? [] ) );
							$val     = (string) $val;
							$clean['feature_settings'][ $id ][ $fid ] = in_array( $val, $options, true ) ? $val : ( (string) ( $field['default'] ?? '' ) );
							break;

						case 'text':
						case 'textarea':
						default:
							if ( $sanitize === 'url' ) {
								$clean['feature_settings'][ $id ][ $fid ] = esc_url_raw( (string) $val );
							} elseif ( $sanitize === 'text' ) {
								$text = sanitize_text_field( (string) $val );
								// Secret fields never stay empty: an empty value gets a random one.
								if ( '' === $text && ! empty( $field['random_if_empty'] ) ) {
									$text = WPE_Tuo_Upgrade::new_access_key();
								}
								$clean['feature_settings'][ $id ][ $fid ] = $text;
							} else {
								// Default: allow safe HTML (kses)
								$clean['feature_settings'][ $id ][ $fid ] = is_string( $val ) ? wp_kses_post( $val ) : '';
							}
							break;
					}
				}
			}
		}

		return $clean;
	}

	// -------------------------------------------------------------------------
	// Export / Import
	// -------------------------------------------------------------------------

	public static function handle_export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'wpe-tuo' ), '', [ 'response' => 403 ] );
		}
		check_admin_referer( 'wpe_tuo_export' );

		$all_opts = WPE_Tuo_Features::get_options();
		$opts     = [
			'features'         => $all_opts['features'],
			'feature_settings' => $all_opts['feature_settings'],
		];
		// Secrets stay on the site: the Coming Soon access key is not exported.
		unset( $opts['feature_settings']['coming_soon']['access_key'] );

		$json     = wp_json_encode( $opts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
		$filename = 'wpe-tuo-settings-' . gmdate( 'Y-m-d' ) . '.json';

		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . strlen( $json ) );
		header( 'Cache-Control: no-cache' );
		echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw JSON file download.
		exit;
	}

	public static function handle_import() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'wpe-tuo' ), '', [ 'response' => 403 ] );
		}
		check_admin_referer( 'wpe_tuo_import' );

		$redirect_base = admin_url( 'options-general.php?page=' . self::PAGE_SLUG );

		$file = $_FILES['wpe_settings_file'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked below, only read as JSON.
		if ( ! is_array( $file ) || ! empty( $file['error'] ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] )
			|| (int) $file['size'] <= 0 || (int) $file['size'] > self::IMPORT_MAX_BYTES ) {
			wp_safe_redirect( $redirect_base . '&import=error' );
			exit;
		}

		$raw  = file_get_contents( $file['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- local uploaded file.
		$data = json_decode( (string) $raw, true );

		if ( ! is_array( $data ) ) {
			wp_safe_redirect( $redirect_base . '&import=error' );
			exit;
		}

		// Keep this site's own Coming Soon access key; an import never sets it.
		$current = WPE_Tuo_Features::get_feature_settings( 'coming_soon' );
		if ( isset( $current['access_key'] ) ) {
			$data['feature_settings']['coming_soon']['access_key'] = $current['access_key'];
		} else {
			unset( $data['feature_settings']['coming_soon']['access_key'] );
		}

		$clean = self::sanitize( $data );
		update_option( WPE_Tuo_Features::OPTION_KEY, $clean );

		wp_safe_redirect( $redirect_base . '&import=success' );
		exit;
	}

	// -------------------------------------------------------------------------
	// Render
	// -------------------------------------------------------------------------

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) return;

		$opts = WPE_Tuo_Features::get_options();
		$all  = WPE_Tuo_Features::all();

		// Import/export notices
		if ( isset( $_GET['import'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- display only.
			$ok   = 'success' === $_GET['import']; // phpcs:ignore WordPress.Security.NonceVerification
			$type = $ok ? 'updated' : 'error';
			$msg  = $ok
				? __( 'Settings imported successfully.', 'wpe-tuo' )
				: __( 'Import failed — invalid or empty file.', 'wpe-tuo' );
			echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
		}
		?>
		<div class="wrap">
			<h1>WP-Edits by Tuonetti</h1>

			<?php /* ---- Plugin settings ---- */ ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'wpe_tuo_group' ); ?>

				<h2><?php esc_html_e( 'Features', 'wpe-tuo' ); ?></h2>
				<table class="form-table" role="presentation">
					<tbody>
					<?php if ( empty( $all ) ) : ?>
						<tr><th scope="row">Features</th><td><?php esc_html_e( 'No features found.', 'wpe-tuo' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $all as $id => $def ) :
							$enabled  = ! empty( $opts['features'][ $id ] );
							$settings = $opts['feature_settings'][ $id ] ?? [];
						?>
							<tr>
								<th scope="row">
									<label for="wpe-feature-<?php echo esc_attr( $id ); ?>">
										<?php echo esc_html( $def['title'] ); ?>
									</label>
								</th>
								<td>
									<label>
										<input
											type="checkbox"
											name="<?php echo esc_attr( WPE_Tuo_Features::OPTION_KEY ); ?>[features][<?php echo esc_attr( $id ); ?>]"
											id="wpe-feature-<?php echo esc_attr( $id ); ?>"
											value="1"
											<?php checked( $enabled ); ?>
										/>
										<?php esc_html_e( 'Enable', 'wpe-tuo' ); ?>
									</label>

									<?php if ( ! empty( $def['description'] ) ) : ?>
										<p class="description"><?php echo esc_html( $def['description'] ); ?></p>
									<?php endif; ?>

									<?php if ( ! empty( $def['fields'] ) ) : ?>
										<div style="margin:10px 0 0;padding:12px;border:1px solid #dcdcde;background:#f9f9f9;">
											<?php foreach ( $def['fields'] as $field ) :
												$fid   = sanitize_key( $field['id'] ?? '' );
												if ( ! $fid ) continue;
												$label = $field['label'] ?? $fid;
												$type  = $field['type'] ?? 'text';
												$val   = $settings[ $fid ] ?? ( $field['default'] ?? '' );
												$name  = WPE_Tuo_Features::OPTION_KEY . "[feature_settings][$id][$fid]";
											?>
												<p>
													<?php if ( $type !== 'checkbox' ) : ?>
														<label><strong><?php echo esc_html( $label ); ?></strong></label><br/>
													<?php endif; ?>
													<?php
													switch ( $type ) {
														case 'textarea':
															echo '<textarea name="' . esc_attr( $name ) . '" rows="4" style="width:100%;">' . esc_textarea( (string) $val ) . '</textarea>';
															break;

														case 'number':
															echo '<input type="number" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $val ) . '"'
																. ( isset( $field['min'] ) ? ' min="' . esc_attr( (string) $field['min'] ) . '"' : '' )
																. ( isset( $field['max'] ) ? ' max="' . esc_attr( (string) $field['max'] ) . '"' : '' )
																. ' />';
															break;

														case 'select':
															echo '<select name="' . esc_attr( $name ) . '">';
															foreach ( (array) ( $field['options'] ?? [] ) as $k => $lbl ) {
																echo '<option value="' . esc_attr( $k ) . '" ' . selected( (string) $val, (string) $k, false ) . '>' . esc_html( $lbl ) . '</option>';
															}
															echo '</select>';
															break;

														case 'checkbox':
															echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( ! empty( $val ), true, false ) . ' /> ' . esc_html( $label ) . '</label>';
															break;

														case 'text':
														default:
															echo '<input type="text" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $val ) . '" style="width:100%;" />';
															break;
													}
													if ( ! empty( $field['help'] ) ) {
														echo '<br/><span class="description">' . esc_html( $field['help'] ) . '</span>';
													}
													?>
												</p>
											<?php endforeach; ?>
										</div>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>

				<?php submit_button(); ?>
			</form>

			<?php /* ---- Export / Import ---- */ ?>
			<hr/>
			<h2><?php esc_html_e( 'Export / Import Settings', 'wpe-tuo' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Export your feature configuration as JSON to back it up or copy it to another site. The Coming Soon access key is never exported, and an import keeps this site\'s own key.', 'wpe-tuo' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:16px;">
				<input type="hidden" name="action" value="wpe_tuo_export" />
				<?php wp_nonce_field( 'wpe_tuo_export' ); ?>
				<?php submit_button( __( 'Export Settings', 'wpe-tuo' ), 'secondary', 'submit', false ); ?>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" style="display:inline-block;">
				<input type="hidden" name="action" value="wpe_tuo_import" />
				<?php wp_nonce_field( 'wpe_tuo_import' ); ?>
				<input type="file" name="wpe_settings_file" accept=".json" required style="vertical-align:middle;" />
				<?php submit_button( __( 'Import Settings', 'wpe-tuo' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}
}

WPE_Tuo_Settings_Page::init();
