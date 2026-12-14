<?php
/**
 * Settings page: Settings → gptagent.
 *
 * A local PHP form on the WordPress Settings API (no iframe). Saving goes
 * through options.php, which checks the nonce from settings_fields() and the
 * manage_options capability.
 *
 * @package GptagentAiAgent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Default option values.
 *
 * The layer flags ("What the agent knows about the site") are off by
 * default. A site saved before 1.3.0 has no flag keys: see
 * gptagent_ai_agent_get_settings() for how it keeps its behaviour.
 *
 * @return array{site_key:string,position:string,lang:string,verify_visitors:bool,share_page:bool,share_instructions:bool,allow_actions:bool}
 */
function gptagent_ai_agent_defaults() {
	return array(
		'site_key'           => '',
		'position'           => '',
		'lang'               => '',
		'verify_visitors'    => false,
		'share_page'         => false,
		'share_instructions' => false,
		'allow_actions'      => false,
	);
}

/**
 * Layer flags: option key => label on the settings page.
 *
 * @return array<string,string>
 */
function gptagent_ai_agent_layers() {
	return array(
		'verify_visitors'    => __( 'Tell the agent which logged-in user writes (visitor verification)', 'gptagent-ai-agent' ),
		'share_page'         => __( 'Tell the agent which page the visitor is on', 'gptagent-ai-agent' ),
		'share_instructions' => __( 'Send instructions for this site', 'gptagent-ai-agent' ),
		'allow_actions'      => __( 'Let the agent run actions on the site', 'gptagent-ai-agent' ),
	);
}

/**
 * Saved settings merged over defaults.
 *
 * A flag key missing from the saved option (a site set up before 1.3.0, or
 * never saved) keeps the old behaviour: visitor verification is on when the
 * secret is set, instructions are on when the site already sent some. Page
 * context is new, so it stays off.
 *
 * @return array{site_key:string,position:string,lang:string,verify_visitors:bool,share_page:bool,share_instructions:bool,allow_actions:bool}
 */
