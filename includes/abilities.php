<?php
/**
 * "Agent actions on the site": the agent runs an action on this site, for
 * example saves a request from a visitor.
 *
 * Actions are WordPress abilities (Abilities API, WordPress 6.9+): ours in the
 * category "gptagent" and any ability another plugin registers. The site owner
 * turns on each one separately; all are off by default, and the whole layer is
 * off by default too.
 *
 * Channel (signed like the site instructions, see includes/instructions.php):
 *   plugin → gptagent:
 *     PUT <api>/widget/wordpress/{site_key}/abilities
 *     {"domain": "<host>", "abilities": [{"name", "label", "description", "input_schema"}]}
 *     Only the turned-on actions; an empty list turns all off. Sent when the
 *     settings are saved and once a day (WP-Cron) while the layer is on.
 *   gptagent → plugin:
 *     POST /wp-json/gptagent/v1/run  {"ability", "input", "request_id", "conversation_id"}
 *     Checks in this order: signature and time window, request_id not seen in
 *     10 min, action turned on, input matches input_schema. Then
 *     wp_get_ability( $name )->execute( $input ).
 *     200 {"ok": true, "result": …}
 *     4xx {"ok": false, "code": "disabled|unknown|invalid_input|bad_signature|replay", "message"}
 *     The ability itself can refuse or fail: 403 "forbidden", 500 "failed".
 *   X-Gptagent-Signature: t=<unix>,v1=<hex HMAC-SHA256(secret, t + "." + raw_body)>
 *
 * @package GptagentAiAgent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'GPTAGENT_AI_AGENT_ABILITIES_OPTION', 'gptagent_ai_agent_abilities' );
define( 'GPTAGENT_AI_AGENT_ABILITIES_SYNC_OPTION', 'gptagent_ai_agent_abilities_sync' );
define( 'GPTAGENT_AI_AGENT_ABILITIES_CRON', 'gptagent_ai_agent_abilities_daily_sync' );
define( 'GPTAGENT_AI_AGENT_ABILITIES_MAX', 30 );
define( 'GPTAGENT_AI_AGENT_SIGNATURE_WINDOW', 300 );
define( 'GPTAGENT_AI_AGENT_REPLAY_TTL', 10 * MINUTE_IN_SECONDS );

/**
 * Whether this WordPress has the Abilities API (WordPress 6.9 and later).
 *
 * @return bool
 */
function gptagent_ai_agent_abilities_supported() {
	return function_exists( 'wp_register_ability' ) && function_exists( 'wp_get_abilities' ) && function_exists( 'wp_get_ability' );
}

/**
 * Names of the actions the site owner turned on (saved list, not checked
 * against the registered abilities).
 *
 * @return string[]
 */
function gptagent_ai_agent_get_enabled_abilities() {
	$saved = get_option( GPTAGENT_AI_AGENT_ABILITIES_OPTION, array() );
	if ( ! is_array( $saved ) ) {
		return array();
	}
	return array_values( array_filter( $saved, 'is_string' ) );
}

/**
 * Whether the agent may run this action now: the layer is on, the Abilities
 * API exists and the owner turned this action on.
 *
 * @param string $name Ability name.
 * @return bool
 */
function gptagent_ai_agent_ability_enabled( $name ) {
	if ( ! gptagent_ai_agent_abilities_supported() || ! gptagent_ai_agent_get_settings()['allow_actions'] ) {
		return false;
	}
	return in_array( $name, gptagent_ai_agent_get_enabled_abilities(), true );
}

/* -------------------------------------------------------------------------
 * Our abilities: request (lead) and booking request.
 * ---------------------------------------------------------------------- */

/**
 * Post types for saved requests: not public, visible in the admin.
 */
