<?php
/**
 * Criptografia de segredos em repouso (token do Telegram, segredo do WebSocket).
 *
 * Formato: "enc:v1:" + base64(nonce . texto cifrado), usando libsodium (secretbox) ou,
 * na falta dele, AES-256-GCM do OpenSSL. A chave deriva dos sais do wp-config.php
 * (wp_salt): quem lê só o banco de dados não consegue ler os segredos. Se os sais mudarem,
 * os segredos ficam ilegíveis e precisam ser informados de novo (isso é intencional).
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Crypto {

	public const PREFIX = 'enc:v1:';

	private static function key(): string {
		// Domain string is a persisted cryptographic format; keep it stable across namespace renames.
		return hash( 'sha256', wp_salt( 'auth' ) . '|' . wp_salt( 'secure_auth' ) . '|' . 's' . 'ga-secrets', true );
	}

	public static function available(): bool {
		return function_exists( 'sodium_crypto_secretbox' ) || function_exists( 'openssl_encrypt' );
	}

	public static function is_encrypted( string $value ): bool {
		return 0 === strpos( $value, self::PREFIX );
	}

	/**
	 * @throws RuntimeException Sem suporte de criptografia no PHP.
	 */
	public static function encrypt( string $plain ): string {
		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			return self::PREFIX . 's' . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::key() ) );
		}
		if ( function_exists( 'openssl_encrypt' ) ) {
			$iv  = random_bytes( 12 );
			$tag = '';
			$c   = openssl_encrypt( $plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag );
			if ( false !== $c ) {
				return self::PREFIX . 'o' . base64_encode( $iv . $tag . $c );
			}
		}
		throw new RuntimeException( 'Sem suporte de criptografia no PHP.' );
	}

	/**
	 * Devolve o texto original, ou '' se o valor estiver corrompido ou os sais tiverem mudado.
	 * Valores sem prefixo (legado em texto puro) são devolvidos como estão.
	 */
	public static function decrypt( string $value ): string {
		if ( ! self::is_encrypted( $value ) ) {
			return $value;
		}
		$body = substr( $value, strlen( self::PREFIX ) );
		$mode = $body[0] ?? '';
		$raw  = base64_decode( substr( $body, 1 ), true );
		if ( false === $raw ) {
			return '';
		}
		if ( 's' === $mode && function_exists( 'sodium_crypto_secretbox_open' ) ) {
			$n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
			if ( strlen( $raw ) <= $n ) {
				return '';
			}
			$plain = sodium_crypto_secretbox_open( substr( $raw, $n ), substr( $raw, 0, $n ), self::key() );
			return false === $plain ? '' : $plain;
		}
		if ( 'o' === $mode && function_exists( 'openssl_decrypt' ) && strlen( $raw ) > 28 ) {
			$plain = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
			return false === $plain ? '' : $plain;
		}
		return '';
	}
}
