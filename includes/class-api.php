<?php
/**
 * REST API (namespace rpsga/v1) para totem e painel do atendente.
 *
 * Autenticação: cookie do WordPress + nonce X-WP-Nonce (o WP rejeita POST sem
 * nonce válido). Todas as rotas exigem login e capability; nenhuma é pública.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_API {

	public const NS = 'rpsga/v1';

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes(): void {
		$issue  = array( __CLASS__, 'can_issue' );
		$attend = array( __CLASS__, 'can_attend' );

		RPSGA_Panels::register_routes();

		register_rest_route( self::NS, '/totem/options', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'totem_options' ), 'permission_callback' => $issue ) );
		register_rest_route( self::NS, '/totem/checkin', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'totem_checkin' ), 'permission_callback' => $issue ) );
		register_rest_route( self::NS, '/totem/member', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'totem_member' ), 'permission_callback' => $issue ) );
		register_rest_route( self::NS, '/totem/issue', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'totem_issue' ), 'permission_callback' => $issue ) );

		register_rest_route( self::NS, '/attendant/context', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'attendant_context' ), 'permission_callback' => $attend ) );
		register_rest_route( self::NS, '/attendant/state', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'attendant_state' ), 'permission_callback' => $attend ) );

		foreach ( array( 'call-next', 'recall', 'start', 'finish', 'no-show', 'cancel', 'transfer', 'notes' ) as $action ) {
			register_rest_route(
				self::NS,
				'/attendant/' . $action,
				array(
					'methods'             => 'POST',
					'callback'            => static fn( $request ) => self::attendant_action( $action, $request ),
					'permission_callback' => $attend,
				)
			);
		}
	}

	public static function can_issue(): bool {
		return is_user_logged_in() && RPSGA_Permissions::can( 'rpsga_issue_ticket' );
	}

	public static function can_attend(): bool {
		return is_user_logged_in() && RPSGA_Permissions::can( 'rpsga_attend' );
	}

	private static function error( string $message, int $status = 400 ): WP_Error {
		return new WP_Error( 'rpsga_error', $message, array( 'status' => $status ) );
	}

	/* ---------- Totem ---------- */

	public static function totem_options() {
		$uid   = get_current_user_id();
		$units = array();

		$categories = array();
		foreach ( RPSGA_Categories::all( array( 'status' => 'active' ), 'id ASC' ) as $cat ) {
			$categories[] = array( 'id' => (int) $cat->id, 'name' => $cat->name, 'priority' => (int) $cat->priority );
		}

		foreach ( RPSGA_Auth::units_for( $uid ) as $unit_id => $name ) {
			$depts = array();
			foreach ( RPSGA_Auth::departments_for( $uid, $unit_id ) as $dept ) {
				$depts[] = array( 'id' => (int) $dept->id, 'name' => $dept->name, 'description' => (string) $dept->description );
			}
			if ( $depts ) {
				$units[] = array( 'id' => $unit_id, 'name' => $name, 'departments' => $depts );
			}
		}

		$logo_id = (int) RPSGA_Settings::get( 'logo_id' );

		$response = rest_ensure_response(
			array(
				'units'          => $units,
				'categories'     => $categories,
				'welcome_html'   => wp_kses_post( (string) RPSGA_Settings::get( 'totem_welcome_html' ) ),
				'return_seconds' => max( 3, (int) RPSGA_Settings::get( 'totem_return_seconds' ) ),
				'print'          => '1' === (string) RPSGA_Settings::get( 'totem_print' ),
				'appointment_hidden' => '1' === (string) RPSGA_Settings::get( 'appointment_totem' ),
				'print_mode'     => 'escpos' === (string) RPSGA_Settings::get( 'ticket_print_mode' ) ? 'escpos' : 'browser',
				'serial_baud'    => (int) RPSGA_Settings::get( 'ticket_serial_baud' ),
				'ask_name'       => '1' === (string) RPSGA_Settings::get( 'totem_ask_name' ),
				'name_notice'    => self::name_notice(),
				'members'        => '1' === (string) RPSGA_Settings::get( 'totem_members' ),
				'logo_url'       => $logo_id ? (string) wp_get_attachment_image_url( $logo_id, 'medium' ) : '',
				'institution'    => (string) RPSGA_Settings::get( 'institution_name' ),
			)
		);
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		return $response;
	}

	/**
	 * Aviso (LGPD) mostrado na tela de nome do totem, conforme o que o painel faz com o nome.
	 */
	private static function name_notice(): string {
		$show  = '1' === (string) RPSGA_Settings::get( 'panel_show_name' );
		$speak = '1' === (string) RPSGA_Settings::get( 'voice_say_name' ) && '1' === (string) RPSGA_Settings::get( 'voice_enabled' );
		if ( $show && $speak ) {
			return __( 'Seu primeiro nome será exibido e falado no painel ao ser chamado.', 'rpsga' );
		}
		if ( $speak ) {
			return __( 'Seu primeiro nome será falado no painel ao ser chamado.', 'rpsga' );
		}
		if ( $show ) {
			return __( 'Seu primeiro nome será exibido no painel ao ser chamado.', 'rpsga' );
		}
		return '';
	}

	/**
	 * Identifica o associado no totem por CPF ou número e devolve um token curto para a emissão.
	 */
	public static function totem_member( $request ) {
		if ( '1' !== (string) RPSGA_Settings::get( 'totem_members' ) ) {
			return self::error( __( 'Identificação de associado indisponível neste totem.', 'rpsga' ), 403 );
		}
		list( $m, $err ) = RPSGA_Members::authenticate_identifier( (string) $request->get_param( 'identifier' ) );
		if ( ! $m ) {
			return self::error( (string) $err, 404 );
		}
		$response = rest_ensure_response(
			array(
				'token'      => RPSGA_Members::totem_token( (int) $m->id ),
				'category_id' => (int) $m->category_id,
				'first_name' => RPSGA_Members::first_name( (string) $m->full_name ),
				'show_name'  => (int) $m->show_name,
				'telegram'   => '' !== (string) $m->telegram_enc,
			)
		);
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		return $response;
	}

	public static function totem_issue( $request ) {
		$uid  = get_current_user_id();
		$unit = absint( $request->get_param( 'unit_id' ) );
		$dept = absint( $request->get_param( 'department_id' ) );
		$cat  = absint( $request->get_param( 'category_id' ) );
		$name = '1' === (string) RPSGA_Settings::get( 'totem_ask_name' ) ? RPSGA_Tickets::clean_name( (string) $request->get_param( 'client_name' ) ) : '';

		if ( ! RPSGA_Auth::can_unit( $uid, $unit ) || ! RPSGA_Auth::can_department( $uid, $dept ) ) {
			return self::error( __( 'Você não tem permissão para emitir senhas neste departamento.', 'rpsga' ), 403 );
		}

		$member = null;
		$token  = (string) $request->get_param( 'member_token' );
		if ( '' !== $token ) {
			$member = '1' === (string) RPSGA_Settings::get( 'totem_members' ) ? RPSGA_Members::find( RPSGA_Members::parse_totem_token( $token ) ) : null;
			if ( ! $member || 'active' !== $member->status ) {
				return self::error( __( 'Identificação expirada. Informe seu nº de associado e CPF novamente.', 'rpsga' ), 401 );
			}
			if ( (int) $member->category_id > 0 ) {
				$member_category = RPSGA_Categories::find( (int) $member->category_id );
				if ( ! $member_category || 'active' !== $member_category->status ) {
					return self::error( __( 'A categoria do associado está indisponível. Procure a secretaria.', 'rpsga' ), 409 );
				}
				$cat = (int) $member->category_id;
			}
			$name = (int) $member->show_name ? (string) $member->full_name : '';
			if ( $open = RPSGA_Members::active_ticket( (int) $member->id ) ) {
				$message = sprintf( /* translators: %s: ticket code */ __( 'Você já tem a senha %s ativa hoje.', 'rpsga' ), $open->code );
				$message .= PHP_EOL . __('Caso precise novamente da senha impressa, solicite no Guichê.', 'rpsga' ); return self::error( $message, 409 );
			}
		}

		list( $ticket, $error ) = RPSGA_Tickets::issue( $unit, $dept, $cat, $name ?: null, null, 0, $member ? (int) $member->id : 0 );
		if ( $error ) {
			return self::error( $error );
		}
		$extra = array();
		if ( $member ) {
			RPSGA_Members::mark_present_today( (int) $member->id );
			$tg = '' !== (string) $member->telegram_enc ? RPSGA_Crypto::decrypt( (string) $member->telegram_enc ) : '';
			if ( '' !== $tg && RPSGA_Telegram::enabled() ) {
				list( , $link_err ) = RPSGA_Telegram::link( (int) $ticket->id, $tg );
				if ( ! $link_err ) {
					$extra['member_notice'] = __( 'Você receberá o aviso de chamada no seu Telegram.', 'rpsga' );
				}
			}
			$extra['first_name'] = RPSGA_Members::first_name( (string) $member->full_name );
			RPSGA_Audit::log( 'member_checkin', 'ticket', (int) $ticket->id, null, array( 'canal' => 'totem', 'numero' => $member->member_number ), (int) $ticket->unit_id );
		}

		return self::receipt_response( $ticket, $extra );
	}

	private static function receipt_response( object $ticket, array $extra = array() ) {
		$receipt = RPSGA_Receipt::build( $ticket );
		if ( 'escpos' === (string) RPSGA_Settings::get( 'ticket_print_mode' ) ) {
			$receipt['escpos'] = base64_encode( RPSGA_Receipt::escpos( $receipt ) );
		}
		return rest_ensure_response( array_merge( $receipt, $extra ) );
	}

	/**
	 * Confirma a chegada de uma pessoa com agendamento (código de 8 caracteres) e emite a senha.
	 */
	public static function totem_checkin( $request ) {
		if ( '1' === (string) RPSGA_Settings::get( 'appointment_totem' ) ) {
			return self::error( __( 'Confirmação de agendamento indisponível neste totem.', 'rpsga' ), 403 );
		}
		if ( RPSGA_Throttle::blocked( 'checkin', 15, 300 ) ) {
			return self::error( __( 'Muitas tentativas. Aguarde alguns minutos ou procure o balcão.', 'rpsga' ), 429 );
		}
		$uid = get_current_user_id();
		$a   = RPSGA_Appointments::find_by_code( (string) $request->get_param( 'booking_code' ) );
		if ( ! $a || ! RPSGA_Auth::can_unit( $uid, (int) $a->unit_id ) || ! RPSGA_Auth::can_department( $uid, (int) $a->department_id ) ) {
			RPSGA_Throttle::hit( 'checkin', 15, 300 ); // só falhas contam: código errado ou fora do escopo do totem.
			return self::error( __( 'Código de agendamento não encontrado.', 'rpsga' ), 404 );
		}
		list( $ticket, $error ) = RPSGA_Appointments::check_in( $a, false );
		if ( $error ) {
			return self::error( $error, 409 );
		}
		return self::receipt_response( $ticket );
	}

	/* ---------- Atendente ---------- */

	private static function ticket_json( ?object $t ): ?array {
		if ( ! $t ) {
			return null;
		}
		$cats  = RPSGA_Categories::map();
		$depts = RPSGA_Departments::map();
		return array(
			'id'            => (int) $t->id,
			'code'          => $t->code,
			'status'        => $t->attendance_status ?? $t->status,
			'ticket_status' => $t->status,
			'category'      => $cats[ (int) $t->category_id ] ?? '',
			'department'    => $depts[ (int) $t->queue_department_id ] ?? '',
			'client_name'   => (string) $t->client_name,
			'notes'         => (string) ( $t->attendance_notes ?? '' ),
			'issued_at'     => $t->issued_at,
			'called_at'     => $t->called_at ?? null,
			'started_at'    => $t->started_at ?? null,
			'counter_id'    => isset( $t->counter_id ) ? (int) $t->counter_id : null,
		);
	}

	public static function attendant_context() {
		$uid   = get_current_user_id();
		$units = array();
		foreach ( RPSGA_Auth::units_for( $uid ) as $unit_id => $name ) {
			$counters = array();
			foreach ( RPSGA_Auth::counters_for( $uid, $unit_id ) as $c ) {
				$counters[] = array( 'id' => (int) $c->id, 'name' => $c->display_name, 'department_id' => $c->department_id ? (int) $c->department_id : null );
			}
			$mine = array();
			foreach ( RPSGA_Auth::departments_for( $uid, $unit_id ) as $d ) {
				$mine[] = array( 'id' => (int) $d->id, 'name' => $d->name );
			}
			$targets = array();
			foreach ( RPSGA_Departments::all( array( 'unit_id' => $unit_id, 'status' => 'active' ), 'name ASC' ) as $d ) {
				$targets[] = array( 'id' => (int) $d->id, 'name' => $d->name );
			}
			$units[] = array( 'id' => $unit_id, 'name' => $name, 'counters' => $counters, 'departments' => $mine, 'transfer_targets' => $targets );
		}

		$user = wp_get_current_user();
		return rest_ensure_response(
			array(
				'user'        => array( 'id' => $uid, 'name' => $user->display_name ),
				'units'       => $units,
				'poll_ms'     => max( 1000, (int) RPSGA_Settings::get( 'poll_interval_ms' ) ),
				'institution' => (string) RPSGA_Settings::get( 'institution_name' ),
			)
		);
	}

	public static function attendant_state( $request ) {
		$uid        = get_current_user_id();
		$counter_id = absint( $request->get_param( 'counter_id' ) );
		$waiting    = null;

		if ( $counter_id && RPSGA_Auth::can_counter( $uid, $counter_id ) ) {
			$counter = RPSGA_Counters::find( $counter_id );
			$counts  = RPSGA_Queues::waiting_counts( (int) $counter->unit_id );
			$waiting = 0;
			foreach ( RPSGA_Attendance::eligible_departments( $uid, $counter ) as $dept_id ) {
				$waiting += $counts[ $dept_id ] ?? 0;
			}
		}

		$history = array();
		foreach ( RPSGA_Attendance::history( $uid, 15 ) as $h ) {
			$history[] = array( 'code' => $h->code, 'status' => $h->status, 'called_at' => $h->called_at, 'finished_at' => $h->finished_at );
		}

		return rest_ensure_response(
			array(
				'current' => self::ticket_json( RPSGA_Attendance::current( $uid ) ),
				'waiting' => $waiting,
				'history' => $history,
			)
		);
	}

	public static function attendant_action( string $action, $request ) {
		$uid   = get_current_user_id();
		$notes = (string) $request->get_param( 'notes' );

		switch ( $action ) {
			case 'call-next':
				list( $t, $e ) = RPSGA_Attendance::call_next( $uid, absint( $request->get_param( 'counter_id' ) ), absint( $request->get_param( 'department_id' ) ) );
				break;
			case 'recall':
				list( $t, $e ) = RPSGA_Attendance::recall( $uid );
				break;
			case 'start':
				list( $t, $e ) = RPSGA_Attendance::start( $uid );
				break;
			case 'finish':
				list( $t, $e ) = RPSGA_Attendance::finish( $uid, $notes );
				break;
			case 'no-show':
				list( $t, $e ) = RPSGA_Attendance::no_show( $uid );
				break;
			case 'cancel':
				list( $t, $e ) = RPSGA_Attendance::cancel( $uid, $notes );
				break;
			case 'transfer':
				$to = absint( $request->get_param( 'department_id' ) );
				list( $t, $e ) = RPSGA_Attendance::transfer( $uid, $to, $notes );
				break;
			case 'notes':
				$e = RPSGA_Attendance::save_notes( $uid, $notes );
				$t = null;
				break;
			default:
				return self::error( __( 'Ação inválida.', 'rpsga' ) );
		}

		if ( $e ) {
			return self::error( $e );
		}
		return rest_ensure_response( array( 'ok' => true, 'current' => self::ticket_json( RPSGA_Attendance::current( $uid ) ) ) );
	}
}