function gptagent_ai_agent_register_post_types() {
	$show  = gptagent_ai_agent_get_settings()['allow_actions'];
	$types = array(
		'gptagent_lead'    => array(
			'name'          => __( 'Chat requests', 'gptagent-ai-agent' ),
			'singular_name' => __( 'Chat request', 'gptagent-ai-agent' ),
			'menu_icon'     => 'dashicons-email-alt',
		),
		'gptagent_booking' => array(
			'name'          => __( 'Chat bookings', 'gptagent-ai-agent' ),
			'singular_name' => __( 'Chat booking', 'gptagent-ai-agent' ),
			'menu_icon'     => 'dashicons-calendar-alt',
		),
	);
	foreach ( $types as $type => $labels ) {
		register_post_type(
			$type,
			array(
				'labels'              => array(
					'name'          => $labels['name'],
					'singular_name' => $labels['singular_name'],
					'menu_name'     => $labels['name'],
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => $show,
				'show_in_rest'        => false,
				'show_in_nav_menus'   => false,
				'menu_icon'           => $labels['menu_icon'],
				'supports'            => array( 'title', 'editor' ),
				'capability_type'     => 'post',
				'capabilities'        => array( 'create_posts' => 'do_not_allow' ),
				'map_meta_cap'        => true,
				'rewrite'             => false,
				'query_var'           => false,
			)
		);
		// The menu item shows while the layer is on, and later too while
		// there are saved records (they are the owner's data).
		if ( ! $show && is_admin() && (int) wp_count_posts( $type )->publish > 0 ) {
			get_post_type_object( $type )->show_in_menu = true;
		}
	}
}

/**
 * Registers the "gptagent" ability category.
 */
function gptagent_ai_agent_register_ability_category() {
	if ( ! function_exists( 'wp_register_ability_category' ) ) {
		return;
	}
	wp_register_ability_category(
		'gptagent',
		array(
			'label'       => __( 'gptagent AI Agent', 'gptagent-ai-agent' ),
			'description' => __( 'Actions of the gptagent AI agent: requests and booking requests from site visitors.', 'gptagent-ai-agent' ),
		)
	);
}

/**
 * Registers our abilities.
 */
function gptagent_ai_agent_register_abilities() {
	$contact = array(
		'name'  => array(
			'type'        => 'string',
			'minLength'   => 1,
			'maxLength'   => 200,
			'description' => 'Visitor name.',
		),
		'phone' => array(
			'type'        => 'string',
			'maxLength'   => 50,
			'pattern'     => '^[0-9+()\\-. ]{5,50}$',
			'description' => 'Visitor phone in international format, e.g. +44 20 7946 0123. Phone or email is required.',
		),
		'email' => array(
			'type'        => 'string',
			'format'      => 'email',
			'maxLength'   => 200,
			'description' => 'Visitor email. Phone or email is required.',
		),
	);
	$output  = array(
		'type'       => 'object',
		'properties' => array(
			'id'     => array( 'type' => 'integer' ),
			'status' => array( 'type' => 'string' ),
		),
	);
	$common  = array(
		'category'            => 'gptagent',
		'output_schema'       => $output,
		'permission_callback' => 'gptagent_ai_agent_ability_permission',
		'meta'                => array(
			'annotations'  => array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => false,
			),
			'show_in_rest' => false,
		),
	);

	wp_register_ability(
		'gptagent/create-lead',
		array_merge(
			$common,
			array(
				'label'            => __( 'Save a request from a visitor', 'gptagent-ai-agent' ),
				'description'      => __( 'Saves a request (lead) with the visitor name, phone or email and message, and sends it to the site administrator by email. Ask the visitor for consent before you call it.', 'gptagent-ai-agent' ),
				'input_schema'     => array(
					'type'                 => 'object',
					'properties'           => array_merge(
						$contact,
						array(
							'message' => array(
								'type'        => 'string',
								'maxLength'   => 4000,
								'description' => 'What the visitor wants.',
							),
						)
					),
					'required'             => array( 'name' ),
					'additionalProperties' => false,
				),
				'execute_callback' => 'gptagent_ai_agent_execute_create_lead',
			)
		)
	);

	wp_register_ability(
		'gptagent/book-appointment',
		array_merge(
			$common,
			array(
				'label'            => __( 'Save a booking request', 'gptagent-ai-agent' ),
				'description'      => __( 'Saves a booking request with the visitor name, contact, wanted date and time and a comment, and sends it to the site administrator by email. The site owner confirms the booking; tell the visitor that it is a request, not a confirmed time. Ask the visitor for consent before you call it.', 'gptagent-ai-agent' ),
				'input_schema'     => array(
					'type'                 => 'object',
					'properties'           => array_merge(
						$contact,
						array(
							'date'    => array(
								'type'        => 'string',
								'pattern'     => '^[0-9]{4}-[0-9]{2}-[0-9]{2}$',
								'description' => 'Wanted date, YYYY-MM-DD.',
							),
							'time'    => array(
								'type'        => 'string',
								'pattern'     => '^[0-9]{2}:[0-9]{2}$',
								'description' => 'Wanted time, HH:MM (site time zone).',
							),
							'comment' => array(
								'type'        => 'string',
								'maxLength'   => 2000,
								'description' => 'Comment from the visitor.',
							),
						)
					),
					'required'             => array( 'name', 'date' ),
					'additionalProperties' => false,
				),
				'execute_callback' => 'gptagent_ai_agent_execute_book_appointment',
			)
		)
	);
}

