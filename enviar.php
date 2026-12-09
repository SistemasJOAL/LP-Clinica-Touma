<?php
// Recibe el formulario de index-nuevo.html y envía la solicitud a recepción.
// Requiere PHP en el mismo dominio donde se publique la página.
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

const DESTINO = 'admision@clinicatouma.com';
const REMITENTE = 'admision@clinicatouma.com';

function responder(int $codigo, bool $ok, string $error = ''): void
{
    http_response_code($codigo);
    echo json_encode(['ok' => $ok, 'error' => $error], JSON_UNESCAPED_UNICODE);
    exit;
}

function texto(string $campo, int $max, bool $multilinea = false): string
{
    $valor = $_POST[$campo] ?? '';
    if (!is_string($valor) || strlen($valor) > $max * 4 || !preg_match('//u', $valor)) {
        responder(422, false, 'datos');
    }
    // Solo el mensaje puede contener saltos de línea; nunca se usa en cabeceras.
    $controles = $multilinea ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';
    if (preg_match($controles, $valor)) {
        responder(422, false, 'datos');
    }
    $valor = trim($valor);
    if (preg_match_all('/./us', $valor) > $max) {
        responder(422, false, 'datos');
    }
    return $valor;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    responder(405, false, 'metodo');
}
if (isset($_SERVER['CONTENT_LENGTH']) && (int) $_SERVER['CONTENT_LENGTH'] > 16384) {
    responder(413, false, 'tamano');
}

// Honeypot: los bots rellenan este campo oculto.
if (texto('hp_campo', 500) !== '') {
    responder(200, true);
}

$nombre = texto('nombre', 120);
$telefono = texto('telefono', 40);
$correo = texto('correo', 120);
$motivo = texto('motivo', 120);
$mensaje = texto('mensaje', 2000, true);

if ($nombre === '' || !preg_match('/^\+?[0-9 ]{7,40}$/D', $telefono)
    || !in_array($motivo, ['Medicina general', 'Emergencia', 'Unidad de Cuidados Intensivos', 'Cirugía', 'Imágenes diagnósticas', 'Laboratorio', 'Otra especialidad'], true)
    || ($_POST['consentimiento'] ?? '') !== 'on') {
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

$asunto = '=?UTF-8?B?' . base64_encode('Solicitud de cita web - ' . $nombre) . '?=';
$cabeceras = implode("\r\n", [
    'From: Solicitudes Web <' . REMITENTE . '>',
    'Reply-To: ' . ($correo !== '' ? $correo : REMITENTE),
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
]);

$enviado = mail(DESTINO, $asunto, $cuerpo, $cabeceras);
responder($enviado ? 200 : 500, $enviado, $enviado ? '' : 'envio');
