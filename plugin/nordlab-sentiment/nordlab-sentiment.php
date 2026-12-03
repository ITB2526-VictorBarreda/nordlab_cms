<?php
/**
 * Plugin Name: NordLab Sentiment
 * Description: Captura els comentaris del blog de salut de NordLab, n'analitza el sentiment amb una IA local (Ollama) i publica una resposta automàtica.
 * Version:     1.0.0
 * Author:      Marc Balastegui, Victor Barreda, Josué Amador
 * License:     GPLv2 or later
 * Text Domain: nordlab-sentiment
 */

// Seguretat: si algú obre el fitxer directament pel navegador, aturem l'execució.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NLS_VERSION', '1.0.0' );
define( 'NLS_DB_VERSION', '2' );   // Pugem aquest número si canviem l'estructura de la taula.
define( 'NLS_META_AUTO', '_nls_auto' );       // Marca els comentaris que ha escrit el bot.
define( 'NLS_META_SENTIMENT', '_nls_sentiment' ); // Sentiment guardat també al comentari original.


/* =========================================================================
 * 0) VALORS PER DEFECTE I LECTURA DELS PARÀMETRES DE CONFIGURACIÓ
 * ========================================================================= */

/**
 * Valors per defecte del plugin, pensats per a NordLab.
 * L'URL i el model es poden passar també per variables d'entorn del contenidor
 * (NLS_OLLAMA_URL i NLS_OLLAMA_MODEL), així la mateixa imatge serveix per a test i producció.
 */
function nls_defaults() {
	return array(
		'sentiments'       => 'alegria, malestar, neutralitat, enuig, sorpresa',
		'fallback'         => 'neutralitat',
		'api_url'          => getenv( 'NLS_OLLAMA_URL' ) ? getenv( 'NLS_OLLAMA_URL' ) : 'http://ollama:11434/api/generate',
		'model'            => getenv( 'NLS_OLLAMA_MODEL' ) ? getenv( 'NLS_OLLAMA_MODEL' ) : 'qwen3:0.6b',
		'timeout'          => 120,
		'no_think'         => 1,
		'bot_name'         => 'Equip NordLab',
		'prompt_sentiment' => "Ets un analista de sentiments expert. Analitza el següent comentari deixat al blog de salut d'un laboratori d'anàlisis clíniques i classifica'l en UNA de les següents categories de sentiment:\n{llista_sentiments}\n\nText a analitzar: \"{text_usuari}\"\n\nInstruccions:\n- Respon NOMÉS amb una de les etiquetes de sentiment de la llista proporcionada\n- No afegeixis cap explicació, puntuació ni text addicional\n- Si el text no té un sentiment clar, classifica'l com a \"neutralitat\"\nEtiqueta de sentiment:",
		'prompt_reply'     => "Ets l'assistent d'atenció al pacient de NordLab, un laboratori d'anàlisis clíniques de Barcelona. Genera una resposta breu i professional en català al següent comentari d'un usuari del blog.\nSentiment detectat: {sentiment}\nMissatge de l'usuari: \"{text_usuari}\"\n\nInstruccions:\n- La resposta ha de ser màxim 200 caràcters\n- Adapta el to segons el sentiment detectat:\n* Si és \"alegria\": resposta positiva i agraïda\n* Si és \"malestar\" o \"enuig\": resposta empàtica i oferint ajuda per telèfon o a recepció\n* Si és \"neutralitat\": resposta professional i neutra\n* Si és \"sorpresa\": resposta amable i aclaridora\n- No donis mai diagnòstics ni interpretis resultats mèdics\n- No utilitzis emojis\n- No repeteixis el que ha dit l'usuari\n- Respon directament, sense introduccions com \"Gràcies pel teu missatge\"\nResposta:",
	);
}

/**
 * FUNCIÓ DE LECTURA DE PARÀMETRES.
 * Llegeix l'opció 'nls_settings' de la taula wp_options i hi completa
 * els valors que faltin amb els de nls_defaults().
 */