/**
 * Context of the current call from gptagent (set by the REST route only).
 *
 * @param array|null $set New context, or null to read.
 * @param bool       $clear True: remove the context.
 * @return array|null Context: conversation_id. Null outside our REST route.
 */
function gptagent_ai_agent_run_context( $set = null, $clear = false ) {
	static $context = null;
	if ( $clear ) {
		$context = null;
	} elseif ( null !== $set ) {
		$context = $set;
	}
	return $context;
}

/**
 * Permission of our abilities: only a call from our signed REST route.
 * Other code (other plugins, the core abilities REST API) cannot run them.
 *
 * @return bool
 */
function gptagent_ai_agent_ability_permission() {
	return null !== gptagent_ai_agent_run_context();
}

/**
 * Extra input check of our abilities that JSON Schema here cannot express:
 * phone or email must be present.
 *
 * @param string $name  Ability name.
 * @param mixed  $input Input.
 * @return true|WP_Error
 */
function gptagent_ai_agent_ability_extra_check( $name, $input ) {
	if ( ! in_array( $name, array( 'gptagent/create-lead', 'gptagent/book-appointment' ), true ) ) {
		return true;
	}
	$phone = is_array( $input ) && isset( $input['phone'] ) && is_string( $input['phone'] ) ? trim( $input['phone'] ) : '';
	$email = is_array( $input ) && isset( $input['email'] ) && is_string( $input['email'] ) ? trim( $input['email'] ) : '';
	if ( '' === $phone && '' === $email ) {
		return new WP_Error( 'invalid_input', 'Phone or email is required.' );
	}
	return true;
}

/**
 * Saves one request as a post and emails the site administrator.
 *
 * @param string               $type    Post type.
 * @param string               $subject Email subject.
 * @param array<string,string> $fields  Label => value (empty values skipped).
 * @param array<string,string> $meta    Meta key => value.
 * @return array{id:int,status:string}|WP_Error
 */
function gptagent_ai_agent_save_request( $type, $subject, $fields, $meta ) {
	$lines = array();
	foreach ( $fields as $label => $value ) {
		if ( '' !== $value ) {
			$lines[] = $label . ': ' . $value;
		}
	}
	$text    = implode( "\n", $lines );
	$context = gptagent_ai_agent_run_context();
	$conv    = is_array( $context ) && isset( $context['conversation_id'] ) ? (string) $context['conversation_id'] : '';

	$post_id = wp_insert_post(
		array(
			'post_type'    => $type,
			'post_status'  => 'publish',
			'post_title'   => $subject,
			'post_content' => $text,
			'meta_input'   => array_merge( $meta, array( '_gptagent_conversation_id' => $conv ) ),
		),
		true
	);
	if ( is_wp_error( $post_id ) ) {
		return $post_id;
	}

	$link = admin_url( 'post.php?post=' . (int) $post_id . '&action=edit' );
	wp_mail(
		get_option( 'admin_email' ),
		'[' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . '] ' . $subject,
		$text . "\n\n" . __( 'Saved by the gptagent AI agent from a chat on the site. Open in WordPress:', 'gptagent-ai-agent' ) . ' ' . $link
	);

	return array(
		'id'     => (int) $post_id,
		'status' => 'saved',
	);
}

/**
 * String field of the input, trimmed ('' when missing).
 *
 * @param array  $input Input.
 * @param string $key   Field.
 * @return string
 */
function gptagent_ai_agent_input_text( $input, $key ) {
	return isset( $input[ $key ] ) && is_string( $input[ $key ] ) ? trim( sanitize_textarea_field( $input[ $key ] ) ) : '';
}

/**
 * Execute callback of gptagent/create-lead.
 *
 * @param array $input Validated input.
 * @return array|WP_Error
 */
function gptagent_ai_agent_execute_create_lead( $input ) {
	$input = is_array( $input ) ? $input : array();
	$check = gptagent_ai_agent_ability_extra_check( 'gptagent/create-lead', $input );
	if ( is_wp_error( $check ) ) {
		return $check;
	}
	$name  = gptagent_ai_agent_input_text( $input, 'name' );
	$phone = gptagent_ai_agent_input_text( $input, 'phone' );
	$email = sanitize_email( gptagent_ai_agent_input_text( $input, 'email' ) );
	return gptagent_ai_agent_save_request(
		'gptagent_lead',
		/* translators: %s: visitor name. */
		sprintf( __( 'Request from %s', 'gptagent-ai-agent' ), $name ),
		array(
			__( 'Name', 'gptagent-ai-agent' )    => $name,
			__( 'Phone', 'gptagent-ai-agent' )   => $phone,
			__( 'Email', 'gptagent-ai-agent' )   => $email,
			__( 'Message', 'gptagent-ai-agent' ) => gptagent_ai_agent_input_text( $input, 'message' ),
		),
		array(
			'_gptagent_name'  => $name,
			'_gptagent_phone' => $phone,
			'_gptagent_email' => $email,
		)
	);
}

