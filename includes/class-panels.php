<?php
/**
 * Painéis eletrônicos: cadastro, configuração efetiva, feed público de chamadas,
 * página independente do tema e shortcode [rpsga_painel].
 *
 * Segurança: o painel é público por design (roda em TV), mas cada um só é
 * acessível pela sua chave aleatória de 32 caracteres. Os endpoints públicos
 * devolvem apenas dados de exibição (senha, guichê, departamento, horário e,
 * se autorizado, o primeiro nome). Nada administrativo é exposto.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Panels extends RPSGA_Crud {

	public const TABLE    = 'panels';
	public const ENTITY   = 'panel';
	public const SCOPE = 'column';
	public const HAS_SLUG = false;

	public static function title(): string {
		return __( 'Painéis eletrônicos', 'rpsga' );
	}

	public static function singular(): string {
		return __( 'Painel', 'rpsga' );
	}

	private static function inherit_options(): array {
		return array(
			'1' => __( 'Sim', 'rpsga' ),
			'0' => __( 'Não', 'rpsga' ),
		);
	}

	public static function fields(): array {
		$inherit = __( 'Em branco = usa o padrão das Configurações.', 'rpsga' );
		return array(
			'unit_id'        => array( 'label' => __( 'Unidade', 'rpsga' ), 'type' => 'select', 'required' => true, 'options' => array( 'RPSGA_Units', 'map' ), 'list' => true ),
			'department_id'  => array( 'label' => __( 'Departamento', 'rpsga' ), 'type' => 'select', 'options' => array( 'RPSGA_Departments', 'map' ), 'list' => true, 'help' => __( 'Vazio = exibe as chamadas de todos os departamentos da unidade.', 'rpsga' ) ),
			'name'           => array( 'label' => __( 'Nome do painel', 'rpsga' ), 'type' => 'text', 'required' => true, 'list' => true ),
			'header_html'    => array( 'label' => __( 'Texto do cabeçalho', 'rpsga' ), 'type' => 'html', 'store' => 'settings', 'help' => $inherit ),
			'no_video_html'  => array( 'label' => __( 'Texto institucional (sem vídeo)', 'rpsga' ), 'type' => 'html', 'store' => 'settings', 'help' => $inherit ),
			'video_enabled'  => array( 'label' => __( 'Reproduzir vídeos', 'rpsga' ), 'type' => 'select', 'options' => self::inherit_options(), 'store' => 'settings', 'help' => $inherit ),
			'resume_seconds' => array( 'label' => __( 'Segundos para retomar o vídeo após a chamada', 'rpsga' ), 'type' => 'int', 'store' => 'settings', 'help' => $inherit ),
			'history_size'   => array( 'label' => __( 'Quantidade de chamadas no histórico', 'rpsga' ), 'type' => 'int', 'store' => 'settings', 'help' => $inherit ),
			'voice_enabled'  => array( 'label' => __( 'Anunciar por voz', 'rpsga' ), 'type' => 'select', 'options' => self::inherit_options(), 'store' => 'settings', 'help' => $inherit ),
			'show_name'      => array( 'label' => __( 'Exibir primeiro nome do atendido', 'rpsga' ), 'type' => 'select', 'options' => self::inherit_options(), 'store' => 'settings', 'help' => __( 'LGPD: só o primeiro nome é exibido, e apenas se a senha tiver nome informado.', 'rpsga' ) ),
		);
	}

	/* ---------- Cadastro (admin) ---------- */

	public static function sanitize( array $input ): array {
		$data     = parent::sanitize( $input );
		$settings = array();
		foreach ( static::fields() as $key => $f ) {
			if ( 'settings' !== ( $f['store'] ?? '' ) ) {
				continue;
			}
			$value = $data[ $key ] ?? null;
			unset( $data[ $key ] );
			if ( null !== $value && '' !== $value && '__invalid__' !== $value ) {
				$settings[ $key ] = $value;
			}
		}
		$data['settings'] = wp_json_encode( $settings );
		return $data;
	}

	public static function validate( array $data, int $id ): array {
		$errors = parent::validate( $data, $id );
		if ( $errors ) {
			return $errors;
		}
		if ( ! RPSGA_Units::find( (int) $data['unit_id'] ) ) {
			$errors[] = __( 'Unidade inexistente.', 'rpsga' );
		}
		if ( ! empty( $data['department_id'] ) ) {
			$dept = RPSGA_Departments::find( (int) $data['department_id'] );
			if ( ! $dept || (int) $dept->unit_id !== (int) $data['unit_id'] ) {
				$errors[] = __( 'O departamento não pertence à unidade escolhida.', 'rpsga' );
			}
		}
		return $errors;
	}

	protected static function before_write( array $data, int $id ): array {
		if ( ! $id ) {
			$data['panel_key'] = wp_generate_password( 32, false, false );
		}
		return $data;
	}

	public static function find( int $id ): ?object {
		$row = parent::find( $id );
		if ( $row ) {
			$cfg = self::decode( $row );
			foreach ( static::fields() as $key => $f ) {
				if ( 'settings' === ( $f['store'] ?? '' ) ) {
					$row->$key = $cfg[ $key ] ?? '';
				}
			}
		}
		return $row;
	}

	private static function decode( object $row ): array {
		$cfg = json_decode( (string) ( $row->settings ?? '' ), true );
		return is_array( $cfg ) ? $cfg : array();
	}

	public static function delete_blocker( int $id ): ?string {
		return null;
	}

	public static function delete( int $id ): ?string {
		global $wpdb;
		$error = parent::delete( $id );
		if ( ! $error ) {
			// Mídias e mensagens exclusivas deste painel não fazem sentido sem ele.
			$wpdb->delete( RPSGA_Database::table( 'media' ), array( 'panel_id' => $id ), array( '%d' ) );
			$wpdb->delete( RPSGA_Database::table( 'messages' ), array( 'panel_id' => $id ), array( '%d' ) );
		}
		return $error;
	}

	public static function panel_url( string $key ): string {
		return add_query_arg( 'rpsga_panel', $key, home_url( '/' ) );
	}

	public static function extra_columns(): array {
		return array(
			'url'       => __( 'Endereço (TV/navegador)', 'rpsga' ),
			'shortcode' => __( 'Shortcode', 'rpsga' ),
		);
	}

	public static function extra_cell( string $key, object $row ): string {
		return 'url' === $key ? self::panel_url( (string) $row->panel_key ) : '[rpsga_painel painel="' . $row->panel_key . '"]';
	}

	/* ---------- Consulta ---------- */

	public static function find_by_key( string $key ): ?object {
		global $wpdb;
		if ( ! preg_match( '/^[A-Za-z0-9]{32}$/', $key ) ) {
			return null;
		}
		$t   = static::table();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE panel_key = %s AND status = 'active'", $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $row ) {
			return null;
		}
		$unit = RPSGA_Units::find( (int) $row->unit_id );
		if ( ! $unit || 'active' !== $unit->status ) {
			return null;
		}
		$row->cfg = self::decode( $row );
		return $row;
	}

	/**
	 * Painel por unidade/departamento (atributos do shortcode).
	 */
	public static function find_by_scope( int $unit_id, int $department_id ): ?object {
		global $wpdb;
		$t   = static::table();
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT panel_key FROM {$t} WHERE status = 'active' AND unit_id = %d AND ( department_id = %d OR ( %d = 0 AND department_id IS NULL ) ) ORDER BY id ASC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$unit_id,
				$department_id,
				$department_id
			)
		);
		return $row ? self::find_by_key( (string) $row->panel_key ) : null;
	}

	/**
	 * Configuração efetiva: valor do painel ou, se vazio, o padrão global.
	 */
	public static function effective( object $panel ): array {
		$cfg = $panel->cfg ?? array();
		$pick = static function ( string $key, string $global ) use ( $cfg ) {
			return ( isset( $cfg[ $key ] ) && '' !== $cfg[ $key ] ) ? $cfg[ $key ] : RPSGA_Settings::get( $global );
		};

		return array(
			'header_html'    => (string) $pick( 'header_html', 'panel_header_html' ),
			'no_video_html'  => (string) $pick( 'no_video_html', 'panel_no_video_html' ),
			'video_enabled'  => '1' === (string) $pick( 'video_enabled', 'panel_video_enabled' ),
			'resume_seconds' => max( 5, (int) $pick( 'resume_seconds', 'panel_video_resume_s' ) ),
			'history_size'   => max( 1, min( 15, (int) $pick( 'history_size', 'panel_history_size' ) ) ),
			'voice_enabled'  => '1' === (string) $pick( 'voice_enabled', 'voice_enabled' ),
			'show_name'      => '1' === (string) $pick( 'show_name', 'panel_show_name' ),
		);
	}

	/* ---------- REST pública (por chave) ---------- */

	public static function register_routes(): void {
		$args = array(
			'methods'             => 'GET',
			'permission_callback' => '__return_true',
			'args'                => array( 'key' => array( 'validate_callback' => static fn( $v ) => (bool) preg_match( '/^[A-Za-z0-9]{32}$/', (string) $v ) ) ),
		);
		register_rest_route( RPSGA_API::NS, '/panel/(?P<key>[A-Za-z0-9]{32})/config', array_merge( $args, array( 'callback' => array( __CLASS__, 'rest_config' ) ) ) );
		register_rest_route( RPSGA_API::NS, '/panel/(?P<key>[A-Za-z0-9]{32})/feed', array_merge( $args, array( 'callback' => array( __CLASS__, 'rest_feed' ) ) ) );
	}

	private static function respond( array $data ) {
		$response = rest_ensure_response( $data );
		if ( is_object( $response ) && method_exists( $response, 'header' ) ) {
			$response->header( 'Cache-Control', 'no-store' );
		}
		return $response;
	}

	public const BAD_KEY_MAX    = 30;
	public const BAD_KEY_WINDOW = 300;

	/**
	 * Resposta para chave inexistente. Cada erro conta para o limite por IP; ao estourar
	 * (30 chaves erradas em 5 min), o IP recebe 429 também em chaves válidas até a janela reabrir.
	 */
	private static function not_found() {
		RPSGA_Throttle::hit( 'panelkey', self::BAD_KEY_MAX, self::BAD_KEY_WINDOW );
		return new WP_Error( 'rpsga_panel_not_found', __( 'Painel não encontrado.', 'rpsga' ), array( 'status' => 404 ) );
	}

	private static function too_many() {
		return new WP_Error( 'rpsga_too_many', __( 'Muitas tentativas. Aguarde alguns minutos.', 'rpsga' ), array( 'status' => 429 ) );
	}

	public static function rest_feed( $request ) {
		global $wpdb;
		if ( RPSGA_Throttle::blocked( 'panelkey', self::BAD_KEY_MAX, self::BAD_KEY_WINDOW ) ) {
			return self::too_many();
		}
		$panel = self::find_by_key( (string) $request->get_param( 'key' ) );
		if ( ! $panel ) {
			return self::not_found();
		}
		$eff   = self::effective( $panel );
		$calls = RPSGA_Database::table( 'calls' );
		$tix   = RPSGA_Database::table( 'tickets' );
		$ctr   = RPSGA_Database::table( 'counters' );
		$dep   = RPSGA_Database::table( 'departments' );

		$where = 'c.unit_id = %d AND c.called_at >= %s';
		$args  = array( (int) $panel->unit_id, current_time( 'Y-m-d' ) . ' 00:00:00' );
		if ( ! empty( $panel->department_id ) ) {
			$where .= ' AND c.department_id = %d';
			$args[] = (int) $panel->department_id;
		}
		$args[] = min( 40, ( $eff['history_size'] + 1 ) * 3 );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.id, c.called_at, t.code, t.client_name, ctr.display_name AS counter, d.name AS department
				FROM {$calls} c
				INNER JOIN {$tix} t ON t.id = c.ticket_id
				LEFT JOIN {$ctr} ctr ON ctr.id = c.counter_id
				LEFT JOIN {$dep} d ON d.id = c.department_id
				WHERE {$where} ORDER BY c.id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL
				$args
			)
		);

		$say_name = $eff['voice_enabled'] && '1' === (string) RPSGA_Settings::get( 'voice_say_name' );
		$out      = array();
		foreach ( $rows as $r ) {
			$item = array(
				'id'         => (int) $r->id,
				'code'       => $r->code,
				'counter'    => (string) $r->counter,
				'department' => (string) $r->department,
				'time'       => substr( (string) $r->called_at, 11, 5 ),
			);
			if ( '' !== trim( (string) $r->client_name ) ) {
				$parts = preg_split( '/\s+/', trim( (string) $r->client_name ) );
				$first = mb_substr( (string) $parts[0], 0, 30 );
				if ( $eff['show_name'] ) {
					$item['name'] = $first;
				}
				if ( $say_name ) {
					$item['spoken_name'] = $first;
				}
			}
			$out[] = $item;
		}

		return self::respond( array( 'calls' => $out, 'history_size' => $eff['history_size'] ) );
	}

	public static function rest_config( $request ) {
		if ( RPSGA_Throttle::blocked( 'panelkey', self::BAD_KEY_MAX, self::BAD_KEY_WINDOW ) ) {
			return self::too_many();
		}
		global $wpdb;
		$panel = self::find_by_key( (string) $request->get_param( 'key' ) );
		if ( ! $panel ) {
			return self::not_found();
		}
		$eff = self::effective( $panel );
		$pid = (int) $panel->id;

		$media = array();
		if ( $eff['video_enabled'] ) {
			$t    = RPSGA_Database::table( 'media' );
			$rows = $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$t} WHERE status = 'active' AND ( panel_id IS NULL OR panel_id = %d ) ORDER BY sort_order ASC, id ASC", $pid ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);
			foreach ( $rows as $m ) {
				$url = wp_get_attachment_url( (int) $m->attachment_id );
				if ( $url ) {
					$media[] = array(
						'type'    => 'image' === $m->media_type ? 'image' : 'video',
						'url'     => esc_url_raw( $url ),
						'seconds' => $m->display_seconds ? (int) $m->display_seconds : (int) RPSGA_Settings::get( 'panel_media_seconds' ),
					);
				}
			}
		}

		$mt       = RPSGA_Database::table( 'messages' );
		$messages = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT content, is_priority FROM {$mt} WHERE status = 'active' AND ( panel_id IS NULL OR panel_id = %d ) ORDER BY sort_order ASC, id ASC", $pid ) ) as $m ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$messages[] = array( 'html' => wp_kses_post( $m->content ), 'priority' => (bool) $m->is_priority );
		}

		$ws = (string) RPSGA_Settings::get( 'websocket_url' );

		$payload = array(
			'name'           => $panel->name,
			'header_html'    => wp_kses_post( (string) $eff['header_html'] ),
			'no_video_html'  => wp_kses_post( (string) $eff['no_video_html'] ),
			'media'          => $media,
			'video_volume'   => max( 0, min( 100, (int) RPSGA_Settings::get( 'panel_video_volume' ) ) ),
			'resume_seconds' => $eff['resume_seconds'],
			'history_size'   => $eff['history_size'],
			'voice'          => array(
				'enabled'  => $eff['voice_enabled'],
				'lang'     => (string) RPSGA_Settings::get( 'voice_lang' ),
				'rate'     => (float) RPSGA_Settings::get( 'voice_rate' ),
				'volume'   => max( 0, min( 100, (int) RPSGA_Settings::get( 'voice_volume' ) ) ),
				'repeat'   => max( 1, min( 3, (int) RPSGA_Settings::get( 'voice_repeat' ) ) ),
				'name'     => (string) RPSGA_Settings::get( 'voice_name' ),
				'template' => (string) RPSGA_Settings::get( 'voice_template' ),
				'template_named' => (string) RPSGA_Settings::get( 'voice_template_named' ),
				'gender'   => 'any' === (string) RPSGA_Settings::get( 'voice_gender' ) ? 'any' : 'female',
				'alert'    => '1' === (string) RPSGA_Settings::get( 'alert_sound' ),
				'alert_style'  => in_array( (string) RPSGA_Settings::get( 'alert_style' ), array( 'chime', 'triple', 'siren', 'beep' ), true ) ? (string) RPSGA_Settings::get( 'alert_style' ) : 'chime',
				'alert_volume' => max( 0, min( 100, (int) RPSGA_Settings::get( 'alert_volume' ) ) ),
				'alert_repeat' => max( 1, min( 3, (int) RPSGA_Settings::get( 'alert_repeat' ) ) ),
				'alert_flash'  => '1' === (string) RPSGA_Settings::get( 'alert_flash' ),
			),
			'ticker'         => array(
				'messages' => $messages,
				'speed'    => max( 10, (int) RPSGA_Settings::get( 'panel_ticker_speed' ) ),
				'font_px'  => max( 12, (int) RPSGA_Settings::get( 'panel_ticker_font_px' ) ),
				'gap_px'   => max( 20, (int) RPSGA_Settings::get( 'panel_ticker_gap_px' ) ),
				'color'    => (string) RPSGA_Settings::get( 'panel_ticker_color' ),
				'bg'       => (string) RPSGA_Settings::get( 'panel_ticker_bg' ),
			),
			'colors'         => array(
				'bg'     => (string) RPSGA_Settings::get( 'panel_color_bg' ),
				'accent' => (string) RPSGA_Settings::get( 'panel_color_accent' ),
				'header_bg' => (string) RPSGA_Settings::get( 'panel_header_bg' ),
				'header' => (string) RPSGA_Settings::get( 'panel_header_color' ),
				'clock' => (string) RPSGA_Settings::get( 'panel_clock_color' ),
				'date' => (string) RPSGA_Settings::get( 'panel_date_color' ),
				'frame' => (string) RPSGA_Settings::get( 'panel_frame_bg' ),
				'radius' => max( 0, min( 60, (int) RPSGA_Settings::get( 'panel_frame_radius' ) ) ),
				'gap' => max( 0, min( 40, (int) RPSGA_Settings::get( 'panel_frame_gap' ) ) ),
			),
			'poll_ms'        => max( 1000, (int) RPSGA_Settings::get( 'poll_interval_ms' ) ),
			'ws_url'         => $ws,
		);

		$payload['version']        = md5( (string) wp_json_encode( $payload ) );
		$payload['now']            = (int) round( microtime( true ) * 1000 );
		$payload['offset_seconds'] = (int) wp_timezone()->getOffset( new DateTime( 'now' ) );

		return self::respond( $payload );
	}

	/* ---------- Página independente do tema e shortcode ---------- */

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'render_standalone' ), 1 );
	}

	public static function render_standalone(): void {
		$legacy_param = 's' . 'ga_panel';
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( ! isset( $_GET['rpsga_panel'] ) && ! isset( $_GET[ $legacy_param ] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification
		$raw_key = isset( $_GET['rpsga_panel'] ) ? $_GET['rpsga_panel'] : $_GET[ $legacy_param ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$key   = sanitize_text_field( wp_unslash( (string) $raw_key ) );
		$panel = self::find_by_key( $key );

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'Content-Type: text/html; charset=utf-8' );

		if ( RPSGA_Throttle::blocked( 'panelkey', self::BAD_KEY_MAX, self::BAD_KEY_WINDOW ) ) {
			status_header( 429 );
			header( 'Retry-After: ' . self::BAD_KEY_WINDOW );
			echo '<!doctype html><meta charset="utf-8"><title>429</title><p>' . esc_html__( 'Muitas tentativas. Aguarde alguns minutos.', 'rpsga' ) . '</p>';
			exit;
		}

		if ( ! $panel ) {
			RPSGA_Throttle::hit( 'panelkey', self::BAD_KEY_MAX, self::BAD_KEY_WINDOW );
			status_header( 404 );
			echo '<!doctype html><meta charset="utf-8"><title>404</title><p>' . esc_html__( 'Painel não encontrado.', 'rpsga' ) . '</p>';
			exit;
		}

		$boot = array(
			'root' => esc_url_raw( rest_url( RPSGA_API::NS . '/' ) ),
			'key'  => $panel->panel_key,
		);
		include RPSGA_PATH . 'templates/display-panel.php';
		exit;
	}

	/**
	 * [rpsga_painel painel="CHAVE"] ou [rpsga_painel unidade="1" departamento="1"]
	 */
	public static function shortcode( $atts ): string {
		$a = shortcode_atts( array( 'painel' => '', 'unidade' => 0, 'departamento' => 0 ), (array) $atts, 'rpsga_painel' );

		$panel = '' !== $a['painel'] ? self::find_by_key( sanitize_text_field( (string) $a['painel'] ) ) : null;
		if ( ! $panel && absint( $a['unidade'] ) ) {
			$panel = self::find_by_scope( absint( $a['unidade'] ), absint( $a['departamento'] ) );
		}
		if ( ! $panel ) {
			return RPSGA_Permissions::can( 'rpsga_manage_unit' ) ? '<p>' . esc_html__( 'RPSGA: painel não encontrado ou inativo. Verifique o shortcode.', 'rpsga' ) . '</p>' : '';
		}

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}

		return sprintf(
			'<iframe src="%s" title="%s" allow="autoplay; fullscreen" allowfullscreen style="position:fixed;inset:0;width:100%%;height:100%%;border:0;z-index:999999;background:#000"></iframe>',
			esc_url( self::panel_url( (string) $panel->panel_key ) ),
			esc_attr( $panel->name )
		);
	}
}