function nls_get_settings() {
	$saved = get_option( 'nls_settings', array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return wp_parse_args( $saved, nls_defaults() );
}

/**
 * Converteix el text "alegria, malestar, ..." en un array net d'etiquetes.
 */
function nls_get_sentiment_list( $settings = null ) {
	if ( null === $settings ) {
		$settings = nls_get_settings();
	}
	$list = array_map( 'trim', explode( ',', $settings['sentiments'] ) );
	$list = array_map( 'mb_strtolower', $list );
	return array_values( array_unique( array_filter( $list ) ) );
}


/* =========================================================================
 * 1) INSTAL·LACIÓ: CREACIÓ / ACTUALITZACIÓ DE LA TAULA
 * ========================================================================= */

register_activation_hook( __FILE__, 'nls_activate' );

function nls_activate() {
	global $wpdb;

	$table   = $wpdb->prefix . 'nls_sentiment';
	$charset = $wpdb->get_charset_collate();

	// dbDelta crea la taula si no existeix i hi afegeix les columnes noves si ja existia.
	$sql = "CREATE TABLE $table (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		comment_id BIGINT UNSIGNED NOT NULL,
		post_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		text VARCHAR(500) NOT NULL,
		sentiment VARCHAR(50) DEFAULT NULL,
		reply VARCHAR(255) DEFAULT NULL,
		reply_comment_id BIGINT UNSIGNED DEFAULT NULL,
		status VARCHAR(20) NOT NULL DEFAULT 'pendent',
		error VARCHAR(255) DEFAULT NULL,
		created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY  (id),
		KEY comment_id (comment_id)
	) $charset;";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );

	update_option( 'nls_db_version', NLS_DB_VERSION );

	// Guardem la configuració per defecte només si encara no n'hi ha cap.
	add_option( 'nls_settings', nls_defaults() );
}

// Si la imatge Docker porta una versió nova del plugin, actualitzem la taula sense haver de desactivar/activar.
add_action( 'plugins_loaded', function () {
	if ( get_option( 'nls_db_version' ) !== NLS_DB_VERSION ) {
		nls_activate();
	}
} );


/* =========================================================================
 * 2) FUNCIÓ DE CAPTURA DE TEXT (Tasca 1)
 * ========================================================================= */

// WordPress dispara 'comment_post' just després de desar un comentari nou.
add_action( 'comment_post', 'nls_capture', 10, 3 );

function nls_capture( $comment_id, $approved = 0, $commentdata = array() ) {
	global $wpdb;

	// No processem spam ni paperera.
	if ( 'spam' === $approved || 'trash' === $approved ) {
		return;
	}

	$comment = get_comment( $comment_id );
	if ( ! $comment ) {
		return;
	}

	// Només comentaris normals (no pingbacks) i mai les respostes del nostre bot (evitem bucles).
	if ( ! in_array( $comment->comment_type, array( '', 'comment' ), true ) ) {
		return;
	}
	if ( get_comment_meta( $comment_id, NLS_META_AUTO, true ) ) {
		return;
	}

	// Traiem etiquetes HTML i limitem a 500 caràcters.
	$text = mb_substr( trim( wp_strip_all_tags( $comment->comment_content ) ), 0, 500 );
	if ( '' === $text ) {
		return;
	}

	// Insert amb consulta preparada: el text de l'usuari no pot injectar SQL.
	$wpdb->insert(
		$wpdb->prefix . 'nls_sentiment',
		array(
			'comment_id' => $comment_id,
			'post_id'    => (int) $comment->comment_post_ID,
			'text'       => $text,
			'status'     => 'pendent',
		),
		array( '%d', '%d', '%s', '%s' )
	);

	$row_id = (int) $wpdb->insert_id;
	if ( $row_id ) {
		nls_process( $row_id );
	}
}


/* =========================================================================
 * 3) PROCESSAMENT: SENTIMENT (Tasca 3) + RESPOSTA (Tasca 4)
 * ========================================================================= */