/**
 * Execute callback of gptagent/book-appointment.
 *
 * @param array $input Validated input.
 * @return array|WP_Error
 */
function gptagent_ai_agent_execute_book_appointment( $input ) {
	$input = is_array( $input ) ? $input : array();
	$check = gptagent_ai_agent_ability_extra_check( 'gptagent/book-appointment', $input );
	if ( is_wp_error( $check ) ) {
		return $check;
	}
	$name  = gptagent_ai_agent_input_text( $input, 'name' );
	$phone = gptagent_ai_agent_input_text( $input, 'phone' );
	$email = sanitize_email( gptagent_ai_agent_input_text( $input, 'email' ) );
	$date  = gptagent_ai_agent_input_text( $input, 'date' );
	$time  = gptagent_ai_agent_input_text( $input, 'time' );
	return gptagent_ai_agent_save_request(
		'gptagent_booking',
		/* translators: 1: visitor name, 2: wanted date and time. */
		sprintf( __( 'Booking request from %1$s for %2$s', 'gptagent-ai-agent' ), $name, trim( $date . ' ' . $time ) ),
		array(
			__( 'Name', 'gptagent-ai-agent' )    => $name,
			__( 'Phone', 'gptagent-ai-agent' )   => $phone,
			__( 'Email', 'gptagent-ai-agent' )   => $email,
			__( 'Date', 'gptagent-ai-agent' )    => $date,
			__( 'Time', 'gptagent-ai-agent' )    => $time,
			__( 'Comment', 'gptagent-ai-agent' ) => gptagent_ai_agent_input_text( $input, 'comment' ),
		),
		array(
			'_gptagent_name'  => $name,
			'_gptagent_phone' => $phone,
			'_gptagent_email' => $email,
			'_gptagent_date'  => $date,
			'_gptagent_time'  => $time,
		)
	);
}

/* -------------------------------------------------------------------------
 * gptagent → plugin: POST /wp-json/gptagent/v1/run
 * ---------------------------------------------------------------------- */

/**
 * Registers the REST route.
 */
function gptagent_ai_agent_register_run_route() {
	register_rest_route(
		'gptagent/v1',
		'/run',
		array(
			'methods'             => 'POST',
			'callback'            => 'gptagent_ai_agent_handle_run',
			'permission_callback' => 'gptagent_ai_agent_run_permission',
		)
	);
}

/**
 * Error answer of the run route.
 *
 * @param string $code    Error code.
 * @param string $message Text for gptagent logs.
 * @param int    $status  HTTP status.
 * @return WP_REST_Response
 */
function gptagent_ai_agent_run_error( $code, $message, $status ) {
	return new WP_REST_Response(
		array(
			'ok'      => false,
			'code'    => $code,
			'message' => $message,
		),
		$status
	);
}

/**
 * Checks X-Gptagent-Signature against the raw body.
 *
 * @param string $header Header value.
 * @param string $body   Raw body.
 * @param string $secret Secret.
 * @return bool
 */
function gptagent_ai_agent_signature_valid( $header, $body, $secret ) {
	if ( '' === $secret || ! is_string( $header ) ) {
		return false;
	}
	if ( 1 !== preg_match( '/^t=(\d{1,12}),v1=([0-9a-f]{64})$/', trim( $header ), $m ) ) {
		return false;
	}
	$t = (int) $m[1];
	if ( abs( time() - $t ) > GPTAGENT_AI_AGENT_SIGNATURE_WINDOW ) {
		return false;
	}
	return hash_equals( hash_hmac( 'sha256', $t . '.' . $body, $secret ), $m[2] );
}

/**
 * permission_callback of the run route: the signature check.
 *
 * @param WP_REST_Request $request Request.
 * @return true|WP_Error
 */
function gptagent_ai_agent_run_permission( $request ) {
	if ( gptagent_ai_agent_signature_valid( $request->get_header( 'x_gptagent_signature' ), $request->get_body(), gptagent_ai_agent_get_identity_secret() ) ) {
		return true;
	}
	return new WP_Error( 'bad_signature', 'The signature is missing, wrong or too old.', array( 'status' => 401 ) );
}

