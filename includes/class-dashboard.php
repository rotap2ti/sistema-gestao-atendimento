<?php
/**
 * Dashboard em tempo real (painel administrativo e shortcode [rpsga_dashboard]).
 *
 * Dois endpoints enxutos via admin-ajax (jQuery):
 *  - part=cards  : contagens do dia, tempos médios, maior espera (poucas consultas; roda a cada ciclo);
 *  - part=tables : departamentos, atendentes e horários (roda a cada N ciclos).
 * Escopo e capability são verificados em toda chamada; a unidade pedida é validada contra o escopo.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Dashboard {

	/** A cada quantos ciclos de "cards" as tabelas e gráficos são recarregados. */
	private const TABLES_EVERY = 5;

	public static function init(): void {
		add_action( 'wp_ajax_rpsga_dashboard_data', array( __CLASS__, 'ajax' ) );
		add_shortcode( 'rpsga_dashboard', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 's' . 'ga_dashboard', array( __CLASS__, 'shortcode' ) );
	}

	private static function filters( int $unit_id ): array {
		$today = current_time( 'Y-m-d' );
		return RPSGA_Reports::normalize_filters( array( 'from' => $today, 'to' => $today, 'unit_id' => $unit_id ) );
	}

	public static function cards( int $unit_id ): array {
		$f = self::filters( $unit_id );
		$s = RPSGA_Reports::summary( $f );
		return array(
			'issued'           => $s['issued'],
			'waiting'          => $s['waiting'],
			'called'           => $s['called'],
			'in_progress'      => $s['in_progress'],
			'finished'         => $s['finished'],
			'cancelled'        => $s['cancelled'],
			'no_show'          => $s['no_show'],
			'avg_wait'         => RPSGA_Reports::format_duration( $s['avg_wait'] ) ?: '—',
			'avg_service'      => RPSGA_Reports::format_duration( $s['avg_service'] ) ?: '—',
			'max_wait'         => RPSGA_Reports::format_duration( $s['max_wait'] ) ?: '—',
			'oldest_waiting'   => null === ( $o = RPSGA_Reports::oldest_waiting( $f ) ) ? '—' : RPSGA_Reports::format_duration( $o ),
			'active_attendants' => count( RPSGA_Reports::active_attendances( $f ) ),
			'updated'          => current_time( 'H:i:s' ),
		);
	}

	public static function tables( int $unit_id ): array {
		$f      = self::filters( $unit_id );
		$queues = RPSGA_Reports::queue_status_by_department( $f );
		$deps   = array();
		$names  = RPSGA_Departments::map();
		$agg    = array();
		foreach ( RPSGA_Reports::by_department( $f ) as $r ) {
			$agg[ $r['department_id'] ] = $r;
		}
		foreach ( $queues as $id => $q ) {
			$deps[] = array(
				'name'        => $names[ $id ] ?? '#' . $id,
				'waiting'     => $q['waiting'],
				'active'      => $q['active'],
				'finished'    => $q['finished'],
				'avg_wait'    => RPSGA_Reports::format_duration( $agg[ $id ]['avg_wait'] ?? null ) ?: '—',
				'avg_service' => RPSGA_Reports::format_duration( $agg[ $id ]['avg_service'] ?? null ) ?: '—',
			);
		}
		usort( $deps, static fn( $a, $b ) => $b['waiting'] <=> $a['waiting'] ?: strcasecmp( $a['name'], $b['name'] ) );

		$live = RPSGA_Reports::active_attendances( $f );
		$atts = array();
		$seen = array();
		foreach ( RPSGA_Reports::by_attendant( $f ) as $r ) {
			$seen[ $r['user_id'] ] = true;
			$atts[]                = self::attendant_row( $r['name'], $r, $live[ $r['user_id'] ] ?? null );
		}
		foreach ( $live as $uid => $l ) {
			if ( empty( $seen[ $uid ] ) ) {
				$u      = get_userdata( $uid );
				$atts[] = self::attendant_row( $u ? (string) $u->display_name : '#' . $uid, array( 'finished' => 0, 'avg_service' => null ), $l );
			}
		}

		return array(
			'departments' => $deps,
			'attendants'  => $atts,
			'hours'       => array_values( RPSGA_Reports::by_hour( $f ) ),
		);
	}

	private static function attendant_row( string $name, array $r, ?array $live ): array {
		$state = __( 'Livre', 'rpsga' );
		if ( $live ) {
			$state = 'in_progress' === $live['status']
				/* translators: %s ticket code */
				? sprintf( __( 'Atendendo %s', 'rpsga' ), $live['code'] )
				/* translators: %s ticket code */
				: sprintf( __( 'Chamando %s', 'rpsga' ), $live['code'] );
		}
		return array(
			'name'        => $name,
			'state'       => $state,
			'busy'        => (bool) $live,
			'finished'    => (int) $r['finished'],
			'avg_service' => RPSGA_Reports::format_duration( $r['avg_service'] ) ?: '—',
		);
	}

	public static function ajax(): void {
		check_ajax_referer( 'rpsga_dashboard', 'nonce' );
		if ( ! RPSGA_Permissions::can( 'rpsga_view_dashboard' ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		$unit = isset( $_POST['unit_id'] ) ? absint( $_POST['unit_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$part = isset( $_POST['part'] ) ? sanitize_key( wp_unslash( $_POST['part'] ) ) : 'cards'; // phpcs:ignore WordPress.Security.NonceVerification

		nocache_headers();
		wp_send_json_success( 'tables' === $part ? self::tables( $unit ) : self::cards( $unit ) );
	}

	/**
	 * Carrega JS/CSS e devolve a configuração.
	 */
	public static function enqueue(): void {
		wp_enqueue_style( 'rpsga-dashboard', RPSGA_URL . 'assets/css/dashboard.css', array(), RPSGA_VERSION );
		wp_enqueue_script( 'rpsga-dashboard', RPSGA_URL . 'assets/js/dashboard.js', array( 'jquery' ), RPSGA_VERSION, true );
		wp_localize_script(
			'rpsga-dashboard',
			'RPSGA_DASH',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( 'rpsga_dashboard' ),
				'interval'    => max( 1, (int) RPSGA_Settings::get( 'dashboard_refresh_s' ) ) * 1000,
				'tablesEvery' => self::TABLES_EVERY,
			)
		);
	}

	public static function render(): string {
		$units = RPSGA_Auth::units_for( get_current_user_id() );
		ob_start();
		include RPSGA_PATH . 'templates/dashboard.php';
		return (string) ob_get_clean();
	}

	public static function shortcode(): string {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		if ( ! is_user_logged_in() ) {
			return '<div class="rpsga-dash-denied"><p>' . esc_html__( 'Faça login para ver o dashboard.', 'rpsga' ) . '</p>' . wp_login_form( array( 'echo' => false, 'redirect' => get_permalink() ?: home_url() ) ) . '</div>';
		}
		if ( ! RPSGA_Permissions::can( 'rpsga_view_dashboard' ) ) {
			return '<div class="rpsga-dash-denied"><p>' . esc_html__( 'Seu usuário não tem permissão para ver o dashboard.', 'rpsga' ) . '</p></div>';
		}
		self::enqueue();
		return self::render();
	}
}