function gptagent_ai_agent_get_settings() {
	$saved = get_option( GPTAGENT_AI_AGENT_OPTION, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	$settings = array_merge( gptagent_ai_agent_defaults(), array_intersect_key( $saved, gptagent_ai_agent_defaults() ) );
	if ( ! array_key_exists( 'verify_visitors', $saved ) ) {
		$settings['verify_visitors'] = '' !== gptagent_ai_agent_get_identity_secret();
	}
	if ( ! array_key_exists( 'share_instructions', $saved ) ) {
		$settings['share_instructions'] = '' !== gptagent_ai_agent_get_local_instructions();
	}
	foreach ( array( 'verify_visitors', 'share_page', 'share_instructions', 'allow_actions' ) as $flag ) {
		$settings[ $flag ] = (bool) $settings[ $flag ];
	}
	return $settings;
}

/**
 * Allowed widget positions. Empty value = position set in the gptagent console.
 *
 * @return array<string,string>
 */
function gptagent_ai_agent_positions() {
	return array(
		''             => __( 'As set in the gptagent console', 'gptagent-ai-agent' ),
		'bottom-right' => __( 'Bottom right', 'gptagent-ai-agent' ),
		'bottom-left'  => __( 'Bottom left', 'gptagent-ai-agent' ),
	);
}

/**
 * Widget interface languages (web-widget/README.md, data-lang).
 * Empty value = the widget follows the language of the site page.
 *
 * @return array<string,string>
 */
function gptagent_ai_agent_languages() {
	return array(
		''   => __( 'Same as the site page', 'gptagent-ai-agent' ),
		'en' => 'English',
		'ru' => 'Русский',
		'uk' => 'Українська',
		'es' => 'Español',
		'de' => 'Deutsch',
		'pl' => 'Polski',
		'pt' => 'Português (Brasil)',
		'tr' => 'Türkçe',
	);
}

/**
 * Adds Settings → gptagent.
 */
function gptagent_ai_agent_add_settings_page() {
	add_options_page(
		__( 'gptagent AI Agent', 'gptagent-ai-agent' ),
		__( 'gptagent', 'gptagent-ai-agent' ),
		'manage_options',
		'gptagent-ai-agent',
		'gptagent_ai_agent_render_settings_page'
	);
}

/**
 * Registers the option, the section and the fields.
 */
function gptagent_ai_agent_register_settings() {
	register_setting(
		'gptagent_ai_agent',
		GPTAGENT_AI_AGENT_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'gptagent_ai_agent_sanitize_settings',
			'default'           => gptagent_ai_agent_defaults(),
			'show_in_rest'      => false,
		)
	);

	add_settings_section(
		'gptagent_ai_agent_main',
		__( 'Chat widget', 'gptagent-ai-agent' ),
		'gptagent_ai_agent_render_section',
		'gptagent-ai-agent'
	);

	add_settings_field(
		'gptagent_ai_agent_site_key',
		__( 'Site key', 'gptagent-ai-agent' ),
		'gptagent_ai_agent_render_site_key_field',
		'gptagent-ai-agent',
		'gptagent_ai_agent_main',
		array( 'label_for' => 'gptagent_ai_agent_site_key' )
	);

	add_settings_field(
		'gptagent_ai_agent_position',
		__( 'Position', 'gptagent-ai-agent' ),
		'gptagent_ai_agent_render_position_field',
		'gptagent-ai-agent',
		'gptagent_ai_agent_main',
		array( 'label_for' => 'gptagent_ai_agent_position' )
	);

	add_settings_field(
		'gptagent_ai_agent_lang',
		__( 'Language', 'gptagent-ai-agent' ),
		'gptagent_ai_agent_render_lang_field',
		'gptagent-ai-agent',
		'gptagent_ai_agent_main',
		array( 'label_for' => 'gptagent_ai_agent_lang' )
	);

	add_settings_section(
		'gptagent_ai_agent_layers',
		__( 'What the agent knows about the site', 'gptagent-ai-agent' ),
		'gptagent_ai_agent_render_layers_section',
		'gptagent-ai-agent'
	);

	add_settings_field(
		'gptagent_ai_agent_layer_flags',
		__( 'Send to the agent', 'gptagent-ai-agent' ),
		'gptagent_ai_agent_render_layers_field',
		'gptagent-ai-agent',
		'gptagent_ai_agent_layers'
	);

	// Visitor verification secret: a separate option, so it is never loaded on
	// every request (autoload off) and never travels with the public settings.
	// options.php creates a missing option with autoload on, so create it here
	// first with autoload off.
	if ( false === get_option( GPTAGENT_AI_AGENT_IDENTITY_OPTION ) ) {
		add_option( GPTAGENT_AI_AGENT_IDENTITY_OPTION, '', '', false );
	}
	register_setting(
		'gptagent_ai_agent',
		GPTAGENT_AI_AGENT_IDENTITY_OPTION,
		array(
			'type'              => 'string',
			'sanitize_callback' => 'gptagent_ai_agent_sanitize_identity_secret',
			// No 'default' on purpose: with default '' update_option() takes
			// the stored '' for "option missing" and re-adds it through
			// add_option() with autoload unset, which turns autoload back on.
			'show_in_rest'      => false,
		)
	);

	add_settings_section(
		'gptagent_ai_agent_identity',
		__( 'Visitor verification', 'gptagent-ai-agent' ),
		'gptagent_ai_agent_render_identity_section',
		'gptagent-ai-agent'
	);

	add_settings_field(
		'gptagent_ai_agent_identity_secret',
		__( 'Visitor verification secret', 'gptagent-ai-agent' ),
		'gptagent_ai_agent_render_identity_secret_field',
		'gptagent-ai-agent',
		'gptagent_ai_agent_identity',
		array( 'label_for' => 'gptagent_ai_agent_identity_secret' )
	);

	// Last: the layer switch and the secret above are saved before the list
	// of actions is sanitized and sent to gptagent.
	gptagent_ai_agent_register_abilities_settings();
}

/**
 * Saved visitor verification secret ('' when not set).
 *
 * @return string
 */
function gptagent_ai_agent_get_identity_secret() {
	$secret = get_option( GPTAGENT_AI_AGENT_IDENTITY_OPTION, '' );
	return is_string( $secret ) ? $secret : '';
}

