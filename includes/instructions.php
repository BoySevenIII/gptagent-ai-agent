<?php
/**
 * "Instructions for this site": a text the site owner writes in WordPress.
 * gptagent adds it to the agent as a separate block. A change never edits the
 * live agent directly: gptagent checks it and publishes it as a Challenger
 * (A/B test), so the status line shows where the change is now.
 *
 * Channel: the plugin calls the gptagent chat server with a signed request.
 *   POST <api>/widget/wordpress/{site_key}/instructions  {"text": "...", "domain": "..."}
 *   GET  <api>/widget/wordpress/{site_key}/instructions  (status)
 *   X-Gptagent-Signature: t=<unix>,v1=<hex HMAC-SHA256(secret, t + "." + raw_body)>
 * The secret is the visitor verification secret the plugin already stores.
 * The body for GET is empty. gptagent accepts a time difference up to 5 min.
 *
 * Saving goes through admin-post.php (nonce + manage_options), not through
 * options.php: the text lives in gptagent, not in a WordPress option. The
 * plugin keeps only a local copy of the last text it sent, so the field is not
 * empty (and a save does not remove the block) when gptagent is unreachable.
 *
 * @package GptagentAiAgent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'GPTAGENT_AI_AGENT_INSTRUCTIONS_MAX', 4000 );
define( 'GPTAGENT_AI_AGENT_INSTRUCTIONS_OPTION', 'gptagent_ai_agent_instructions_text' );
define( 'GPTAGENT_AI_AGENT_INSTRUCTIONS_ACTION', 'gptagent_ai_agent_save_instructions' );

/**
 * Base URL of the gptagent chat server (no trailing slash).
 *
 * The filter lets a test site point the plugin to a test server.
 *
 * @return string
 */
function gptagent_ai_agent_api_url() {
	$url = apply_filters( 'gptagent_ai_agent_api_url', GPTAGENT_AI_AGENT_API_URL );
	return untrailingslashit( is_string( $url ) ? $url : GPTAGENT_AI_AGENT_API_URL );
}

/**
 * Header value X-Gptagent-Signature for a request body.
 *
 * @param string $secret Visitor verification secret.
 * @param string $body   Raw request body ('' for GET).
 * @param int    $t      Unix time.
 * @return string
 */
function gptagent_ai_agent_sign( $secret, $body, $t ) {
	return 't=' . $t . ',v1=' . hash_hmac( 'sha256', $t . '.' . $body, $secret );
}

/**
 * Domain of this site, sent with the text (gptagent shows it as the source).
 *
 * @return string
 */
function gptagent_ai_agent_site_domain() {
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	return is_string( $host ) ? $host : '';
}

/**
 * Number of characters (not bytes) in a text.
 *
 * @param string $text Text.
 * @return int
 */
function gptagent_ai_agent_text_length( $text ) {
	if ( function_exists( 'mb_strlen' ) ) {
		return mb_strlen( $text, 'UTF-8' );
	}
	return (int) preg_match_all( '/./us', $text );
}

/**
 * Sends one signed request to gptagent.
 *
 * @param string      $method 'GET' or 'POST'.
 * @param string|null $body   Raw JSON body for POST, null for GET.
 * @return array{ok:bool,code:int,data:array,error:string}
 *         ok    — HTTP 2xx and a JSON object in the answer;
 *         error — text for the site owner when ok is false.
 */
