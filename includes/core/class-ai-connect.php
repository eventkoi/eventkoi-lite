<?php
/**
 * Lets a person connect an AI app by logging in and clicking Allow (OAuth 2.1).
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
 * AI_Connect.
 *
 * A connection belongs to one user and is stored with that user, so it goes
 * when the user goes. Only hashes of codes and tokens are stored. App
 * registrations are signed instead of stored, so nobody can fill the database.
 */
class AI_Connect {

	const PAGE        = 'eventkoi-connect';
	const KEY_OPTION  = 'eventkoi_ai_key';
	const PREFIX      = 'ekai';
	const CODE_LIFE   = 5 * MINUTE_IN_SECONDS;
	const TOKEN_LIFE  = HOUR_IN_SECONDS;
	const IDLE_LIFE   = 90 * DAY_IN_SECONDS;
	const RETRY_LIFE  = 2 * MINUTE_IN_SECONDS;
	const NONCE       = 'eventkoi_ai_connect';
	const MAX_PER_APP = 20;

	/**
	 * Token sent with this request.
	 *
	 * @var string
	 */
	private static $token = '';

	/**
	 * Hook in. Only runs while AI access is on.
	 */
	public static function init(): void {
		self::take_token();
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'init', array( __CLASS__, 'serve_pages' ), 99 );
	}

	/**
	 * Read our token from the request. It is then taken out of the request, so
	 * other plugins that sign people in with tokens do not reject it as theirs.
	 */
	private static function take_token(): void {
		$names = array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' );
		foreach ( $names as $name ) {
			$value = isset( $_SERVER[ $name ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ $name ] ) ) : '';
			if ( preg_match( '/^Bearer\s+(' . self::PREFIX . '_[A-Za-z0-9_]+)$/i', $value, $match ) ) {
				self::$token = $match[1];
				unset( $_SERVER[ $name ] );
			}
		}

		if ( '' === self::$token && function_exists( 'getallheaders' ) ) {
			foreach ( (array) getallheaders() as $name => $value ) {
				if ( 'authorization' === strtolower( (string) $name ) && preg_match( '/^Bearer\s+(' . self::PREFIX . '_[A-Za-z0-9_]+)$/i', (string) $value, $match ) ) {
					self::$token = $match[1];
				}
			}
		}
	}

	/**
	 * Whether the request came with one of our tokens, valid or not.
	 *
	 * @return bool
	 */
	public static function has_token(): bool {
		return '' !== self::$token;
	}

	/**
	 * The user the token belongs to. Only the AI address asks for this, so a
	 * token never signs anyone in anywhere else on the site.
	 *
	 * @return int 0 when the token is not valid.
	 */
	public static function token_user(): int {
		$found = self::find( self::$token, 'a' );
		if ( ! $found ) {
			return 0;
		}

		list( $user_id, $id, $secret, $connection ) = $found;
		$expires                                    = $connection['access'][ self::hash( $secret ) ] ?? 0;
		if ( $expires < time() ) {
			return 0;
		}

		// Kept apart from the connection itself, so noting it can never undo a token change.
		$used_key = self::meta_key( 'used', $id );
		if ( (int) get_user_meta( $user_id, $used_key, true ) < time() - 5 * MINUTE_IN_SECONDS ) {
			update_user_meta( $user_id, $used_key, time() );
		}

		return $user_id;
	}

	/**
	 * Name of this site as a sign-in service.
	 *
	 * @return string
	 */
	private static function issuer(): string {
		return untrailingslashit( rest_url( EVENTKOI_API . '/ai' ) );
	}

	/**
	 * Where an app reads how to sign in for the AI address.
	 *
	 * @return string
	 */
	public static function resource_metadata_url(): string {
		return self::issuer() . '/resource';
	}

	/**
	 * Page where a person allows the app.
	 *
	 * @return string
	 */
	private static function page_url(): string {
		return home_url( '/' . self::PAGE );
	}

	/**
	 * Routes the app itself calls.
	 */
	public static function register_routes(): void {
		$open = array(
			'/ai/resource' => array( 'GET', 'rest_resource' ),
			'/ai/\.well-known/(?P<doc>oauth-authorization-server|openid-configuration)' => array( 'GET', 'rest_metadata' ),
			'/ai/register' => array( 'POST', 'rest_register' ),
			'/ai/token'    => array( 'POST', 'rest_token' ),
		);
		foreach ( $open as $route => $handler ) {
			register_rest_route(
				EVENTKOI_API,
				$route,
				array(
					'methods'             => $handler[0],
					'callback'            => array( __CLASS__, $handler[1] ),
					'permission_callback' => '__return_true',
					'show_in_index'       => false,
				)
			);
		}
	}

	/**
	 * What protects the AI address.
	 *
	 * @return array
	 */
	private static function resource_metadata(): array {
		return array(
			'resource'                 => AI_Server::url(),
			'authorization_servers'    => array( self::issuer() ),
			'bearer_methods_supported' => array( 'header' ),
			'resource_name'            => 'EventKoi',
		);
	}

	/**
	 * How to sign in.
	 *
	 * @param bool $openid Whether the app asked in the OpenID place, where some apps insist on a few extra fields.
	 * @return array
	 */
	private static function metadata( bool $openid ): array {
		$issuer = self::issuer();
		$data   = array(
			'issuer'                                => $issuer,
			'authorization_endpoint'                => self::page_url(),
			'token_endpoint'                        => $issuer . '/token',
			'registration_endpoint'                 => $issuer . '/register',
			'response_types_supported'              => array( 'code' ),
			'response_modes_supported'              => array( 'query' ),
			'grant_types_supported'                 => array( 'authorization_code', 'refresh_token' ),
			'code_challenge_methods_supported'      => array( 'S256' ),
			'token_endpoint_auth_methods_supported' => array( 'none' ),
			'authorization_response_iss_parameter_supported' => true,
		);
		if ( $openid ) {
			$data += array(
				'jwks_uri'                              => $issuer . '/resource',
				'subject_types_supported'               => array( 'public' ),
				'id_token_signing_alg_values_supported' => array( 'RS256' ),
			);
		}

		return $data;
	}

	/**
	 * Answer with the resource document.
	 *
	 * @return WP_REST_Response
	 */
	public static function rest_resource(): WP_REST_Response {
		return self::reply( self::resource_metadata() );
	}

	/**
	 * Answer with the sign-in document.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_metadata( WP_REST_Request $request ): WP_REST_Response {
		return self::reply( self::metadata( 'openid-configuration' === $request['doc'] ) );
	}

	/**
	 * Serve the page people see, and the documents apps look for at the root
	 * of the domain. Only our own exact addresses are answered.
	 */
	public static function serve_pages(): void {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = untrailingslashit( (string) wp_parse_url( $uri, PHP_URL_PATH ) );

		if ( (string) wp_parse_url( self::page_url(), PHP_URL_PATH ) === $path ) {
			self::serve_connect_page();
			exit;
		}
		if ( 0 !== strpos( $path, '/.well-known/' ) ) {
			return;
		}

		$issuer = (string) wp_parse_url( self::issuer(), PHP_URL_PATH );
		$server = untrailingslashit( (string) wp_parse_url( AI_Server::url(), PHP_URL_PATH ) );
		if ( '/.well-known/oauth-protected-resource' . $server === $path ) {
			$data = self::resource_metadata();
		} elseif ( '/.well-known/oauth-authorization-server' . $issuer === $path ) {
			$data = self::metadata( false );
		} elseif ( '/.well-known/openid-configuration' . $issuer === $path ) {
			$data = self::metadata( true );
		} else {
			return;
		}

		header( 'Cache-Control: no-store' );
		wp_send_json( $data );
	}

	/**
	 * The app behind a return address. Apps we do not know are refused, so a
	 * stranger cannot send a link that hands them a connection.
	 *
	 * @param string $uri Return address.
	 * @return string App name, "local" for an app on the person's own computer, or empty.
	 */
	private static function app_for( string $uri ): string {
		$parts = wp_parse_url( $uri );
		if ( strlen( $uri ) > 300 || ! is_array( $parts ) || preg_match( '/[\s\\\\#<>"]/', $uri ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}

		$scheme = strtolower( $parts['scheme'] ?? '' );
		$host   = strtolower( $parts['host'] ?? '' );
		$path   = $parts['path'] ?? '';
		if ( 'http' === $scheme && in_array( $host, array( 'localhost', '127.0.0.1', '[::1]' ), true ) ) {
			return 'local';
		}
		if ( 'https' === $scheme && ! isset( $parts['port'] ) ) {
			if ( in_array( $host, array( 'claude.ai', 'claude.com' ), true ) && '/api/mcp/auth_callback' === $path ) {
				return 'Claude';
			}
			if ( 'chatgpt.com' === $host && preg_match( '#^/(connector_platform_oauth_redirect|connector/oauth/[A-Za-z0-9_-]+)$#', $path ) ) {
				return 'ChatGPT';
			}
		}

		/**
		 * Filters other AI apps that may connect, as exact return address => app name.
		 *
		 * @param array<string,string> $apps Apps.
		 */
		$apps = (array) apply_filters( 'eventkoi_ai_apps', array() );

		return isset( $apps[ $uri ] ) ? (string) $apps[ $uri ] : '';
	}

	/**
	 * Whether two return addresses are the same. Apps on the person's own
	 * computer use a different port every time.
	 *
	 * @param string $registered Registered address.
	 * @param string $sent       Address sent now.
	 * @return bool
	 */
	private static function same_address( string $registered, string $sent ): bool {
		if ( $registered === $sent ) {
			return true;
		}
		if ( 'local' !== self::app_for( $registered ) || 'local' !== self::app_for( $sent ) ) {
			return false;
		}

		$without_port = static function ( $uri ) {
			return preg_replace( '#^(http://(?:localhost|127\.0\.0\.1|\[::1\])):\d+#i', '$1', $uri );
		};

		return $without_port( $registered ) === $without_port( $sent );
	}

	/**
	 * Register an app. The answer is a signed copy of what it told us.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_register( WP_REST_Request $request ): WP_REST_Response {
		$body = $request->get_json_params();
		$uris = is_array( $body['redirect_uris'] ?? null ) ? array_values( $body['redirect_uris'] ) : array();
		if ( empty( $uris ) || count( $uris ) > 5 ) {
			return self::fail( 'invalid_redirect_uri', 'Send one to five redirect_uris.' );
		}
		foreach ( $uris as $uri ) {
			if ( ! is_string( $uri ) || '' === self::app_for( $uri ) ) {
				return self::fail( 'invalid_redirect_uri', 'This app is not one this site accepts.' );
			}
		}

		$name    = is_string( $body['client_name'] ?? null ) ? mb_substr( sanitize_text_field( $body['client_name'] ), 0, 60 ) : '';
		$payload = self::encode( (string) wp_json_encode( array( $name, $uris ) ) );

		return self::reply(
			array(
				'client_id'                  => $payload . '.' . self::sign( $payload ),
				'client_id_issued_at'        => time(),
				'client_name'                => $name,
				'redirect_uris'              => $uris,
				'grant_types'                => array( 'authorization_code', 'refresh_token' ),
				'response_types'             => array( 'code' ),
				'token_endpoint_auth_method' => 'none',
			),
			201
		);
	}

	/**
	 * Read a client ID we signed.
	 *
	 * @param string $client_id Client ID.
	 * @return array|null Name and return addresses.
	 */
	private static function read_client( string $client_id ): ?array {
		$parts = explode( '.', $client_id );
		if ( 2 !== count( $parts ) || ! hash_equals( self::sign( $parts[0] ), $parts[1] ) ) {
			return null;
		}

		$data = json_decode( (string) base64_decode( strtr( $parts[0], '-_', '+/' ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Our own signed text.

		return is_array( $data ) && 2 === count( $data ) ? $data : null;
	}

	/**
	 * Text that is safe in an address.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function encode( string $text ): string {
		return rtrim( strtr( base64_encode( $text ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Safe in an address.
	}

	/**
	 * Sign text with a key only this site has.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function sign( string $text ): string {
		$key = get_option( self::KEY_OPTION );
		if ( ! is_string( $key ) || strlen( $key ) < 64 ) {
			// If two requests get here together, both read back the one that was saved.
			add_option( self::KEY_OPTION, bin2hex( random_bytes( 32 ) ), '', false );
			$key = (string) get_option( self::KEY_OPTION );
		}

		return hash_hmac( 'sha256', 'client:' . $text, $key );
	}

	/**
	 * Check what the app sent along with the person.
	 *
	 * @param array $input Request values.
	 * @return array Either "problem" (shown to the person), or "client", "app" and maybe "error" (sent back to the app).
	 */
	private static function read_request( array $input ): array {
		$client = self::read_client( $input['client_id'] );
		$app    = self::app_for( $input['redirect_uri'] );
		$known  = false;
		foreach ( $client[1] ?? array() as $uri ) {
			$known = $known || self::same_address( (string) $uri, $input['redirect_uri'] );
		}
		if ( ! $client || '' === $app || ! $known ) {
			return array( 'problem' => __( 'This connection link is not valid. Remove the connector in your AI app and add it again.', 'eventkoi-lite' ) );
		}

		$result = array(
			'client' => $client,
			'app'    => $app,
			'error'  => '',
		);
		if ( 'code' !== $input['response_type'] ) {
			$result['error'] = 'unsupported_response_type';
		} elseif ( 'S256' !== $input['code_challenge_method'] || ! preg_match( '/^[A-Za-z0-9_-]{43}$/', $input['code_challenge'] ) ) {
			$result['error'] = 'invalid_request';
		} elseif ( '' !== $input['resource'] && untrailingslashit( $input['resource'] ) !== untrailingslashit( AI_Server::url() ) ) {
			$result['error'] = 'invalid_target';
		}

		return $result;
	}

	/**
	 * The page where a person allows the app.
	 */
	private static function serve_connect_page(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Read by cache plugins.
		}
		nocache_headers();
		header( 'X-Frame-Options: DENY' );
		header( "Content-Security-Policy: frame-ancestors 'none'" );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex' );

		$posted = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
		$input  = array();
		foreach ( array( 'client_id', 'redirect_uri', 'response_type', 'code_challenge', 'code_challenge_method', 'state', 'resource' ) as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Checked in read_request(), escaped on output; the nonce is checked before anything is done.
			$value         = $posted ? ( $_POST[ $key ] ?? '' ) : ( $_GET[ $key ] ?? '' );
			$input[ $key ] = is_string( $value ) ? wp_unslash( $value ) : '';
		}

		$checked = self::read_request( $input );
		if ( isset( $checked['problem'] ) ) {
			status_header( 400 );
			self::print_page( __( 'Could not connect', 'eventkoi-lite' ), '<p>' . esc_html( $checked['problem'] ) . '</p>' );
			return;
		}
		if ( $checked['error'] ) {
			self::back_to_app( $input, array( 'error' => $checked['error'] ) );
			return;
		}

		$here = add_query_arg( array_map( 'rawurlencode', array_diff( $input, array( '' ) ) ), self::page_url() );
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( $here ) );
			return;
		}

		if ( ! AI_Access::can_connect() ) {
			status_header( 403 );
			self::print_page(
				__( 'This account cannot connect AI apps', 'eventkoi-lite' ),
				'<p>' . esc_html__( 'It has no access to EventKoi. Log in with an account that manages events.', 'eventkoi-lite' ) . '</p><p><a href="' . esc_url( wp_logout_url( wp_login_url( $here ) ) ) . '">' . esc_html__( 'Switch account', 'eventkoi-lite' ) . '</a></p>'
			);
			return;
		}

		if ( $posted ) {
			$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
			if ( wp_verify_nonce( $nonce, self::NONCE ) ) {
				self::back_to_app( $input, isset( $_POST['allow'] ) ? array( 'code' => self::create_code( $input, $checked ) ) : array( 'error' => 'access_denied' ) );
				return;
			}
			// The page was open too long. Show it again.
		}

		self::print_consent( $input, $checked, $here );
	}

	/**
	 * Send the person back to the app.
	 *
	 * @param array $input Request values.
	 * @param array $data  Values to send.
	 */
	private static function back_to_app( array $input, array $data ): void {
		if ( '' !== $input['state'] ) {
			$data['state'] = $input['state'];
		}
		$data['iss'] = self::issuer();
		$url         = $input['redirect_uri'] . ( false === strpos( $input['redirect_uri'], '?' ) ? '?' : '&' ) . http_build_query( $data, '', '&', PHP_QUERY_RFC3986 );

		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- To an app on our list, checked in app_for().
		wp_redirect( $url );
	}

	/**
	 * Ask the person.
	 *
	 * @param array  $input   Request values.
	 * @param array  $checked Checked request.
	 * @param string $here    This page.
	 */
	private static function print_consent( array $input, array $checked, string $here ): void {
		$user    = wp_get_current_user();
		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$local   = 'local' === $checked['app'];
		$name    = self::app_name( $checked );
		$options = AI_Access::get_options();

		$can = array( __( 'See events, calendars, tickets and sales totals', 'eventkoi-lite' ) );
		if ( $options['write'] ) {
			$can[] = __( 'Create and edit events, calendars, tickets and settings', 'eventkoi-lite' );
		}
		if ( $options['people'] ) {
			$can[] = __( 'See attendee and customer details', 'eventkoi-lite' );
		}
		if ( AI_Access::allows( array( 'write', 'sensitive' ) ) ) {
			$can[] = __( 'Take sensitive actions, such as permanent deletes and customer emails', 'eventkoi-lite' );
		}

		$body = '';
		if ( $local ) {
			$body .= '<p class="note">' . esc_html__( 'This app runs on your computer. Only allow it if you just started this yourself.', 'eventkoi-lite' ) . '</p>';
		}
		/* translators: 1: app name, 2: user name. */
		$body .= '<p>' . esc_html( sprintf( __( '%1$s will work as %2$s, and only do what this account is allowed to do:', 'eventkoi-lite' ), $name, $user->display_name ) ) . '</p><ul>';
		foreach ( $can as $line ) {
			$body .= '<li>' . esc_html( $line ) . '</li>';
		}
		$body .= '</ul><form method="post" action="' . esc_url( self::page_url() ) . '">' . wp_nonce_field( self::NONCE, '_wpnonce', false, false );
		foreach ( $input as $key => $value ) {
			$body .= '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
		}
		$body .= '<button type="submit" name="allow" value="1" class="main">' . esc_html__( 'Allow', 'eventkoi-lite' ) . '</button><button type="submit" name="cancel" value="1">' . esc_html__( 'Cancel', 'eventkoi-lite' ) . '</button></form>';
		$body .= '<p class="small">' . esc_html__( 'You can disconnect it any time in the EventKoi settings.', 'eventkoi-lite' ) . ' <a href="' . esc_url( wp_logout_url( wp_login_url( $here ) ) ) . '">' . esc_html__( 'Switch account', 'eventkoi-lite' ) . '</a></p>';

		/* translators: 1: app name, 2: site name. */
		self::print_page( sprintf( __( 'Connect %1$s to %2$s?', 'eventkoi-lite' ), $name, $site ), $body );
	}

	/**
	 * Name to show for an app. Only apps on the person's own computer are
	 * called what they call themselves.
	 *
	 * @param array $checked Checked request.
	 * @return string
	 */
	private static function app_name( array $checked ): string {
		if ( 'local' !== $checked['app'] ) {
			return $checked['app'];
		}

		return '' !== (string) $checked['client'][0] ? (string) $checked['client'][0] : __( 'An app on your computer', 'eventkoi-lite' );
	}

	/**
	 * Print a small page of our own, so no theme can break it.
	 *
	 * @param string $title Title.
	 * @param string $body  Escaped HTML.
	 */
	private static function print_page( string $title, string $body ): void {
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php echo esc_html( $title ); ?></title>
<style>
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px 16px;background:#f4f4f4;color:#1a1a1a;font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}
main{width:100%;max-width:440px;padding:32px;background:#fff;border-radius:12px;box-shadow:0 1px 3px rgba(0,0,0,.12)}
h1{margin:0 0 16px;font-size:22px;line-height:1.3;overflow-wrap:anywhere}
p{margin:0 0 12px;overflow-wrap:anywhere}
ul{margin:0 0 24px;padding-inline-start:20px}
li{margin-bottom:6px}
form{display:flex;gap:12px;margin:0 0 20px}
button{flex:1;min-height:44px;padding:0 16px;border:1px solid #8c8c8c;border-radius:6px;background:#fff;color:#1a1a1a;font:inherit;font-weight:500;cursor:pointer}
button.main{background:#333;border-color:#333;color:#fff}
button:focus-visible,a:focus-visible{outline:2px solid #2563eb;outline-offset:2px}
a{color:inherit}
.note{padding:12px;background:#fff6e0;border-radius:6px}
.small{margin:0;font-size:14px;color:#595959}
@media (max-width:480px){main{padding:24px}}
</style>
</head>
<body>
<main>
<h1><?php echo esc_html( $title ); ?></h1>
		<?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built. ?>
</main>
</body>
</html>
		<?php
	}

	/**
	 * Name under which something of ours is stored with a user. Users are
	 * shared by all sites of a network, so the site is part of the name.
	 *
	 * @param string $kind "code", "conn" or "used".
	 * @param string $id   ID.
	 * @return string
	 */
	private static function meta_key( string $kind, string $id = '' ): string {
		return '_eventkoi_ai_' . $kind . '_' . get_current_blog_id() . '_' . $id;
	}

	/**
	 * Hash of a secret. The secrets are long and random, so a plain hash is enough.
	 *
	 * @param string $secret Secret.
	 * @return string
	 */
	private static function hash( string $secret ): string {
		return hash( 'sha256', $secret );
	}

	/**
	 * Find what a code or token points at.
	 *
	 * @param string $token Code or token.
	 * @param string $type  "c" for a code, "a" for access, "r" for refresh.
	 * @return array|null User ID, ID, secret and what is stored.
	 */
	private static function find( string $token, string $type ): ?array {
		if ( ! preg_match( '/^' . self::PREFIX . '_' . $type . '_(\d{1,18})_([a-f0-9]{16})_([a-f0-9]{64})$/', $token, $match ) ) {
			return null;
		}

		$user_id = (int) $match[1];
		$stored  = get_user_meta( $user_id, self::meta_key( 'c' === $type ? 'code' : 'conn', $match[2] ), true );

		return is_array( $stored ) && get_userdata( $user_id ) ? array( $user_id, $match[2], $match[3], $stored ) : null;
	}

	/**
	 * Make a code the app can trade once for a connection.
	 *
	 * @param array $input   Request values.
	 * @param array $checked Checked request.
	 * @return string
	 */
	private static function create_code( array $input, array $checked ): string {
		$user_id = get_current_user_id();
		self::tidy( $user_id );

		$id     = bin2hex( random_bytes( 8 ) );
		$secret = bin2hex( random_bytes( 32 ) );
		add_user_meta(
			$user_id,
			self::meta_key( 'code', $id ),
			array(
				'hash'      => self::hash( $secret ),
				'expires'   => time() + self::CODE_LIFE,
				'client'    => self::hash( $input['client_id'] ),
				'redirect'  => $input['redirect_uri'],
				'challenge' => $input['code_challenge'],
				'name'      => self::app_name( $checked ),
			),
			true
		);

		return self::PREFIX . '_c_' . $user_id . '_' . $id . '_' . $secret;
	}

	/**
	 * Trade a code or a refresh token for new tokens.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_token( WP_REST_Request $request ): WP_REST_Response {
		$body  = $request->get_body_params();
		$input = array();
		foreach ( array( 'grant_type', 'code', 'redirect_uri', 'client_id', 'code_verifier', 'refresh_token', 'resource' ) as $key ) {
			$input[ $key ] = is_string( $body[ $key ] ?? null ) ? $body[ $key ] : '';
		}

		if ( '' !== $input['resource'] && untrailingslashit( $input['resource'] ) !== untrailingslashit( AI_Server::url() ) ) {
			return self::fail( 'invalid_target', 'This site only signs in for its own address.' );
		}
		if ( 'authorization_code' === $input['grant_type'] ) {
			return self::trade_code( $input );
		}
		if ( 'refresh_token' === $input['grant_type'] ) {
			return self::trade_refresh( $input );
		}

		return self::fail( 'unsupported_grant_type', 'Use authorization_code or refresh_token.' );
	}

	/**
	 * Trade a code. It works once.
	 *
	 * @param array $input Request values.
	 * @return WP_REST_Response
	 */
	private static function trade_code( array $input ): WP_REST_Response {
		$found   = self::find( $input['code'], 'c' );
		$refused = self::fail( 'invalid_grant', 'The code is not valid any more. Connect again.' );
		if ( ! $found ) {
			return $refused;
		}

		list( $user_id, $id, $secret, $stored ) = $found;
		if ( ! hash_equals( $stored['hash'], self::hash( $secret ) ) ) {
			return $refused;
		}

		// Deleting answers true for one request only, so a code cannot be used twice at once.
		$first     = delete_user_meta( $user_id, self::meta_key( 'code', $id ) );
		$challenge = self::encode( hash( 'sha256', $input['code_verifier'], true ) );
		if ( ! $first
			|| $stored['expires'] < time()
			|| ! hash_equals( $stored['client'], self::hash( $input['client_id'] ) )
			|| $stored['redirect'] !== $input['redirect_uri']
			|| ! preg_match( '/^[A-Za-z0-9._~-]{43,128}$/', $input['code_verifier'] )
			|| ! hash_equals( $stored['challenge'], $challenge )
		) {
			return $refused;
		}

		$id                       = bin2hex( random_bytes( 8 ) );
		list( $tokens, $changes ) = self::new_tokens( $user_id, $id, array() );
		add_user_meta(
			$user_id,
			self::meta_key( 'conn', $id ),
			$changes + array(
				'name'    => $stored['name'],
				'client'  => $stored['client'],
				'created' => time(),
			),
			true
		);

		return self::reply( $tokens );
	}

	/**
	 * Trade a refresh token. Every trade gives a new one. The one before keeps
	 * working for two minutes, in case the app never got our answer.
	 *
	 * @param array $input Request values.
	 * @return WP_REST_Response
	 */
	private static function trade_refresh( array $input ): WP_REST_Response {
		$refused = self::fail( 'invalid_grant', 'The connection has ended. Connect again.' );

		for ( $try = 0; $try < 3; $try++ ) {
			$found = self::find( $input['refresh_token'], 'r' );
			if ( ! $found ) {
				return $refused;
			}

			list( $user_id, $id, $secret, $stored ) = $found;
			$hash                                   = self::hash( $secret );
			if ( ! hash_equals( $stored['client'], self::hash( $input['client_id'] ) ) || $stored['idle'] < time() ) {
				return $refused;
			}

			$current = hash_equals( $stored['refresh'], $hash );
			$before  = isset( $stored['before'][ $hash ] );
			if ( ! $current && ( ! $before || $stored['before'][ $hash ] < time() ) ) {
				// An old token of this connection came back late, so someone may have copied it.
				if ( $before ) {
					self::disconnect( $user_id, $id );
				}
				return $refused;
			}

			list( $tokens, $changes ) = self::new_tokens( $user_id, $id, $stored );

			if ( self::replace_connection( $user_id, $id, $stored, $changes + $stored ) ) {
				return self::reply( $tokens );
			}
		}

		return self::fail( 'temporarily_unavailable', 'Try again.', 503 );
	}

	/**
	 * Save a connection, but only if it is still there exactly as we read it.
	 * WordPress's own function would bring back one that was just disconnected.
	 *
	 * @param int    $user_id User ID.
	 * @param string $id      Connection ID.
	 * @param array  $before  What we read.
	 * @param array  $after   What to save.
	 * @return bool
	 */
	private static function replace_connection( int $user_id, string $id, array $before, array $after ): bool {
		global $wpdb;

		// phpcs:disable WordPress.DB.SlowDBQuery, WordPress.DB.DirectDatabaseQuery -- One row of one user, and the cache is cleared below.
		$changed = $wpdb->update(
			$wpdb->usermeta,
			array( 'meta_value' => maybe_serialize( $after ) ),
			array(
				'user_id'    => $user_id,
				'meta_key'   => self::meta_key( 'conn', $id ),
				'meta_value' => maybe_serialize( $before ),
			)
		);
		// phpcs:enable
		wp_cache_delete( $user_id, 'user_meta' );

		return 1 === $changed;
	}

	/**
	 * Make new tokens.
	 *
	 * @param int    $user_id User ID.
	 * @param string $id      Connection ID.
	 * @param array  $stored  Connection so far.
	 * @return array What the app gets, and what is stored.
	 */
	private static function new_tokens( int $user_id, string $id, array $stored ): array {
		$now     = time();
		$access  = bin2hex( random_bytes( 32 ) );
		$refresh = bin2hex( random_bytes( 32 ) );
		$start   = self::PREFIX . '_%s_' . $user_id . '_' . $id . '_%s';

		$live = array_filter(
			$stored['access'] ?? array(),
			static function ( $expires ) use ( $now ) {
				return $expires > $now;
			}
		);
		$live = array_slice( $live, -4, null, true );

		$live[ self::hash( $access ) ] = $now + self::TOKEN_LIFE;

		$before = $stored['before'] ?? array();
		if ( ! empty( $stored['refresh'] ) ) {
			$before[ $stored['refresh'] ] = $now + self::RETRY_LIFE;
		}

		return array(
			array(
				'access_token'  => sprintf( $start, 'a', $access ),
				'token_type'    => 'Bearer',
				'expires_in'    => self::TOKEN_LIFE,
				'refresh_token' => sprintf( $start, 'r', $refresh ),
			),
			array(
				'access'  => $live,
				'refresh' => self::hash( $refresh ),
				'before'  => array_slice( $before, -10, null, true ),
				'idle'    => $now + self::IDLE_LIFE,
			),
		);
	}

	/**
	 * Drop codes and connections of a user that ran out.
	 *
	 * @param int $user_id User ID.
	 */
	private static function tidy( int $user_id ): void {
		$conn = self::meta_key( 'conn' );
		$code = self::meta_key( 'code' );
		$live = array();
		foreach ( (array) get_user_meta( $user_id ) as $key => $values ) {
			$stored = maybe_unserialize( $values[0] );
			if ( 0 === strpos( $key, $code ) && ( $stored['expires'] ?? 0 ) < time() ) {
				delete_user_meta( $user_id, $key );
			} elseif ( 0 === strpos( $key, $conn ) ) {
				if ( ( $stored['idle'] ?? 0 ) < time() ) {
					self::disconnect( $user_id, substr( $key, strlen( $conn ) ) );
				} else {
					$live[ substr( $key, strlen( $conn ) ) ] = $stored['created'] ?? 0;
				}
			}
		}

		// Connecting again and again leaves old connections behind. Keep the newest.
		arsort( $live );
		foreach ( array_keys( array_slice( $live, self::MAX_PER_APP - 1, null, true ) ) as $id ) {
			self::disconnect( $user_id, (string) $id );
		}
	}

	/**
	 * Every live connection on this site, newest first.
	 *
	 * @return array[]
	 */
	public static function connections(): array {
		global $wpdb;

		$prefix = self::meta_key( 'conn' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- No WordPress function finds user data by the start of its name.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE meta_key LIKE %s ORDER BY umeta_id DESC LIMIT 200", $wpdb->esc_like( $prefix ) . '%' ) );
		$list = array();
		foreach ( (array) $rows as $row ) {
			$stored = maybe_unserialize( $row->meta_value );
			$user   = get_userdata( (int) $row->user_id );
			if ( ! $user || ! is_array( $stored ) || ( $stored['idle'] ?? 0 ) < time() ) {
				continue;
			}

			$id     = substr( $row->meta_key, strlen( $prefix ) );
			$used   = (int) get_user_meta( $user->ID, self::meta_key( 'used', $id ), true );
			$list[] = array(
				'id'     => $id,
				'userId' => $user->ID,
				'name'   => (string) $stored['name'],
				'user'   => $user->display_name,
				/* translators: %s: time, such as "2 hours". */
				'used'   => $used ? sprintf( __( 'Used %s ago', 'eventkoi-lite' ), human_time_diff( $used ) ) : __( 'Not used yet', 'eventkoi-lite' ),
			);
		}

		return $list;
	}

	/**
	 * End a connection.
	 *
	 * @param int    $user_id User ID.
	 * @param string $id      Connection ID.
	 * @return bool
	 */
	public static function disconnect( int $user_id, string $id ): bool {
		delete_user_meta( $user_id, self::meta_key( 'used', $id ) );

		return delete_user_meta( $user_id, self::meta_key( 'conn', $id ) );
	}

	/**
	 * An answer no cache may keep.
	 *
	 * @param array $data   Data.
	 * @param int   $status Status.
	 * @return WP_REST_Response
	 */
	private static function reply( array $data, int $status = 200 ): WP_REST_Response {
		$response = new WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'Pragma', 'no-cache' );

		return $response;
	}

	/**
	 * An error the app understands.
	 *
	 * @param string $error  Error name.
	 * @param string $detail What to do about it.
	 * @param int    $status Status.
	 * @return WP_REST_Response
	 */
	private static function fail( string $error, string $detail, int $status = 400 ): WP_REST_Response {
		return self::reply(
			array(
				'error'             => $error,
				'error_description' => $detail,
			),
			$status
		);
	}
}