function nls_process( $row_id ) {
	global $wpdb;
	$table = $wpdb->prefix . 'nls_sentiment';

	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", $row_id ) );
	if ( ! $row ) {
		return;
	}

	$settings = nls_get_settings();
	$list     = nls_get_sentiment_list( $settings );

	// --- 3.1 Primer prompt: classificació del sentiment ---
	$prompt1 = strtr(
		$settings['prompt_sentiment'],
		array(
			'{llista_sentiments}' => implode( ', ', $list ),
			'{text_usuari}'       => $row->text,
		)
	);

	$raw = nls_call_ollama( $prompt1, $settings, 20 );
	if ( is_wp_error( $raw ) ) {
		nls_mark_error( $row_id, $raw->get_error_message() );
		return;
	}

	$sentiment = nls_match_sentiment( $raw, $list, $settings['fallback'] );

	$wpdb->update( $table, array( 'sentiment' => $sentiment ), array( 'id' => $row_id ), array( '%s' ), array( '%d' ) );
	update_comment_meta( $row->comment_id, NLS_META_SENTIMENT, $sentiment );

	// --- 3.2 Segon prompt: generació de la resposta ---
	$prompt2 = strtr(
		$settings['prompt_reply'],
		array(
			'{sentiment}'         => $sentiment,
			'{text_usuari}'       => $row->text,
			'{llista_sentiments}' => implode( ', ', $list ),
		)
	);

	$reply = nls_call_ollama( $prompt2, $settings, 120 );
	if ( is_wp_error( $reply ) ) {
		nls_mark_error( $row_id, $reply->get_error_message() );
		return;
	}

	$reply = nls_clean_reply( $reply );
	if ( '' === $reply ) {
		nls_mark_error( $row_id, 'La IA ha retornat una resposta buida.' );
		return;
	}

	// --- 3.3 Publicació de la resposta al CMS com a comentari fill ---
	$reply_comment_id = nls_publish_reply( (int) $row->comment_id, $reply, $settings );

	$wpdb->update(
		$table,
		array(
			'reply'            => $reply,
			'reply_comment_id' => $reply_comment_id ? $reply_comment_id : null,
			'status'           => $reply_comment_id ? 'completat' : 'error',
			'error'            => $reply_comment_id ? null : 'No s\'ha pogut publicar el comentari de resposta.',
		),
		array( 'id' => $row_id )
	);
}

function nls_mark_error( $row_id, $message ) {
	global $wpdb;
	$wpdb->update(
		$wpdb->prefix . 'nls_sentiment',
		array(
			'status' => 'error',
			'error'  => mb_substr( $message, 0, 250 ),
		),
		array( 'id' => $row_id )
	);
}


/* =========================================================================
 * 4) FUNCIÓ D'ENVIAMENT A L'API D'IA (OLLAMA)
 * ========================================================================= */

/**
 * Envia un prompt a Ollama (POST /api/generate) i retorna el text generat
 * o un WP_Error si alguna cosa falla.
 *
 * @param string $prompt     Text complet que s'envia al model.
 * @param array  $settings   Paràmetres del plugin (api_url, model, timeout...).
 * @param int    $max_tokens Límit de tokens de sortida (num_predict).
 */
