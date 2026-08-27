<?php
/**
 * Aaria knowledge base client.
 *
 * All administrative knowledge base calls pass through this file so
 * credential handling, timeouts and errors behave consistently.
 *
 * The administrative key must stay in PHP. The public chat widget receives a
 * different low privilege key and never calls this client.
 *
 * @package Aaria\KnowledgeBase
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/aaria_kb_config.php';

if ( ! defined( 'AARIA_KB_TIMEOUT_DEFAULT' ) ) {
	define( 'AARIA_KB_TIMEOUT_DEFAULT', 30 );
}

if ( ! defined( 'AARIA_KB_TIMEOUT_SYNC' ) ) {
	define( 'AARIA_KB_TIMEOUT_SYNC', 120 );
}

/**
 * Some installations sit behind a WAF that rejects requests without a normal
 * HTTP user agent. Reuse the platform helper when it exists; otherwise use a clear
 * plugin identifier.
 *
 * @return string
 */
function aaria_kb_user_agent() {
	if ( function_exists( 'aaria_get_api_browser_user_agent' ) ) {
		return aaria_get_api_browser_user_agent();
	}

	return 'Mozilla/5.0 (compatible; AariaPlugin/1.0; +' . home_url( '/' ) . ')';
}

/**
 * Build a URL for the current tenant.
 *
 * @param string $path Path after the tenant segment.
 * @return string|null
 */
function aaria_kb_build_url( $path ) {
	$tenant = aaria_kb_tenant_id();

	if ( null === $tenant ) {
		return null;
	}

	return aaria_kb_base_url()
		. '/kb/'
		. rawurlencode( $tenant )
		. '/'
		. ltrim( (string) $path, '/' );
}

/**
 * A predictable response shape keeps callers from branching on whether an
 * error was returned as a WP_Error, an array, or an HTTP response.
 *
 * @param bool   $ok     Whether the request succeeded.
 * @param int    $status HTTP status; zero means the request never reached HTTP.
 * @param array  $data   Decoded response body.
 * @param string $error  Explanation shown to the administrator.
 * @param string $raw    Unmodified response body for diagnostics.
 * @param string $url    Requested URL.
 * @return array{ok:bool,status:int,data:array,error:string,raw:string,url:string}
 */
function aaria_kb_result( $ok, $status, $data, $error, $raw, $url = '' ) {
	return array(
		'ok'     => (bool) $ok,
		'status' => (int) $status,
		'data'   => is_array( $data ) ? $data : array(),
		'error'  => (string) $error,
		'raw'    => (string) $raw,
		'url'    => (string) $url,
	);
}

/**
 * Pull a useful message out of the different error shapes seen from the
 * service. The fallback remains intentionally small because proxy error pages
 * are not useful in an admin notice.
 *
 * @param mixed  $decoded Decoded JSON body.
 * @param string $raw     Raw response body.
 * @return string
 */
function aaria_kb_extract_api_message( $decoded, $raw ) {
	if ( is_array( $decoded ) ) {
		foreach ( array( 'detail', 'error', 'message', 'error_message', 'msg' ) as $key ) {
			if ( ! isset( $decoded[ $key ] ) ) {
				continue;
			}

			if ( is_string( $decoded[ $key ] ) && '' !== trim( $decoded[ $key ] ) ) {
				return trim( $decoded[ $key ] );
			}

			// FastAPI validation failures often arrive as detail: [ { msg: ... } ].
			if ( is_array( $decoded[ $key ] ) ) {
				$flat = wp_json_encode( $decoded[ $key ] );

				if ( is_string( $flat ) ) {
					return $flat;
				}
			}
		}
	}

	$raw = trim( (string) $raw );

	if ( '' === $raw || 0 === stripos( $raw, '<' ) ) {
		return '';
	}

	return mb_strimwidth( $raw, 0, 300, '…' );
}

/**
 * Produce an error message that tells the administrator what to check next.
 * The raw response is still returned for a developer in the debug view.
 *
 * @param int    $status      HTTP status; zero for transport failures.
 * @param string $api_message Message found in the API response.
 * @return string
 */
