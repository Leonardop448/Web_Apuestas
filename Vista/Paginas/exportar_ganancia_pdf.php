<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['privilegios']) || $_SESSION['privilegios'] !== 'admin') {
    http_response_code(403);
    exit('Acceso denegado');
}

require __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../Modelo/Formularios.Modelo.php';

use Dompdf\Dompdf;

$tipo = $_GET['tipo'] ?? '';
$contenido = '';

if ($tipo === 'carrera' && isset($_GET['id'])) {
    $id = filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        exit('Parámetros inválidos');
    }
    $ganancia = ModeloFormularios::calcularGananciaPorCarrera($id);

    $contenido = "
        <h2>Ganancias por Carrera</h2>
        <p><strong>Total Apostado:</strong> $" . number_format($ganancia['total_apostado']) . "</p>
        <p><strong>Total Pagado:</strong> $" . number_format($ganancia['total_pagado']) . "</p>
        <p><strong>Ganancia:</strong> $" . number_format($ganancia['ganancia']) . "</p>
    ";
} elseif ($tipo === 'mes' && isset($_GET['mes'])) {
    $mes = $_GET['mes'];
    if (!is_string($mes) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) {
        exit('Parámetros inválidos');
    }
    $ganancia = ModeloFormularios::calcularGananciaPorMes($mes);
    $mesEscapado = htmlspecialchars($mes, ENT_QUOTES, 'UTF-8');

    $contenido = "
        <h2>Ganancias del Mes $mesEscapado</h2>
        <p><strong>Total Apostado:</strong> $" . number_format($ganancia['total_apostado']) . "</p>
        <p><strong>Total Pagado:</strong> $" . number_format($ganancia['total_pagado']) . "</p>
        <p><strong>Ganancia:</strong> $" . number_format($ganancia['ganancia']) . "</p>
    ";
} else {
    exit('Parámetros inválidos');
}

// Crear PDF
$dompdf = new Dompdf();
$dompdf->loadHtml($contenido);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

// Forzar descarga directa
$filename = 'ganancias_' . date('Ymd_His') . '.pdf';
$dompdf->stream($filename, ['Attachment' => true]);
exit;