function gptagent_ai_agent_instructions_request( $method, $body = null ) {
	$result = array(
		'ok'    => false,
		'code'  => 0,
		'data'  => array(),
		'error' => '',
	);

	$site_key = gptagent_ai_agent_get_settings()['site_key'];
	$secret   = gptagent_ai_agent_get_identity_secret();
	if ( '' === $site_key ) {
		$result['error'] = __( 'Save the site key first.', 'gptagent-ai-agent' );
		return $result;
	}
	if ( '' === $secret ) {
		$result['error'] = __( 'Save the visitor verification secret first: gptagent uses it to check that the instructions come from your site.', 'gptagent-ai-agent' );
		return $result;
	}

	$raw  = null === $body ? '' : $body;
	$url  = gptagent_ai_agent_api_url() . '/widget/wordpress/' . rawurlencode( $site_key ) . '/instructions';
	$args = array(
		'method'  => $method,
		'timeout' => 15,
		'headers' => array(
			'Accept'               => 'application/json',
			'X-Gptagent-Signature' => gptagent_ai_agent_sign( $secret, $raw, time() ),
		),
	);
	if ( null !== $body ) {
		$args['headers']['Content-Type'] = 'application/json';
		$args['body']                    = $body;
	}

	$response = wp_remote_request( $url, $args );
	if ( is_wp_error( $response ) ) {
		$result['error'] = sprintf(
			/* translators: %s: error text from WordPress HTTP API. */
			__( 'Could not connect to gptagent: %s', 'gptagent-ai-agent' ),
			$response->get_error_message()
		);
		return $result;
	}

	$code           = (int) wp_remote_retrieve_response_code( $response );
	$data           = json_decode( (string) wp_remote_retrieve_body( $response ), true );
	$result['code'] = $code;
	$result['data'] = is_array( $data ) ? $data : array();

	if ( $code >= 200 && $code < 300 && is_array( $data ) ) {
		$result['ok'] = true;
		return $result;
	}
	$result['error'] = gptagent_ai_agent_instructions_error_text( $code, $result['data'] );
	return $result;
}

/**
 * Error text for a failed answer. The gptagent text ("detail") goes after a
 * short explanation in the site language.
 *
 * @param int   $code HTTP status.
 * @param array $data Decoded answer.
 * @return string
 */
function gptagent_ai_agent_instructions_error_text( $code, $data ) {
	$detail = '';
	if ( isset( $data['detail'] ) && is_string( $data['detail'] ) ) {
		$detail = $data['detail'];
	} elseif ( isset( $data['detail'][0]['msg'] ) && is_string( $data['detail'][0]['msg'] ) ) {
		$detail = $data['detail'][0]['msg'];
	}

	switch ( $code ) {
		case 401:
			$text = __( 'gptagent did not accept the signature. Check that the visitor verification secret is the current one and that the server time of the site is correct.', 'gptagent-ai-agent' );
			break;
		case 404:
			$text = __( 'gptagent does not know this site key. Copy it again from the gptagent console.', 'gptagent-ai-agent' );
			break;
		case 409:
			$text = __( 'gptagent cannot take the instructions yet.', 'gptagent-ai-agent' );
			break;
		case 413:
			$text = sprintf(
				/* translators: %d: maximum number of characters. */
				__( 'The instructions are too long: the limit is %d characters.', 'gptagent-ai-agent' ),
				GPTAGENT_AI_AGENT_INSTRUCTIONS_MAX
			);
			break;
		default:
			$text = sprintf(
				/* translators: %d: HTTP status code. */
				__( 'gptagent returned an error (code %d). Try again later.', 'gptagent-ai-agent' ),
				$code
			);
	}
	if ( '' !== $detail ) {
		/* translators: 1: explanation, 2: error text from gptagent. */
		$text = sprintf( __( '%1$s Details from gptagent: %2$s', 'gptagent-ai-agent' ), $text, $detail );
	}
	return $text;
}

/**
 * Status line text for a status answer, or '' when nothing was saved yet.
 *
 * @param array $data Status answer: state, reason, version.
 * @return string
 */