function aaria_kb_friendly_error( $status, $api_message ) {
	$suffix = '' !== $api_message
		? ' The service said: ' . $api_message
		: '';

	if ( 401 === $status || 403 === $status ) {
		return 'The administrative key was rejected. Check it again in Knowledge Base settings.' . $suffix;
	}

	if ( 404 === $status ) {
		return 'That endpoint was not found. Check the base URL and tenant ID.' . $suffix;
	}

	if ( 429 === $status ) {
		return 'The service is limiting requests. Wait a minute and try again.';
	}

	if ( $status >= 400 && $status < 500 ) {
		return 'The service rejected the request (HTTP ' . $status . ').'
			. ( '' !== $suffix ? $suffix : ' See the technical details for more information.' );
	}

	if ( $status >= 500 ) {
		return 'The knowledge base service is temporarily unavailable (HTTP ' . $status . '). Try again shortly.' . $suffix;
	}

	return '' !== $api_message
		? $api_message
		: 'The service returned an unexpected response. See the technical details for more information.';
}

/**
 * Send an authenticated administrative request and normalise the result.
 *
 * Both JSON and multipart uploads use this function. That keeps the security
 * boundary small: adding a new endpoint does not mean remembering headers,
 * SSL verification, timeout handling, and response parsing again.
 *
 * @param string $method     HTTP method.
 * @param string $path       Path after the tenant segment.
 * @param array  $extra_args Additional wp_remote_request() arguments.
 * @param int    $timeout    Request timeout in seconds.
 * @return array{ok:bool,status:int,data:array,error:string,raw:string,url:string}
 */
function aaria_kb_dispatch( $method, $path, array $extra_args, $timeout ) {
	$tenant    = aaria_kb_tenant_id();
	$admin_key = aaria_kb_admin_key();

	if ( null === $tenant || null === $admin_key ) {
		$missing = array();

		if ( null === $tenant ) {
			$missing[] = 'Tenant ID';
		}

		if ( null === $admin_key ) {
			$missing[] = 'administrative key';
		}

		return aaria_kb_result(
			false,
			0,
			array(),
			'Knowledge Base setup is incomplete. Add ' . implode( ' and ', $missing ) . ' in Settings.',
			''
		);
	}

	$url = aaria_kb_build_url( $path );

	$headers = array(
		'X-Admin-Key' => $admin_key,
		'Accept'      => 'application/json',
		'User-Agent'  => aaria_kb_user_agent(),
	);

	if ( isset( $extra_args['headers'] ) && is_array( $extra_args['headers'] ) ) {
		$headers = array_merge( $headers, $extra_args['headers'] );
		unset( $extra_args['headers'] );
	}

	$args = array_merge(
		array(
			'method'    => strtoupper( $method ),
			'timeout'   => (int) $timeout,
			'sslverify' => true,
			'headers'   => $headers,
		),
		$extra_args
	);

	$response = wp_remote_request( $url, $args );

	if ( is_wp_error( $response ) ) {
		$message    = $response->get_error_message();
		$is_timeout = false !== stripos( $message, 'timed out' )
			|| false !== stripos( $message, 'timeout' );

		error_log( '[Aaria KB] ' . $args['method'] . ' ' . $url . ' failed: ' . $message );

		// A long sync can keep running upstream after the HTTP request expires.
		// Calling it a failure would encourage a duplicate rebuild.
		$friendly = $is_timeout
			? 'The request timed out after ' . (int) $timeout . ' seconds. A large sync may still be running; check status before retrying.'
			: 'Could not reach the knowledge base service: ' . $message;

		return aaria_kb_result( false, 0, array(), $friendly, $message, $url );
	}

	$status = (int) wp_remote_retrieve_response_code( $response );
	$raw    = (string) wp_remote_retrieve_body( $response );

	// DELETE commonly returns 204. An empty successful body is not a JSON error.
	if ( 204 === $status || ( $status >= 200 && $status < 300 && '' === trim( $raw ) ) ) {
		return aaria_kb_result( true, $status, array(), '', $raw, $url );
	}

	$decoded = json_decode( $raw, true );

	if ( $status >= 200 && $status < 300 ) {
		if ( ! is_array( $decoded ) ) {
			error_log( '[Aaria KB] Non JSON success body from ' . $url );

			return aaria_kb_result(
				false,
				$status,
				array(),
				'The service returned something other than JSON. Check the base URL and Cloudflare configuration.',
				$raw,
				$url
			);
		}

		return aaria_kb_result( true, $status, $decoded, '', $raw, $url );
	}

	$api_message = aaria_kb_extract_api_message( $decoded, $raw );

	error_log( '[Aaria KB] ' . $args['method'] . ' ' . $url . ' → HTTP ' . $status . ' ' . $api_message );

	return aaria_kb_result(
		false,
		$status,
		is_array( $decoded ) ? $decoded : array(),
		aaria_kb_friendly_error( $status, $api_message ),
		$raw,
		$url
	);
}