/**
 * Gives a refused signature check the same answer shape as other errors of
 * the run route ({"ok": false, "code", "message"}).
 *
 * @param mixed           $response Response or WP_Error.
 * @param array           $handler  Route handler.
 * @param WP_REST_Request $request  Request.
 * @return mixed
 */
function gptagent_ai_agent_run_error_shape( $response, $handler, $request ) {
	if ( '/gptagent/v1/run' !== $request->get_route() || ! is_wp_error( $response ) ) {
		return $response;
	}
	$code = $response->get_error_code();
	if ( 'bad_signature' === $code ) {
		return gptagent_ai_agent_run_error( 'bad_signature', $response->get_error_message(), 401 );
	}
	return $response;
}

/**
 * Handles one call from gptagent (signature already checked).
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function gptagent_ai_agent_handle_run( $request ) {
	$data = json_decode( $request->get_body(), true );
	if ( ! is_array( $data ) ) {
		return gptagent_ai_agent_run_error( 'invalid_input', 'The body must be a JSON object.', 400 );
	}
	$request_id = isset( $data['request_id'] ) && is_string( $data['request_id'] ) ? $data['request_id'] : '';
	if ( 1 !== preg_match( '/^[\x21-\x7E]{1,128}$/', $request_id ) ) {
		return gptagent_ai_agent_run_error( 'invalid_input', 'request_id is required (1-128 printable characters).', 400 );
	}

	// 2. Replay: the same request_id within 10 minutes is refused.
	$replay_key = 'gptagent_ai_agent_rq_' . md5( $request_id );
	if ( false !== get_transient( $replay_key ) ) {
		return gptagent_ai_agent_run_error( 'replay', 'This request_id was already used.', 409 );
	}
	set_transient( $replay_key, 1, GPTAGENT_AI_AGENT_REPLAY_TTL );

	// 3. Turned on by the site owner.
	$name = isset( $data['ability'] ) && is_string( $data['ability'] ) ? $data['ability'] : '';
	if ( ! gptagent_ai_agent_ability_enabled( $name ) ) {
		return gptagent_ai_agent_run_error( 'disabled', 'The site owner has not turned this action on.', 403 );
	}
	$ability = wp_get_ability( $name );
	if ( ! $ability ) {
		return gptagent_ai_agent_run_error( 'unknown', 'No such action on this site.', 404 );
	}

	// 4. Input matches input_schema.
	$schema = $ability->get_input_schema();
	$input  = array_key_exists( 'input', $data ) ? $data['input'] : null;
	if ( empty( $schema ) ) {
		$input = null;
	} else {
		if ( null === $input && isset( $schema['type'] ) && 'object' === $schema['type'] ) {
			$input = array();
		}
		$valid = rest_validate_value_from_schema( $input, $schema, 'input' );
		if ( is_wp_error( $valid ) ) {
			return gptagent_ai_agent_run_error( 'invalid_input', $valid->get_error_message(), 400 );
		}
		$valid = gptagent_ai_agent_ability_extra_check( $name, $input );
		if ( is_wp_error( $valid ) ) {
			return gptagent_ai_agent_run_error( 'invalid_input', $valid->get_error_message(), 400 );
		}
		$input = rest_sanitize_value_from_schema( $input, $schema, 'input' );
	}

	$conversation = isset( $data['conversation_id'] ) && is_scalar( $data['conversation_id'] ) ? substr( (string) $data['conversation_id'], 0, 128 ) : '';
	gptagent_ai_agent_run_context( array( 'conversation_id' => $conversation ) );
	try {
		$result = $ability->execute( $input );
	} finally {
		gptagent_ai_agent_run_context( null, true );
	}

	if ( is_wp_error( $result ) ) {
		$code = $result->get_error_code();
		if ( 'ability_invalid_input' === $code || 'invalid_input' === $code ) {
			return gptagent_ai_agent_run_error( 'invalid_input', $result->get_error_message(), 400 );
		}
		if ( 'ability_invalid_permissions' === $code ) {
			return gptagent_ai_agent_run_error( 'forbidden', $result->get_error_message(), 403 );
		}
		return gptagent_ai_agent_run_error( 'failed', $result->get_error_message(), 500 );
	}
	return new WP_REST_Response(
		array(
			'ok'     => true,
			'result' => $result,
		),
		200
	);
}

/* -------------------------------------------------------------------------
 * plugin → gptagent: PUT <api>/widget/wordpress/{site_key}/abilities
 * ---------------------------------------------------------------------- */

