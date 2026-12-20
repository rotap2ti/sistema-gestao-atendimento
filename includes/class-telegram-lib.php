<?php
/**
 * Adaptador da biblioteca longman/telegram-bot (Composer).
 *
 * A biblioteca fica numa pasta "vendor" compartilhada com outros plugins: por padrão
 * wp-content/plugins/vendor/autoload.php (filtro `rpsga_telegram_autoload_paths` para mudar),
 * com fallback para a pasta vendor do próprio plugin. Instalação:
 *
 *   cd wp-content/plugins && composer require longman/telegram-bot
 *
 * Se a biblioteca não for encontrada, o plugin continua funcionando com o cliente HTTP do WordPress
 * (mesmas chamadas à Bot API). O autoload só é carregado se as classes ainda não existirem, para não
 * colidir com outro plugin que já tenha carregado a biblioteca ou o Guzzle.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Telegram_Lib {

	private const REQUEST_CLASS  = 'Longman\\TelegramBot\\Request';
	private const TELEGRAM_CLASS = 'Longman\\TelegramBot\\Telegram';

	private static bool $tried     = false;
	private static string $source  = '';
	private static ?string $booted = null;

	/** @return string[] */
	public static function autoload_paths(): array {
		$base  = defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR : dirname( RPSGA_PATH );
		$paths = array( rtrim( $base, '/\\' ) . '/vendor/autoload.php', RPSGA_PATH . 'vendor/autoload.php' );
		$paths = apply_filters( 'rpsga_telegram_autoload_paths', $paths );
		return array_values( array_filter( (array) $paths, 'is_string' ) );
	}

	public static function available(): bool {
		if ( ! self::$tried ) {
			self::$tried = true;
			if ( class_exists( self::REQUEST_CLASS, false ) && class_exists( self::TELEGRAM_CLASS, false ) ) {
				self::$source = 'já carregada';
			} else {
				foreach ( self::autoload_paths() as $file ) {
					if ( is_readable( $file ) ) {
						try {
							require_once $file;
						} catch ( Throwable $e ) {
							RPSGA_Logger::error( 'Falha ao carregar o autoload do Telegram', array( 'erro' => $e->getMessage() ) );
							continue;
						}
						if ( class_exists( self::REQUEST_CLASS ) && class_exists( self::TELEGRAM_CLASS ) ) {
							self::$source = $file;
							break;
						}
					}
				}
			}
		}
		return '' !== self::$source;
	}

	/** Texto para a tela de configurações. */
	public static function status(): string {
		if ( self::available() ) {
			return sprintf( /* translators: %s: path */ __( 'longman/telegram-bot encontrada (%s).', 'rpsga' ), self::$source );
		}
		return __( 'longman/telegram-bot não encontrada; usando o cliente HTTP embutido.', 'rpsga' );
	}

	/** Reinicia o estado (testes). */
	public static function reset(): void {
		self::$tried  = false;
		self::$source = '';
		self::$booted = null;
	}

	/**
	 * Chama um método da Bot API pela biblioteca. Retorna [ok, resposta resumida].
	 */
	public static function call( string $token, string $username, string $method, array $payload ): array {
		try {
			$tg_class  = self::TELEGRAM_CLASS;
			$req_class = self::REQUEST_CLASS;
			if ( self::$booted !== $token ) {
				new $tg_class( $token, ltrim( $username, '@' ) ); // inicializa o Request estático com o token.
				self::$booted = $token;
			}
			$resp = $req_class::send( $method, $payload );
			$ok   = is_object( $resp ) && method_exists( $resp, 'isOk' ) && $resp->isOk();
			$desc = '';
			if ( is_object( $resp ) ) {
				if ( ! $ok && method_exists( $resp, 'getDescription' ) ) {
					$desc = (string) $resp->getDescription();
				} elseif ( method_exists( $resp, 'getRawData' ) ) {
					$desc = (string) wp_json_encode( $resp->getRawData() );
				}
			}
			return array( $ok, $desc );
		} catch ( Throwable $e ) {
			return array( false, $e->getMessage() );
		}
	}
}
