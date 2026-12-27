<?php
if (!isset($_SESSION['privilegios']) || $_SESSION['privilegios'] !== 'admin') {
    echo "<script>window.location.href = 'index.php?pagina=Login';</script>";
    exit();
}
?>
<title>Asignar Pilotos a una Carrera</title>

<div class="container mt-3">
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card tarjeta-carreras shadow-lg rounded-4">
                <div class="card-header encabezado-carreras text-center">
                    <h2 class="fw-bold">Asignar Pilotos a una Carrera</h2>
                </div>
                <div class="card-body">

                    <form method="post">
                        <?= FormularioControlador::campoCsrf() ?>
                        <!-- Selección de carrera -->
                        <div class="mb-3">
                            <label for="carrera" class="form-label fw-bold">Selecciona la carrera</label>
                            <select class="form-select" name="id_carrera" required>
                                <option value="">-- Elige una carrera --</option>
                                <?php
                                $carreras = FormularioControlador::obtenerCarrerasProgramadas();
                                if (empty($carreras)) {
                                    echo '<option value="" disabled>No hay carreras pendientes para asignar pilotos.</option>';
                                }
                                foreach ($carreras as $carrera) {
                                    echo '<option value="' . (int) $carrera['id'] . '">' . htmlspecialchars($carrera['nombre'], ENT_QUOTES, 'UTF-8') . ' - ' . htmlspecialchars($carrera['fecha'], ENT_QUOTES, 'UTF-8') . '</option>';
                                }
                                ?>
                            </select>
                        </div>

                        <!-- Selección de pilotos -->
                        <div class="mb-3">
                            <label class="form-label fw-bold">Selecciona los pilotos</label>
                            <?php
                            $pilotos = FormularioControlador::obtenerPilotos();
                            foreach ($pilotos as $piloto) {
                                $pilotoId = (int) $piloto['id'];
                                echo '<div class="form-check">
                  <input class="form-check-input" type="checkbox" name="pilotos[]" value="' . $pilotoId . '" id="piloto_' . $pilotoId . '">
                  <label class="form-check-label" for="piloto_' . $pilotoId . '">' . htmlspecialchars($piloto['nombre'], ENT_QUOTES, 'UTF-8') . '</label>
                </div>';
                            }
                            ?>
                        </div>

                        <!-- Botón de envío -->
                        <div class="text-center">
                            <button type="submit" class="btn btn-apuesta fw-bold px-5">Asignar
                                Pilotos</button>
                        </div>
                    </form>

                    <!-- Mensajes de respuesta -->
                    <?php
                    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pilotos'])) {
                        if (!FormularioControlador::verificarCsrf()) {
                            echo '<div class="alert alert-danger mt-3 text-center">Solicitud inválida (CSRF).</div>';
                        } else {
                            $idCarrera = filter_var($_POST['id_carrera'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                            $pilotosRaw = is_array($_POST['pilotos']) ? $_POST['pilotos'] : [];
                            $pilotosIds = array_values(array_filter(array_map(function ($p) {
                                return filter_var($p, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                            }, $pilotosRaw)));

                            if (!$idCarrera || empty($pilotosIds)) {
                                echo '<div class="alert alert-danger mt-3 text-center">Datos inválidos. Selecciona una carrera y al menos un piloto.</div>';
                            } else {
                                $respuesta = FormularioControlador::asignarPilotos($idCarrera, $pilotosIds);

                                if (isset($respuesta['exito']) && $respuesta['exito']) {
                                    echo '<div class="alert alert-success mt-3 text-center">Pilotos asignados correctamente.</div>';
                                }

                                if (!empty($respuesta['yaAsignados'])) {
                                    $nombresEscapados = array_map(function ($nombre) {
                                        return htmlspecialchars((string) $nombre, ENT_QUOTES, 'UTF-8');
                                    }, $respuesta['yaAsignados']);
                                    echo '<div class="alert alert-warning mt-3 text-center">';
                                    echo 'Los siguientes pilotos ya estaban asignados: <strong>' . implode(', ', $nombresEscapados) . '</strong>.';
                                    echo '</div>';
                                }

                                if (!$respuesta['exito'] && empty($respuesta['yaAsignados'])) {
                                    echo '<div class="alert alert-danger mt-3 text-center">No se pudo asignar ningún piloto.</div>';
                                }
                            }
                        }
                    }
                    ?>

                </div>
            </div>
        </div>
    </div>
</div>