/**
 * Sanitizes the submitted visitor verification secret.
 *
 * The form sends an array: [value] (the new secret, empty = keep the saved
 * one) and [clear] (checkbox: remove the saved secret). A plain string comes
 * from add_option()/update_option() calls in code and is stored as is after
 * the same format check. An invalid value keeps the saved secret.
 *
 * @param mixed $input Raw submitted value.
 * @return string
 */
function gptagent_ai_agent_sanitize_identity_secret( $input ) {
	$previous = gptagent_ai_agent_get_identity_secret();

	if ( is_array( $input ) ) {
		if ( ! empty( $input['clear'] ) ) {
			return '';
		}
		$value = isset( $input['value'] ) && is_string( $input['value'] ) ? $input['value'] : '';
	} elseif ( is_string( $input ) ) {
		$value = $input;
	} else {
		return $previous;
	}

	// options.php already unslashed $_POST; a second wp_unslash() would
	// remove a "\" that belongs to the secret.
	$value = trim( $value );
	if ( '' === $value ) {
		return $previous;
	}
	// Printable ASCII without spaces. The console issues a 43-character
	// URL-safe secret; a short value is almost surely a copy mistake.
	if ( 1 !== preg_match( '/^[\x21-\x7E]{16,256}$/', $value ) ) {
		gptagent_ai_agent_settings_error_once(
			'invalid_identity_secret',
			__( 'The visitor verification secret looks wrong: it must be at least 16 characters, without spaces. Copy it again from gptagent. The secret is not saved.', 'gptagent-ai-agent' )
		);
		return $previous;
	}
	return $value;
}

/**
 * Sanitizes the submitted settings.
 *
 * The site key is a public id (lt_pub_…), not a secret. An invalid key keeps
 * the previous value and shows an error, so a typo does not remove a working
 * widget from the site.
 *
 * @param mixed $input Raw submitted value.
 * @return array{site_key:string,position:string,lang:string,verify_visitors:bool,share_page:bool,share_instructions:bool,allow_actions:bool}
 */
function gptagent_ai_agent_sanitize_settings( $input ) {
	$previous = gptagent_ai_agent_get_settings();
	$clean    = gptagent_ai_agent_defaults();
	if ( ! is_array( $input ) ) {
		return $previous;
	}

	$site_key = isset( $input['site_key'] ) ? trim( sanitize_text_field( wp_unslash( $input['site_key'] ) ) ) : '';
	if ( '' === $site_key || 1 === preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $site_key ) ) {
		$clean['site_key'] = $site_key;
	} else {
		$clean['site_key'] = $previous['site_key'];
		gptagent_ai_agent_settings_error_once(
			'invalid_site_key',
			__( 'The site key can contain only Latin letters, digits, "_" and "-". Copy it again from the gptagent console. The key is not saved.', 'gptagent-ai-agent' )
		);
	}

	$position          = isset( $input['position'] ) ? sanitize_key( wp_unslash( $input['position'] ) ) : '';
	$clean['position'] = array_key_exists( $position, gptagent_ai_agent_positions() ) ? $position : '';

	$lang          = isset( $input['lang'] ) ? sanitize_key( wp_unslash( $input['lang'] ) ) : '';
	$clean['lang'] = array_key_exists( $lang, gptagent_ai_agent_languages() ) ? $lang : '';

	// Checkboxes: an unchecked box is not in the form at all, so a missing key
	// means "off". The key is always stored, so the pre-1.3.0 fallback in
	// gptagent_ai_agent_get_settings() stops after the first save.
	foreach ( array( 'verify_visitors', 'share_page', 'share_instructions', 'allow_actions' ) as $flag ) {
		$clean[ $flag ] = ! empty( $input[ $flag ] );
	}

	return $clean;
}

/**
 * Adds a settings error only once per request (WordPress can run the sanitize
 * callback twice when the option is saved for the first time).
 *
 * @param string $code    Error code.
 * @param string $message Error text.
 */
function gptagent_ai_agent_settings_error_once( $code, $message ) {
	static $added = array();
	if ( isset( $added[ $code ] ) ) {
		return;
	}
	$added[ $code ] = true;
	add_settings_error( GPTAGENT_AI_AGENT_OPTION, $code, $message, 'error' );
}

