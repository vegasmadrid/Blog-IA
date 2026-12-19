<?php
/**
 * Página de ajustes en el escritorio de WordPress.
 *
 * @package BlogIAGemini
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ajustes > Blog IA Gemini.
 */
class BIA_Admin {

	const PAGE = 'blog-ia-gemini';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_bia_generate_now', array( __CLASS__, 'generate_now' ) );
		add_action( 'admin_post_bia_test_connection', array( __CLASS__, 'test_connection' ) );
		add_action( 'admin_post_bia_resend_email', array( __CLASS__, 'resend_email' ) );
		add_action( 'admin_post_bia_autofill', array( __CLASS__, 'autofill' ) );
		add_action( 'admin_post_bia_test_image', array( __CLASS__, 'test_image' ) );
		add_action( 'admin_post_bia_autofill_undo', array( __CLASS__, 'autofill_undo' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BIA_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Menú.
	 */
	public static function menu() {
		add_options_page( __( 'Blog IA con Gemini', 'blog-ia-gemini' ), __( 'Blog IA Gemini', 'blog-ia-gemini' ), 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
	}

	/**
	 * Enlace "Ajustes" en la lista de plugins.
	 *
	 * @param array $links Enlaces.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Ajustes', 'blog-ia-gemini' ) . '</a>' );
		return $links;
	}

	/**
	 * Registra la opción.
	 */
	public static function register() {
		register_setting(
			'bia_settings_group',
			BIA_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'BIA_Settings', 'sanitize' ),
				'default'           => BIA_Settings::defaults(),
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
			'bia_notice_' . get_current_user_id(),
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
	 * Botón "Generar ahora".
	 */
	public static function generate_now() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'blog-ia-gemini' ) );
		}
		check_admin_referer( 'bia_generate_now' );
		$topic  = isset( $_POST['bia_topic'] ) ? sanitize_text_field( wp_unslash( $_POST['bia_topic'] ) ) : '';
		$result = BIA_Generator::run( $topic );
		if ( is_wp_error( $result ) ) {
			self::back( 'error', $result->get_error_message() );
		}
		/* translators: 1: título, 2: email. */
		self::back( 'success', sprintf( __( 'Entrada "%1$s" generada y enviada a %2$s para revisión.', 'blog-ia-gemini' ), get_the_title( $result ), BIA_Settings::review_email() ) );
	}

