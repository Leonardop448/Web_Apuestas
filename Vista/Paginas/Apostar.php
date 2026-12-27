<?php
if (!isset($_SESSION['id']) || !isset($_SESSION['privilegios']) || !in_array($_SESSION['privilegios'], ['usuario', 'admin'], true)) {
    echo "<script>window.location.href = 'index.php?pagina=Login';</script>";
    exit();
}

$mensajeApuesta = null;
$tipoMensaje = null;
$idCarreraSeleccionada = null;

// Mostrar mensaje si viene desde una redirección exitosa
if (isset($_GET['apuesta']) && $_GET['apuesta'] === 'ok') {
    $mensajeApuesta = "✅ Apuesta registrada correctamente.";
    $tipoMensaje = "success";
}

// Procesar formulario
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!FormularioControlador::verificarCsrf()) {
        $mensajeApuesta = "Error de seguridad (CSRF). Recarga la página e intenta nuevamente.";
        $tipoMensaje = "danger";
    } else {
        $idCarreraPost = filter_var($_POST['id_carrera'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($idCarreraPost !== false) {
            $idCarreraSeleccionada = $idCarreraPost;
        }

        if (isset($_POST['id_piloto'])) {
            $id_usuario = (int) $_SESSION['id'];
            $id_carrera = $idCarreraPost;
            $id_piloto = filter_var($_POST['id_piloto'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $tipo_apuesta = $_POST['tipo_apuesta'] ?? '';
            $monto = filter_var($_POST['monto'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1000]]);
            $categoria = is_string($_POST['categoria'] ?? null) ? trim($_POST['categoria']) : '';

            if (
                $id_carrera === false ||
                $id_piloto === false ||
                !in_array($tipo_apuesta, ['ganador', 'podio'], true) ||
                $monto === false ||
                $categoria === ''
            ) {
                $mensajeApuesta = "Datos de apuesta inválidos. Verifica la carrera, piloto, categoría, tipo y monto mínimo ($1.000).";
                $tipoMensaje = "danger";
            } else {
                // ✅ Calcular ganancia esperada
                $ganancia_esperada = ($tipo_apuesta === 'ganador') ? ($monto * 2) : ($monto * 1.4);

                // ✅ Registrar la apuesta (el modelo también verifica flujo, estado, piloto, categoría y saldo atómicamente)
                $respuesta = FormularioControlador::registrarApuesta(
                    $id_usuario,
                    $id_carrera,
                    $id_piloto,
                    $tipo_apuesta,
                    $monto,
                    $categoria,
                    $ganancia_esperada
                );

                if ($respuesta === "ok") {
                    echo "<script>window.location.href = '?pagina=Apostar&apuesta=ok';</script>";
                    exit();
                } else {
                    $mensajeApuesta = $respuesta;
                    $tipoMensaje = "danger";
                }
            }
        }
    }
}
?>

<title>Apostar</title>

<div class="container mt-5 mb-5">
    <div class="row justify-content-center">
        <div class="col-12 col-md-10 col-lg-8">
            <div class="card tarjeta-carreras shadow-lg rounded-4">
                <div class="card-header encabezado-carreras text-center">
                    <h2 class="fw-bold">Realiza tu apuesta</h2>
                </div>
                <div class="card-body p-4">

                    <?php if ($mensajeApuesta): ?>
                        <div id="alertaApuesta" class="alert alert-<?= htmlspecialchars($tipoMensaje, ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show"
                            role="alert">
                            <?= htmlspecialchars($mensajeApuesta, ENT_QUOTES, 'UTF-8') ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                        </div>
                    <?php endif; ?>

                    <!-- FORMULARIO DE CARRERAS -->
                    <form method="post">
                        <?= FormularioControlador::campoCsrf() ?>
                        <div class="mb-3">
                            <label for="id_carrera" class="form-label fw-bold">Selecciona una carrera:</label>
                            <select name="id_carrera" class="form-select" onchange="this.form.submit()" required>
                                <option value="">-- Elige una carrera --</option>
                                <?php
                                $carreras = FormularioControlador::obtenerCarrerasProgramadas();

                                $fmt = new IntlDateFormatter(
                                    'es_ES',
                                    IntlDateFormatter::FULL,
                                    IntlDateFormatter::SHORT,
                                    'America/Bogota'
                                );

                                foreach ($carreras as $carrera) {
                                    $carreraId = (int) $carrera['id'];
                                    $selected = ($idCarreraSeleccionada !== null && $idCarreraSeleccionada === $carreraId) ? "selected" : "";

                                    $fechaCarrera = new DateTime($carrera['fecha']);
                                    $fmt->setPattern("d 'de' MMMM 'de' Y");
                                    $fechaFormateada = $fmt->format($fechaCarrera);
                                    $horaFormateada = $fechaCarrera->format('h:i A');

                                    echo "<option value='{$carreraId}' $selected>" . htmlspecialchars($carrera['nombre'], ENT_QUOTES, 'UTF-8') . " - " . htmlspecialchars($fechaFormateada . " " . $horaFormateada, ENT_QUOTES, 'UTF-8') . "</option>";
                                }
                                ?>
                            </select>
                        </div>
                    </form>

                    <?php if ($idCarreraSeleccionada !== null): ?>
                        <?php
                        $datosCarrera = FormularioControlador::obtenerCarreraPorId($idCarreraSeleccionada);
                        if ($datosCarrera && $datosCarrera['estado'] === 'pendiente'):
                            $pilotos = FormularioControlador::obtenerPilotosPorCarrera($idCarreraSeleccionada);
                            $categorias = array_filter(array_map('trim', explode(',', $datosCarrera['categorias'] ?? '')));
                            ?>

                            <!-- Formulario principal de apuesta -->
                            <form method="post">
                                <?= FormularioControlador::campoCsrf() ?>
                                <input type="hidden" name="id_carrera" value="<?= htmlspecialchars((string) $idCarreraSeleccionada, ENT_QUOTES, 'UTF-8') ?>">

                                <div class="mb-3">
                                    <label class="form-label fw-bold">Categoría: "Una por apuesta"</label><br>
                                    <?php foreach ($categorias as $cat): ?>
                                        <?php
                                        $catId = 'cat_' . md5($cat);
                                        $catEsc = htmlspecialchars($cat, ENT_QUOTES, 'UTF-8');
                                        ?>
                                        <div class="form-check form-check-inline">
                                            <input class="form-check-input" type="radio" name="categoria" id="<?= $catId ?>"
                                                value="<?= $catEsc ?>" required>
                                            <label class="form-check-label" for="<?= $catId ?>"><?= $catEsc ?></label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Selecciona piloto:</label>
                                    <select name="id_piloto" class="form-select" required>
                                        <option value="">-- Selecciona piloto --</option>
                                        <?php foreach ($pilotos as $piloto): ?>
                                            <option value="<?= (int) $piloto['id'] ?>"><?= htmlspecialchars($piloto['nombre'], ENT_QUOTES, 'UTF-8') ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php if (isset($_SESSION['privilegios']) && $_SESSION['privilegios'] === 'admin'): ?>
                                        <p class="text-center small fw-bold mt-3 mb-0">
                                            ¿No encuentras tu piloto?
                                            <a href="?pagina=RegistrarPiloto" class="link-danger">Agregalo Aquí</a>
                                        </p>
                                    <?php endif; ?>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-bold">Tipo de apuesta:</label>
                                    <select name="tipo_apuesta" class="form-select" required>
                                        <option value="">-- Selecciona apuesta --</option>
                                        <option value="ganador">Gana (100% ganancia)</option>
                                        <option value="podio">Podio (40% ganancia)</option>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-bold">Monto a apostar:</label>
                                    <input type="number" class="form-control" name="monto" placeholder="Mínimo $1000" min="1000"
                                        step="1" required>
                                </div>

                                <div class="text-center mt-4">
                                    <button type="submit" class="btn btn-apuesta fw-bold">Realizar Apuesta</button>
                                </div>
                            </form>
                        <?php endif; ?>
                    <?php endif; ?>

                </div>
            </div>
        </div>
    </div>
</div>

<!-- JS para limpiar mensaje y quitar ?apuesta=ok de la URL -->
<script>
    document.addEventListener("DOMContentLoaded", function () {
        const alerta = document.getElementById("alertaApuesta");

        if (alerta) {
            setTimeout(() => {
                alerta.classList.remove("show");
                alerta.classList.add("fade");
                alerta.style.opacity = "0";

                setTimeout(() => {
                    alerta.remove();
                }, 500);

                const url = new URL(window.location.href);
                url.searchParams.delete("apuesta");
                window.history.replaceState({}, document.title, url.toString());
            }, 3000);
        }
    });
</script>