/**
 * Section intro.
 */
function gptagent_ai_agent_render_section() {
	$settings = gptagent_ai_agent_get_settings();
	echo '<p>' . esc_html__( 'The widget shows the chat with your gptagent AI agent on every page of the site. Copy the site key from the gptagent console: Channels → Widget.', 'gptagent-ai-agent' ) . '</p>';
	if ( '' === $settings['site_key'] ) {
		echo '<p>';
		printf(
			/* translators: %s: link to the gptagent sign-up page. */
			esc_html__( 'No gptagent account yet? %s', 'gptagent-ai-agent' ),
			'<a href="' . esc_url( GPTAGENT_AI_AGENT_SIGNUP_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Create one at gptagent.ai', 'gptagent-ai-agent' ) . '</a>'
		);
		echo '</p>';
	}
}

/**
 * Site key field.
 */
function gptagent_ai_agent_render_site_key_field() {
	$settings = gptagent_ai_agent_get_settings();
	printf(
		'<input type="text" id="gptagent_ai_agent_site_key" name="%1$s[site_key]" value="%2$s" class="regular-text code" autocomplete="off" spellcheck="false" placeholder="lt_pub_..." />',
		esc_attr( GPTAGENT_AI_AGENT_OPTION ),
		esc_attr( $settings['site_key'] )
	);
	echo '<p class="description">' . esc_html__( 'Without a key the widget is not added to the site.', 'gptagent-ai-agent' ) . '</p>';
}

/**
 * "What the agent knows about the site" section intro.
 */
function gptagent_ai_agent_render_layers_section() {
	echo '<p>' . esc_html__( 'Each item is a separate switch. Turn on only what you want the agent to know. New items are off until you turn them on.', 'gptagent-ai-agent' ) . '</p>';
}

/**
 * Layer checkboxes, one per line, with a short note under each.
 */
function gptagent_ai_agent_render_layers_field() {
	$settings = gptagent_ai_agent_get_settings();
	$notes    = array(
		'verify_visitors'    => __( 'For logged-in WordPress users only. Needs the visitor verification secret below.', 'gptagent-ai-agent' ),
		'share_page'         => __( 'The page type (product, cart, checkout, post, …); on a WooCommerce product page also the product name and SKU, and the number of items in the cart. The widget adds the page address and title itself.', 'gptagent-ai-agent' ),
		'share_instructions' => __( 'Your text for the agent: write it in the "Instructions for this site" block below. Needs the visitor verification secret.', 'gptagent-ai-agent' ),
		'allow_actions'      => gptagent_ai_agent_abilities_supported()
			? __( 'For example, save a request or a booking request from a visitor. Choose the actions in the "Agent actions on the site" section below. Needs the visitor verification secret.', 'gptagent-ai-agent' )
			: __( 'Needs WordPress 6.9 or later.', 'gptagent-ai-agent' ),
	);
	echo '<fieldset>';
	foreach ( gptagent_ai_agent_layers() as $flag => $label ) {
		printf(
			'<p><label for="gptagent_ai_agent_%1$s"><input type="checkbox" id="gptagent_ai_agent_%1$s" name="%2$s[%1$s]" value="1"%3$s /> %4$s</label></p><p class="description" style="margin:0 0 10px 24px">%5$s</p>',
			esc_attr( $flag ),
			esc_attr( GPTAGENT_AI_AGENT_OPTION ),
			checked( $settings[ $flag ], true, false ) . ( 'allow_actions' === $flag && ! gptagent_ai_agent_abilities_supported() ? ' disabled="disabled"' : '' ),
			esc_html( $label ),
			esc_html( $notes[ $flag ] )
		);
	}
	echo '</fieldset>';
}

/**
 * Visitor verification section intro.
 */
function gptagent_ai_agent_render_identity_section() {
	echo '<p>' . esc_html__( 'Optional. With the secret, the agent knows which of your logged-in site users writes to it: the conversation is linked to the user account, and the visitor sees the same conversation on any device. Guests are not affected.', 'gptagent-ai-agent' ) . '</p>';
}

/**
 * Visitor verification secret field. The saved secret is never printed.
 */
function gptagent_ai_agent_render_identity_secret_field() {
	$is_set = '' !== gptagent_ai_agent_get_identity_secret();
	printf(
		'<input type="password" id="gptagent_ai_agent_identity_secret" name="%1$s[value]" value="" class="regular-text code" autocomplete="new-password" spellcheck="false" placeholder="%2$s" />',
		esc_attr( GPTAGENT_AI_AGENT_IDENTITY_OPTION ),
		esc_attr( $is_set ? __( 'Saved (hidden)', 'gptagent-ai-agent' ) : '' )
	);
	echo '<p class="description">';
	if ( $is_set ) {
		echo '<strong>' . esc_html__( 'Status: the secret is set.', 'gptagent-ai-agent' ) . '</strong> ';
		echo esc_html__( 'Leave the field empty to keep it.', 'gptagent-ai-agent' );
		if ( ! gptagent_ai_agent_get_settings()['verify_visitors'] ) {
			echo ' ' . esc_html__( 'Logged-in users are not sent to the agent: the switch "Tell the agent which logged-in user writes" above is off.', 'gptagent-ai-agent' );
		}
	} else {
		echo '<strong>' . esc_html__( 'Status: the secret is not set.', 'gptagent-ai-agent' ) . '</strong> ';
		echo esc_html__( 'The widget works for everyone as a guest chat.', 'gptagent-ai-agent' );
	}
	echo '</p>';
	echo '<p class="description">' . esc_html__( 'Where to get it: gptagent gives you the secret when visitor verification (HMAC) is turned on for your widget. It is shown only once; if you lose it, ask for a new one. The secret stays on your WordPress server: site pages get only a signature made with it.', 'gptagent-ai-agent' ) . '</p>';
	if ( $is_set ) {
		printf(
			'<p><label><input type="checkbox" name="%1$s[clear]" value="1" /> %2$s</label></p>',
			esc_attr( GPTAGENT_AI_AGENT_IDENTITY_OPTION ),
			esc_html__( 'Remove the secret (stop sending logged-in users to the agent)', 'gptagent-ai-agent' )
		);
	}
}

/**
 * Position field.
 */
function gptagent_ai_agent_render_position_field() {
	gptagent_ai_agent_render_select( 'position', gptagent_ai_agent_positions() );
}

/**
 * Language field.
 */
function gptagent_ai_agent_render_lang_field() {
	gptagent_ai_agent_render_select( 'lang', gptagent_ai_agent_languages() );
	echo '<p class="description">' . esc_html__( 'Language of the widget buttons and labels. The agent answers in the language of the conversation.', 'gptagent-ai-agent' ) . '</p>';
}

/**
 * Renders a <select> for one option key.
 *
 * @param string               $key     Option key.
 * @param array<string,string> $choices Value => label.
 */
function gptagent_ai_agent_render_select( $key, $choices ) {
	$settings = gptagent_ai_agent_get_settings();
	printf(
		'<select id="gptagent_ai_agent_%1$s" name="%2$s[%1$s]">',
		esc_attr( $key ),
		esc_attr( GPTAGENT_AI_AGENT_OPTION )
	);
	foreach ( $choices as $value => $label ) {
		printf(
			'<option value="%1$s"%2$s>%3$s</option>',
			esc_attr( $value ),
			selected( $settings[ $key ], $value, false ),
			esc_html( $label )
		);
	}
	echo '</select>';
}

/**
 * Settings page markup.
 */
function gptagent_ai_agent_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>
	<div class="wrap">
		<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
		<form action="options.php" method="post">
			<?php
			settings_fields( 'gptagent_ai_agent' );
			do_settings_sections( 'gptagent-ai-agent' );
			submit_button();
			?>
		</form>
		<?php gptagent_ai_agent_render_instructions_block(); ?>
	</div>
	<?php
}

/**
 * "Settings" link in the plugin list.
 *
 * @param string[] $links Existing links.
 * @return string[]
 */
function gptagent_ai_agent_action_links( $links ) {
	$url = admin_url( 'options-general.php?page=gptagent-ai-agent' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'gptagent-ai-agent' ) . '</a>' );
	return $links;
}
