<?php
/**
 * Plugin Name: Ferozo SSO
 * Description: Plugin para permitir login seguro desde el Panel.
 * Author: Ferozo
 * Author URI: https://donweb.com
 * Version: 1.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FEROZO_SSO_PARAM', 'fz_sso' );

add_action( 'init', 'ferozo_sso_maybe_login', 1 );

function ferozo_sso_maybe_login() {

	// Salida rápida: esto corre en CADA request del sitio, incluido el front-end.
	if ( empty( $_GET[ FEROZO_SSO_PARAM ] ) ) {
		return;
	}

	// Sin esto no podemos emitir la cookie.
	if ( headers_sent() ) {
		return;
	}

	$token = sanitize_text_field( wp_unslash( $_GET[ FEROZO_SSO_PARAM ] ) );

	// --- Canje contra el panel: devuelve el user_login, o false. ---
	$user_login = ferozo_sso_redeem_token( $token );
	
	if ( ! $user_login ) {
		ferozo_sso_bail();
	}

	$user = get_user_by( 'login', $user_login );

	if ( ! $user ) {
		ferozo_sso_bail();
	}

	// Que ningún cache se quede con este 302 y su Set-Cookie.
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	nocache_headers();

	// Si esta request ya venía logueada como el mismo usuario, no rehacemos la sesión:
	// en OLS llega una segunda request sobre la misma URL y no queremos pisar la cookie.
	if ( get_current_user_id() === (int) $user->ID ) {
		wp_safe_redirect( admin_url(), 302 );
		exit;
	}

	// Si en este browser había otra sesión abierta, la descartamos.
	wp_clear_auth_cookie();

	wp_set_current_user( $user->ID );
	wp_set_auth_cookie( $user->ID, false, is_ssl() );

	// Logs de actividad, 2FA y plugins de seguridad escuchan este hook.
	do_action( 'wp_login', $user->user_login, $user );

	wp_safe_redirect( admin_url(), 302 );
	exit;
}

function ferozo_sso_bail() {
	nocache_headers();

	// El token es de un solo uso y en OLS llega una segunda request con el mismo token:
	// ese canje falla siempre, pero no debe expulsar a quien ya tiene sesión válida.
	if ( is_user_logged_in() ) {
		wp_safe_redirect( admin_url(), 302 );
		exit;
	}

	wp_safe_redirect( wp_login_url(), 302 );
	exit;
}

function ferozo_sso_redeem_token ($sString)
{
	$sClean = base64_decode($sString);
	$aClean = explode("#", $sClean);
	
	if (count($aClean) == 2) {
		$sToken = $aClean[0];
		$sHost = $aClean[1];
	} else {
		return false;
	}

	if (strpos($sHost, '2082') !== false ) {
		$protocolo = 'http';
	} else {
		$protocolo = 'https';
	}

	$sUrl  = $protocolo.'://' . $sHost . '/hosting/webapp/authwordpress';
	$aBody = array(
		"params" => array(
			"token"=> $sToken,
			"path"=>site_url().'/'
		)
	);
	$sBody = json_encode($aBody);

	$rCurl = curl_init( $sUrl );
	curl_setopt( $rCurl, CURLOPT_POST, true );
	curl_setopt( $rCurl, CURLOPT_POSTFIELDS, $sBody );
	curl_setopt( $rCurl, CURLOPT_RETURNTRANSFER, true );
	curl_setopt( $rCurl, CURLOPT_TIMEOUT, 10 );
	curl_setopt( $rCurl, CURLOPT_HTTPHEADER, array(
		'Content-Type: application/json',
		'Accept: application/json',
	) );

	$sResponse = curl_exec( $rCurl );
	$iStatus   = curl_getinfo( $rCurl, CURLINFO_HTTP_CODE );
	curl_close( $rCurl );

	if ( false === $sResponse || 200 !== (int) $iStatus ) {
		return false;
	}

	$aResponse = json_decode( $sResponse, true );

	if ( empty( $aResponse['result']['username'] ) || !$aResponse['result']['success']) {
		return false;
	}

	return $aResponse['result']['username'];

}