function gptagent_ai_agent_instructions_status_text( $data ) {
	$state   = isset( $data['state'] ) && is_string( $data['state'] ) ? $data['state'] : '';
	$reason  = isset( $data['reason'] ) && is_string( $data['reason'] ) ? $data['reason'] : '';
	$version = isset( $data['version'] ) && is_string( $data['version'] ) ? $data['version'] : '';

	// gptagent sends these reasons in Russian; show them in the site language.
	// Keep in sync with REASON_* in admin-adapter/wp_instructions.py.
	$reasons = array(
		'ждёт паузы в правках'        => __( 'waits for a pause in edits', 'gptagent-ai-agent' ),
		'ждёт окончания текущего A/B' => __( 'waits for the current A/B test to end', 'gptagent-ai-agent' ),
		'ждёт свободной проверки'     => __( 'waits for a free check slot', 'gptagent-ai-agent' ),
		'проверка не запустилась из-за сбоя платформы; сохраните инструкции ещё раз позже' => __( 'the check did not start because of a platform fault; save the instructions again later', 'gptagent-ai-agent' ),
	);
	if ( isset( $reasons[ $reason ] ) ) {
		$reason = $reasons[ $reason ];
	} elseif ( 'у агента нет основной версии (main)' === $reason ) {
		$reason = __( 'the agent has no Primary version yet', 'gptagent-ai-agent' );
	} elseif ( preg_match( '/^тесты не пройдены: (\d+)% при пороге (\d+)%$/u', $reason, $m ) ) {
		/* translators: 1: share of passed tests, 2: required share. */
		$reason = sprintf( __( 'tests passed: %1$s%% of the required %2$s%%', 'gptagent-ai-agent' ), $m[1], $m[2] );
	}

	switch ( $state ) {
		case 'queued':
			if ( '' === $reason ) {
				return __( 'In the queue', 'gptagent-ai-agent' );
			}
			/* translators: %s: why the change waits. */
			return sprintf( __( 'In the queue: %s', 'gptagent-ai-agent' ), $reason );
		case 'checking':
			return __( 'Being checked', 'gptagent-ai-agent' );
		case 'published':
			if ( 'Основная' === $version ) {
				return __( 'Published: Primary', 'gptagent-ai-agent' );
			}
			if ( 'Претендент' === $version ) {
				return __( 'Published: Challenger', 'gptagent-ai-agent' );
			}
			return __( 'Published', 'gptagent-ai-agent' );
		case 'failed':
			if ( '' === $reason ) {
				return __( 'Did not pass the check', 'gptagent-ai-agent' );
			}
			/* translators: %s: reason from gptagent. */
			return sprintf( __( 'Did not pass the check: %s', 'gptagent-ai-agent' ), $reason );
	}
	return '';
}

/**
 * Locally saved copy of the last text sent to gptagent.
 *
 * @return string
 */
function gptagent_ai_agent_get_local_instructions() {
	$text = get_option( GPTAGENT_AI_AGENT_INSTRUCTIONS_OPTION, '' );
	return is_string( $text ) ? $text : '';
}

/**
 * Handles the "Save instructions" form (admin-post.php).
 */
function gptagent_ai_agent_handle_save_instructions() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to change these settings.', 'gptagent-ai-agent' ), 403 );
	}
	check_admin_referer( GPTAGENT_AI_AGENT_INSTRUCTIONS_ACTION );

	$text = isset( $_POST['gptagent_ai_agent_instructions'] ) && is_string( $_POST['gptagent_ai_agent_instructions'] )
		? sanitize_textarea_field( wp_unslash( $_POST['gptagent_ai_agent_instructions'] ) )
		: '';
	$text = trim( $text );

	if ( ! gptagent_ai_agent_get_settings()['share_instructions'] ) {
		$notice = array(
			'type'  => 'error',
			'text'  => __( 'The switch "Send instructions for this site" is off. Nothing is sent.', 'gptagent-ai-agent' ),
			'draft' => $text,
		);
	} elseif ( gptagent_ai_agent_text_length( $text ) > GPTAGENT_AI_AGENT_INSTRUCTIONS_MAX ) {
		$notice = array(
			'type' => 'error',
			'text' => sprintf(
				/* translators: %d: maximum number of characters. */
				__( 'The instructions are too long: the limit is %d characters. Nothing is sent.', 'gptagent-ai-agent' ),
				GPTAGENT_AI_AGENT_INSTRUCTIONS_MAX
			),
		);
		// Keep what the owner typed, so the text is not lost.
		$notice['draft'] = $text;
	} else {
		$body   = wp_json_encode(
			array(
				'text'   => $text,
				'domain' => gptagent_ai_agent_site_domain(),
			)
		);
		$result = gptagent_ai_agent_instructions_request( 'POST', $body );
		if ( $result['ok'] ) {
			update_option( GPTAGENT_AI_AGENT_INSTRUCTIONS_OPTION, $text, false );
			$notice = array(
				'type' => 'success',
				'text' => '' === $text
					? __( 'Instructions removed. gptagent removes them from the agent after the check.', 'gptagent-ai-agent' )
					: __( 'Instructions sent. gptagent checks them and then publishes them as a Challenger.', 'gptagent-ai-agent' ),
			);
		} else {
			$notice = array(
				'type'  => 'error',
				'text'  => $result['error'],
				'draft' => $text,
			);
		}
	}

	set_transient( 'gptagent_ai_agent_instr_notice_' . get_current_user_id(), $notice, 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( admin_url( 'options-general.php?page=gptagent-ai-agent#gptagent-ai-agent-instructions' ) );
	exit;
}

