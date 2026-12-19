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
 * Ajustes > Blog con IA.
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
		add_action( 'admin_post_bia_after_save', array( __CLASS__, 'after_save' ) );
		add_filter( 'wp_redirect', array( __CLASS__, 'redirect_after_save' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BIA_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Menú.
	 */
	public static function menu() {
		add_options_page( __( 'Blog con IA', 'blog-ia-gemini' ), __( 'Blog con IA', 'blog-ia-gemini' ), 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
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
		if ( empty( $_POST['option_page'] ) || 'bia_settings_group' !== $_POST['option_page'] || empty( $_POST['bia_after_save'] ) ) {
			return $location;
		}
		$do = sanitize_key( wp_unslash( $_POST['bia_after_save'] ) );
		// phpcs:enable
		if ( ! in_array( $do, self::after_save_actions(), true ) || ! current_user_can( 'manage_options' ) ) {
			return $location;
		}
		return add_query_arg(
			array(
				'action'   => 'bia_after_save',
				'do'       => $do,
				'_wpnonce' => wp_create_nonce( 'bia_after_save_' . $do ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Ejecuta la acción pedida después de guardar.
	 */
	public static function after_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'blog-ia-gemini' ) );
		}
		$do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		if ( ! in_array( $do, self::after_save_actions(), true ) ) {
			wp_die( esc_html__( 'Acción no válida.', 'blog-ia-gemini' ) );
		}
		check_admin_referer( 'bia_after_save_' . $do );
		call_user_func( array( __CLASS__, 'do_' . $do ) );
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
		self::do_test_connection();
	}

	/**
	 * Prueba la conexión con la IA de texto (con los ajustes ya guardados).
	 */
	private static function do_test_connection() {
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
		self::do_autofill();
	}

	/**
	 * Lee la web y rellena los ajustes de contenido (con los ajustes ya guardados).
	 */
	private static function do_autofill() {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		$url       = isset( $_POST['bia_site_url'] ) ? esc_url_raw( wp_unslash( $_POST['bia_site_url'] ) ) : home_url( '/' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- comprobado antes.
		$suggested = BIA_Site_Analyzer::suggest( $url );
		if ( is_wp_error( $suggested ) ) {
			self::back( 'error', $suggested->get_error_message() );
		}
		if ( ! $suggested ) {
			self::back( 'error', __( 'La IA no devolvió ninguna sugerencia.', 'blog-ia-gemini' ) );
		}
		// Copia de seguridad de los valores actuales para poder deshacer.
		$current = BIA_Settings::all();
		update_option( 'bia_settings_backup', array_intersect_key( $current, $suggested ), false );
		BIA_Site_Analyzer::apply( $suggested );
		BIA_Logger::log( 'info', 'Ajustes de contenido rellenados automáticamente a partir de ' . ( $url ? $url : home_url( '/' ) ) . '.' );
		self::back( 'success', __( 'He leído la web y he rellenado temática, público, temas, palabras clave, tono, idioma, instrucciones y estilo de imagen. Revísalos y cámbialos si quieres; después pulsa "Guardar ajustes".', 'blog-ia-gemini' ) );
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
		self::do_test_image();
	}

	/**
	 * Genera una imagen de prueba (con los ajustes ya guardados).
	 */
	private static function do_test_image() {
		$settings = BIA_Settings::all();
		$prompt   = 'A bright, modern school library with bookshelves and tables, natural light, photorealistic, no people, no text. ' . $settings['image_style'];
		if ( ! BIA_Settings::image_uses_ai( $settings ) ) {
			self::back( 'error', __( 'Para probar, elige primero "Cloudflare Workers AI" o "Google Gemini" en "Imagen destacada".', 'blog-ia-gemini' ) );
		}
		$image    = 'cloudflare' === $settings['image_mode']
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
			echo '<p>' . esc_html( sprintf( __( 'Se está usando la constante %s definida en wp-config.php.', 'blog-ia-gemini' ), $const ) ) . '</p>';
			return;
		}
		printf(
			'<input type="password" id="%1$s" class="regular-text" name="%2$s" value="" autocomplete="new-password" placeholder="%3$s" />',
			esc_attr( $id ),
			esc_attr( $field ),
			$has_value ? esc_attr__( '•••••••• guardada (déjalo vacío para conservarla)', 'blog-ia-gemini' ) : ''
		);
		if ( $has_value ) {
			printf( ' <label><input type="checkbox" name="%s" value="1" /> %s</label>', esc_attr( $clear ), esc_html__( 'Borrar', 'blog-ia-gemini' ) );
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
		$s      = BIA_Settings::all();
		$name   = BIA_Settings::OPTION;
		$notice = get_transient( 'bia_notice_' . get_current_user_id() );
		if ( $notice ) {
			delete_transient( 'bia_notice_' . get_current_user_id() );
		}
		$next    = wp_next_scheduled( BIA_Cron::DAILY );
		$pkeys   = is_array( $s['provider_keys'] ) ? $s['provider_keys'] : array();
		$pmodels = is_array( $s['provider_models'] ) ? $s['provider_models'] : array();
		$modes   = self::image_modes();
		?>
		<div class="wrap bia-settings">
			<style>
				.bia-settings .bia-section{background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:4px 20px 8px;margin:18px 0;max-width:1100px}
				.bia-settings .bia-section > h2{font-size:1.25em;margin:16px 0 4px}
				.bia-settings .bia-section > p.bia-intro{color:#50575e;margin:0 0 4px}
				.bia-settings .bia-sub th{padding-bottom:0}
				.bia-settings .bia-sub h3{margin:10px 0 0;font-size:1.05em}
				.bia-settings .bia-status td,.bia-settings .bia-status th{padding:4px 10px}
			</style>
			<h1><?php esc_html_e( 'Blog con IA', 'blog-ia-gemini' ); ?></h1>

			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo 'error' === $notice['type'] ? 'error' : 'success'; ?> is-dismissible"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
			<?php endif; ?>

			<div class="bia-section">
				<h2><?php esc_html_e( 'Resumen', 'blog-ia-gemini' ); ?></h2>
				<table class="bia-status" role="presentation">
					<tr><th scope="row"><?php esc_html_e( 'Generación diaria', 'blog-ia-gemini' ); ?></th><td>
						<?php
						if ( $s['enabled'] && $next ) {
							/* translators: %s: fecha. */
							echo esc_html( sprintf( __( 'Activada. Próxima: %s', 'blog-ia-gemini' ), wp_date( 'j M Y H:i', $next ) ) );
						} else {
							esc_html_e( 'Desactivada (actívala en "4. Programación y revisión")', 'blog-ia-gemini' );
						}
						?>
					</td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Textos', 'blog-ia-gemini' ); ?></th><td><?php echo esc_html( BIA_AI::label() . ' · ' . BIA_AI::model() ); ?><?php echo '' === BIA_AI::key() ? ' — <strong style="color:#b32d2e">' . esc_html__( 'falta la clave', 'blog-ia-gemini' ) . '</strong>' : ''; ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Imagen destacada', 'blog-ia-gemini' ); ?></th><td><?php echo esc_html( $modes[ $s['image_mode'] ] ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Plugin SEO', 'blog-ia-gemini' ); ?></th><td><?php echo esc_html( BIA_SEO::active_plugin_label() ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Emails de revisión a', 'blog-ia-gemini' ); ?></th><td><?php echo esc_html( BIA_Settings::review_email() ); ?></td></tr>
				</table>
				<?php if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) : ?>
					<p><?php esc_html_e( 'DISABLE_WP_CRON está activo: asegúrate de tener un cron real del servidor llamando a wp-cron.php.', 'blog-ia-gemini' ); ?></p>
				<?php endif; ?>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'bia_settings_group' ); ?>
				<?php // Botón por defecto al pulsar Intro en un campo: solo guarda (los de prueba van después). ?>
				<button type="submit" tabindex="-1" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden"><?php esc_html_e( 'Guardar ajustes', 'blog-ia-gemini' ); ?></button>

				<!-- 1. IA para los textos -->
				<div class="bia-section">
					<h2><?php esc_html_e( '1. IA para escribir los textos', 'blog-ia-gemini' ); ?></h2>
					<p class="bia-intro"><?php esc_html_e( 'Elige qué inteligencia artificial redacta las entradas y pega su clave de API. Los precios y límites gratuitos cambian a menudo: revísalos al crear la clave.', 'blog-ia-gemini' ); ?></p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="bia_text_provider"><?php esc_html_e( 'Proveedor', 'blog-ia-gemini' ); ?></label></th>
							<td>
								<select id="bia_text_provider" name="<?php echo esc_attr( $name ); ?>[text_provider]">
									<?php foreach ( BIA_AI::providers() as $pid => $pdata ) : ?>
										<option value="<?php echo esc_attr( $pid ); ?>" <?php selected( $s['text_provider'], $pid ); ?>><?php echo esc_html( $pdata['label'] ); ?></option>
									<?php endforeach; ?>
								</select>
								<?php foreach ( BIA_AI::providers() as $pid => $pdata ) : ?>
									<p class="description" data-text="<?php echo esc_attr( $pid ); ?>"><?php echo esc_html( $pdata['note'] ); ?> <a href="<?php echo esc_url( $pdata['key_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Obtener clave', 'blog-ia-gemini' ); ?></a></p>
								<?php endforeach; ?>
							</td>
						</tr>
						<tr data-text="gemini">
							<th scope="row"><label for="bia_api_key"><?php esc_html_e( 'Clave de API de Google Gemini', 'blog-ia-gemini' ); ?></label></th>
							<td><?php self::secret_field( 'bia_api_key', $name . '[api_key]', (bool) $s['api_key'], 'BIA_GEMINI_API_KEY', $name . '[api_key_clear]', __( 'Gratis en <a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener">Google AI Studio</a>. También sirve para las imágenes si eliges Gemini en el apartado 2.', 'blog-ia-gemini' ) ); ?></td>
						</tr>
						<tr data-text="gemini">
							<th scope="row"><label for="bia_text_model"><?php esc_html_e( 'Modelo', 'blog-ia-gemini' ); ?></label></th>
							<td>
								<input type="text" id="bia_text_model" class="regular-text" list="bia_text_models" name="<?php echo esc_attr( $name ); ?>[text_model]" value="<?php echo esc_attr( $s['text_model'] ); ?>" />
								<datalist id="bia_text_models"><?php foreach ( BIA_AI::providers()['gemini']['models'] as $m ) : ?><option value="<?php echo esc_attr( $m ); ?>"><?php endforeach; ?></datalist>
							</td>
						</tr>
						<?php
						foreach ( BIA_AI::providers() as $pid => $pdata ) :
							if ( 'gemini' === $pid ) {
								continue;
							}
							?>
							<tr data-text="<?php echo esc_attr( $pid ); ?>">
								<th scope="row"><label for="bia_key_<?php echo esc_attr( $pid ); ?>"><?php /* translators: %s: proveedor. */ echo esc_html( sprintf( __( 'Clave de API de %s', 'blog-ia-gemini' ), $pdata['label'] ) ); ?></label></th>
								<td><?php self::secret_field( 'bia_key_' . $pid, $name . '[provider_keys][' . $pid . ']', ! empty( $pkeys[ $pid ] ), 'BIA_' . strtoupper( $pid ) . '_API_KEY', $name . '[provider_keys_clear][' . $pid . ']' ); ?></td>
							</tr>
							<tr data-text="<?php echo esc_attr( $pid ); ?>">
								<th scope="row"><label for="bia_model_<?php echo esc_attr( $pid ); ?>"><?php esc_html_e( 'Modelo', 'blog-ia-gemini' ); ?></label></th>
								<td>
									<input type="text" id="bia_model_<?php echo esc_attr( $pid ); ?>" class="regular-text" list="bia_models_<?php echo esc_attr( $pid ); ?>" name="<?php echo esc_attr( $name ); ?>[provider_models][<?php echo esc_attr( $pid ); ?>]" value="<?php echo esc_attr( ! empty( $pmodels[ $pid ] ) ? $pmodels[ $pid ] : $pdata['model'] ); ?>" />
									<datalist id="bia_models_<?php echo esc_attr( $pid ); ?>"><?php foreach ( $pdata['models'] as $m ) : ?><option value="<?php echo esc_attr( $m ); ?>"><?php endforeach; ?></datalist>
								</td>
							</tr>
						<?php endforeach; ?>
						<tr>
							<th scope="row"></th>
							<td><button type="submit" name="bia_after_save" value="test_connection" class="button"><?php esc_html_e( 'Guardar y probar conexión', 'blog-ia-gemini' ); ?></button> <span class="description"><?php esc_html_e( 'Guarda la clave y todos los ajustes de la página y comprueba que la IA responde.', 'blog-ia-gemini' ); ?></span></td>
						</tr>
					</table>
				</div>

				<!-- 2. Imagen destacada -->
				<div class="bia-section">
					<h2><?php esc_html_e( '2. Imagen destacada', 'blog-ia-gemini' ); ?></h2>
					<p class="bia-intro"><?php esc_html_e( 'Cómo se consigue la imagen de cada entrada. Siempre se guarda en la Biblioteca de medios con nombre de archivo y texto alternativo pensados para el SEO.', 'blog-ia-gemini' ); ?></p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="bia_image_mode"><?php esc_html_e( 'Origen de la imagen', 'blog-ia-gemini' ); ?></label></th>
							<td>
								<select id="bia_image_mode" name="<?php echo esc_attr( $name ); ?>[image_mode]">
									<?php foreach ( $modes as $mid => $mlabel ) : ?>
										<option value="<?php echo esc_attr( $mid ); ?>" <?php selected( $s['image_mode'], $mid ); ?>><?php echo esc_html( $mlabel ); ?></option>
									<?php endforeach; ?>
								</select>
								<p class="description" data-image="cloudflare"><?php esc_html_e( 'Gratis: 10.000 "neuronas" al día con una cuenta gratuita de Cloudflare (no hace falta tener la web allí ni tarjeta).', 'blog-ia-gemini' ); ?></p>
								<p class="description" data-image="gemini"><?php esc_html_e( 'De pago: requiere la facturación activada en Google AI Studio (unos céntimos por imagen). Usa la clave de Gemini.', 'blog-ia-gemini' ); ?></p>
								<p class="description" data-image="stock"><?php esc_html_e( 'Gratis: busca una foto real en Pixabay, Openverse o Pexels y añade el crédito al autor cuando hace falta.', 'blog-ia-gemini' ); ?></p>
								<p class="description" data-image="none"><?php esc_html_e( 'La entrada llega sin imagen y la añades tú antes de aprobarla.', 'blog-ia-gemini' ); ?></p>
							</td>
						</tr>

						<tr data-image="cloudflare">
							<th scope="row"><label for="bia_cf_account"><?php esc_html_e( 'ID de cuenta de Cloudflare', 'blog-ia-gemini' ); ?></label></th>
							<td>
								<?php if ( defined( 'BIA_CLOUDFLARE_ACCOUNT_ID' ) && BIA_CLOUDFLARE_ACCOUNT_ID ) : ?>
									<p><?php esc_html_e( 'Se está usando la constante BIA_CLOUDFLARE_ACCOUNT_ID definida en wp-config.php.', 'blog-ia-gemini' ); ?></p>
								<?php else : ?>
									<input type="text" id="bia_cf_account" class="regular-text code" name="<?php echo esc_attr( $name ); ?>[cloudflare_account]" value="<?php echo esc_attr( $s['cloudflare_account'] ); ?>" placeholder="0123456789abcdef0123456789abcdef" />
								<?php endif; ?>
								<p class="description"><?php echo wp_kses_post( __( 'Crea una cuenta gratuita en <a href="https://dash.cloudflare.com/sign-up" target="_blank" rel="noopener">Cloudflare</a>. El ID (32 caracteres) aparece en <em>AI &gt; Workers AI &gt; Use REST API</em>.', 'blog-ia-gemini' ) ); ?></p>
							</td>
						</tr>
						<tr data-image="cloudflare">
							<th scope="row"><label for="bia_cf_token"><?php esc_html_e( 'Token de API de Cloudflare', 'blog-ia-gemini' ); ?></label></th>
							<td><?php self::secret_field( 'bia_cf_token', $name . '[cloudflare_token]', (bool) $s['cloudflare_token'], 'BIA_CLOUDFLARE_API_TOKEN', $name . '[cloudflare_token_clear]', __( 'En la misma página: "Create a Workers AI API Token".', 'blog-ia-gemini' ) ); ?></td>
						</tr>
						<tr data-image="cloudflare">
							<th scope="row"><label for="bia_cf_model"><?php esc_html_e( 'Modelo', 'blog-ia-gemini' ); ?></label></th>
							<td>
								<select id="bia_cf_model" name="<?php echo esc_attr( $name ); ?>[cloudflare_model]">
									<?php foreach ( BIA_Image::cloudflare_models() as $mid => $mlabel ) : ?>
										<option value="<?php echo esc_attr( $mid ); ?>" <?php selected( $s['cloudflare_model'], $mid ); ?>><?php echo esc_html( $mlabel ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>

						<tr data-image="gemini" data-gemini-key-image="1">
							<th scope="row"><label for="bia_api_key_img"><?php esc_html_e( 'Clave de API de Google Gemini', 'blog-ia-gemini' ); ?></label></th>
							<td><?php self::secret_field( 'bia_api_key_img', $name . '[api_key_img]', (bool) $s['api_key'], 'BIA_GEMINI_API_KEY', $name . '[api_key_clear_img]', __( 'Es la misma clave de Gemini que se usa para los textos si eliges Gemini en el apartado 1. Créala en <a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener">Google AI Studio</a> y activa allí la facturación.', 'blog-ia-gemini' ) ); ?></td>
						</tr>
						<tr data-image="gemini">
							<th scope="row"><label for="bia_image_model"><?php esc_html_e( 'Modelo', 'blog-ia-gemini' ); ?></label></th>
							<td>
								<input type="text" id="bia_image_model" class="regular-text" list="bia_image_models" name="<?php echo esc_attr( $name ); ?>[image_model]" value="<?php echo esc_attr( $s['image_model'] ); ?>" />
								<datalist id="bia_image_models"><option value="gemini-3.1-flash-image"><option value="gemini-3.1-flash-lite-image"><option value="gemini-3-pro-image"></datalist>
							</td>
						</tr>

						<tr data-image="cloudflare gemini">
							<th scope="row"><label for="bia_image_style"><?php esc_html_e( 'Estilo de la imagen', 'blog-ia-gemini' ); ?></label></th>
							<td><textarea id="bia_image_style" class="large-text" rows="2" name="<?php echo esc_attr( $name ); ?>[image_style]"><?php echo esc_textarea( $s['image_style'] ); ?></textarea></td>
						</tr>
						<tr data-image="cloudflare gemini">
							<th scope="row"><label for="bia_aspect"><?php esc_html_e( 'Proporción', 'blog-ia-gemini' ); ?></label></th>
							<td>
								<select id="bia_aspect" name="<?php echo esc_attr( $name ); ?>[image_aspect]">
									<?php foreach ( array( '16:9', '3:2', '4:3', '1:1' ) as $ratio ) : ?>
										<option value="<?php echo esc_attr( $ratio ); ?>" <?php selected( $s['image_aspect'], $ratio ); ?>><?php echo esc_html( $ratio ); ?></option>
									<?php endforeach; ?>
								</select>
								<span class="description"><?php esc_html_e( '(FLUX.1 schnell siempre genera imágenes cuadradas)', 'blog-ia-gemini' ); ?></span>
							</td>
						</tr>
						<tr data-image="cloudflare gemini">
							<th scope="row"><?php esc_html_e( 'Si la IA falla', 'blog-ia-gemini' ); ?></th>
							<td><label><input type="checkbox" id="bia_stock_fallback" name="<?php echo esc_attr( $name ); ?>[stock_fallback]" value="1" <?php checked( $s['stock_fallback'] ); ?> /> <?php esc_html_e( 'Usar una foto gratuita de un banco de imágenes (configúralos abajo)', 'blog-ia-gemini' ); ?></label></td>
						</tr>
						<tr data-image="cloudflare gemini">
							<th scope="row"></th>
							<td><button type="submit" name="bia_after_save" value="test_image" class="button"><?php esc_html_e( 'Guardar y probar imagen', 'blog-ia-gemini' ); ?></button> <span class="description"><?php esc_html_e( 'Guarda las claves y todos los ajustes de la página y genera una imagen de prueba en la Biblioteca de medios.', 'blog-ia-gemini' ); ?></span></td>
						</tr>

						<tr class="bia-sub" data-stock="1"><th colspan="2"><h3><?php esc_html_e( 'Bancos de fotos gratuitas', 'blog-ia-gemini' ); ?></h3><p class="description" style="font-weight:normal"><?php esc_html_e( 'Se prueban en este orden: Pixabay → Openverse → Pexels. Solo se usan los configurados; si uno falla o no encuentra nada, se pasa al siguiente.', 'blog-ia-gemini' ); ?></p></th></tr>
						<tr data-stock="1">
							<th scope="row"><label for="bia_pixabay_key"><?php esc_html_e( 'Clave de API de Pixabay', 'blog-ia-gemini' ); ?></label></th>
							<td><?php self::secret_field( 'bia_pixabay_key', $name . '[pixabay_api_key]', (bool) $s['pixabay_api_key'], 'BIA_PIXABAY_API_KEY', $name . '[pixabay_api_key_clear]', __( 'Recomendado. Gratis: crea una cuenta y copia tu clave en <a href="https://pixabay.com/api/docs/" target="_blank" rel="noopener">pixabay.com/api/docs</a>. Sin obligación de citar al autor.', 'blog-ia-gemini' ) ); ?></td>
						</tr>
						<tr data-stock="1">
							<th scope="row"><?php esc_html_e( 'Openverse', 'blog-ia-gemini' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[use_openverse]" value="1" <?php checked( $s['use_openverse'] ); ?> /> <?php esc_html_e( 'Usar Openverse (no necesita clave)', 'blog-ia-gemini' ); ?></label><p class="description"><?php esc_html_e( 'Fotos Creative Commons de WordPress.org que permiten uso comercial. Siempre se añade el crédito con autor y licencia.', 'blog-ia-gemini' ); ?></p></td>
						</tr>
						<tr data-stock="1">
							<th scope="row"><label for="bia_pexels_key"><?php esc_html_e( 'Clave de API de Pexels', 'blog-ia-gemini' ); ?></label></th>
							<td><?php self::secret_field( 'bia_pexels_key', $name . '[pexels_api_key]', (bool) $s['pexels_api_key'], 'BIA_PEXELS_API_KEY', $name . '[pexels_api_key_clear]', __( 'Opcional. Solo si ya tienes una (Pexels ha pausado las claves nuevas).', 'blog-ia-gemini' ) ); ?></td>
						</tr>
						<tr data-stock="1">
							<th scope="row"><?php esc_html_e( 'Crédito de la foto', 'blog-ia-gemini' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[stock_credit]" value="1" <?php checked( $s['stock_credit'] ); ?> /> <?php esc_html_e( 'Añadir "Foto de … en …" al final de la entrada', 'blog-ia-gemini' ); ?></label></td>
						</tr>
					</table>
				</div>

				<!-- 3. Contenido -->
				<div class="bia-section">
					<h2><?php esc_html_e( '3. Contenido', 'blog-ia-gemini' ); ?></h2>
					<p class="bia-intro"><?php esc_html_e( 'De qué escribe el blog y cómo. Puedes rellenarlo automáticamente leyendo tu web:', 'blog-ia-gemini' ); ?>
						<button type="submit" name="bia_after_save" value="autofill" class="button button-small" onclick="return confirm('<?php echo esc_js( __( 'Se guardarán los ajustes de la página y la IA leerá tu web para sustituir temática, público, temas, palabras clave, tono, idioma, instrucciones y estilo de imagen (podrás deshacerlo). ¿Continuar?', 'blog-ia-gemini' ) ); ?>');"><?php esc_html_e( 'Guardar y leer la web para rellenar', 'blog-ia-gemini' ); ?></button>
						<?php if ( get_option( 'bia_settings_backup' ) ) : ?>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bia_autofill_undo' ), 'bia_autofill_undo' ) ); ?>"><?php esc_html_e( 'Deshacer el último autocompletado', 'blog-ia-gemini' ); ?></a>
						<?php endif; ?>
					</p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="bia_site_niche"><?php esc_html_e( 'Temática de la web', 'blog-ia-gemini' ); ?></label></th>
							<td><textarea id="bia_site_niche" class="large-text" rows="3" name="<?php echo esc_attr( $name ); ?>[site_niche]" placeholder="<?php esc_attr_e( 'Ej.: Colegio concertado bilingüe en Madrid con Infantil, Primaria y Secundaria.', 'blog-ia-gemini' ); ?>"><?php echo esc_textarea( $s['site_niche'] ); ?></textarea></td>
						</tr>
						<tr>
							<th scope="row"><label for="bia_audience"><?php esc_html_e( 'Público objetivo', 'blog-ia-gemini' ); ?></label></th>
							<td><input type="text" id="bia_audience" class="large-text" name="<?php echo esc_attr( $name ); ?>[audience]" value="<?php echo esc_attr( $s['audience'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="bia_topics"><?php esc_html_e( 'Temas', 'blog-ia-gemini' ); ?></label></th>
							<td>
								<textarea id="bia_topics" class="large-text" rows="6" name="<?php echo esc_attr( $name ); ?>[topics]" placeholder="<?php esc_attr_e( 'Un tema por línea', 'blog-ia-gemini' ); ?>"><?php echo esc_textarea( $s['topics'] ); ?></textarea>
								<fieldset>
									<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[topic_mode]" value="ai" <?php checked( $s['topic_mode'], 'ai' ); ?> /> <?php esc_html_e( 'Usarlos como áreas generales y que la IA proponga cada día un tema concreto (recomendado)', 'blog-ia-gemini' ); ?></label><br />
									<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[topic_mode]" value="rotate" <?php checked( $s['topic_mode'], 'rotate' ); ?> /> <?php esc_html_e( 'Usar cada línea como título del día, en orden', 'blog-ia-gemini' ); ?></label><br />
									<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[topic_mode]" value="random" <?php checked( $s['topic_mode'], 'random' ); ?> /> <?php esc_html_e( 'Usar cada línea como título del día, al azar', 'blog-ia-gemini' ); ?></label>
								</fieldset>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="bia_keywords"><?php esc_html_e( 'Palabras clave de interés', 'blog-ia-gemini' ); ?></label></th>
							<td><textarea id="bia_keywords" class="large-text" rows="2" name="<?php echo esc_attr( $name ); ?>[keywords]"><?php echo esc_textarea( $s['keywords'] ); ?></textarea><p class="description"><?php esc_html_e( 'Opcional. Separadas por comas.', 'blog-ia-gemini' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="bia_tone"><?php esc_html_e( 'Tono', 'blog-ia-gemini' ); ?></label></th>
							<td>
								<input type="text" id="bia_tone" class="regular-text" list="bia_tones" name="<?php echo esc_attr( $name ); ?>[tone]" value="<?php echo esc_attr( $s['tone'] ); ?>" />
								<datalist id="bia_tones"><option value="cercano y profesional"><option value="cálido y cercano"><option value="formal y técnico"><option value="divertido y desenfadado"><option value="didáctico"></datalist>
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
							<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[add_faq]" value="1" <?php checked( $s['add_faq'] ); ?> /> <?php esc_html_e( 'Añadir una sección de preguntas frecuentes al final', 'blog-ia-gemini' ); ?></label></td>
						</tr>
						<tr>
							<th scope="row"><label for="bia_extra"><?php esc_html_e( 'Instrucciones adicionales', 'blog-ia-gemini' ); ?></label></th>
							<td><textarea id="bia_extra" class="large-text" rows="3" name="<?php echo esc_attr( $name ); ?>[extra_instructions]" placeholder="<?php esc_attr_e( 'Ej.: No inventes datos del centro. Termina invitando a conocernos.', 'blog-ia-gemini' ); ?>"><?php echo esc_textarea( $s['extra_instructions'] ); ?></textarea></td>
						</tr>
					</table>
				</div>

				<!-- 4. Programación y revisión -->
				<div class="bia-section">
					<h2><?php esc_html_e( '4. Programación y revisión', 'blog-ia-gemini' ); ?></h2>
					<p class="bia-intro"><?php esc_html_e( 'Cuándo se generan las entradas y cómo te llegan para aprobarlas. Nada se publica sin tu aprobación.', 'blog-ia-gemini' ); ?></p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Generación diaria', 'blog-ia-gemini' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1" <?php checked( $s['enabled'] ); ?> /> <strong><?php esc_html_e( 'Activar: generar entradas automáticamente cada día', 'blog-ia-gemini' ); ?></strong></label></td>
						</tr>
						<tr>
							<th scope="row"><label for="bia_run_time"><?php esc_html_e( 'Hora', 'blog-ia-gemini' ); ?></label></th>
							<td><input type="time" id="bia_run_time" name="<?php echo esc_attr( $name ); ?>[run_time]" value="<?php echo esc_attr( $s['run_time'] ); ?>" /> <span class="description"><?php echo esc_html( wp_timezone_string() ); ?></span></td>
						</tr>
						<tr>
							<th scope="row"><label for="bia_ppd"><?php esc_html_e( 'Entradas al día', 'blog-ia-gemini' ); ?></label></th>
							<td><input type="number" id="bia_ppd" min="1" max="5" name="<?php echo esc_attr( $name ); ?>[posts_per_day]" value="<?php echo esc_attr( $s['posts_per_day'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="bia_review_email"><?php esc_html_e( 'Enviar para revisar a', 'blog-ia-gemini' ); ?></label></th>
							<td><input type="email" id="bia_review_email" class="regular-text" name="<?php echo esc_attr( $name ); ?>[review_email]" value="<?php echo esc_attr( $s['review_email'] ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" /><p class="description"><?php esc_html_e( 'Vacío = email de administración de la web. El email trae la vista previa y los botones Aprobar y publicar, Editar y Descartar.', 'blog-ia-gemini' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="bia_expiry"><?php esc_html_e( 'Caducidad del enlace de aprobación', 'blog-ia-gemini' ); ?></label></th>
							<td><input type="number" id="bia_expiry" min="1" max="60" name="<?php echo esc_attr( $name ); ?>[link_expiry_days]" value="<?php echo esc_attr( $s['link_expiry_days'] ); ?>" /> <?php esc_html_e( 'días', 'blog-ia-gemini' ); ?></td>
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
								<p><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[allow_new_category]" value="1" <?php checked( $s['allow_new_category'] ); ?> /> <?php esc_html_e( 'Permitir que la IA cree categorías nuevas si no hay una adecuada', 'blog-ia-gemini' ); ?></label></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="bia_tags"><?php esc_html_e( 'Máximo de etiquetas', 'blog-ia-gemini' ); ?></label></th>
							<td><input type="number" id="bia_tags" min="0" max="15" name="<?php echo esc_attr( $name ); ?>[max_tags]" value="<?php echo esc_attr( $s['max_tags'] ); ?>" /></td>
						</tr>
					</table>
				</div>

				<!-- 5. SEO -->
				<div class="bia-section">
					<h2><?php esc_html_e( '5. SEO', 'blog-ia-gemini' ); ?></h2>
					<p class="bia-intro">
						<?php
						/* translators: %s: plugin SEO detectado. */
						echo esc_html( sprintf( __( 'Cada entrada incluye título SEO, meta descripción, slug, palabra clave, encabezados H2/H3, etiquetas y texto alternativo de la imagen. Se guardan en Yoast SEO, Rank Math o SEOPress. Plugin detectado: %s.', 'blog-ia-gemini' ), BIA_SEO::active_plugin_label() ) );
						?>
					</p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Sin plugin SEO', 'blog-ia-gemini' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[seo_meta_fallback]" value="1" <?php checked( $s['seo_meta_fallback'] ); ?> /> <?php esc_html_e( 'Si no hay Yoast, Rank Math ni SEOPress, añadir el título SEO, la meta descripción y las etiquetas Open Graph a las entradas generadas', 'blog-ia-gemini' ); ?></label></td>
						</tr>
					</table>
				</div>

				<?php submit_button( __( 'Guardar ajustes', 'blog-ia-gemini' ) ); ?>
			</form>

			<div class="bia-section">
				<h2><?php esc_html_e( 'Generar ahora', 'blog-ia-gemini' ); ?></h2>
				<p class="bia-intro"><?php esc_html_e( 'Crea una entrada al momento y te la envía por email para revisarla, sin esperar a la hora programada. Tarda uno o dos minutos.', 'blog-ia-gemini' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="this.querySelector('[type=submit]').disabled=true;this.querySelector('.spinner').classList.add('is-active');">
					<input type="hidden" name="action" value="bia_generate_now" />
					<?php wp_nonce_field( 'bia_generate_now' ); ?>
					<input type="text" name="bia_topic" class="regular-text" placeholder="<?php esc_attr_e( 'Tema concreto (opcional)', 'blog-ia-gemini' ); ?>" />
					<?php submit_button( __( 'Generar una entrada ahora', 'blog-ia-gemini' ), 'primary', 'submit', false ); ?>
					<span class="spinner" style="float:none"></span>
				</form>
				<p></p>
			</div>

			<?php self::render_recent(); ?>
			<?php self::render_log(); ?>

			<script>
			( function () {
				var text  = document.getElementById( 'bia_text_provider' );
				var image = document.getElementById( 'bia_image_mode' );
				var fb    = document.getElementById( 'bia_stock_fallback' );
				function update() {
					var t = text ? text.value : '', i = image ? image.value : '';
					var stock = 'stock' === i || ( ( 'cloudflare' === i || 'gemini' === i ) && fb && fb.checked );
					document.querySelectorAll( '.bia-settings [data-text]' ).forEach( function ( el ) {
						el.style.display = el.getAttribute( 'data-text' ).split( ' ' ).indexOf( t ) > -1 ? '' : 'none';
					} );
					document.querySelectorAll( '.bia-settings [data-image]' ).forEach( function ( el ) {
						var show = el.getAttribute( 'data-image' ).split( ' ' ).indexOf( i ) > -1;
						// La clave de Gemini en imágenes solo se pide aquí si el texto no usa Gemini (si no, ya está en el apartado 1).
						if ( show && el.hasAttribute( 'data-gemini-key-image' ) ) { show = 'gemini' !== t; }
						el.style.display = show ? '' : 'none';
					} );
					document.querySelectorAll( '.bia-settings [data-stock]' ).forEach( function ( el ) {
						el.style.display = stock ? '' : 'none';
					} );
				}
				[ text, image, fb ].forEach( function ( el ) { if ( el ) { el.addEventListener( 'change', update ); } } );
				update();
			} )();
			</script>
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
			'cloudflare' => __( 'Generada con IA: Cloudflare Workers AI (gratis)', 'blog-ia-gemini' ),
			'gemini'     => __( 'Generada con IA: Google Gemini (de pago)', 'blog-ia-gemini' ),
			'stock'      => __( 'Foto gratuita de un banco de imágenes (Pixabay, Openverse…)', 'blog-ia-gemini' ),
			'none'       => __( 'Sin imagen (la pongo yo al revisar)', 'blog-ia-gemini' ),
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
