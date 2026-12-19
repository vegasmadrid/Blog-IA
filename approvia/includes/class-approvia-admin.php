<?php
/**
 * Página de ajustes en el escritorio de WordPress.
 *
 * @package Approvia
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ajustes > Approvia.
 */
class Approvia_Admin {

	const PAGE = 'approvia';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_approvia_generate_now', array( __CLASS__, 'generate_now' ) );
		add_action( 'admin_post_approvia_test_connection', array( __CLASS__, 'test_connection' ) );
		add_action( 'admin_post_approvia_resend_email', array( __CLASS__, 'resend_email' ) );
		add_action( 'admin_post_approvia_autofill', array( __CLASS__, 'autofill' ) );
		add_action( 'admin_post_approvia_test_image', array( __CLASS__, 'test_image' ) );
		add_action( 'admin_post_approvia_autofill_undo', array( __CLASS__, 'autofill_undo' ) );
		add_action( 'admin_post_approvia_after_save', array( __CLASS__, 'after_save' ) );
		add_filter( 'wp_redirect', array( __CLASS__, 'redirect_after_save' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( APPROVIA_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_policy' ) );
	}

	/**
	 * CSS y JS de la página de ajustes.
	 *
	 * @param string $hook Pantalla actual.
	 */
	public static function assets( $hook ) {
		if ( 'settings_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'approvia-admin', APPROVIA_URL . 'assets/admin.css', array(), APPROVIA_VERSION );
		wp_enqueue_script( 'approvia-admin', APPROVIA_URL . 'assets/admin.js', array(), APPROVIA_VERSION, true );
	}

	/**
	 * Avisos: migración desde "Blog con IA" y plugin antiguo todavía activo.
	 */
	public static function notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( class_exists( 'BIA_Generator' ) ) {
			echo '<div class="notice notice-warning"><p>' . wp_kses_post(
				sprintf(
					/* translators: %s: Plugins screen URL. */
					__( '<strong>Approvia</strong> has imported the settings of the old "Blog con IA" / "Blog IA con Gemini" plugin. <a href="%s">Deactivate the old plugin</a> so posts are not generated twice.', 'approvia' ),
					esc_url( admin_url( 'plugins.php' ) )
				)
			) . '</p></div>';
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'plugins' === $screen->id && '' === Approvia_AI::key() ) {
			echo '<div class="notice notice-info"><p>' . wp_kses_post(
				sprintf(
					/* translators: %s: settings URL. */
					__( 'Thanks for installing <strong>Approvia</strong>! <a href="%s">Choose your AI and paste a free API key</a> to start receiving daily posts for approval.', 'approvia' ),
					esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) )
				)
			) . '</p></div>';
		}
	}