/**
 * Enqueues the character counter on the plugin settings page only.
 *
 * @param string $hook_suffix Current admin page.
 */
function gptagent_ai_agent_admin_scripts( $hook_suffix ) {
	if ( 'settings_page_gptagent-ai-agent' !== $hook_suffix ) {
		return;
	}
	wp_register_script( 'gptagent-ai-agent-admin', false, array(), GPTAGENT_AI_AGENT_VERSION, true );
	wp_enqueue_script( 'gptagent-ai-agent-admin' );
	wp_add_inline_script(
		'gptagent-ai-agent-admin',
		'(function(){var f=document.getElementById("gptagent_ai_agent_instructions"),c=document.getElementById("gptagent-ai-agent-instructions-count");if(!f||!c){return;}var max=' . (int) GPTAGENT_AI_AGENT_INSTRUCTIONS_MAX . ';function u(){var n=Array.from(f.value).length;c.textContent=n+" / "+max;c.style.color=n>max?"#d63638":"";}f.addEventListener("input",u);u();})();'
	);
}

/**
 * The "Instructions for this site" block: its own form below the settings form.
 */
function gptagent_ai_agent_render_instructions_block() {
	$settings   = gptagent_ai_agent_get_settings();
	$has_key    = '' !== $settings['site_key'];
	$has_secret = '' !== gptagent_ai_agent_get_identity_secret();

	if ( ! $settings['share_instructions'] ) {
		?>
		<h2 id="gptagent-ai-agent-instructions"><?php esc_html_e( 'Instructions for this site', 'gptagent-ai-agent' ); ?></h2>
		<p><?php esc_html_e( 'Turned off. To write instructions for the agent, turn on "Send instructions for this site" above and save the settings.', 'gptagent-ai-agent' ); ?></p>
		<?php
		$text = gptagent_ai_agent_get_local_instructions();
		if ( '' !== $text ) {
			echo '<p class="description">' . esc_html__( 'Instructions sent earlier stay with the agent. To remove them, turn the switch on, save an empty field, then turn the switch off.', 'gptagent-ai-agent' ) . '</p>';
		}
		return;
	}

	$notice_key = 'gptagent_ai_agent_instr_notice_' . get_current_user_id();
	$notice     = get_transient( $notice_key );
	if ( false !== $notice ) {
		delete_transient( $notice_key );
	}

	$text   = gptagent_ai_agent_get_local_instructions();
	$status = null;
	$error  = '';
	if ( $has_key && $has_secret ) {
		$status = gptagent_ai_agent_instructions_request( 'GET' );
		if ( $status['ok'] ) {
			if ( isset( $status['data']['text'] ) && is_string( $status['data']['text'] ) ) {
				$text = $status['data']['text'];
			}
		} else {
			$error = $status['error'];
		}
	}
	if ( is_array( $notice ) && isset( $notice['draft'] ) && is_string( $notice['draft'] ) ) {
		$text = $notice['draft'];
	}

	$length = gptagent_ai_agent_text_length( $text );
	?>
	<h2 id="gptagent-ai-agent-instructions"><?php esc_html_e( 'Instructions for this site', 'gptagent-ai-agent' ); ?></h2>
	<p><?php esc_html_e( 'Tell the agent what is special about this site: offers, rules, what to ask visitors. gptagent adds the text to the agent as a separate block. A change does not go live at once: gptagent checks it and starts it as a Challenger in an A/B test.', 'gptagent-ai-agent' ); ?></p>
	<?php
	if ( is_array( $notice ) && isset( $notice['text'], $notice['type'] ) ) {
		printf(
			'<div class="notice notice-%1$s inline"><p>%2$s</p></div>',
			'success' === $notice['type'] ? 'success' : 'error',
			esc_html( $notice['text'] )
		);
	}
	if ( ! $has_key || ! $has_secret ) {
		echo '<p class="description"><strong>';
		if ( ! $has_key ) {
			esc_html_e( 'Save the site key first.', 'gptagent-ai-agent' );
		} else {
			esc_html_e( 'Save the visitor verification secret first: gptagent uses it to check that the instructions come from your site.', 'gptagent-ai-agent' );
		}
		echo '</strong></p>';
	}
	?>
	<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
		<input type="hidden" name="action" value="<?php echo esc_attr( GPTAGENT_AI_AGENT_INSTRUCTIONS_ACTION ); ?>" />
		<?php wp_nonce_field( GPTAGENT_AI_AGENT_INSTRUCTIONS_ACTION ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="gptagent_ai_agent_instructions"><?php esc_html_e( 'Instructions', 'gptagent-ai-agent' ); ?></label></th>
				<td>
					<textarea id="gptagent_ai_agent_instructions" name="gptagent_ai_agent_instructions" rows="10" class="large-text" maxlength="<?php echo esc_attr( (string) GPTAGENT_AI_AGENT_INSTRUCTIONS_MAX ); ?>" aria-describedby="gptagent-ai-agent-instructions-count gptagent-ai-agent-instructions-help"<?php disabled( ! $has_key || ! $has_secret ); ?>><?php echo esc_textarea( $text ); ?></textarea>
					<p class="description" id="gptagent-ai-agent-instructions-count" aria-live="polite"><?php echo esc_html( $length . ' / ' . GPTAGENT_AI_AGENT_INSTRUCTIONS_MAX ); ?></p>
					<p class="description" id="gptagent-ai-agent-instructions-help"><?php esc_html_e( 'Save an empty field to remove the instructions from the agent.', 'gptagent-ai-agent' ); ?></p>
				</td>
			</tr>
			<?php if ( $has_key && $has_secret ) : ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Status', 'gptagent-ai-agent' ); ?></th>
				<td>
					<?php
					if ( '' !== $error ) {
						echo '<p class="gptagent-ai-agent-status" style="color:#d63638">' . esc_html( $error ) . '</p>';
					} else {
						$line = gptagent_ai_agent_instructions_status_text( $status['data'] );
						echo '<p class="gptagent-ai-agent-status"><strong>' . esc_html( '' !== $line ? $line : __( 'No instructions saved yet', 'gptagent-ai-agent' ) ) . '</strong></p>';
					}
					// A fresh query value: a link to the same URL with only a
					// #fragment scrolls the page and does not load it again.
					printf(
						'<p><a href="%1$s">%2$s</a></p>',
						esc_url( admin_url( 'options-general.php?page=gptagent-ai-agent&gptagent-refresh=' . time() . '#gptagent-ai-agent-instructions' ) ),
						esc_html__( 'Refresh status', 'gptagent-ai-agent' )
					);
					?>
				</td>
			</tr>
			<?php endif; ?>
		</table>
		<?php submit_button( __( 'Save instructions', 'gptagent-ai-agent' ), 'primary', 'submit', true, ( $has_key && $has_secret ) ? null : array( 'disabled' => 'disabled' ) ); ?>
	</form>
	<?php
}
