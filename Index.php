<?php
date_default_timezone_set('America/Bogota');
require_once("Controlador/Plantilla.Controlador.php");
require_once("Controlador/Formulario.Controlador.php");
FormularioControlador::iniciarSesionSegura();

if (isset($_GET['pagina']) && $_GET['pagina'] === 'Salir') {
    include 'Vista/Paginas/Salir.php';
    exit;
}
if (isset($_GET['pagina']) && $_GET['pagina'] === 'exportar_ganancia_pdf') {
    if (!isset($_SESSION['privilegios']) || $_SESSION['privilegios'] !== 'admin') {
        http_response_code(403);
        header('Location: index.php?pagina=Login');
        exit;
    }
    include "Vista/Paginas/exportar_ganancia_pdf.php";
    exit;
}
if (isset($_GET['pagina']) && $_GET['pagina'] === 'EnviardeContacto') {
    include "Vista/Paginas/EnviardeContacto.php";
    exit;
}

$plantilla = new ControladorPlantilla();
$plantilla->cargarPlantilla();