/**
 * Send an authenticated request with an optional JSON body.
 *
 * @param string     $method  GET, POST, DELETE, PUT, or PATCH.
 * @param string     $path    Path after the tenant segment.
 * @param array|null $body    JSON body, or null when no body is needed.
 * @param int        $timeout Request timeout in seconds.
 * @return array{ok:bool,status:int,data:array,error:string,raw:string,url:string}
 */
function aaria_kb_admin_request( $method, $path, $body = null, $timeout = AARIA_KB_TIMEOUT_DEFAULT ) {
	$extra = array();

	if ( null !== $body ) {
		$extra['headers'] = array( 'Content-Type' => 'application/json' );
		$extra['body']    = wp_json_encode( $body );
	}

	return aaria_kb_dispatch( $method, $path, $extra, $timeout );
}

/**
 * Forward a file validated by WordPress as multipart/form-data.
 *
 * The browser uploads to WordPress first. PHP then forwards the file without
 * exposing the administrative API key to the browser.
 *
 * @param string $path    Path after the tenant segment.
 * @param array  $fields  Plain text fields, keyed by name.
 * @param array  $file    field, filename, type, and path values.
 * @param int    $timeout Request timeout in seconds.
 * @return array{ok:bool,status:int,data:array,error:string,raw:string,url:string}
 */
function aaria_kb_admin_upload( $path, array $fields, array $file, $timeout = AARIA_KB_TIMEOUT_SYNC ) {
	$contents = file_get_contents( $file['path'] );

	if ( false === $contents ) {
		return aaria_kb_result(
			false,
			0,
			array(),
			'The uploaded file could not be read on the server.',
			''
		);
	}

	$boundary = wp_generate_password( 24, false );
	$eol      = "\r\n";
	$payload  = '';

	foreach ( $fields as $name => $value ) {
		$payload .= '--' . $boundary . $eol;
		$payload .= 'Content-Disposition: form-data; name="' . $name . '"' . $eol . $eol;
		$payload .= $value . $eol;
	}

	$payload .= '--' . $boundary . $eol;
	$payload .= 'Content-Disposition: form-data; name="' . $file['field'] . '"; filename="' . $file['filename'] . '"' . $eol;
	$payload .= 'Content-Type: ' . $file['type'] . $eol . $eol;
	$payload .= $contents . $eol;
	$payload .= '--' . $boundary . '--' . $eol;

	return aaria_kb_dispatch(
		'POST',
		$path,
		array(
			'headers' => array( 'Content-Type' => 'multipart/form-data; boundary=' . $boundary ),
			'body'    => $payload,
		),
		$timeout
	);
}

/**
 * Normalise the list wrappers that the service has returned in practice.
 *
 * The remote schema is still evolving, so this function accepts the wrapper
 * names that have appeared in production. Once the API contract is versioned,
 * callers should depend on that contract instead.
 *
 * @param array $data Decoded response body.
 * @return array
 */
function aaria_kb_extract_list( array $data ) {
	foreach ( array( 'documents', 'items', 'results', 'data', 'feedback', 'gaps', 'rows' ) as $key ) {
		if ( isset( $data[ $key ] ) && is_array( $data[ $key ] ) ) {
			return array_values( $data[ $key ] );
		}
	}

	if ( isset( $data[0] ) ) {
		return array_values( $data );
	}

	return array();
}

/**
 * Filterable defaults allow a site to narrow or extend the accepted formats
 * without copying the upload handler.
 *
 * @return array<string,string>
 */
function aaria_kb_allowed_upload_types() {
	return apply_filters(
		'aaria_kb_allowed_upload_types',
		array(
			'pdf'  => 'application/pdf',
			'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'txt'  => 'text/plain',
			'md'   => 'text/markdown',
			'csv'  => 'text/csv',
		)
	);
}
