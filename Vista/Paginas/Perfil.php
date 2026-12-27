<?php
if (!isset($_SESSION['email'])) {
    echo "<script>window.location.href = 'index.php?pagina=Login';</script>";
    exit;
}
?>

<title>Perfil</title>

<main class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="card tarjeta-carreras shadow-lg rounded-4">
                <div class="card-header encabezado-carreras text-center">
                    <h2 class="fw-bold">Perfil del Usuario</h2>
                </div>
                <div class="card-body p-4 text-center">
                    <div class="row mb-3">
                        <div class="col-12 fw-bold">Nombre:</div>
                        <div class="col-12 text-break"><?= htmlspecialchars($_SESSION['nombre'] ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-12 fw-bold">Cédula:</div>
                        <div class="col-12 text-break"><?= htmlspecialchars($_SESSION['cedula'] ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-12 fw-bold">Teléfono:</div>
                        <div class="col-12 text-break"><?= htmlspecialchars($_SESSION['telefono'] ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-12 fw-bold">Correo Electrónico:</div>
                        <div class="col-12 text-break"><?= htmlspecialchars($_SESSION['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-12 fw-bold">Fecha de Registro:</div>
                        <div class="col-12 text-break">
                            <?= htmlspecialchars($_SESSION['fecha_registro'] ?? "No disponible", ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-12 fw-bold">Saldo Actual:</div>
                        <div class="col-12 text-success fw-bold">
                            <?= '$' . number_format(FormularioControlador::obtenerSaldoUsuario($_SESSION['id'])); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>