function nls_call_ollama( $prompt, $settings, $max_tokens = 120 ) {
	$body = array(
		'model'   => $settings['model'],
		'prompt'  => $prompt,
		'stream'  => false,            // Volem la resposta sencera en un sol JSON.
		'options' => array(
			'temperature' => 0.2,      // Poc "creatiu": respostes més estables.
			'num_predict' => (int) $max_tokens,
		),
	);

	// Els models amb "raonament" (com qwen3) escriuen abans un bloc <think>. El desactivem.
	if ( ! empty( $settings['no_think'] ) ) {
		$body['think'] = false;
	}

	$response = wp_remote_post(
		$settings['api_url'],
		array(
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( $body ),
			'timeout' => (int) $settings['timeout'],
		)
	);

	// Error de xarxa (Ollama aturat, URL incorrecta, timeout...).
	if ( is_wp_error( $response ) ) {
		return new WP_Error( 'nls_http', 'No es pot connectar amb Ollama: ' . $response->get_error_message() );
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	$raw  = wp_remote_retrieve_body( $response );

	if ( 200 !== $code ) {
		return new WP_Error( 'nls_http', 'Ollama ha retornat HTTP ' . $code . ': ' . mb_substr( wp_strip_all_tags( $raw ), 0, 150 ) );
	}

	$data = json_decode( $raw, true );
	if ( ! is_array( $data ) || ! isset( $data['response'] ) ) {
		return new WP_Error( 'nls_json', 'Resposta d\'Ollama no vàlida.' );
	}

	// Per si el model ignora think=false, eliminem qualsevol bloc <think>...</think>.
	$text = preg_replace( '/<think>.*?<\/think>/s', '', $data['response'] );

	return trim( $text );
}

/**
 * Normalitza el text (minúscules, sense accents ni signes) per comparar etiquetes.
 */
function nls_normalize( $text ) {
	$text = remove_accents( mb_strtolower( $text ) );
	$text = preg_replace( '/[^a-z0-9 ]+/', ' ', $text );
	return trim( preg_replace( '/\s+/', ' ', $text ) );
}

/**
 * Extreu l'etiqueta de sentiment de la resposta de la IA.
 * 1) Coincidència exacta. 2) L'etiqueta apareix dins la resposta. 3) Valor per defecte.
 * Així sempre desem una etiqueta que és dins la llista configurada.
 */
function nls_match_sentiment( $raw, $list, $fallback ) {
	$clean = nls_normalize( $raw );

	foreach ( $list as $label ) {
		if ( nls_normalize( $label ) === $clean ) {
			return $label;
		}
	}

	$best     = null;
	$best_pos = PHP_INT_MAX;
	foreach ( $list as $label ) {
		$pos = strpos( $clean, nls_normalize( $label ) );
		if ( false !== $pos && $pos < $best_pos ) {
			$best     = $label;
			$best_pos = $pos;
		}
	}
	if ( $best ) {
		return $best;
	}

	$fallback = mb_strtolower( trim( $fallback ) );
	return in_array( $fallback, $list, true ) ? $fallback : $list[0];
}

/**
 * Neteja la resposta generada: sense HTML, sense cometes ni emojis, màxim 200 caràcters.
 */
function nls_clean_reply( $text ) {
	$text = wp_strip_all_tags( $text );
	$text = preg_replace( '/^\s*(resposta|response)\s*:\s*/iu', '', $text );
	$text = preg_replace( '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}]/u', '', $text ); // emojis
	$text = trim( $text, " \t\n\r\"'«»“”" );
	$text = preg_replace( '/\s+/', ' ', $text );
	$text = preg_replace( '/\s+([.,;:!?])/u', '$1', $text ); // Sense espais abans dels signes.

	if ( mb_strlen( $text ) > 200 ) {
		$text = mb_substr( $text, 0, 200 );
		$cut  = mb_strrpos( $text, ' ' );           // Tallem a l'última paraula sencera.
		if ( false !== $cut && $cut > 150 ) {
			$text = mb_substr( $text, 0, $cut );
		}
		$text = rtrim( $text, ' ,;:' ) . '…';
		$text = mb_substr( $text, 0, 200 );
	}
	return $text;
}


/* =========================================================================
 * 5) PUBLICACIÓ DE LA RESPOSTA AL FRONTAL (Tasca 4)
 * ========================================================================= */

function nls_publish_reply( $parent_id, $reply, $settings ) {
	$parent = get_comment( $parent_id );
	if ( ! $parent ) {
		return 0;
	}

	// Si el comentari original està pendent de moderació, la resposta també ho queda.
	$approved = ( '1' === (string) $parent->comment_approved ) ? 1 : 0;

	// wp_insert_comment NO dispara 'comment_post', així el bot no es respon a si mateix.
	$id = wp_insert_comment(
		array(
			'comment_post_ID'      => (int) $parent->comment_post_ID,
			'comment_parent'       => $parent_id,
			'comment_author'       => $settings['bot_name'],
			'comment_author_email' => '',
			'comment_author_url'   => '',
			'comment_content'      => $reply,
			'comment_type'         => 'comment',
			'comment_approved'     => $approved,
			'user_id'              => 0,
			'comment_meta'         => array( NLS_META_AUTO => 1 ),
		)
	);

	return $id ? (int) $id : 0;
}

// Quan un moderador aprova el comentari original, aprovem també la resposta del bot.
add_action( 'transition_comment_status', function ( $new_status, $old_status, $comment ) {
	if ( 'approved' !== $new_status || get_comment_meta( $comment->comment_ID, NLS_META_AUTO, true ) ) {
		return;
	}
	$children = get_comments(
		array(
			'parent'     => $comment->comment_ID,
			'status'     => 'hold',
			'meta_key'   => NLS_META_AUTO,
			'meta_value' => 1,
		)
	);
	foreach ( $children as $child ) {
		wp_set_comment_status( $child->comment_ID, 'approve' );
	}
}, 10, 3 );


/* =========================================================================
 * 6) ÀREA D'ADMINISTRACIÓ: MENÚ, CONFIGURACIÓ (Tasca 2) I REGISTRES
 * ========================================================================= */

add_action( 'admin_menu', function () {
	add_menu_page( 'NordLab Sentiment', 'NordLab Sentiment', 'manage_options', 'nls-log', 'nls_render_log_page', 'dashicons-format-chat', 26 );
	add_submenu_page( 'nls-log', 'Registres de sentiment', 'Registres', 'manage_options', 'nls-log', 'nls_render_log_page' );
	add_submenu_page( 'nls-log', 'Configuració de NordLab Sentiment', 'Configuració', 'manage_options', 'nls-settings', 'nls_render_settings_page' );
} );

add_action( 'admin_init', function () {
	register_setting( 'nls_settings_group', 'nls_settings', array( 'sanitize_callback' => 'nls_sanitize_settings' ) );
} );

/**
 * Valida i neteja el que l'administrador escriu al formulari abans de desar-ho.
 */
function nls_sanitize_settings( $input ) {
	$defaults = nls_defaults();

	if ( ! empty( $input['reset'] ) ) {
		add_settings_error( 'nls_settings', 'nls_reset', 'S\'han restaurat els valors per defecte.', 'updated' );
		return $defaults;
	}

	$out = array();
	$out['sentiments']       = sanitize_text_field( $input['sentiments'] ?? $defaults['sentiments'] );
	$out['fallback']         = mb_strtolower( sanitize_text_field( $input['fallback'] ?? $defaults['fallback'] ) );
	$out['api_url']          = esc_url_raw( trim( $input['api_url'] ?? '' ), array( 'http', 'https' ) );
	$out['model']            = sanitize_text_field( $input['model'] ?? $defaults['model'] );
	$out['timeout']          = min( 600, max( 5, absint( $input['timeout'] ?? $defaults['timeout'] ) ) );
	$out['no_think']         = empty( $input['no_think'] ) ? 0 : 1;
	$out['bot_name']         = sanitize_text_field( $input['bot_name'] ?? $defaults['bot_name'] );
	$out['prompt_sentiment'] = sanitize_textarea_field( $input['prompt_sentiment'] ?? $defaults['prompt_sentiment'] );
	$out['prompt_reply']     = sanitize_textarea_field( $input['prompt_reply'] ?? $defaults['prompt_reply'] );

	foreach ( array( 'sentiments', 'api_url', 'model', 'bot_name', 'prompt_sentiment', 'prompt_reply' ) as $key ) {
		if ( '' === $out[ $key ] ) {
			$out[ $key ] = $defaults[ $key ];
		}
	}

	$list = nls_get_sentiment_list( $out );
	if ( ! in_array( $out['fallback'], $list, true ) ) {
		add_settings_error( 'nls_settings', 'nls_fallback', 'L\'etiqueta per defecte no és a la llista; s\'ha posat la primera de la llista.' );
		$out['fallback'] = $list[0];
	}
	if ( false === strpos( $out['prompt_sentiment'], '{text_usuari}' ) || false === strpos( $out['prompt_reply'], '{text_usuari}' ) ) {
		add_settings_error( 'nls_settings', 'nls_placeholder', 'Atenció: algun prompt no conté {text_usuari}, la IA no rebrà el comentari.' );
	}

	return $out;
}

function nls_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s = nls_get_settings();
	?>
	<div class="wrap">
		<h1>NordLab Sentiment · Configuració</h1>
		<?php settings_errors( 'nls_settings' ); ?>

		<?php if ( isset( $_GET['nls_test'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
			<?php $t = get_transient( 'nls_test_result' ); ?>
			<?php if ( $t ) : ?>
				<div class="notice notice-<?php echo $t['ok'] ? 'success' : 'error'; ?>"><p><strong>Prova de connexió:</strong> <?php echo esc_html( $t['msg'] ); ?></p></div>
			<?php endif; ?>
		<?php endif; ?>

		<form method="post" action="options.php">
			<?php settings_fields( 'nls_settings_group' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="nls_sentiments">Llista de sentiments</label></th>
					<td><input type="text" class="large-text" id="nls_sentiments" name="nls_settings[sentiments]" value="<?php echo esc_attr( $s['sentiments'] ); ?>">
					<p class="description">Etiquetes separades per comes.</p></td>
				</tr>
				<tr>
					<th scope="row"><label for="nls_fallback">Etiqueta per defecte</label></th>
					<td><input type="text" id="nls_fallback" name="nls_settings[fallback]" value="<?php echo esc_attr( $s['fallback'] ); ?>">
					<p class="description">S'usa si la IA respon una cosa que no és a la llista.</p></td>
				</tr>
				<tr>
					<th scope="row"><label for="nls_api_url">URL de l'API d'IA (api_url)</label></th>
					<td><input type="url" class="regular-text" id="nls_api_url" name="nls_settings[api_url]" value="<?php echo esc_attr( $s['api_url'] ); ?>">
					<p class="description">Test: <code>http://ollama:11434/api/generate</code> · Producció: <code>http://IP_SERVIDOR_IA:11434/api/generate</code></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="nls_model">Model d'IA</label></th>
					<td><input type="text" id="nls_model" name="nls_settings[model]" value="<?php echo esc_attr( $s['model'] ); ?>">
					<p class="description">Ha d'estar descarregat a Ollama (<code>ollama pull</code>). Ex: qwen3:0.6b, llama3.2:1b, gemma2:2b.</p></td>
				</tr>
				<tr>
					<th scope="row"><label for="nls_timeout">Temps màxim d'espera (s)</label></th>
					<td><input type="number" min="5" max="600" id="nls_timeout" name="nls_settings[timeout]" value="<?php echo esc_attr( $s['timeout'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row">Desactivar raonament</th>
					<td><label><input type="checkbox" name="nls_settings[no_think]" value="1" <?php checked( 1, (int) $s['no_think'] ); ?>> Enviar <code>"think": false</code> (recomanat per a qwen3)</label></td>
				</tr>
				<tr>
					<th scope="row"><label for="nls_bot_name">Nom de l'autor de les respostes</label></th>
					<td><input type="text" id="nls_bot_name" name="nls_settings[bot_name]" value="<?php echo esc_attr( $s['bot_name'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="nls_prompt_sentiment">Prompt d'anàlisi de sentiment</label></th>
					<td><textarea class="large-text code" rows="12" id="nls_prompt_sentiment" name="nls_settings[prompt_sentiment]"><?php echo esc_textarea( $s['prompt_sentiment'] ); ?></textarea>
					<p class="description">Variables: <code>{llista_sentiments}</code> <code>{text_usuari}</code></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="nls_prompt_reply">Prompt de generació de resposta</label></th>
					<td><textarea class="large-text code" rows="16" id="nls_prompt_reply" name="nls_settings[prompt_reply]"><?php echo esc_textarea( $s['prompt_reply'] ); ?></textarea>
					<p class="description">Variables: <code>{sentiment}</code> <code>{text_usuari}</code></p></td>
				</tr>
				<tr>
					<th scope="row">Restaurar</th>
					<td><label><input type="checkbox" name="nls_settings[reset]" value="1"> Restaurar tots els valors per defecte en desar</label></td>
				</tr>
			</table>
			<?php submit_button( 'Desar canvis' ); ?>
		</form>

		<hr>
		<h2>Prova de connexió amb Ollama</h2>
		<p>Envia un prompt curt al model configurat i mostra el temps de resposta.</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="nls_test">
			<?php wp_nonce_field( 'nls_test' ); ?>
			<?php submit_button( 'Provar connexió', 'secondary', 'submit', false ); ?>
		</form>
	</div>
	<?php
}

// Botó "Provar connexió".
add_action( 'admin_post_nls_test', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Sense permisos' );
	}
	check_admin_referer( 'nls_test' );

	$s     = nls_get_settings();
	$start = microtime( true );
	$res   = nls_call_ollama( 'Respon només amb la paraula: correcte', $s, 10 );
	$secs  = round( microtime( true ) - $start, 1 );

	if ( is_wp_error( $res ) ) {
		$result = array( 'ok' => false, 'msg' => $res->get_error_message() );
	} else {
		$result = array( 'ok' => true, 'msg' => 'Model ' . $s['model'] . ' ha respost "' . mb_substr( $res, 0, 60 ) . '" en ' . $secs . ' s.' );
	}
	set_transient( 'nls_test_result', $result, 60 );
	wp_safe_redirect( admin_url( 'admin.php?page=nls-settings&nls_test=1' ) );
	exit;
} );

// Botó "Reprocessar" per a les files amb error (per exemple si Ollama estava aturat).
add_action( 'admin_post_nls_retry', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Sense permisos' );
	}
	$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	check_admin_referer( 'nls_retry_' . $id );
	if ( $id ) {
		nls_process( $id );
	}
	wp_safe_redirect( admin_url( 'admin.php?page=nls-log' ) );
	exit;
} );