	/**
	 * Texto sugerido para la política de privacidad.
	 */
	public static function privacy_policy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			'Approvia',
			wp_kses_post(
				'<p>' . __( 'This site uses the Approvia plugin to draft blog posts with artificial intelligence. When a post is generated, the site sends the topic, the blog settings and, when the "fill in from my website" feature is used, public text from this website to the AI provider chosen by the administrator (for example Google Gemini, Groq, Mistral, OpenRouter, DeepSeek, OpenAI or Anthropic). Image descriptions or search terms may be sent to Cloudflare, Google, Pixabay, Openverse or Pexels to create or find the featured image. No personal data of visitors is sent to these services.', 'approvia' ) . '</p>'
			)
		);
	}

	/**
	 * Menú.
	 */
	public static function menu() {
		add_options_page( __( 'Approvia', 'approvia' ), __( 'Approvia', 'approvia' ), 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
	}

	/**
	 * Enlace "Ajustes" en la lista de plugins.
	 *
	 * @param array $links Enlaces.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'approvia' ) . '</a>' );
		return $links;
	}

	/**
	 * Registra la opción.
	 */
	public static function register() {
		register_setting(
			'approvia_settings_group',
			Approvia_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Approvia_Settings', 'sanitize' ),
				'default'           => Approvia_Settings::defaults(),
			)
		);
	}

	/**
	 * Redirige de vuelta a la página con un aviso.
	 *
	 * @param string $type    success|error.
	 * @param string $message Mensaje.
	 */
	private static function back( $type, $message ) {
		set_transient(
			'approvia_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			60
		);
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE ) );
		exit;
	}

	/**
	 * Acciones que se lanzan desde botones del formulario de ajustes. Esos botones
	 * guardan primero los ajustes (claves incluidas) y después ejecutan la acción.
	 *
	 * @return string[]
	 */
	private static function after_save_actions() {
		return array( 'test_connection', 'test_image', 'autofill' );
	}

	/**
	 * Tras guardar en options.php, si se pulsó un botón de prueba, redirige a la acción.
	 *
	 * @param string $location Destino.
	 * @return string
	 */
	public static function redirect_after_save( $location ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- options.php ya ha comprobado el nonce del formulario.
		if ( empty( $_POST['option_page'] ) || 'approvia_settings_group' !== $_POST['option_page'] || empty( $_POST['approvia_after_save'] ) ) {
			return $location;
		}
		$do = sanitize_key( wp_unslash( $_POST['approvia_after_save'] ) );
		// phpcs:enable
		if ( ! in_array( $do, self::after_save_actions(), true ) || ! current_user_can( 'manage_options' ) ) {
			return $location;
		}
		return add_query_arg(
			array(
				'action'   => 'approvia_after_save',
				'do'       => $do,
				'_wpnonce' => wp_create_nonce( 'approvia_after_save_' . $do ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Ejecuta la acción pedida después de guardar.
	 */
	public static function after_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'approvia' ) );
		}
		$do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		if ( ! in_array( $do, self::after_save_actions(), true ) ) {
			wp_die( esc_html__( 'Invalid action.', 'approvia' ) );
		}
		check_admin_referer( 'approvia_after_save_' . $do );
		call_user_func( array( __CLASS__, 'do_' . $do ) );
	}

	/**
	 * Botón "Generar ahora".
	 */
	public static function generate_now() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'approvia' ) );
		}
		check_admin_referer( 'approvia_generate_now' );
		$topic  = isset( $_POST['approvia_topic'] ) ? sanitize_text_field( wp_unslash( $_POST['approvia_topic'] ) ) : '';
		$result = Approvia_Generator::run( $topic );
		if ( is_wp_error( $result ) ) {
			self::back( 'error', $result->get_error_message() );
		}
		/* translators: 1: título, 2: email. */
		self::back( 'success', sprintf( __( 'Post "%1$s" generated and sent to %2$s for review.', 'approvia' ), get_the_title( $result ), Approvia_Settings::review_email() ) );
	}

	/**
	 * Botón "Probar conexión".
	 */
	public static function test_connection() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'approvia' ) );
		}
		check_admin_referer( 'approvia_test_connection' );
		self::do_test_connection();
	}

	/**
	 * Prueba la conexión con la IA de texto (con los ajustes ya guardados).
	 */
	private static function do_test_connection() {
		$result = Approvia_AI::test();
		if ( is_wp_error( $result ) ) {
			self::back( 'error', $result->get_error_message() );
		}
		/* translators: 1: proveedor, 2: modelo. */
		self::back( 'success', sprintf( __( 'Connection to %1$s (%2$s) works.', 'approvia' ), Approvia_AI::label(), Approvia_AI::model() ) );
	}

	/**
	 * Botón "Autocompletar con IA": lee la web y rellena los ajustes de contenido.
	 */
	public static function autofill() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'approvia' ) );
		}
		check_admin_referer( 'approvia_autofill' );
		self::do_autofill();
	}

	/**
	 * Lee la web y rellena los ajustes de contenido (con los ajustes ya guardados).
	 */
	private static function do_autofill() {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		$url       = isset( $_POST['approvia_site_url'] ) ? esc_url_raw( wp_unslash( $_POST['approvia_site_url'] ) ) : home_url( '/' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- comprobado antes.
		$suggested = Approvia_Site_Analyzer::suggest( $url );
		if ( is_wp_error( $suggested ) ) {
			self::back( 'error', $suggested->get_error_message() );
		}
		if ( ! $suggested ) {
			self::back( 'error', __( 'The AI returned no suggestions.', 'approvia' ) );
		}
		// Copia de seguridad de los valores actuales para poder deshacer.
		$current = Approvia_Settings::all();
		update_option( 'approvia_settings_backup', array_intersect_key( $current, $suggested ), false );
		Approvia_Site_Analyzer::apply( $suggested );
		/* translators: %s: URL. */
		Approvia_Logger::log( 'info', sprintf( __( 'Content settings filled in automatically from %s.', 'approvia' ), $url ? $url : home_url( '/' ) ) );
		self::back( 'success', __( 'I read your website and filled in topic, audience, subjects, keywords, tone, language, instructions and image style. Review and adjust them if you like, then click "Save settings".', 'approvia' ) );
	}

	/**
	 * Botón "Probar generación de imagen" (Cloudflare): genera una imagen de prueba
	 * y la guarda en la Biblioteca de medios.
	 */
	public static function test_image() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'approvia' ) );
		}
		check_admin_referer( 'approvia_test_image' );
		self::do_test_image();
	}

	/**
	 * Genera una imagen de prueba (con los ajustes ya guardados).
	 */
	private static function do_test_image() {
		$settings = Approvia_Settings::all();
		$prompt   = 'A bright, modern school library with bookshelves and tables, natural light, photorealistic, no people, no text. ' . $settings['image_style'];
		if ( ! Approvia_Settings::image_uses_ai( $settings ) ) {
			self::back( 'error', __( 'To test, first choose "Cloudflare Workers AI" or "Google Gemini" under "Featured image".', 'approvia' ) );
		}
		$image    = 'cloudflare' === $settings['image_mode']
			? Approvia_Image::cloudflare_image( $prompt, $settings )
			: ( new Approvia_Gemini_Client( Approvia_Settings::api_key() ) )->generate_image( $settings['image_model'], $prompt, $settings['image_aspect'] );
		if ( is_wp_error( $image ) ) {
			self::back( 'error', $image->get_error_message() );
		}
		$ext    = 'image/png' === $image['mime'] ? 'png' : ( 'image/webp' === $image['mime'] ? 'webp' : 'jpg' );
		$upload = wp_upload_bits( 'prueba-imagen-ia-' . gmdate( 'Ymd-His' ) . '.' . $ext, null, $image['data'] );
		if ( ! empty( $upload['error'] ) ) {
			self::back( 'error', $upload['error'] );
		}
		$id = wp_insert_attachment(
			array(
				'post_mime_type' => $image['mime'],
				'post_title'     => __( 'AI image test', 'approvia' ),
				'post_status'    => 'inherit',
			),
			$upload['file']
		);
		if ( ! is_wp_error( $id ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
			wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
		}
		/* translators: %s: URL de la imagen. */
		self::back( 'success', sprintf( __( 'Test image generated. It is in the Media Library: %s', 'approvia' ), $upload['url'] ) );
	}

	/**
	 * Deshacer el autocompletado.
	 */
	public static function autofill_undo() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'approvia' ) );
		}
		check_admin_referer( 'approvia_autofill_undo' );
		$backup = get_option( 'approvia_settings_backup' );
		if ( ! is_array( $backup ) || ! $backup ) {
			self::back( 'error', __( 'There is nothing to undo.', 'approvia' ) );
		}
		update_option( Approvia_Settings::OPTION, array_merge( Approvia_Settings::all(), $backup ) );
		delete_option( 'approvia_settings_backup' );
		self::back( 'success', __( 'Previous values restored.', 'approvia' ) );
	}

	/**
	 * Reenviar el email de revisión de una entrada.
	 */
	public static function resend_email() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'approvia' ) );
		}
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( 'approvia_resend_' . $post_id );
		$ok = Approvia_Review::send_review_email( $post_id );
		self::back( $ok ? 'success' : 'error', $ok ? __( 'Review email sent again.', 'approvia' ) : __( 'The email could not be sent.', 'approvia' ) );
	}

	/**
	 * Campo de clave secreta (no se muestra el valor guardado).
	 *
	 * @param string $id        ID del input.
	 * @param string $field     Atributo name.
	 * @param bool   $has_value ¿Hay una clave guardada?
	 * @param string $const     Constante de wp-config.php que la sustituye.
	 * @param string $clear     Atributo name de la casilla "Borrar".
	 * @param string $help      Ayuda (HTML permitido).
	 */
	private static function secret_field( $id, $field, $has_value, $const, $clear, $help = '' ) {
		if ( $const && defined( $const ) && constant( $const ) ) {
			/* translators: %s: nombre de la constante. */
			echo '<p>' . esc_html( sprintf( __( 'Using the %s constant defined in wp-config.php.', 'approvia' ), $const ) ) . '</p>';
			return;
		}
		printf(
			'<input type="password" id="%1$s" class="regular-text" name="%2$s" value="" autocomplete="new-password" placeholder="%3$s" />',
			esc_attr( $id ),
			esc_attr( $field ),
			$has_value ? esc_attr__( '•••••••• saved (leave empty to keep it)', 'approvia' ) : ''
		);
		if ( $has_value ) {
			printf( ' <label><input type="checkbox" name="%s" value="1" /> %s</label>', esc_attr( $clear ), esc_html__( 'Delete', 'approvia' ) );
		}
		if ( $help ) {
			echo '<p class="description">' . wp_kses_post( $help ) . '</p>';
		}
	}

	/**
	 * Pinta la página.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s      = Approvia_Settings::all();
		$name   = Approvia_Settings::OPTION;
		$notice = get_transient( 'approvia_notice_' . get_current_user_id() );
		if ( $notice ) {
			delete_transient( 'approvia_notice_' . get_current_user_id() );
		}
		$next    = wp_next_scheduled( Approvia_Cron::DAILY );
		$pkeys   = is_array( $s['provider_keys'] ) ? $s['provider_keys'] : array();
		$pmodels = is_array( $s['provider_models'] ) ? $s['provider_models'] : array();
		$modes   = self::image_modes();
		?>
		<div class="wrap approvia-settings">
			<h1><?php esc_html_e( 'Approvia', 'approvia' ); ?></h1>

			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo 'error' === $notice['type'] ? 'error' : 'success'; ?> is-dismissible"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
			<?php endif; ?>

			<div class="approvia-section">
				<h2><?php esc_html_e( 'Summary', 'approvia' ); ?></h2>
				<table class="approvia-status" role="presentation">
					<tr><th scope="row"><?php esc_html_e( 'Daily generation', 'approvia' ); ?></th><td>
						<?php
						if ( $s['enabled'] && $next ) {
							/* translators: %s: fecha. */
							echo esc_html( sprintf( __( 'On. Next run: %s', 'approvia' ), wp_date( 'j M Y H:i', $next ) ) );
						} else {
							esc_html_e( 'Off (turn it on in "4. Schedule and review")', 'approvia' );
						}
						?>
					</td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Text', 'approvia' ); ?></th><td><?php echo esc_html( Approvia_AI::label() . ' · ' . Approvia_AI::model() ); ?><?php echo '' === Approvia_AI::key() ? ' — <strong style="color:#b32d2e">' . esc_html__( 'missing API key', 'approvia' ) . '</strong>' : ''; ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Featured image', 'approvia' ); ?></th><td><?php echo esc_html( $modes[ $s['image_mode'] ] ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'SEO plugin', 'approvia' ); ?></th><td><?php echo esc_html( Approvia_SEO::active_plugin_label() ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Review emails go to', 'approvia' ); ?></th><td><?php echo esc_html( Approvia_Settings::review_email() ); ?></td></tr>
				</table>
				<?php if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) : ?>
					<p><?php esc_html_e( 'DISABLE_WP_CRON is set: make sure a real server cron calls wp-cron.php.', 'approvia' ); ?></p>
				<?php endif; ?>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'approvia_settings_group' ); ?>
				<?php // Botón por defecto al pulsar Intro en un campo: solo guarda (los de prueba van después). ?>
				<button type="submit" tabindex="-1" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden"><?php esc_html_e( 'Save settings', 'approvia' ); ?></button>

				<!-- 1. IA para los textos -->
				<div class="approvia-section">
					<h2><?php esc_html_e( '1. AI that writes the posts', 'approvia' ); ?></h2>
					<p class="approvia-intro"><?php esc_html_e( 'Choose which AI writes your posts and paste its API key. Prices and free limits change often: check them when you create the key.', 'approvia' ); ?></p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="approvia_text_provider"><?php esc_html_e( 'Provider', 'approvia' ); ?></label></th>
							<td>
								<select id="approvia_text_provider" name="<?php echo esc_attr( $name ); ?>[text_provider]">
									<?php foreach ( Approvia_AI::providers() as $pid => $pdata ) : ?>
										<option value="<?php echo esc_attr( $pid ); ?>" <?php selected( $s['text_provider'], $pid ); ?>><?php echo esc_html( $pdata['label'] ); ?></option>
									<?php endforeach; ?>
								</select>
								<?php foreach ( Approvia_AI::providers() as $pid => $pdata ) : ?>
									<p class="description" data-text="<?php echo esc_attr( $pid ); ?>"><?php echo esc_html( $pdata['note'] ); ?> <a href="<?php echo esc_url( $pdata['key_url'] ); ?>" target="_blank" rel="noopener"><?php echo 'wordpress' === $pid ? esc_html__( 'Open Connectors', 'approvia' ) : esc_html__( 'Get a key', 'approvia' ); ?></a></p>
								<?php endforeach; ?>
							</td>
						</tr>
						<tr data-text="gemini">
							<th scope="row"><label for="approvia_api_key"><?php esc_html_e( 'Google Gemini API key', 'approvia' ); ?></label></th>
							<td><?php self::secret_field( 'approvia_api_key', $name . '[api_key]', (bool) $s['api_key'], 'APPROVIA_GEMINI_API_KEY', $name . '[api_key_clear]', __( 'Free at <a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener">Google AI Studio</a>. It also works for images if you choose Gemini in section 2.', 'approvia' ) ); ?></td>
						</tr>
						<tr data-text="gemini">
							<th scope="row"><label for="approvia_text_model"><?php esc_html_e( 'Model', 'approvia' ); ?></label></th>
							<td>
								<input type="text" id="approvia_text_model" class="regular-text" list="approvia_text_models" name="<?php echo esc_attr( $name ); ?>[text_model]" value="<?php echo esc_attr( $s['text_model'] ); ?>" />
								<datalist id="approvia_text_models"><?php foreach ( Approvia_AI::providers()['gemini']['models'] as $m ) : ?><option value="<?php echo esc_attr( $m ); ?>"><?php endforeach; ?></datalist>
							</td>
						</tr>
						<?php
						foreach ( Approvia_AI::providers() as $pid => $pdata ) :
							if ( 'gemini' === $pid || 'wordpress' === $pid ) {
								continue;
							}
							?>
							<tr data-text="<?php echo esc_attr( $pid ); ?>">
								<th scope="row"><label for="approvia_key_<?php echo esc_attr( $pid ); ?>"><?php /* translators: %s: proveedor. */ echo esc_html( sprintf( __( '%s API key', 'approvia' ), $pdata['label'] ) ); ?></label></th>
								<td><?php self::secret_field( 'approvia_key_' . $pid, $name . '[provider_keys][' . $pid . ']', ! empty( $pkeys[ $pid ] ), 'APPROVIA_' . strtoupper( $pid ) . '_API_KEY', $name . '[provider_keys_clear][' . $pid . ']' ); ?></td>
							</tr>
							<tr data-text="<?php echo esc_attr( $pid ); ?>">
								<th scope="row"><label for="approvia_model_<?php echo esc_attr( $pid ); ?>"><?php esc_html_e( 'Model', 'approvia' ); ?></label></th>
								<td>
									<input type="text" id="approvia_model_<?php echo esc_attr( $pid ); ?>" class="regular-text" list="approvia_models_<?php echo esc_attr( $pid ); ?>" name="<?php echo esc_attr( $name ); ?>[provider_models][<?php echo esc_attr( $pid ); ?>]" value="<?php echo esc_attr( ! empty( $pmodels[ $pid ] ) ? $pmodels[ $pid ] : $pdata['model'] ); ?>" />
									<datalist id="approvia_models_<?php echo esc_attr( $pid ); ?>"><?php foreach ( $pdata['models'] as $m ) : ?><option value="<?php echo esc_attr( $m ); ?>"><?php endforeach; ?></datalist>
								</td>
							</tr>
						<?php endforeach; ?>
						<tr>
							<th scope="row"></th>
							<td><button type="submit" name="approvia_after_save" value="test_connection" class="button"><?php esc_html_e( 'Save and test connection', 'approvia' ); ?></button> <span class="description"><?php esc_html_e( 'Saves the key and every setting on this page, then checks that the AI responds.', 'approvia' ); ?></span></td>
						</tr>
					</table>
				</div>

				<!-- 2. Imagen destacada -->
				<div class="approvia-section">
					<h2><?php esc_html_e( '2. Featured image', 'approvia' ); ?></h2>
					<p class="approvia-intro"><?php esc_html_e( 'How each post gets its image. It is always saved to the Media Library with an SEO-friendly file name and alt text.', 'approvia' ); ?></p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="approvia_image_mode"><?php esc_html_e( 'Image source', 'approvia' ); ?></label></th>
							<td>
								<select id="approvia_image_mode" name="<?php echo esc_attr( $name ); ?>[image_mode]">
									<?php foreach ( $modes as $mid => $mlabel ) : ?>
										<option value="<?php echo esc_attr( $mid ); ?>" <?php selected( $s['image_mode'], $mid ); ?>><?php echo esc_html( $mlabel ); ?></option>
									<?php endforeach; ?>
								</select>
								<p class="description" data-image="cloudflare"><?php esc_html_e( 'Free: 10,000 "neurons" a day with a free Cloudflare account (your site does not need to be on Cloudflare and no card is required).', 'approvia' ); ?></p>
								<p class="description" data-image="gemini"><?php esc_html_e( 'Paid: requires billing enabled in Google AI Studio (a few cents per image). Uses the Gemini key.', 'approvia' ); ?></p>
								<p class="description" data-image="stock"><?php esc_html_e( 'Free: finds a real photo on Pixabay, Openverse or Pexels and adds the author credit when required.', 'approvia' ); ?></p>
								<p class="description" data-image="none"><?php esc_html_e( 'The post arrives without an image and you add one before approving it.', 'approvia' ); ?></p>
							</td>
						</tr>

						<tr data-image="cloudflare">
							<th scope="row"><label for="approvia_cf_account"><?php esc_html_e( 'Cloudflare account ID', 'approvia' ); ?></label></th>
							<td>
								<?php if ( defined( 'APPROVIA_CLOUDFLARE_ACCOUNT_ID' ) && APPROVIA_CLOUDFLARE_ACCOUNT_ID ) : ?>
									<p><?php esc_html_e( 'Using the APPROVIA_CLOUDFLARE_ACCOUNT_ID constant defined in wp-config.php.', 'approvia' ); ?></p>
								<?php else : ?>
									<input type="text" id="approvia_cf_account" class="regular-text code" name="<?php echo esc_attr( $name ); ?>[cloudflare_account]" value="<?php echo esc_attr( $s['cloudflare_account'] ); ?>" placeholder="0123456789abcdef0123456789abcdef" />
								<?php endif; ?>
								<p class="description"><?php echo wp_kses_post( __( 'Sign up for a free Cloudflare account (no card needed). The 32-character account ID is under <em>AI &gt; Workers AI &gt; Use REST API</em>.', 'approvia' ) ); ?></p>
							</td>
						</tr>
						<tr data-image="cloudflare">
							<th scope="row"><label for="approvia_cf_token"><?php esc_html_e( 'Cloudflare API token', 'approvia' ); ?></label></th>
							<td><?php self::secret_field( 'approvia_cf_token', $name . '[cloudflare_token]', (bool) $s['cloudflare_token'], 'APPROVIA_CLOUDFLARE_API_TOKEN', $name . '[cloudflare_token_clear]', __( 'On the same page: "Create a Workers AI API Token".', 'approvia' ) ); ?></td>
						</tr>
						<tr data-image="cloudflare">
							<th scope="row"><label for="approvia_cf_model"><?php esc_html_e( 'Model', 'approvia' ); ?></label></th>
							<td>
								<select id="approvia_cf_model" name="<?php echo esc_attr( $name ); ?>[cloudflare_model]">
									<?php foreach ( Approvia_Image::cloudflare_models() as $mid => $mlabel ) : ?>
										<option value="<?php echo esc_attr( $mid ); ?>" <?php selected( $s['cloudflare_model'], $mid ); ?>><?php echo esc_html( $mlabel ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>

						<tr data-image="gemini" data-gemini-key-image="1">
							<th scope="row"><label for="approvia_api_key_img"><?php esc_html_e( 'Google Gemini API key', 'approvia' ); ?></label></th>
							<td><?php self::secret_field( 'approvia_api_key_img', $name . '[api_key_img]', (bool) $s['api_key'], 'APPROVIA_GEMINI_API_KEY', $name . '[api_key_clear_img]', __( 'This is the same Gemini key used for text if you choose Gemini in section 1. Create it at <a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener">Google AI Studio</a> and enable billing there.', 'approvia' ) ); ?></td>
						</tr>
						<tr data-image="gemini">
							<th scope="row"><label for="approvia_image_model"><?php esc_html_e( 'Model', 'approvia' ); ?></label></th>
							<td>
								<input type="text" id="approvia_image_model" class="regular-text" list="approvia_image_models" name="<?php echo esc_attr( $name ); ?>[image_model]" value="<?php echo esc_attr( $s['image_model'] ); ?>" />
								<datalist id="approvia_image_models"><option value="gemini-3.1-flash-image"><option value="gemini-3.1-flash-lite-image"><option value="gemini-3-pro-image"></datalist>
							</td>
						</tr>

						<tr data-image="cloudflare gemini">
							<th scope="row"><label for="approvia_image_style"><?php esc_html_e( 'Image style', 'approvia' ); ?></label></th>
							<td><textarea id="approvia_image_style" class="large-text" rows="2" name="<?php echo esc_attr( $name ); ?>[image_style]"><?php echo esc_textarea( $s['image_style'] ); ?></textarea></td>
						</tr>
						<tr data-image="cloudflare gemini">
							<th scope="row"><label for="approvia_aspect"><?php esc_html_e( 'Aspect ratio', 'approvia' ); ?></label></th>
							<td>
								<select id="approvia_aspect" name="<?php echo esc_attr( $name ); ?>[image_aspect]">
									<?php foreach ( array( '16:9', '3:2', '4:3', '1:1' ) as $ratio ) : ?>
										<option value="<?php echo esc_attr( $ratio ); ?>" <?php selected( $s['image_aspect'], $ratio ); ?>><?php echo esc_html( $ratio ); ?></option>
									<?php endforeach; ?>
								</select>
								<span class="description"><?php esc_html_e( '(FLUX.1 schnell always generates square images)', 'approvia' ); ?></span>
							</td>
						</tr>
						<tr data-image="cloudflare gemini">
							<th scope="row"><?php esc_html_e( 'If the AI fails', 'approvia' ); ?></th>
							<td><label><input type="checkbox" id="approvia_stock_fallback" name="<?php echo esc_attr( $name ); ?>[stock_fallback]" value="1" <?php checked( $s['stock_fallback'] ); ?> /> <?php esc_html_e( 'Use a free stock photo instead (set up the photo libraries below)', 'approvia' ); ?></label></td>
						</tr>
						<tr data-image="cloudflare gemini">
							<th scope="row"></th>
							<td><button type="submit" name="approvia_after_save" value="test_image" class="button"><?php esc_html_e( 'Save and test image', 'approvia' ); ?></button> <span class="description"><?php esc_html_e( 'Saves the keys and every setting on this page, then generates a test image in the Media Library.', 'approvia' ); ?></span></td>
						</tr>

						<tr class="approvia-sub" data-stock="1"><th colspan="2"><h3><?php esc_html_e( 'Free photo libraries', 'approvia' ); ?></h3><p class="description" style="font-weight:normal"><?php esc_html_e( 'Tried in this order: Pixabay → Openverse → Pexels. Only the ones you set up are used; if one fails or finds nothing, the next one is tried.', 'approvia' ); ?></p></th></tr>
						<tr data-stock="1">
							<th scope="row"><label for="approvia_pixabay_key"><?php esc_html_e( 'Pixabay API key', 'approvia' ); ?></label></th>
							<td><?php self::secret_field( 'approvia_pixabay_key', $name . '[pixabay_api_key]', (bool) $s['pixabay_api_key'], 'APPROVIA_PIXABAY_API_KEY', $name . '[pixabay_api_key_clear]', __( 'Recommended. Free: create an account and copy your key at <a href="https://pixabay.com/api/docs/" target="_blank" rel="noopener">pixabay.com/api/docs</a>. No attribution required.', 'approvia' ) ); ?></td>
						</tr>
						<tr data-stock="1">
							<th scope="row"><?php esc_html_e( 'Openverse', 'approvia' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[use_openverse]" value="1" <?php checked( $s['use_openverse'] ); ?> /> <?php esc_html_e( 'Use Openverse (no key needed)', 'approvia' ); ?></label><p class="description"><?php esc_html_e( 'Creative Commons photos from WordPress.org that allow commercial use. Author and license credit is always added.', 'approvia' ); ?></p></td>
						</tr>
						<tr data-stock="1">
							<th scope="row"><label for="approvia_pexels_key"><?php esc_html_e( 'Pexels API key', 'approvia' ); ?></label></th>
							<td><?php self::secret_field( 'approvia_pexels_key', $name . '[pexels_api_key]', (bool) $s['pexels_api_key'], 'APPROVIA_PEXELS_API_KEY', $name . '[pexels_api_key_clear]', __( 'Optional. Only if you already have one (Pexels has paused new keys).', 'approvia' ) ); ?></td>
						</tr>
						<tr data-stock="1">
							<th scope="row"><?php esc_html_e( 'Photo credit', 'approvia' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[stock_credit]" value="1" <?php checked( $s['stock_credit'] ); ?> /> <?php esc_html_e( 'Add "Photo by … on …" at the end of the post', 'approvia' ); ?></label></td>
						</tr>
					</table>
				</div>

				<!-- 3. Contenido -->
				<div class="approvia-section">
					<h2><?php esc_html_e( '3. Content', 'approvia' ); ?></h2>
					<p class="approvia-intro"><?php esc_html_e( 'What the blog writes about and how. You can fill this in automatically by reading your website:', 'approvia' ); ?>
						<button type="submit" name="approvia_after_save" value="autofill" class="button button-small" data-approvia-confirm="<?php echo esc_attr( __( 'The settings on this page will be saved and the AI will read your website to replace topic, audience, subjects, keywords, tone, language, instructions and image style (you can undo it). Continue?', 'approvia' ) ); ?>\"><?php esc_html_e( 'Save and fill in from my website', 'approvia' ); ?></button>
						<?php if ( get_option( 'approvia_settings_backup' ) ) : ?>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=approvia_autofill_undo' ), 'approvia_autofill_undo' ) ); ?>"><?php esc_html_e( 'Undo the last autofill', 'approvia' ); ?></a>
						<?php endif; ?>
					</p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="approvia_site_niche"><?php esc_html_e( 'What your website is about', 'approvia' ); ?></label></th>
							<td><textarea id="approvia_site_niche" class="large-text" rows="3" name="<?php echo esc_attr( $name ); ?>[site_niche]" placeholder="<?php esc_attr_e( 'E.g.: Family-run bakery in Austin selling sourdough bread and pastries.', 'approvia' ); ?>"><?php echo esc_textarea( $s['site_niche'] ); ?></textarea></td>
						</tr>
						<tr>
							<th scope="row"><label for="approvia_audience"><?php esc_html_e( 'Target audience', 'approvia' ); ?></label></th>
							<td><input type="text" id="approvia_audience" class="large-text" name="<?php echo esc_attr( $name ); ?>[audience]" value="<?php echo esc_attr( $s['audience'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="approvia_topics"><?php esc_html_e( 'Subjects', 'approvia' ); ?></label></th>
							<td>
								<textarea id="approvia_topics" class="large-text" rows="6" name="<?php echo esc_attr( $name ); ?>[topics]" placeholder="<?php esc_attr_e( 'One per line', 'approvia' ); ?>"><?php echo esc_textarea( $s['topics'] ); ?></textarea>
								<fieldset>
									<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[topic_mode]" value="ai" <?php checked( $s['topic_mode'], 'ai' ); ?> /> <?php esc_html_e( 'Use them as general areas and let the AI pick a specific subject each day (recommended)', 'approvia' ); ?></label><br />
									<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[topic_mode]" value="rotate" <?php checked( $s['topic_mode'], 'rotate' ); ?> /> <?php esc_html_e( 'Use each line as the day\'s title, in order', 'approvia' ); ?></label><br />
									<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[topic_mode]" value="random" <?php checked( $s['topic_mode'], 'random' ); ?> /> <?php esc_html_e( 'Use each line as the day\'s title, at random', 'approvia' ); ?></label>
								</fieldset>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="approvia_keywords"><?php esc_html_e( 'Keywords', 'approvia' ); ?></label></th>
							<td><textarea id="approvia_keywords" class="large-text" rows="2" name="<?php echo esc_attr( $name ); ?>[keywords]"><?php echo esc_textarea( $s['keywords'] ); ?></textarea><p class="description"><?php esc_html_e( 'Optional. Comma separated.', 'approvia' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="approvia_tone"><?php esc_html_e( 'Tone', 'approvia' ); ?></label></th>
							<td>
								<input type="text" id="approvia_tone" class="regular-text" list="approvia_tones" name="<?php echo esc_attr( $name ); ?>[tone]" value="<?php echo esc_attr( $s['tone'] ); ?>" />
								<datalist id="approvia_tones"><option value="cercano y profesional"><option value="cálido y cercano"><option value="formal y técnico"><option value="divertido y desenfadado"><option value="didáctico"></datalist>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="approvia_language"><?php esc_html_e( 'Language', 'approvia' ); ?></label></th>
							<td><input type="text" id="approvia_language" class="regular-text" name="<?php echo esc_attr( $name ); ?>[language]" value="<?php echo esc_attr( $s['language'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="approvia_word_count"><?php esc_html_e( 'Words per post', 'approvia' ); ?></label></th>
							<td><input type="number" id="approvia_word_count" min="300" max="4000" step="100" name="<?php echo esc_attr( $name ); ?>[word_count]" value="<?php echo esc_attr( $s['word_count'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'FAQ', 'approvia' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[add_faq]" value="1" <?php checked( $s['add_faq'] ); ?> /> <?php esc_html_e( 'Add a frequently asked questions section at the end', 'approvia' ); ?></label></td>
						</tr>
						<tr>
							<th scope="row"><label for="approvia_extra"><?php esc_html_e( 'Extra instructions', 'approvia' ); ?></label></th>
							<td><textarea id="approvia_extra" class="large-text" rows="3" name="<?php echo esc_attr( $name ); ?>[extra_instructions]" placeholder="<?php esc_attr_e( 'E.g.: Do not make up facts about the business. End by inviting readers to visit us.', 'approvia' ); ?>"><?php echo esc_textarea( $s['extra_instructions'] ); ?></textarea></td>
						</tr>
					</table>
				</div>

				<!-- 4. Programación y revisión -->
				<div class="approvia-section">
					<h2><?php esc_html_e( '4. Schedule and review', 'approvia' ); ?></h2>
					<p class="approvia-intro"><?php esc_html_e( 'When posts are generated and how they reach you for approval. Nothing is published without your approval.', 'approvia' ); ?></p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Daily generation', 'approvia' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1" <?php checked( $s['enabled'] ); ?> /> <strong><?php esc_html_e( 'On: generate posts automatically every day', 'approvia' ); ?></strong></label></td>
						</tr>
						<tr>
							<th scope="row"><label for="approvia_run_time"><?php esc_html_e( 'Time', 'approvia' ); ?></label></th>
							<td><input type="time" id="approvia_run_time" name="<?php echo esc_attr( $name ); ?>[run_time]" value="<?php echo esc_attr( $s['run_time'] ); ?>" /> <span class="description"><?php echo esc_html( wp_timezone_string() ); ?></span></td>
						</tr>
						<tr>
							<th scope="row"><label for="approvia_ppd"><?php esc_html_e( 'Posts per day', 'approvia' ); ?></label></th>
							<td><input type="number" id="approvia_ppd" min="1" max="5" name="<?php echo esc_attr( $name ); ?>[posts_per_day]" value="<?php echo esc_attr( $s['posts_per_day'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="approvia_review_email"><?php esc_html_e( 'Send for review to', 'approvia' ); ?></label></th>
							<td><input type="email" id="approvia_review_email" class="regular-text" name="<?php echo esc_attr( $name ); ?>[review_email]" value="<?php echo esc_attr( $s['review_email'] ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" /><p class="description"><?php esc_html_e( 'Empty = the site\'s admin email. The email includes a preview and Approve and publish, Edit and Discard buttons.', 'approvia' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="approvia_expiry"><?php esc_html_e( 'Approval link expiry', 'approvia' ); ?></label></th>
							<td><input type="number" id="approvia_expiry" min="1" max="60" name="<?php echo esc_attr( $name ); ?>[link_expiry_days]" value="<?php echo esc_attr( $s['link_expiry_days'] ); ?>" /> <?php esc_html_e( 'days', 'approvia' ); ?></td>
						</tr>
						<tr>
							<th scope="row"><label for="approvia_status"><?php esc_html_e( 'Status while under review', 'approvia' ); ?></label></th>
							<td>
								<select id="approvia_status" name="<?php echo esc_attr( $name ); ?>[post_status]">
									<option value="pending" <?php selected( $s['post_status'], 'pending' ); ?>><?php esc_html_e( 'Pending review', 'approvia' ); ?></option>
									<option value="draft" <?php selected( $s['post_status'], 'draft' ); ?>><?php esc_html_e( 'Draft', 'approvia' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="approvia_author"><?php esc_html_e( 'Author', 'approvia' ); ?></label></th>
							<td>
								<?php
								wp_dropdown_users(
									array(
										'name'              => $name . '[author_id]',
										'id'                => 'approvia_author',
										'selected'          => $s['author_id'],
										'capability'        => array( 'edit_posts' ),
										'show_option_none'  => __( '— First administrator —', 'approvia' ),
										'option_none_value' => 0,
									)
								);
								?>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="approvia_cat"><?php esc_html_e( 'Default category', 'approvia' ); ?></label></th>
							<td>
								<?php
								wp_dropdown_categories(
									array(
										'name'              => $name . '[default_category]',
										'id'                => 'approvia_cat',
										'selected'          => $s['default_category'],
										'hide_empty'        => false,
										'show_option_none'  => __( '— WordPress default —', 'approvia' ),
										'option_none_value' => 0,
									)
								);
								?>
								<p><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[allow_new_category]" value="1" <?php checked( $s['allow_new_category'] ); ?> /> <?php esc_html_e( 'Let the AI create new categories when none fits', 'approvia' ); ?></label></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="approvia_tags"><?php esc_html_e( 'Maximum tags', 'approvia' ); ?></label></th>
							<td><input type="number" id="approvia_tags" min="0" max="15" name="<?php echo esc_attr( $name ); ?>[max_tags]" value="<?php echo esc_attr( $s['max_tags'] ); ?>" /></td>
						</tr>
					</table>
				</div>

				<!-- 5. SEO -->
				<div class="approvia-section">
					<h2><?php esc_html_e( '5. SEO', 'approvia' ); ?></h2>
					<p class="approvia-intro">
						<?php
						/* translators: %s: plugin SEO detectado. */
						echo esc_html( sprintf( __( 'Each post includes an SEO title, meta description, slug, focus keyword, H2/H3 headings, tags and image alt text. They are saved to Yoast SEO, Rank Math or SEOPress. Detected plugin: %s.', 'approvia' ), Approvia_SEO::active_plugin_label() ) );
						?>
					</p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'No SEO plugin', 'approvia' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[seo_meta_fallback]" value="1" <?php checked( $s['seo_meta_fallback'] ); ?> /> <?php esc_html_e( 'If Yoast, Rank Math and SEOPress are not installed, add the SEO title, meta description and Open Graph tags to generated posts', 'approvia' ); ?></label></td>
						</tr>
					</table>
				</div>

				<?php submit_button( __( 'Save settings', 'approvia' ) ); ?>
			</form>

			<div class="approvia-section">
				<h2><?php esc_html_e( 'Generate now', 'approvia' ); ?></h2>
				<p class="approvia-intro"><?php esc_html_e( 'Creates a post right away and emails it to you for review, without waiting for the scheduled time. It takes a minute or two.', 'approvia' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="approvia-busy">
					<input type="hidden" name="action" value="approvia_generate_now" />
					<?php wp_nonce_field( 'approvia_generate_now' ); ?>
					<input type="text" name="approvia_topic" class="regular-text" placeholder="<?php esc_attr_e( 'Specific subject (optional)', 'approvia' ); ?>" />
					<?php submit_button( __( 'Generate a post now', 'approvia' ), 'primary', 'submit', false ); ?>
					<span class="spinner" style="float:none"></span>
				</form>
				<p></p>
			</div>

			<?php self::render_recent(); ?>
			<?php self::render_log(); ?>

		</div>
		<?php
	}

	/**
	 * Opciones de origen de la imagen destacada.
	 *
	 * @return array
	 */
	public static function image_modes() {
		return array(
			'cloudflare' => __( 'AI generated: Cloudflare Workers AI (free)', 'approvia' ),
			'gemini'     => __( 'AI generated: Google Gemini (paid)', 'approvia' ),
			'stock'      => __( 'Free stock photo (Pixabay, Openverse…)', 'approvia' ),
			'none'       => __( 'No image (I\'ll add one when reviewing)', 'approvia' ),
		);
	}

	/**
	 * Últimas entradas generadas.
	 */
	private static function render_recent() {
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'trash' ),
				'posts_per_page' => 10,
				'meta_key'       => '_approvia_generated', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			)
		);
		if ( ! $posts ) {
			return;
		}
		$statuses = get_post_statuses();
		?>
		<h2><?php esc_html_e( 'Latest generated posts', 'approvia' ); ?></h2>
		<table class="widefat striped">
			<thead><tr><th><?php esc_html_e( 'Title', 'approvia' ); ?></th><th><?php esc_html_e( 'Status', 'approvia' ); ?></th><th><?php esc_html_e( 'Date', 'approvia' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php foreach ( $posts as $p ) : ?>
				<tr>
					<td><a href="<?php echo esc_url( get_edit_post_link( $p->ID ) ); ?>"><?php echo esc_html( get_the_title( $p ) ); ?></a></td>
					<td><?php echo esc_html( isset( $statuses[ $p->post_status ] ) ? $statuses[ $p->post_status ] : $p->post_status ); ?></td>
					<td><?php echo esc_html( get_the_modified_date( 'j M Y H:i', $p ) ); ?></td>
					<td>
						<?php if ( in_array( $p->post_status, array( 'draft', 'pending' ), true ) ) : ?>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=approvia_resend_email&post=' . $p->ID ), 'approvia_resend_' . $p->ID ) ); ?>"><?php esc_html_e( 'Resend email', 'approvia' ); ?></a>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Historial.
	 */
	private static function render_log() {
		$log = Approvia_Logger::entries();
		if ( ! $log ) {
			return;
		}
		?>
		<h2><?php esc_html_e( 'Log', 'approvia' ); ?></h2>
		<table class="widefat striped">
			<tbody>
			<?php foreach ( array_slice( $log, 0, 20 ) as $entry ) : ?>
				<tr>
					<td style="width:150px"><?php echo esc_html( wp_date( 'j M Y H:i', $entry['time'] ) ); ?></td>
					<td style="<?php echo 'error' === $entry['level'] ? 'color:#b32d2e' : ''; ?>"><?php echo esc_html( $entry['message'] ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
