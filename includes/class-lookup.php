<?php
/**
 * Consulta pública de senha ([rpsga_consulta_senha]).
 *
 * Rota pública GET rpsga/v1/ticket/lookup?code=A012&unit_id=1, sem login. Por ser pública:
 *  - só devolve situação, fila, posição e guichê: nunca nome, observações ou token;
 *  - só encontra senhas emitidas hoje na unidade informada;
 *  - limita tentativas por IP (REMOTE_ADDR; cabeçalhos de proxy não são confiáveis);
 *  - não usa nonce porque páginas com cache não conseguiriam renová-lo; a rota só lê.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Lookup {

	public const MAX_ATTEMPTS = 30;
	public const WINDOW       = 300; // segundos

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_shortcode( 'rpsga_consulta_senha', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 's' . 'ga_consulta_senha', array( __CLASS__, 'shortcode' ) );
	}

	public static function routes(): void {
		register_rest_route(
			RPSGA_API::NS,
			'/ticket/lookup',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'lookup' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'code'    => array( 'required' => true ),
					'unit_id' => array( 'required' => true ),
				),
			)
		);
	}

	public static function lookup( $request ) {
		$wait = RPSGA_Throttle::hit( 'lookup', self::MAX_ATTEMPTS, self::WINDOW );
		if ( $wait > 0 ) {
			$res = new WP_REST_Response( array( 'message' => __( 'Muitas consultas. Aguarde alguns minutos e tente de novo.', 'rpsga' ) ), 429 );
			$res->header( 'Retry-After', (string) $wait );
			$res->header( 'Cache-Control', 'no-store' );
			return $res;
		}

		$code    = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $request->get_param( 'code' ) ) ?? '' );
		$unit_id = absint( $request->get_param( 'unit_id' ) );
		$data    = null;

		if ( '' !== $code && strlen( $code ) <= 30 && $unit_id ) {
			$data = self::find( $code, $unit_id );
		}

		if ( ! $data ) {
			$res = new WP_REST_Response( array( 'message' => __( 'Senha não encontrada hoje nesta unidade. Confira o código impresso no seu ticket.', 'rpsga' ) ), 404 );
		} else {
			$res = new WP_REST_Response( $data, 200 );
		}
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}

	/**
	 * Situação pública da senha de hoje.
	 */
	public static function find( string $code, int $unit_id ): ?array {
		global $wpdb;
		$tix = RPSGA_Database::table( 'tickets' );
		$att = RPSGA_Database::table( 'attendances' );

		$t = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, code, unit_id, queue_department_id, priority, status, issued_at FROM {$tix} WHERE code = %s AND unit_id = %d AND ticket_date = %s ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$code,
				$unit_id,
				current_time( 'Y-m-d' )
			)
		);
		if ( ! $t ) {
			return null;
		}

		$labels = RPSGA_Tickets::status_labels();
		$dept   = RPSGA_Departments::find( (int) $t->queue_department_id );
		$out    = array(
			'code'         => $t->code,
			'status'       => $t->status,
			'status_label' => $labels[ $t->status ] ?? $t->status,
			'department'   => $dept ? $dept->name : '',
			'issued_at'    => substr( (string) $t->issued_at, 11, 5 ),
			'position'     => null,
			'counter'      => '',
		);
		if ( in_array( $t->status, array( 'waiting', 'called', 'in_progress' ), true ) && RPSGA_Telegram::enabled() ) {
			$out['telegram_url'] = RPSGA_Telegram::deep_link( (int) $t->id );
		}

		if ( 'waiting' === $t->status ) {
			// Posição conforme as regras da fila (padrão: prioridade maior, depois a mais antiga).
			$ahead = RPSGA_Queue_Rules::ahead_of( $t );
			$out['position'] = $ahead + 1;
		} elseif ( in_array( $t->status, array( 'called', 'in_progress' ), true ) ) {
			$counter_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT counter_id FROM {$att} WHERE ticket_id = %d ORDER BY id DESC LIMIT 1", (int) $t->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$counter    = $counter_id ? RPSGA_Counters::find( $counter_id ) : null;
			if ( $counter ) {
				$out['counter'] = '' !== (string) $counter->display_name ? $counter->display_name : $counter->label;
			}
		}
		return $out;
	}

	public static function shortcode( $atts ): string {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		$atts  = shortcode_atts( array( 'unidade' => '' ), (array) $atts, 'rpsga_consulta_senha' );
		$units = RPSGA_Units::map( array( 'status' => 'active' ) );
		if ( '' !== (string) $atts['unidade'] ) {
			$want = (string) $atts['unidade'];
			$pick = 0;
			foreach ( RPSGA_Units::all( array( 'status' => 'active' ) ) as $u ) {
				if ( (string) $u->id === $want || $u->slug === $want ) {
					$pick = (int) $u->id;
				}
			}
			$units = $pick ? array( $pick => $units[ $pick ] ) : array();
		}
		if ( ! $units ) {
			return '<div class="rpsga-app"><p>' . esc_html__( 'Consulta indisponível: nenhuma unidade ativa.', 'rpsga' ) . '</p></div>';
		}

		wp_enqueue_style( 'rpsga-bootstrap', RPSGA_URL . 'assets/css/bootstrap.min.css', array(), '5.3' );
		wp_enqueue_style( 'rpsga-public', RPSGA_URL . 'public/css/public.css', array( 'rpsga-bootstrap' ), RPSGA_VERSION );
		wp_enqueue_script( 'rpsga-lookup', RPSGA_URL . 'public/js/lookup.js', array( 'jquery' ), RPSGA_VERSION, true );
		wp_localize_script( 'rpsga-lookup', 'RPSGA_LOOKUP', array( 'url' => esc_url_raw( rest_url( RPSGA_API::NS . '/ticket/lookup' ) ), 'refresh' => 10000 ) );

		ob_start();
		?>
		<div class="rpsga-app rpsga-lookup" data-rpsga-lookup>
			<form class="row g-2 align-items-end" novalidate>
				<?php if ( count( $units ) > 1 ) : ?>
					<div class="col-12 col-md-4">
						<label class="form-label" for="rpsga-lk-unit"><?php esc_html_e( 'Unidade', 'rpsga' ); ?></label>
						<select id="rpsga-lk-unit" class="form-select" name="unit_id">
							<?php foreach ( $units as $id => $name ) : ?>
								<option value="<?php echo esc_attr( (string) $id ); ?>"><?php echo esc_html( $name ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				<?php else : ?>
					<input type="hidden" name="unit_id" value="<?php echo esc_attr( (string) array_key_first( $units ) ); ?>">
				<?php endif; ?>
				<div class="col-8 col-md-5">
					<label class="form-label" for="rpsga-lk-code"><?php esc_html_e( 'Código da senha', 'rpsga' ); ?></label>
					<input id="rpsga-lk-code" class="form-control form-control-lg" name="code" maxlength="30" autocomplete="off" autocapitalize="characters" placeholder="A012" required>
				</div>
				<div class="col-4 col-md-3">
					<button type="submit" class="btn btn-primary btn-lg w-100"><?php esc_html_e( 'Consultar', 'rpsga' ); ?></button>
				</div>
			</form>
			<div class="rpsga-lookup-result mt-3" data-rpsga-result aria-live="polite"></div>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