	/**
	 * Botón "Probar conexión".
	 */
	public static function test_connection() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'blog-ia-gemini' ) );
		}
		check_admin_referer( 'bia_test_connection' );
		$result = BIA_AI::test();
		if ( is_wp_error( $result ) ) {
			self::back( 'error', $result->get_error_message() );
		}
		/* translators: 1: proveedor, 2: modelo. */
		self::back( 'success', sprintf( __( 'Conexión correcta con %1$s (%2$s).', 'blog-ia-gemini' ), BIA_AI::label(), BIA_AI::model() ) );
	}

	/**
	 * Botón "Autocompletar con IA": lee la web y rellena los ajustes de contenido.
	 */
	public static function autofill() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'blog-ia-gemini' ) );
		}
		check_admin_referer( 'bia_autofill' );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		$url       = isset( $_POST['bia_site_url'] ) ? esc_url_raw( wp_unslash( $_POST['bia_site_url'] ) ) : '';
		$suggested = BIA_Site_Analyzer::suggest( $url );
		if ( is_wp_error( $suggested ) ) {
			self::back( 'error', $suggested->get_error_message() );
		}
		if ( ! $suggested ) {
			self::back( 'error', __( 'Gemini no devolvió ninguna sugerencia.', 'blog-ia-gemini' ) );
		}
		// Copia de seguridad de los valores actuales para poder deshacer.
		$current = BIA_Settings::all();
		update_option( 'bia_settings_backup', array_intersect_key( $current, $suggested ), false );
		BIA_Site_Analyzer::apply( $suggested );
		BIA_Logger::log( 'info', 'Ajustes de contenido rellenados automáticamente a partir de ' . ( $url ? $url : home_url( '/' ) ) . '.' );
		self::back( 'success', __( 'He leído la web y he rellenado temática, público, temas, palabras clave, tono, idioma, instrucciones y estilo de imagen. Revísalos, cámbialos si quieres y pulsa "Guardar ajustes".', 'blog-ia-gemini' ) );
	}

	/**
	 * Botón "Probar generación de imagen" (Cloudflare): genera una imagen de prueba
	 * y la guarda en la Biblioteca de medios.
	 */
	public static function test_image() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'blog-ia-gemini' ) );
		}
		check_admin_referer( 'bia_test_image' );
		$settings = BIA_Settings::all();
		$prompt   = 'A bright, modern school library with bookshelves and tables, natural light, photorealistic, no people, no text. ' . $settings['image_style'];
		$image    = 'cloudflare' === $settings['image_provider']
			? BIA_Image::cloudflare_image( $prompt, $settings )
			: ( new BIA_Gemini_Client( BIA_Settings::api_key() ) )->generate_image( $settings['image_model'], $prompt, $settings['image_aspect'] );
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
				'post_title'     => __( 'Prueba de imagen IA', 'blog-ia-gemini' ),
				'post_status'    => 'inherit',
			),
			$upload['file']
		);
		if ( ! is_wp_error( $id ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
			wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
		}
		/* translators: %s: URL de la imagen. */
		self::back( 'success', sprintf( __( 'Imagen de prueba generada correctamente. Está en la Biblioteca de medios: %s', 'blog-ia-gemini' ), $upload['url'] ) );
	}

	/**
	 * Deshacer el autocompletado.
	 */
	public static function autofill_undo() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'blog-ia-gemini' ) );
		}
		check_admin_referer( 'bia_autofill_undo' );
		$backup = get_option( 'bia_settings_backup' );
		if ( ! is_array( $backup ) || ! $backup ) {
			self::back( 'error', __( 'No hay nada que deshacer.', 'blog-ia-gemini' ) );
		}
		update_option( BIA_Settings::OPTION, array_merge( BIA_Settings::all(), $backup ) );
		delete_option( 'bia_settings_backup' );
		self::back( 'success', __( 'Se han recuperado los valores anteriores.', 'blog-ia-gemini' ) );
	}

	/**
	 * Reenviar el email de revisión de una entrada.
	 */
	public static function resend_email() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'blog-ia-gemini' ) );
		}
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( 'bia_resend_' . $post_id );
		$ok = BIA_Review::send_review_email( $post_id );
		self::back( $ok ? 'success' : 'error', $ok ? __( 'Email de revisión reenviado.', 'blog-ia-gemini' ) : __( 'No se pudo enviar el email.', 'blog-ia-gemini' ) );
	}

	/**
	 * Pinta la página.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s      = BIA_Settings::all();
		$name   = BIA_Settings::OPTION;
		$notice = get_transient( 'bia_notice_' . get_current_user_id() );
		if ( $notice ) {
			delete_transient( 'bia_notice_' . get_current_user_id() );
		}
		$next      = wp_next_scheduled( BIA_Cron::DAILY );
		$key_const = defined( 'BIA_GEMINI_API_KEY' ) && BIA_GEMINI_API_KEY;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Blog IA con Gemini', 'blog-ia-gemini' ); ?></h1>

			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo 'error' === $notice['type'] ? 'error' : 'success'; ?> is-dismissible"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
			<?php endif; ?>

			<div class="notice notice-info inline" style="margin:15px 0">
				<p>
					<strong><?php esc_html_e( 'Estado:', 'blog-ia-gemini' ); ?></strong>
					<?php
					if ( $s['enabled'] && $next ) {
						/* translators: %s: fecha. */
						echo esc_html( sprintf( __( 'Activo. Próxima generación: %s', 'blog-ia-gemini' ), wp_date( 'j M Y H:i', $next ) ) );
					} else {
						esc_html_e( 'Generación automática desactivada.', 'blog-ia-gemini' );
					}
					?>
					&nbsp;|&nbsp; <strong><?php esc_html_e( 'IA:', 'blog-ia-gemini' ); ?></strong> <?php echo esc_html( BIA_AI::label() . ' (' . BIA_AI::model() . ')' ); ?>
					&nbsp;|&nbsp; <strong><?php esc_html_e( 'Plugin SEO:', 'blog-ia-gemini' ); ?></strong> <?php echo esc_html( BIA_SEO::active_plugin_label() ); ?>
					&nbsp;|&nbsp; <strong><?php esc_html_e( 'Emails a:', 'blog-ia-gemini' ); ?></strong> <?php echo esc_html( BIA_Settings::review_email() ); ?>
				</p>
				<?php if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) : ?>
					<p><?php esc_html_e( 'DISABLE_WP_CRON está activo: asegúrate de tener un cron real del servidor llamando a wp-cron.php.', 'blog-ia-gemini' ); ?></p>
				<?php endif; ?>
			</div>

			<div class="card" style="max-width:none;margin:15px 0 5px">
				<h2 style="margin-top:0"><?php esc_html_e( 'Autocompletar con IA a partir de la web', 'blog-ia-gemini' ); ?></h2>
				<p><?php esc_html_e( 'La IA lee la portada y las páginas principales de la web y rellena temática, público, temas, palabras clave, tono, idioma, instrucciones y estilo de imagen. Después puedes cambiar lo que quieras.', 'blog-ia-gemini' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="if(!confirm('<?php echo esc_js( __( 'Se sustituirán los valores actuales de esos campos (podrás deshacerlo). ¿Continuar?', 'blog-ia-gemini' ) ); ?>')){return false;}this.querySelector('[type=submit]').disabled=true;this.querySelector('.spinner').classList.add('is-active');">
					<input type="hidden" name="action" value="bia_autofill" />
					<?php wp_nonce_field( 'bia_autofill' ); ?>
					<input type="url" name="bia_site_url" class="regular-text" value="<?php echo esc_attr( home_url( '/' ) ); ?>" />
					<?php submit_button( __( 'Leer la web y rellenar', 'blog-ia-gemini' ), 'secondary', 'submit', false ); ?>
					<span class="spinner" style="float:none"></span>
					<?php if ( get_option( 'bia_settings_backup' ) ) : ?>
						<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bia_autofill_undo' ), 'bia_autofill_undo' ) ); ?>"><?php esc_html_e( 'Deshacer el último autocompletado', 'blog-ia-gemini' ); ?></a>
					<?php endif; ?>
				</form>
				<?php if ( '' === BIA_AI::key() ) : ?>
					<p class="description"><?php esc_html_e( 'Primero elige el proveedor de IA y guarda su clave de API más abajo.', 'blog-ia-gemini' ); ?></p>
				<?php endif; ?>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'bia_settings_group' ); ?>

				<h2><?php esc_html_e( 'Conexión con la IA', 'blog-ia-gemini' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Activar generación diaria', 'blog-ia-gemini' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1" <?php checked( $s['enabled'] ); ?> /> <?php esc_html_e( 'Generar entradas automáticamente cada día', 'blog-ia-gemini' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="bia_text_provider"><?php esc_html_e( 'IA para escribir', 'blog-ia-gemini' ); ?></label></th>
						<td>
							<select id="bia_text_provider" name="<?php echo esc_attr( $name ); ?>[text_provider]">
								<?php foreach ( BIA_AI::providers() as $pid => $pdata ) : ?>
									<option value="<?php echo esc_attr( $pid ); ?>" <?php selected( $s['text_provider'], $pid ); ?>><?php echo esc_html( $pdata['label'] ); ?></option>
								<?php endforeach; ?>
							</select>
							<?php foreach ( BIA_AI::providers() as $pid => $pdata ) : ?>
								<p class="description bia-provider-row" data-provider="<?php echo esc_attr( $pid ); ?>"><?php echo esc_html( $pdata['note'] ); ?> <a href="<?php echo esc_url( $pdata['key_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Obtener clave', 'blog-ia-gemini' ); ?></a></p>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'Las imágenes con IA siempre usan Gemini (con su propia clave). Los precios y límites gratuitos cambian a menudo: revísalos al crear la clave.', 'blog-ia-gemini' ); ?></p>
						</td>
					</tr>
					<?php
					$pkeys   = is_array( $s['provider_keys'] ) ? $s['provider_keys'] : array();
					$pmodels = is_array( $s['provider_models'] ) ? $s['provider_models'] : array();
					foreach ( BIA_AI::providers() as $pid => $pdata ) :
						if ( 'gemini' === $pid ) {
							continue;
						}
						$const = 'BIA_' . strtoupper( $pid ) . '_API_KEY';
						?>
						<tr class="bia-provider-row" data-provider="<?php echo esc_attr( $pid ); ?>">
							<th scope="row"><label for="bia_key_<?php echo esc_attr( $pid ); ?>"><?php /* translators: %s: proveedor. */ echo esc_html( sprintf( __( 'Clave de API de %s', 'blog-ia-gemini' ), $pdata['label'] ) ); ?></label></th>
							<td>
								<?php if ( defined( $const ) && constant( $const ) ) : ?>
									<p><?php /* translators: %s: nombre de la constante. */ echo esc_html( sprintf( __( 'Se está usando la constante %s definida en wp-config.php.', 'blog-ia-gemini' ), $const ) ); ?></p>
								<?php else : ?>
									<input type="password" id="bia_key_<?php echo esc_attr( $pid ); ?>" class="regular-text" name="<?php echo esc_attr( $name ); ?>[provider_keys][<?php echo esc_attr( $pid ); ?>]" value="" autocomplete="new-password" placeholder="<?php echo ! empty( $pkeys[ $pid ] ) ? esc_attr__( '•••••••• (guardada, déjala vacía para conservarla)', 'blog-ia-gemini' ) : ''; ?>" />
									<?php if ( ! empty( $pkeys[ $pid ] ) ) : ?>
										<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[provider_keys_clear][<?php echo esc_attr( $pid ); ?>]" value="1" /> <?php esc_html_e( 'Borrar clave', 'blog-ia-gemini' ); ?></label>
									<?php endif; ?>
								<?php endif; ?>
								<p>
									<label for="bia_model_<?php echo esc_attr( $pid ); ?>"><?php esc_html_e( 'Modelo:', 'blog-ia-gemini' ); ?></label>
									<input type="text" id="bia_model_<?php echo esc_attr( $pid ); ?>" class="regular-text" list="bia_models_<?php echo esc_attr( $pid ); ?>" name="<?php echo esc_attr( $name ); ?>[provider_models][<?php echo esc_attr( $pid ); ?>]" value="<?php echo esc_attr( ! empty( $pmodels[ $pid ] ) ? $pmodels[ $pid ] : $pdata['model'] ); ?>" />
									<datalist id="bia_models_<?php echo esc_attr( $pid ); ?>">
										<?php foreach ( $pdata['models'] as $m ) : ?>
											<option value="<?php echo esc_attr( $m ); ?>">
										<?php endforeach; ?>
									</datalist>
								</p>
							</td>
						</tr>
					<?php endforeach; ?>
					<tr>
						<th scope="row"><label for="bia_api_key"><?php esc_html_e( 'Clave de API de Gemini', 'blog-ia-gemini' ); ?></label><br /><span style="font-weight:normal"><?php esc_html_e( '(texto con Gemini e imágenes con IA)', 'blog-ia-gemini' ); ?></span></th>
						<td>
							<?php if ( $key_const ) : ?>
								<p><?php esc_html_e( 'Se está usando la constante BIA_GEMINI_API_KEY definida en wp-config.php.', 'blog-ia-gemini' ); ?></p>
							<?php else : ?>
								<input type="password" id="bia_api_key" class="regular-text" name="<?php echo esc_attr( $name ); ?>[api_key]" value="" autocomplete="new-password" placeholder="<?php echo $s['api_key'] ? esc_attr__( '•••••••• (guardada, déjala vacía para conservarla)', 'blog-ia-gemini' ) : 'AIza...'; ?>" />
								<?php if ( $s['api_key'] ) : ?>
									<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[api_key_clear]" value="1" /> <?php esc_html_e( 'Borrar clave', 'blog-ia-gemini' ); ?></label>
								<?php endif; ?>
								<p class="description"><?php echo wp_kses_post( __( 'Créala gratis en <a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener">Google AI Studio</a>. Para más seguridad puedes definirla en wp-config.php: <code>define( \'BIA_GEMINI_API_KEY\', \'tu-clave\' );</code>', 'blog-ia-gemini' ) ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr class="bia-provider-row" data-provider="gemini">
						<th scope="row"><label for="bia_text_model"><?php esc_html_e( 'Modelo de texto de Gemini', 'blog-ia-gemini' ); ?></label></th>
						<td>
							<input type="text" id="bia_text_model" class="regular-text" list="bia_text_models" name="<?php echo esc_attr( $name ); ?>[text_model]" value="<?php echo esc_attr( $s['text_model'] ); ?>" />
							<datalist id="bia_text_models"><option value="gemini-3.8-flash"><option value="gemini-3.5-flash-lite"><option value="gemini-4-argon"><option value="gemini-3.1-pro-preview"></datalist>
							<p class="description"><?php echo wp_kses_post( __( 'Consulta los nombres actuales en <a href="https://ai.google.dev/gemini-api/docs/models" target="_blank" rel="noopener">la lista de modelos de Gemini</a>.', 'blog-ia-gemini' ) ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bia_image_model"><?php esc_html_e( 'Modelo de imagen', 'blog-ia-gemini' ); ?></label></th>
						<td>
							<input type="text" id="bia_image_model" class="regular-text" list="bia_image_models" name="<?php echo esc_attr( $name ); ?>[image_model]" value="<?php echo esc_attr( $s['image_model'] ); ?>" />
							<datalist id="bia_image_models"><option value="gemini-3.1-flash-image"><option value="gemini-3.1-flash-lite-image"><option value="gemini-3-pro-image"><option value="gemini-nano-banana-2.1"></datalist>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Contenido', 'blog-ia-gemini' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="bia_site_niche"><?php esc_html_e( 'Temática de la web', 'blog-ia-gemini' ); ?></label></th>
						<td><textarea id="bia_site_niche" class="large-text" rows="3" name="<?php echo esc_attr( $name ); ?>[site_niche]" placeholder="<?php esc_attr_e( 'Ej.: Clínica de fisioterapia en Madrid especializada en lesiones deportivas.', 'blog-ia-gemini' ); ?>"><?php echo esc_textarea( $s['site_niche'] ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><label for="bia_topics"><?php esc_html_e( 'Temas', 'blog-ia-gemini' ); ?></label></th>
						<td>
							<textarea id="bia_topics" class="large-text" rows="6" name="<?php echo esc_attr( $name ); ?>[topics]" placeholder="<?php esc_attr_e( "Un tema por línea, por ejemplo:\nCómo prevenir lesiones de rodilla al correr\nEjercicios para la espalda en la oficina", 'blog-ia-gemini' ); ?>"><?php echo esc_textarea( $s['topics'] ); ?></textarea>
							<p>
								<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[topic_mode]" value="rotate" <?php checked( $s['topic_mode'], 'rotate' ); ?> /> <?php esc_html_e( 'Usar los temas en orden', 'blog-ia-gemini' ); ?></label><br />
								<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[topic_mode]" value="random" <?php checked( $s['topic_mode'], 'random' ); ?> /> <?php esc_html_e( 'Elegir un tema al azar', 'blog-ia-gemini' ); ?></label><br />
								<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[topic_mode]" value="ai" <?php checked( $s['topic_mode'], 'ai' ); ?> /> <?php esc_html_e( 'Usarlos como áreas generales y que la IA proponga el tema concreto', 'blog-ia-gemini' ); ?></label>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bia_keywords"><?php esc_html_e( 'Palabras clave de interés', 'blog-ia-gemini' ); ?></label></th>
						<td><textarea id="bia_keywords" class="large-text" rows="3" name="<?php echo esc_attr( $name ); ?>[keywords]"><?php echo esc_textarea( $s['keywords'] ); ?></textarea><p class="description"><?php esc_html_e( 'Opcional. Separadas por comas o una por línea.', 'blog-ia-gemini' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="bia_audience"><?php esc_html_e( 'Público objetivo', 'blog-ia-gemini' ); ?></label></th>
						<td><input type="text" id="bia_audience" class="large-text" name="<?php echo esc_attr( $name ); ?>[audience]" value="<?php echo esc_attr( $s['audience'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="bia_tone"><?php esc_html_e( 'Tono', 'blog-ia-gemini' ); ?></label></th>
						<td>
							<input type="text" id="bia_tone" class="regular-text" list="bia_tones" name="<?php echo esc_attr( $name ); ?>[tone]" value="<?php echo esc_attr( $s['tone'] ); ?>" />
							<datalist id="bia_tones"><option value="cercano y profesional"><option value="formal y técnico"><option value="divertido y desenfadado"><option value="inspirador"><option value="didáctico"></datalist>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bia_language"><?php esc_html_e( 'Idioma', 'blog-ia-gemini' ); ?></label></th>
						<td><input type="text" id="bia_language" class="regular-text" name="<?php echo esc_attr( $name ); ?>[language]" value="<?php echo esc_attr( $s['language'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="bia_word_count"><?php esc_html_e( 'Palabras por entrada', 'blog-ia-gemini' ); ?></label></th>
						<td><input type="number" id="bia_word_count" min="300" max="4000" step="100" name="<?php echo esc_attr( $name ); ?>[word_count]" value="<?php echo esc_attr( $s['word_count'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Preguntas frecuentes', 'blog-ia-gemini' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[add_faq]" value="1" <?php checked( $s['add_faq'] ); ?> /> <?php esc_html_e( 'Añadir una sección de preguntas frecuentes al final (ayuda al SEO)', 'blog-ia-gemini' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="bia_extra"><?php esc_html_e( 'Instrucciones adicionales', 'blog-ia-gemini' ); ?></label></th>
						<td><textarea id="bia_extra" class="large-text" rows="3" name="<?php echo esc_attr( $name ); ?>[extra_instructions]" placeholder="<?php esc_attr_e( 'Ej.: Menciona al final que pueden pedir cita en nuestra clínica.', 'blog-ia-gemini' ); ?>"><?php echo esc_textarea( $s['extra_instructions'] ); ?></textarea></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Programación y publicación', 'blog-ia-gemini' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="bia_run_time"><?php esc_html_e( 'Hora de generación', 'blog-ia-gemini' ); ?></label></th>
						<td><input type="time" id="bia_run_time" name="<?php echo esc_attr( $name ); ?>[run_time]" value="<?php echo esc_attr( $s['run_time'] ); ?>" /> <span class="description"><?php echo esc_html( wp_timezone_string() ); ?></span></td>
					</tr>
					<tr>
						<th scope="row"><label for="bia_ppd"><?php esc_html_e( 'Entradas al día', 'blog-ia-gemini' ); ?></label></th>
						<td><input type="number" id="bia_ppd" min="1" max="5" name="<?php echo esc_attr( $name ); ?>[posts_per_day]" value="<?php echo esc_attr( $s['posts_per_day'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="bia_status"><?php esc_html_e( 'Estado mientras se revisa', 'blog-ia-gemini' ); ?></label></th>
						<td>
							<select id="bia_status" name="<?php echo esc_attr( $name ); ?>[post_status]">
								<option value="pending" <?php selected( $s['post_status'], 'pending' ); ?>><?php esc_html_e( 'Pendiente de revisión', 'blog-ia-gemini' ); ?></option>
								<option value="draft" <?php selected( $s['post_status'], 'draft' ); ?>><?php esc_html_e( 'Borrador', 'blog-ia-gemini' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bia_review_email"><?php esc_html_e( 'Email de revisión', 'blog-ia-gemini' ); ?></label></th>
						<td><input type="email" id="bia_review_email" class="regular-text" name="<?php echo esc_attr( $name ); ?>[review_email]" value="<?php echo esc_attr( $s['review_email'] ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" /><p class="description"><?php esc_html_e( 'Vacío = email de administración de la web.', 'blog-ia-gemini' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="bia_expiry"><?php esc_html_e( 'Caducidad del enlace (días)', 'blog-ia-gemini' ); ?></label></th>
						<td><input type="number" id="bia_expiry" min="1" max="60" name="<?php echo esc_attr( $name ); ?>[link_expiry_days]" value="<?php echo esc_attr( $s['link_expiry_days'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="bia_author"><?php esc_html_e( 'Autor', 'blog-ia-gemini' ); ?></label></th>
						<td>
							<?php
							wp_dropdown_users(
								array(
									'name'              => $name . '[author_id]',
									'id'                => 'bia_author',
									'selected'          => $s['author_id'],
									'capability'        => array( 'edit_posts' ),
									'show_option_none'  => __( '— Primer administrador —', 'blog-ia-gemini' ),
									'option_none_value' => 0,
								)
							);
							?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bia_cat"><?php esc_html_e( 'Categoría por defecto', 'blog-ia-gemini' ); ?></label></th>
						<td>
							<?php
							wp_dropdown_categories(
								array(
									'name'              => $name . '[default_category]',
									'id'                => 'bia_cat',
									'selected'          => $s['default_category'],
									'hide_empty'        => false,
									'show_option_none'  => __( '— La de WordPress —', 'blog-ia-gemini' ),
									'option_none_value' => 0,
								)
							);
							?>
							<p><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[allow_new_category]" value="1" <?php checked( $s['allow_new_category'] ); ?> /> <?php esc_html_e( 'Permitir que Gemini cree categorías nuevas si no existe una adecuada', 'blog-ia-gemini' ); ?></label></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bia_tags"><?php esc_html_e( 'Máximo de etiquetas', 'blog-ia-gemini' ); ?></label></th>
						<td><input type="number" id="bia_tags" min="0" max="15" name="<?php echo esc_attr( $name ); ?>[max_tags]" value="<?php echo esc_attr( $s['max_tags'] ); ?>" /></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Imagen destacada', 'blog-ia-gemini' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Generar imagen', 'blog-ia-gemini' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[generate_image]" value="1" <?php checked( $s['generate_image'] ); ?> /> <?php esc_html_e( 'Crear una imagen realista con IA y usarla como imagen destacada (con texto alternativo SEO)', 'blog-ia-gemini' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="bia_image_provider"><?php esc_html_e( 'IA para las imágenes', 'blog-ia-gemini' ); ?></label></th>
						<td>
							<select id="bia_image_provider" name="<?php echo esc_attr( $name ); ?>[image_provider]">
								<option value="cloudflare" <?php selected( $s['image_provider'], 'cloudflare' ); ?>><?php esc_html_e( 'Cloudflare Workers AI (gratis: 10.000 neuronas al día)', 'blog-ia-gemini' ); ?></option>
								<option value="gemini" <?php selected( $s['image_provider'], 'gemini' ); ?>><?php esc_html_e( 'Google Gemini (de pago: requiere facturación activada)', 'blog-ia-gemini' ); ?></option>
							</select>
							<p class="description bia-image-row" data-provider="gemini"><?php esc_html_e( 'Usa la clave de Gemini y el modelo de imagen de la sección "Conexión con la IA". Cuesta unos céntimos por imagen.', 'blog-ia-gemini' ); ?></p>
						</td>
					</tr>
					<tr class="bia-image-row" data-provider="cloudflare">
						<th scope="row"><label for="bia_cf_account"><?php esc_html_e( 'Cloudflare: ID de cuenta', 'blog-ia-gemini' ); ?></label></th>
						<td>
							<?php if ( defined( 'BIA_CLOUDFLARE_ACCOUNT_ID' ) && BIA_CLOUDFLARE_ACCOUNT_ID ) : ?>
								<p><?php esc_html_e( 'Se está usando la constante BIA_CLOUDFLARE_ACCOUNT_ID definida en wp-config.php.', 'blog-ia-gemini' ); ?></p>
							<?php else : ?>
								<input type="text" id="bia_cf_account" class="regular-text code" name="<?php echo esc_attr( $name ); ?>[cloudflare_account]" value="<?php echo esc_attr( $s['cloudflare_account'] ); ?>" placeholder="0123456789abcdef0123456789abcdef" />
							<?php endif; ?>
							<p class="description"><?php echo wp_kses_post( __( 'Crea una cuenta gratuita en <a href="https://dash.cloudflare.com/sign-up" target="_blank" rel="noopener">Cloudflare</a> (no hace falta tener la web allí ni tarjeta). El ID de cuenta aparece en <em>Workers AI &gt; Use REST API</em> o en la URL del panel.', 'blog-ia-gemini' ) ); ?></p>
						</td>
					</tr>
					<tr class="bia-image-row" data-provider="cloudflare">
						<th scope="row"><label for="bia_cf_token"><?php esc_html_e( 'Cloudflare: token de API', 'blog-ia-gemini' ); ?></label></th>
						<td>
							<?php if ( defined( 'BIA_CLOUDFLARE_API_TOKEN' ) && BIA_CLOUDFLARE_API_TOKEN ) : ?>
								<p><?php esc_html_e( 'Se está usando la constante BIA_CLOUDFLARE_API_TOKEN definida en wp-config.php.', 'blog-ia-gemini' ); ?></p>
							<?php else : ?>
								<input type="password" id="bia_cf_token" class="regular-text" name="<?php echo esc_attr( $name ); ?>[cloudflare_token]" value="" autocomplete="new-password" placeholder="<?php echo $s['cloudflare_token'] ? esc_attr__( '•••••••• (guardado, déjalo vacío para conservarlo)', 'blog-ia-gemini' ) : ''; ?>" />
								<?php if ( $s['cloudflare_token'] ) : ?>
									<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[cloudflare_token_clear]" value="1" /> <?php esc_html_e( 'Borrar token', 'blog-ia-gemini' ); ?></label>
								<?php endif; ?>
							<?php endif; ?>
							<p class="description"><?php esc_html_e( 'En Workers AI > Use REST API > "Create a Workers AI API Token" (permiso Workers AI: lectura).', 'blog-ia-gemini' ); ?></p>
						</td>
					</tr>
					<tr class="bia-image-row" data-provider="cloudflare">
						<th scope="row"><label for="bia_cf_model"><?php esc_html_e( 'Cloudflare: modelo', 'blog-ia-gemini' ); ?></label></th>
						<td>
							<select id="bia_cf_model" name="<?php echo esc_attr( $name ); ?>[cloudflare_model]">
								<?php foreach ( BIA_Image::cloudflare_models() as $mid => $mlabel ) : ?>
									<option value="<?php echo esc_attr( $mid ); ?>" <?php selected( $s['cloudflare_model'], $mid ); ?>><?php echo esc_html( $mlabel ); ?></option>
								<?php endforeach; ?>
							</select>
							<p><button type="submit" form="bia-test-image" class="button"><?php esc_html_e( 'Probar generación de imagen', 'blog-ia-gemini' ); ?></button> <span class="description"><?php esc_html_e( '(guarda antes los cambios)', 'blog-ia-gemini' ); ?></span></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Fotos gratuitas', 'blog-ia-gemini' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[stock_images]" value="1" <?php checked( $s['stock_images'] ); ?> /> <?php esc_html_e( 'Si la imagen con IA está desactivada o falla, usar una foto gratuita de un banco de imágenes', 'blog-ia-gemini' ); ?></label><br />
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[stock_credit]" value="1" <?php checked( $s['stock_credit'] ); ?> /> <?php esc_html_e( 'Añadir al final de la entrada el crédito "Foto de … en …" (en Openverse se añade siempre porque la licencia lo exige)', 'blog-ia-gemini' ); ?></label>
							<p class="description"><?php esc_html_e( 'Orden de búsqueda: Pixabay → Openverse → Pexels. Se usan solo los que estén configurados; si uno falla o no encuentra nada, se prueba el siguiente.', 'blog-ia-gemini' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bia_pixabay_key"><?php esc_html_e( 'Clave de API de Pixabay', 'blog-ia-gemini' ); ?></label></th>
						<td>
							<?php if ( defined( 'BIA_PIXABAY_API_KEY' ) && BIA_PIXABAY_API_KEY ) : ?>
								<p><?php esc_html_e( 'Se está usando la constante BIA_PIXABAY_API_KEY definida en wp-config.php.', 'blog-ia-gemini' ); ?></p>
							<?php else : ?>
								<input type="password" id="bia_pixabay_key" class="regular-text" name="<?php echo esc_attr( $name ); ?>[pixabay_api_key]" value="" autocomplete="new-password" placeholder="<?php echo $s['pixabay_api_key'] ? esc_attr__( '•••••••• (guardada, déjala vacía para conservarla)', 'blog-ia-gemini' ) : ''; ?>" />
								<?php if ( $s['pixabay_api_key'] ) : ?>
									<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[pixabay_api_key_clear]" value="1" /> <?php esc_html_e( 'Borrar clave', 'blog-ia-gemini' ); ?></label>
								<?php endif; ?>
								<p class="description"><?php echo wp_kses_post( __( 'Recomendado. Gratis: crea una cuenta en Pixabay y copia tu clave desde <a href="https://pixabay.com/api/docs/" target="_blank" rel="noopener">pixabay.com/api/docs</a>. Fotos libres de uso sin obligación de atribución.', 'blog-ia-gemini' ) ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Openverse', 'blog-ia-gemini' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[use_openverse]" value="1" <?php checked( $s['use_openverse'] ); ?> /> <?php esc_html_e( 'Usar Openverse (no necesita clave)', 'blog-ia-gemini' ); ?></label>
							<p class="description"><?php esc_html_e( 'Buscador de fotos con licencias Creative Commons de WordPress.org. Solo se usan licencias que permiten uso comercial y modificación, y se añade siempre el crédito con autor y licencia. Tiene un límite diario de búsquedas sin registrarse.', 'blog-ia-gemini' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bia_pexels_key"><?php esc_html_e( 'Clave de API de Pexels', 'blog-ia-gemini' ); ?></label></th>
						<td>
							<?php if ( defined( 'BIA_PEXELS_API_KEY' ) && BIA_PEXELS_API_KEY ) : ?>
								<p><?php esc_html_e( 'Se está usando la constante BIA_PEXELS_API_KEY definida en wp-config.php.', 'blog-ia-gemini' ); ?></p>
							<?php else : ?>
								<input type="password" id="bia_pexels_key" class="regular-text" name="<?php echo esc_attr( $name ); ?>[pexels_api_key]" value="" autocomplete="new-password" placeholder="<?php echo $s['pexels_api_key'] ? esc_attr__( '•••••••• (guardada, déjala vacía para conservarla)', 'blog-ia-gemini' ) : ''; ?>" />
								<?php if ( $s['pexels_api_key'] ) : ?>
									<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[pexels_api_key_clear]" value="1" /> <?php esc_html_e( 'Borrar clave', 'blog-ia-gemini' ); ?></label>
								<?php endif; ?>
								<p class="description"><?php esc_html_e( 'Opcional. Solo si ya tienes una clave (Pexels ha pausado la emisión de claves nuevas).', 'blog-ia-gemini' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bia_image_style"><?php esc_html_e( 'Estilo de imagen', 'blog-ia-gemini' ); ?></label></th>
						<td><textarea id="bia_image_style" class="large-text" rows="2" name="<?php echo esc_attr( $name ); ?>[image_style]"><?php echo esc_textarea( $s['image_style'] ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><label for="bia_aspect"><?php esc_html_e( 'Proporción', 'blog-ia-gemini' ); ?></label></th>
						<td>
							<select id="bia_aspect" name="<?php echo esc_attr( $name ); ?>[image_aspect]">
								<?php foreach ( array( '16:9', '3:2', '4:3', '1:1' ) as $ratio ) : ?>
									<option value="<?php echo esc_attr( $ratio ); ?>" <?php selected( $s['image_aspect'], $ratio ); ?>><?php echo esc_html( $ratio ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'SEO', 'blog-ia-gemini' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Metaetiquetas propias', 'blog-ia-gemini' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[seo_meta_fallback]" value="1" <?php checked( $s['seo_meta_fallback'] ); ?> /> <?php esc_html_e( 'Si no hay Yoast, Rank Math ni SEOPress, añadir título SEO, meta descripción y Open Graph a las entradas generadas', 'blog-ia-gemini' ); ?></label></td>
					</tr>
				</table>

				<?php submit_button( __( 'Guardar ajustes', 'blog-ia-gemini' ) ); ?>
			</form>
			<script>
			( function () {
				var select = document.getElementById( 'bia_text_provider' );
				if ( ! select ) { return; }
				function toggle() {
					document.querySelectorAll( '.bia-provider-row' ).forEach( function ( el ) {
						el.style.display = el.getAttribute( 'data-provider' ) === select.value ? '' : 'none';
					} );
				}
				select.addEventListener( 'change', toggle );
				toggle();
				var img = document.getElementById( 'bia_image_provider' );
				function toggleImg() {
					document.querySelectorAll( '.bia-image-row' ).forEach( function ( el ) {
						el.style.display = el.getAttribute( 'data-provider' ) === img.value ? '' : 'none';
					} );
				}
				if ( img ) { img.addEventListener( 'change', toggleImg ); toggleImg(); }
			} )();
			</script>

			<form id="bia-test-image" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bia_test_image" />
				<?php wp_nonce_field( 'bia_test_image' ); ?>
			</form>
			<hr />
			<h2><?php esc_html_e( 'Acciones', 'blog-ia-gemini' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:12px">
				<input type="hidden" name="action" value="bia_test_connection" />
				<?php wp_nonce_field( 'bia_test_connection' ); ?>
				<?php submit_button( __( 'Probar conexión', 'blog-ia-gemini' ), 'secondary', 'submit', false ); ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block" onsubmit="this.querySelector('[type=submit]').disabled=true;this.querySelector('.spinner').classList.add('is-active');">
				<input type="hidden" name="action" value="bia_generate_now" />
				<?php wp_nonce_field( 'bia_generate_now' ); ?>
				<input type="text" name="bia_topic" class="regular-text" placeholder="<?php esc_attr_e( 'Tema concreto (opcional)', 'blog-ia-gemini' ); ?>" />
				<?php submit_button( __( 'Generar una entrada ahora', 'blog-ia-gemini' ), 'primary', 'submit', false ); ?>
				<span class="spinner" style="float:none"></span>
			</form>
			<p class="description"><?php esc_html_e( 'La generación puede tardar uno o dos minutos (texto + imagen).', 'blog-ia-gemini' ); ?></p>

			<?php self::render_recent(); ?>
			<?php self::render_log(); ?>
		</div>
		<?php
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
				'meta_key'       => '_bia_generated', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			)
		);
		if ( ! $posts ) {
			return;
		}
		$statuses = get_post_statuses();
		?>
		<h2><?php esc_html_e( 'Últimas entradas generadas', 'blog-ia-gemini' ); ?></h2>
		<table class="widefat striped">
			<thead><tr><th><?php esc_html_e( 'Título', 'blog-ia-gemini' ); ?></th><th><?php esc_html_e( 'Estado', 'blog-ia-gemini' ); ?></th><th><?php esc_html_e( 'Fecha', 'blog-ia-gemini' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php foreach ( $posts as $p ) : ?>
				<tr>
					<td><a href="<?php echo esc_url( get_edit_post_link( $p->ID ) ); ?>"><?php echo esc_html( get_the_title( $p ) ); ?></a></td>
					<td><?php echo esc_html( isset( $statuses[ $p->post_status ] ) ? $statuses[ $p->post_status ] : $p->post_status ); ?></td>
					<td><?php echo esc_html( get_the_modified_date( 'j M Y H:i', $p ) ); ?></td>
					<td>
						<?php if ( in_array( $p->post_status, array( 'draft', 'pending' ), true ) ) : ?>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bia_resend_email&post=' . $p->ID ), 'bia_resend_' . $p->ID ) ); ?>"><?php esc_html_e( 'Reenviar email', 'blog-ia-gemini' ); ?></a>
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
		$log = BIA_Logger::entries();
		if ( ! $log ) {
			return;
		}
		?>
		<h2><?php esc_html_e( 'Historial', 'blog-ia-gemini' ); ?></h2>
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