function nls_render_log_page() {
	global $wpdb;
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$table = $wpdb->prefix . 'nls_sentiment';
	$rows  = $wpdb->get_results( "SELECT * FROM $table ORDER BY id DESC LIMIT 50" ); // phpcs:ignore
	$s     = nls_get_settings();
	?>
	<div class="wrap">
		<h1>NordLab Sentiment · Registres</h1>
		<p>Últims 50 comentaris capturats a la taula <code><?php echo esc_html( $table ); ?></code>. Model actual: <strong><?php echo esc_html( $s['model'] ); ?></strong> · Servidor: <code><?php echo esc_html( $s['api_url'] ); ?></code> · Node web: <code><?php echo esc_html( gethostname() ); ?></code></p>
		<table class="widefat striped">
			<thead>
				<tr>
					<th>ID</th><th>Data</th><th>Comentari</th><th>Text capturat</th><th>Sentiment</th><th>Resposta generada</th><th>Estat</th>
				</tr>
			</thead>
			<tbody>
			<?php if ( empty( $rows ) ) : ?>
				<tr><td colspan="7">Encara no hi ha cap comentari capturat.</td></tr>
			<?php endif; ?>
			<?php foreach ( $rows as $r ) : ?>
				<tr>
					<td><?php echo (int) $r->id; ?></td>
					<td><?php echo esc_html( $r->created_at ); ?></td>
					<td><a href="<?php echo esc_url( get_comment_link( (int) $r->comment_id ) ); ?>" target="_blank">#<?php echo (int) $r->comment_id; ?></a></td>
					<td style="max-width:280px"><?php echo esc_html( $r->text ); ?></td>
					<td><strong><?php echo esc_html( $r->sentiment ? $r->sentiment : '—' ); ?></strong></td>
					<td style="max-width:280px"><?php echo esc_html( $r->reply ? $r->reply : '—' ); ?></td>
					<td>
						<?php echo esc_html( $r->status ); ?>
						<?php if ( 'error' === $r->status ) : ?>
							<br><small style="color:#b32d2e"><?php echo esc_html( $r->error ); ?></small><br>
							<a class="button button-small" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=nls_retry&id=' . (int) $r->id ), 'nls_retry_' . (int) $r->id ) ); ?>">Reprocessar</a>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
}

// Columna "Sentiment" a la llista de comentaris de l'administració.
add_filter( 'manage_edit-comments_columns', function ( $cols ) {
	$cols['nls_sentiment'] = 'Sentiment (IA)';
	return $cols;
} );

add_action( 'manage_comments_custom_column', function ( $col, $comment_id ) {
	if ( 'nls_sentiment' !== $col ) {
		return;
	}
	if ( get_comment_meta( $comment_id, NLS_META_AUTO, true ) ) {
		echo '<em>Resposta automàtica</em>';
		return;
	}
	$sentiment = get_comment_meta( $comment_id, NLS_META_SENTIMENT, true );
	echo $sentiment ? '<strong>' . esc_html( $sentiment ) . '</strong>' : '—';
}, 10, 2 );

// Enllaç "Configuració" a la llista de plugins.
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=nls-settings' ) ) . '">Configuració</a>' );
	return $links;
} );