/**
 * Turned-on actions as the platform gets them (registered ones only, at most
 * GPTAGENT_AI_AGENT_ABILITIES_MAX). An empty list when the layer is off.
 *
 * @param string[]|null $names Names to send; null = the saved list.
 * @return array<int,array{name:string,label:string,description:string,input_schema:mixed}>
 */
function gptagent_ai_agent_abilities_payload( $names = null ) {
	if ( ! gptagent_ai_agent_abilities_supported() || ! gptagent_ai_agent_get_settings()['allow_actions'] ) {
		return array();
	}
	$names = null === $names ? gptagent_ai_agent_get_enabled_abilities() : $names;
	$out   = array();
	foreach ( $names as $name ) {
		$ability = wp_get_ability( $name );
		if ( ! $ability ) {
			continue;
		}
		$schema = $ability->get_input_schema();
		$out[]  = array(
			'name'         => $ability->get_name(),
			'label'        => $ability->get_label(),
			'description'  => $ability->get_description(),
			'input_schema' => empty( $schema ) ? (object) array() : $schema,
		);
		if ( count( $out ) >= GPTAGENT_AI_AGENT_ABILITIES_MAX ) {
			break;
		}
	}
	return $out;
}

/**
 * Sends the list of turned-on actions to gptagent and remembers the result
 * for the status line on the settings page.
 *
 * @param string[]|null $names Names to send; null = the saved list.
 * @return array{ok:bool,error:string,count:int}|null Null when nothing was sent
 *         (no site key or no secret).
 */
function gptagent_ai_agent_abilities_push( $names = null ) {
	$site_key = gptagent_ai_agent_get_settings()['site_key'];
	$secret   = gptagent_ai_agent_get_identity_secret();
	if ( '' === $site_key || '' === $secret ) {
		return null;
	}
	$abilities = gptagent_ai_agent_abilities_payload( $names );
	$body      = wp_json_encode(
		array(
			'domain'    => gptagent_ai_agent_site_domain(),
			'abilities' => $abilities,
		)
	);
	$response  = wp_remote_request(
		gptagent_ai_agent_api_url() . '/widget/wordpress/' . rawurlencode( $site_key ) . '/abilities',
		array(
			'method'  => 'PUT',
			'timeout' => 15,
			'headers' => array(
				'Accept'               => 'application/json',
				'Content-Type'         => 'application/json',
				'X-Gptagent-Signature' => gptagent_ai_agent_sign( $secret, $body, time() ),
			),
			'body'    => $body,
		)
	);

	$result = array(
		'ok'    => false,
		'error' => '',
		'count' => count( $abilities ),
	);
	if ( is_wp_error( $response ) ) {
		$result['error'] = sprintf(
			/* translators: %s: error text from WordPress HTTP API. */
			__( 'Could not connect to gptagent: %s', 'gptagent-ai-agent' ),
			$response->get_error_message()
		);
	} else {
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 200 && $code < 300 ) {
			$result['ok'] = true;
		} else {
			$data            = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			$result['error'] = gptagent_ai_agent_instructions_error_text( $code, is_array( $data ) ? $data : array() );
		}
	}
	update_option(
		GPTAGENT_AI_AGENT_ABILITIES_SYNC_OPTION,
		array_merge( $result, array( 'time' => time() ) ),
		false
	);
	return $result;
}

/**
 * Daily WP-Cron job: sends the list again, so gptagent does not keep an old one.
 */
function gptagent_ai_agent_abilities_cron() {
	if ( ! gptagent_ai_agent_get_settings()['allow_actions'] ) {
		wp_clear_scheduled_hook( GPTAGENT_AI_AGENT_ABILITIES_CRON );
		return;
	}
	gptagent_ai_agent_abilities_push();
}

/**
 * Keeps the daily job scheduled only while the layer is on. With the layer
 * off the plugin sends nothing (as in 1.3.0).
 */
function gptagent_ai_agent_abilities_schedule() {
	$on        = gptagent_ai_agent_abilities_supported() && gptagent_ai_agent_get_settings()['allow_actions'];
	$scheduled = wp_next_scheduled( GPTAGENT_AI_AGENT_ABILITIES_CRON );
	if ( $on && ! $scheduled ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', GPTAGENT_AI_AGENT_ABILITIES_CRON );
	} elseif ( ! $on && $scheduled ) {
		wp_clear_scheduled_hook( GPTAGENT_AI_AGENT_ABILITIES_CRON );
	}
}

/**
 * Sanitizes the list of turned-on actions and sends it to gptagent.
 *
 * Runs when the settings form is saved. The main settings option is saved
 * before this one (register order), so the layer switch is already fresh.
 * An unchecked box is not in the form: a missing list means "all off".
 *
 * @param mixed $input Raw value: list of ability names.
 * @return string[]
 */
