<?php
/**
 * The address AI apps talk to (MCP over HTTP).
 *
 * @package    EventKoi
 * @subpackage EventKoi\Core
 */

namespace EventKoi\Core;

use WP_REST_Request;
use WP_REST_Response;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AI_Server.
 *
 * Every request stands on its own: it carries its sign-in and gets one JSON
 * answer. Nothing is kept between requests.
 */
class AI_Server {

	const ROUTE = '/mcp';

	/**
	 * Protocol versions we can answer in, newest first.
	 */
	const VERSIONS = array( '2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05' );

	/**
	 * Address to give to an AI app.
	 *
	 * @return string
	 */
	public static function url(): string {
		return rest_url( EVENTKOI_API . self::ROUTE );
	}

	/**
	 * Register the address. Sign-in is checked in the handler, because the
	 * answer needs a header that tells the app where to sign in.
	 */
	public static function register_route(): void {
		register_rest_route(
			EVENTKOI_API,
			self::ROUTE,
			array(
				'methods'             => array( 'GET', 'POST', 'DELETE' ),
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => '__return_true',
				'show_in_index'       => false,
			)
		);
	}

	/**
	 * Answer a request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function handle( WP_REST_Request $request ): WP_REST_Response {
		$user_id = AI_Connect::token_user();
		if ( $user_id ) {
			wp_set_current_user( $user_id );
		}

		if ( ! is_user_logged_in() || ( AI_Connect::has_token() && ! $user_id ) ) {
			return self::sign_in_needed();
		}
		if ( ! AI_Access::can_connect() ) {
			return self::reply( array( 'error' => 'This account may not use EventKoi.' ), 403 );
		}
		if ( 'POST' !== $request->get_method() ) {
			$response = self::reply( array( 'error' => 'Use POST.' ), 405 );
			$response->header( 'Allow', 'POST' );
			return $response;
		}

		$message = json_decode( $request->get_body(), true );
		if ( ! is_array( $message ) || empty( $message ) ) {
			return self::reply( self::error( null, -32700, 'The request is not valid JSON.' ), 400 );
		}

		// Older apps may send several messages at once.
		if ( isset( $message[0] ) ) {
			$answers = array_values( array_filter( array_map( array( __CLASS__, 'answer' ), array_slice( $message, 0, 20 ) ) ) );
			return $answers ? self::reply( $answers ) : self::reply( null, 202 );
		}

		$answer = self::answer( $message );

		return null === $answer ? self::reply( null, 202 ) : self::reply( $answer );
	}

	/**
	 * Answer one message. Notifications get no answer.
	 *
	 * @param mixed $message Message.
	 * @return array|null
	 */
	private static function answer( $message ): ?array {
		if ( ! is_array( $message ) || ! is_string( $message['method'] ?? null ) ) {
			// An answer from the app to something we never ask. Nothing to do.
			return is_array( $message ) && ( isset( $message['result'] ) || isset( $message['error'] ) ) ? null : self::error( null, -32600, 'Not a valid request.' );
		}
		if ( ! array_key_exists( 'id', $message ) ) {
			return null;
		}

		$id = $message['id'];
		if ( ! is_int( $id ) && ! is_string( $id ) ) {
			return self::error( null, -32600, 'Not a valid request.' );
		}
		$params = is_array( $message['params'] ?? null ) ? $message['params'] : array();

		switch ( $message['method'] ) {
			case 'initialize':
				$wanted = $params['protocolVersion'] ?? '';
				$result = array(
					'protocolVersion' => in_array( $wanted, self::VERSIONS, true ) ? $wanted : self::VERSIONS[0],
					'capabilities'    => array( 'tools' => new \stdClass() ),
					'serverInfo'      => array(
						'name'    => 'eventkoi',
						'title'   => 'EventKoi',
						'version' => EVENTKOI_VERSION,
						'icons'   => array(
							array(
								'src'      => EVENTKOI_PLUGIN_URL . 'templates/assets/eventkoi-icon.png',
								'mimeType' => 'image/png',
								'sizes'    => array( '128x128' ),
							),
						),
					),
					'instructions'    => AI_Access::instructions(),
				);
				break;

			case 'ping':
				$result = new \stdClass();
				break;

			case 'tools/list':
				$result = array( 'tools' => AI_Tools::listing() );
				break;

			case 'tools/call':
				$name = $params['name'] ?? '';
				if ( ! is_string( $name ) || ! AI_Tools::exists( $name ) ) {
					return self::error( $id, -32602, 'There is no such tool, or this account may not use it.' );
				}
				$result = self::call( $name, is_array( $params['arguments'] ?? null ) ? $params['arguments'] : array() );
				break;

			default:
				return self::error( $id, -32601, 'Method not found.' );
		}

		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result,
		);
	}

	/**
	 * Run a tool and wrap what it says.
	 *
	 * @param string $name  Tool name.
	 * @param array  $input Input.
	 * @return array
	 */
	private static function call( string $name, array $input ): array {
		try {
			$result = AI_Tools::call( $name, $input );
		} catch ( \Throwable $error ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- The app only gets a general message, so the cause goes in the log.
			error_log( 'EventKoi AI access, ' . $name . ': ' . $error->getMessage() );
			$result = new \WP_Error( 'eventkoi_failed', 'Something went wrong on the site. Check the event before trying again.' );
		}

		$failed = is_wp_error( $result );
		$text   = $failed ? $result->get_error_message() : wp_json_encode( $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE );

		return array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => (string) $text,
				),
			),
			'isError' => $failed,
		);
	}

	/**
	 * Tell the app where to sign in.
	 *
	 * @return WP_REST_Response
	 */
	private static function sign_in_needed(): WP_REST_Response {
		$sent     = AI_Connect::has_token();
		$response = self::reply(
			array(
				'error'          => 'Sign in needed.',
				'token_received' => $sent,
			),
			401
		);
		$response->header( 'WWW-Authenticate', 'Bearer resource_metadata="' . AI_Connect::resource_metadata_url() . '"' . ( $sent ? ', error="invalid_token"' : '' ) );

		return $response;
	}

	/**
	 * A protocol error.
	 *
	 * @param int|string|null $id      Message ID.
	 * @param int             $code    Code.
	 * @param string          $message Message.
	 * @return array
	 */
	private static function error( $id, int $code, string $message ): array {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => array(
				'code'    => $code,
				'message' => $message,
			),
		);
	}

	/**
	 * An answer no cache may keep.
	 *
	 * @param mixed $data   Data.
	 * @param int   $status Status.
	 * @return WP_REST_Response
	 */
	private static function reply( $data, int $status = 200 ): WP_REST_Response {
		$response = new WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}
}
