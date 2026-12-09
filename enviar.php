<?php
// Recibe el formulario de index-nuevo.html y envía la solicitud a recepción.
// Requiere PHP en el mismo dominio donde se publique la página.
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

const DESTINO = 'admision@clinicatouma.com';
const REMITENTE = 'admision@clinicatouma.com';

function texto(string $campo, int $max = 500): string
{
    $valor = trim(str_replace(["\r", "\n"], ' ', (string) ($_POST[$campo] ?? '')));
    // shortcut: corta por bytes si no hay mbstring; subir límites solo si aparece texto cortado.
    return function_exists('mb_substr') ? mb_substr($valor, 0, $max) : substr($valor, 0, $max);
}

function responder(int $codigo, bool $ok, string $error = ''): void
{
    http_response_code($codigo);
    echo json_encode(['ok' => $ok, 'error' => $error], JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    responder(405, false, 'metodo');
}

// Honeypot: los bots rellenan este campo oculto.
if (texto('hp_campo') !== '') {
    responder(200, true);
}

$nombre = texto('nombre', 120);
$telefono = texto('telefono', 40);
$correo = texto('correo', 120);
$motivo = texto('motivo', 120);
$mensaje = texto('mensaje', 2000);

if ($nombre === '' || $telefono === '' || $motivo === '' || !isset($_POST['consentimiento'])) {
    responder(422, false, 'datos');
}
if ($correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
    responder(422, false, 'correo');
}

$cuerpo = "Nueva solicitud de cita desde la web\n\n"
    . "Nombre: {$nombre}\n"
    . "Teléfono: {$telefono}\n"
    . 'Correo: ' . ($correo !== '' ? $correo : 'no indicado') . "\n"
    . "Servicio: {$motivo}\n\n"
    . "Mensaje:\n" . ($mensaje !== '' ? $mensaje : '-') . "\n\n"
    . 'Recibido: ' . date('Y-m-d H:i:s') . "\n";

$asunto = '=?UTF-8?B?' . base64_encode('Solicitud de Consulta medica - ' . $nombre) . '?=';
$cabeceras = implode("\r\n", [
    'From: Solicitudes Web <' . REMITENTE . '>',
    'Reply-To: ' . ($correo !== '' ? $correo : REMITENTE),
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
]);

$enviado = mail(DESTINO, $asunto, $cuerpo, $cabeceras);
responder($enviado ? 200 : 500, $enviado, $enviado ? '' : 'envio');