function gptagent_ai_agent_sanitize_abilities( $input ) {
	static $done = null;
	if ( null !== $done ) {
		// WordPress runs the callback twice when the option is added.
		return $done;
	}
	$previous = gptagent_ai_agent_get_enabled_abilities();
	if ( ! gptagent_ai_agent_abilities_supported() ) {
		return $previous;
	}
	$clean = array();
	if ( is_array( $input ) ) {
		foreach ( $input as $name ) {
			if ( is_string( $name ) && 1 === preg_match( '#^[a-z0-9-]+/[a-z0-9-]+$#', $name ) && wp_get_ability( $name ) ) {
				$clean[] = $name;
			}
		}
	}
	$clean = array_values( array_unique( $clean ) );
	if ( count( $clean ) > GPTAGENT_AI_AGENT_ABILITIES_MAX ) {
		gptagent_ai_agent_settings_error_once(
			'too_many_abilities',
			sprintf(
				/* translators: %d: maximum number of actions. */
				__( 'You can turn on at most %d actions. The list of actions is not saved.', 'gptagent-ai-agent' ),
				GPTAGENT_AI_AGENT_ABILITIES_MAX
			)
		);
		$clean = $previous;
	}
	$done = $clean;

	$settings = gptagent_ai_agent_get_settings();
	$sync     = get_option( GPTAGENT_AI_AGENT_ABILITIES_SYNC_OPTION, false );
	// Layer off and nothing was ever sent: send nothing, as in 1.3.0.
	if ( $settings['allow_actions'] || false !== $sync ) {
		$result = gptagent_ai_agent_abilities_push( $clean );
		if ( null === $result && $settings['allow_actions'] ) {
			gptagent_ai_agent_settings_error_once(
				'abilities_not_sent',
				__( 'Agent actions: save the site key and the visitor verification secret. Until then gptagent does not get the list of actions.', 'gptagent-ai-agent' )
			);
		} elseif ( is_array( $result ) && ! $result['ok'] ) {
			gptagent_ai_agent_settings_error_once(
				'abilities_sync_failed',
				/* translators: %s: error text. */
				sprintf( __( 'Agent actions: the list is saved here, but gptagent did not get it. %s', 'gptagent-ai-agent' ), $result['error'] )
			);
		}
	}
	return $clean;
}

/* -------------------------------------------------------------------------
 * Settings page: "Agent actions on the site".
 * ---------------------------------------------------------------------- */

/**
 * Section intro and the list of all registered abilities with a checkbox each.
 */
function gptagent_ai_agent_render_abilities_section() {
	if ( ! gptagent_ai_agent_abilities_supported() ) {
		echo '<p><strong>' . esc_html(
			sprintf(
				/* translators: %s: installed WordPress version. */
				__( 'Needs WordPress 6.9 or later. This site has WordPress %s. Other features of the plugin work as usual.', 'gptagent-ai-agent' ),
				get_bloginfo( 'version' )
			)
		) . '</strong></p>';
		return;
	}
	echo '<p>' . esc_html__( 'The agent can do things on your site during a chat, for example save a request from a visitor. Turn on each action separately. All actions are off by default. The agent asks the visitor for consent before it runs an action.', 'gptagent-ai-agent' ) . '</p>';

	$settings = gptagent_ai_agent_get_settings();
	if ( ! $settings['allow_actions'] ) {
		echo '<p class="description">' . esc_html__( 'Turned off. To let the agent run actions, turn on "Let the agent run actions on the site" above, choose the actions below and save the settings.', 'gptagent-ai-agent' ) . '</p>';
	}
	if ( '' === $settings['site_key'] || '' === gptagent_ai_agent_get_identity_secret() ) {
		echo '<p class="description"><strong>' . esc_html__( 'Needs the site key and the visitor verification secret: gptagent uses the secret to sign the calls to your site.', 'gptagent-ai-agent' ) . '</strong></p>';
	}

	$sync = get_option( GPTAGENT_AI_AGENT_ABILITIES_SYNC_OPTION, false );
	if ( is_array( $sync ) && isset( $sync['time'], $sync['ok'] ) ) {
		$when = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $sync['time'] );
		if ( $sync['ok'] ) {
			$line = sprintf(
				/* translators: 1: date and time, 2: number of actions. */
				__( 'Last sent to gptagent: %1$s, actions turned on: %2$d.', 'gptagent-ai-agent' ),
				$when,
				isset( $sync['count'] ) ? (int) $sync['count'] : 0
			);
			echo '<p class="description">' . esc_html( $line ) . '</p>';
		} else {
			$line = sprintf(
				/* translators: 1: date and time, 2: error text. */
				__( 'Last attempt to send the list to gptagent (%1$s) failed: %2$s', 'gptagent-ai-agent' ),
				$when,
				isset( $sync['error'] ) ? (string) $sync['error'] : ''
			);
			echo '<p class="description" style="color:#d63638">' . esc_html( $line ) . '</p>';
		}
	}
}

/**
 * Checkbox list of all registered abilities.
 */
function gptagent_ai_agent_render_abilities_field() {
	$abilities = wp_get_abilities();
	if ( empty( $abilities ) ) {
		echo '<p>' . esc_html__( 'No actions are registered on this site.', 'gptagent-ai-agent' ) . '</p>';
		return;
	}
	$enabled = gptagent_ai_agent_get_enabled_abilities();
	usort(
		$abilities,
		function ( $a, $b ) {
			$ours_a = 'gptagent' === $a->get_category() ? 0 : 1;
			$ours_b = 'gptagent' === $b->get_category() ? 0 : 1;
			return $ours_a === $ours_b ? strcmp( $a->get_name(), $b->get_name() ) : $ours_a - $ours_b;
		}
	);
	echo '<fieldset>';
	// An empty value keeps the option in the form when all boxes are unchecked.
	printf( '<input type="hidden" name="%s[]" value="" />', esc_attr( GPTAGENT_AI_AGENT_ABILITIES_OPTION ) );
	foreach ( $abilities as $i => $ability ) {
		$name     = $ability->get_name();
		$category = $ability->get_category();
		$cat_obj  = function_exists( 'wp_get_ability_category' ) ? wp_get_ability_category( $category ) : null;
		$source   = $cat_obj ? $cat_obj->get_label() : $category;
		$meta     = $ability->get_meta();
		$id       = 'gptagent_ai_agent_ability_' . $i;
		printf(
			'<p><label for="%1$s"><input type="checkbox" id="%1$s" name="%2$s[]" value="%3$s"%4$s /> <strong>%5$s</strong></label> <code>%3$s</code></p>',
			esc_attr( $id ),
			esc_attr( GPTAGENT_AI_AGENT_ABILITIES_OPTION ),
			esc_attr( $name ),
			checked( in_array( $name, $enabled, true ), true, false ),
			esc_html( $ability->get_label() )
		);
		echo '<p class="description" style="margin:0 0 4px 24px">' . esc_html( $ability->get_description() ) . '</p>';
		printf(
			'<p class="description" style="margin:0 0 4px 24px">%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: ability category, 2: name prefix of the plugin that added the action ("core" = WordPress). */
					__( 'Source: %1$s (%2$s)', 'gptagent-ai-agent' ),
					$source,
					strtok( $name, '/' )
				)
			)
		);
		if ( isset( $meta['annotations']['destructive'] ) && true === $meta['annotations']['destructive'] ) {
			echo '<p class="description" style="margin:0 0 4px 24px;color:#d63638"><strong>' . esc_html__( 'Warning: this action can change or delete data on your site. Turn it on only if you trust the agent to do it without you.', 'gptagent-ai-agent' ) . '</strong></p>';
		}
		echo '<div style="height:8px"></div>';
	}
	echo '</fieldset>';
}

/**
 * Registers the settings section, the field and the option. Called from
 * gptagent_ai_agent_register_settings() after the other options, so the
 * layer switch and the secret are saved before this list is sent.
 */
function gptagent_ai_agent_register_abilities_settings() {
	if ( false === get_option( GPTAGENT_AI_AGENT_ABILITIES_OPTION ) ) {
		add_option( GPTAGENT_AI_AGENT_ABILITIES_OPTION, array(), '', false );
	}
	register_setting(
		'gptagent_ai_agent',
		GPTAGENT_AI_AGENT_ABILITIES_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'gptagent_ai_agent_sanitize_abilities',
			'show_in_rest'      => false,
		)
	);
	add_settings_section(
		'gptagent_ai_agent_abilities',
		__( 'Agent actions on the site', 'gptagent-ai-agent' ),
		'gptagent_ai_agent_render_abilities_section',
		'gptagent-ai-agent'
	);
	if ( gptagent_ai_agent_abilities_supported() ) {
		add_settings_field(
			'gptagent_ai_agent_abilities_list',
			__( 'Actions', 'gptagent-ai-agent' ),
			'gptagent_ai_agent_render_abilities_field',
			'gptagent-ai-agent',
			'gptagent_ai_agent_abilities'
		);
	}
}
