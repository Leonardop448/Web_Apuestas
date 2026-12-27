<?php

include("Modelo/Formularios.Modelo.php");
require_once 'Vista/Paginas/EnviarCorreo.php'; // Ruta al nuevo archivo

class FormularioControlador
{
    /// INICIAR SESION SEGURA
    public static function iniciarSesionSegura()
    {
        if (session_status() === PHP_SESSION_NONE) {
            $esHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);

            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'secure' => $esHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }
    }

    /// CSRF HELPERS
    public static function generarTokenCsrf()
    {
        self::iniciarSesionSegura();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public static function campoCsrf()
    {
        $token = self::generarTokenCsrf();
        return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
    }

    public static function verificarCsrf($token = null)
    {
        self::iniciarSesionSegura();
        $token = $token ?? ($_POST['csrf_token'] ?? '');
        if (empty($_SESSION['csrf_token']) || !is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
            return false;
        }
        return true;
    }

    /// RATE LIMITING PARA LOGIN (CWE-307)
    private static function obtenerRutaRateLimit($clave)
    {
        return rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'racestake_rl_' . hash('sha256', $clave) . '.json';
    }

    private static function verificarBloqueoClave($clave, $maxIntentos, $ventanaSegundos)
    {
        $ahora = time();
        $ruta = self::obtenerRutaRateLimit($clave);
        if (is_file($ruta)) {
            $contenido = @file_get_contents($ruta);
            $datos = $contenido ? json_decode($contenido, true) : null;
            if (is_array($datos)) {
                $intentos = array_values(array_filter($datos['intentos'] ?? [], function ($ts) use ($ahora, $ventanaSegundos) {
                    return is_int($ts) && ($ahora - $ts) < $ventanaSegundos;
                }));
                if (count($intentos) >= $maxIntentos) {
                    return true;
                }
            }
        }
        return false;
    }

    private static function verificarBloqueoLogin($email)
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $ventana = 900; // 15 minutos

        if (self::verificarBloqueoClave('login_user|' . $ip . '|' . $email, 5, $ventana)) {
            return true;
        }
        if (self::verificarBloqueoClave('login_ip|' . $ip, 20, $ventana)) {
            return true;
        }
        if (!empty($_SESSION['login_intentos']) && count(array_filter($_SESSION['login_intentos'], fn($ts) => (time() - $ts) < $ventana)) >= 5) {
            return true;
        }
        return false;
    }

    private static function registrarIntentoFallidoClave($clave, $ventanaSegundos)
    {
        $ahora = time();
        $ruta = self::obtenerRutaRateLimit($clave);
        $fp = @fopen($ruta, 'c+');
        if ($fp) {
            if (@flock($fp, LOCK_EX)) {
                $contenido = stream_get_contents($fp);
                $datos = $contenido ? json_decode($contenido, true) : [];
                $intentos = array_values(array_filter($datos['intentos'] ?? [], function ($ts) use ($ahora, $ventanaSegundos) {
                    return is_int($ts) && ($ahora - $ts) < $ventanaSegundos;
                }));
                $intentos[] = $ahora;
                ftruncate($fp, 0);
                rewind($fp);
                fwrite($fp, json_encode(['intentos' => $intentos]));
                fflush($fp);
                @flock($fp, LOCK_UN);
            }
            fclose($fp);
        }
    }

    private static function registrarIntentoFallidoLogin($email)
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $ventana = 900;
        self::registrarIntentoFallidoClave('login_user|' . $ip . '|' . $email, $ventana);
        self::registrarIntentoFallidoClave('login_ip|' . $ip, $ventana);

        $sesionIntentos = array_filter($_SESSION['login_intentos'] ?? [], fn($ts) => (time() - $ts) < $ventana);
        $sesionIntentos[] = time();
        $_SESSION['login_intentos'] = array_values($sesionIntentos);
    }

    private static function limpiarIntentosLogin($email)
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $ruta = self::obtenerRutaRateLimit('login_user|' . $ip . '|' . $email);
        if (is_file($ruta)) {
            @unlink($ruta);
        }
        unset($_SESSION['login_intentos']);
    }

    /// REGISTRAR USUARIO
    static public function registrarUsuario()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nombre'])) {
            if (!self::verificarCsrf()) {
                return null;
            }
            if (
                isset($_POST["contrasena"], $_POST["cedula"], $_POST["telefono"], $_POST["email"]) &&
                preg_match('/^[a-zA-ZñÑáéíóúÁÉÍÓÚ ]+$/', $_POST["nombre"]) &&
                preg_match('/^[0-9a-zA-Z@#\-_$%^&+=§!? ]{6,50}$/', $_POST["contrasena"]) &&
                preg_match('/^[0-9]+$/', $_POST["cedula"]) &&
                preg_match('/^[0-9]+$/', $_POST["telefono"]) &&
                filter_var(trim($_POST["email"]), FILTER_VALIDATE_EMAIL) &&
                preg_match('/^[^0-9][a-zA-Z0-9_]+([.][a-zA-Z0-9_]+)*[@][a-zA-Z0-9_]+([.][a-zA-Z0-9_]+)*[.][a-zA-Z]{2,4}$/', $_POST["email"])
            ) {
                $nombre = ucwords(trim($_POST["nombre"]));
                $pass = password_hash($_POST["contrasena"], PASSWORD_BCRYPT);
                $cedula = $_POST["cedula"];
                $tel = $_POST["telefono"];
                $email = mb_strtolower(trim($_POST["email"]));

                $datos = array($nombre, $pass, $cedula, $tel, $email);

                $respuesta = ModeloFormularios::registroUsuarios($datos);

                if ($respuesta && isset($respuesta["id"]) && isset($respuesta["tokenUsuario"])) {
                    // ✅ Enviar correo con token
                    EnviarCorreo::enviarActivacion($nombre, $email, $respuesta["tokenUsuario"]);
                }

                return $respuesta;
            }
        }
    }

    /// LOGIN DE USUARIO
    static public function ingreso()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['email'], $_POST['contrasena'])) {
            if (!self::verificarCsrf()) {
                echo '<div class="alert alert-danger">Solicitud inválida. Recarga la página e intenta nuevamente.</div>';
                return;
            }

            $email = mb_strtolower(trim($_POST["email"]));

            if (self::verificarBloqueoLogin($email)) {
                echo '<div class="alert alert-danger">Demasiados intentos fallidos. Intenta nuevamente en unos minutos.</div>';
                return;
            }

            // Validar formato de campos
            $formatoValido = is_string($_POST["contrasena"]) &&
                preg_match('/^[0-9a-zA-Z@#\-_$%^&+=§!? ]{6,50}$/', $_POST["contrasena"]) &&
                preg_match('/^[^0-9][a-zA-Z0-9_]+([.][a-zA-Z0-9_]+)*[@][a-zA-Z0-9_]+([.][a-zA-Z0-9_]+)*[.][a-zA-Z]{2,4}$/', $email);

            // Hash ficticio para evitar diferencias observables de tiempo (CWE-204)
            $hashFicticio = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

            if ($formatoValido) {
                $resultado = ModeloFormularios::verificarUsuarios([$email]);
            } else {
                $resultado = false;
            }

            $hashAlmacenado = ($resultado && isset($resultado["contrasena"])) ? $resultado["contrasena"] : $hashFicticio;
            $passwordValida = password_verify((string) $_POST["contrasena"], $hashAlmacenado);

            if ($resultado && strtolower($resultado["email"]) === $email && $passwordValida) {
                if ($resultado["activo"] == 0) {
                    echo '<div class="alert alert-warning">Tu cuenta aún no ha sido activada. Revisa tu correo para activarla.</div>';
                    return;
                }

                // Limpiar intentos fallidos y regenerar ID de sesión (CWE-384)
                self::limpiarIntentosLogin($email);
                session_regenerate_id(true);
                unset($_SESSION['csrf_token']);
                self::generarTokenCsrf();

                $_SESSION['id'] = $resultado['id'];
                $_SESSION['cedula'] = $resultado["cedula"];
                $_SESSION['nombre'] = $resultado["nombre"];
                $_SESSION['privilegios'] = $resultado["privilegios"];
                $_SESSION['tokenUsuario'] = $resultado["tokenUsuario"];
                $_SESSION['email'] = $resultado["email"];
                $_SESSION['telefono'] = $resultado["telefono"];
                $_SESSION['fecha_registro'] = $resultado["fecha_registro"];
                $_SESSION['saldo'] = $resultado["saldo"];

                echo "<script>window.location.replace('index.php?pagina=Perfil');</script>";
                exit;
            }

            self::registrarIntentoFallidoLogin($email);
            echo '<div class="alert alert-danger">Correo electrónico o contraseña incorrectos.</div>';
        }
    }


    /// VERIFICAR RECARGA
    static public function verificarRecargar()
    {
        echo '<script>
    if(window.history.replaceState){
        window.history.replaceState(null, null, window.location.href);
    }
</script>';

        if (!isset($_SESSION['privilegios']) || $_SESSION['privilegios'] !== 'admin') {
            echo '<div class="alert alert-danger">Acceso no autorizado.</div>';
            return null;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cedula'])) {
            if (!self::verificarCsrf()) {
                echo '<div class="alert alert-danger">Solicitud inválida (CSRF).</div>';
                return null;
            }

            $cantidad = filter_var($_POST["cantidad"] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            if (
                preg_match('/^[0-9]+$/', $_POST["cedula"]) &&
                $cantidad !== false
            ) {
                $cedula = $_POST["cedula"];

                $resultado = ModeloFormularios::verificarRecargas(array($cedula, $cantidad));

                if (isset($resultado["token"])) {
                    $nonce = bin2hex(random_bytes(16));
                    $_SESSION['recarga_pendiente'] = [
                        'nonce' => $nonce,
                        'token' => $resultado["token"],
                        'cantidad' => $cantidad,
                        'expira' => time() + 300,
                    ];

                    unset($resultado["token"]);
                    $resultado["nonce"] = $nonce;
                    $resultado["cantidad"] = $cantidad;

                    return $resultado;
                }
            } else {
                echo '<div class="alert alert-danger">Usuario no existe o cantidad inválida.</div>';
            }
        }

        return null;
    }

    /// HACER RECARGA
    static public function recargar()
    {
        echo '<script>
        if(window.history.replaceState){
            window.history.replaceState(null, null, window.location.href);
        }
    </script>';

        if (!isset($_SESSION['privilegios']) || $_SESSION['privilegios'] !== 'admin' || !isset($_SESSION['nombre'])) {
            echo '<div class="alert alert-danger">Acceso no autorizado.</div>';
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['recarga_nonce'])) {
            if (!self::verificarCsrf()) {
                echo '<div class="alert alert-danger">Solicitud inválida (CSRF).</div>';
                return;
            }

            $pendiente = $_SESSION['recarga_pendiente'] ?? null;
            $noncePost = $_POST['recarga_nonce'];

            if (
                !is_array($pendiente) ||
                !is_string($noncePost) ||
                !hash_equals($pendiente['nonce'], $noncePost) ||
                time() > (int) $pendiente['expira']
            ) {
                unset($_SESSION['recarga_pendiente']);
                echo '<div class="alert alert-danger">La verificación de recarga expiró o no es válida. Verifica nuevamente.</div>';
                return;
            }

            // Consumir nonce de un solo uso inmediatamente
            unset($_SESSION['recarga_pendiente']);

            $token = $pendiente['token'];
            $cantidad = filter_var($pendiente['cantidad'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $gestor = $_SESSION['nombre'];

            if (
                preg_match('/^[0-9A-Z]+$/', $token) &&
                $cantidad !== false
            ) {
                $resultado = ModeloFormularios::recargas(array(
                    "tokenUsuario" => $token,
                    "cantidad" => $cantidad,
                    "gestor" => $gestor
                ));

                if ($resultado === true) {
                    $cantidadFormateada = htmlspecialchars(number_format($cantidad), ENT_QUOTES, 'UTF-8');
                    echo "<div class='alert alert-success alert-dismissible fade show' role='alert' id='alertaRecarga'>
            Su recarga por <strong>$$cantidadFormateada</strong> fue exitosa!!
            <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
        </div>";

                    echo "<script>
        setTimeout(function() {
            window.location.reload();
        }, 1000);
    </script>";

                    exit;
                } else {
                    echo '<div class="alert alert-danger">No se pudo realizar la recarga!!!</div>';
                }
            } else {
                echo '<div class="alert alert-danger">Datos no válidos o sesión sin nombre de usuario.</div>';
            }
        }
    }





    /// BALANCE
    static public function balance()
    {
        if (isset($_SESSION['tokenUsuario'])) {
            if (preg_match('/^[0-9A-Z ]+$/', $_SESSION['tokenUsuario'])) {
                $token = $_SESSION['tokenUsuario'];
                return ModeloFormularios::balances(array($token));
            }
        }
    }

    // MOVIMIENTOS - ahora recibe token, pagina y porPagina
    public static function movimiento($tokenUsuario, $pagina = 1, $porPagina = 3)
    {
        // Preparamos los parámetros para el modelo
        $datos = [$tokenUsuario, $pagina, $porPagina];

        // Llamamos al modelo y devolvemos el resultado
        return ModeloFormularios::movimientos($datos);
    }

    // CONTAR MOVIMIENTOS - recibe solo token
    public static function contarMovimiento($tokenUsuario)
    {
        $datos = [$tokenUsuario];
        return ModeloFormularios::contarMovimientos($datos);
    }

    /// ACTUALIZAR USUARIO
    static public function actualizarUsuario()
    {
        if ($_SERVER["REQUEST_METHOD"] === "POST") {
            if (!isset($_SESSION["tokenUsuario"], $_SESSION["email"])) {
                return 0;
            }

            if (!self::verificarCsrf()) {
                echo "<div class='alert alert-danger mt-3'>Solicitud inválida (CSRF).</div>";
                return 0;
            }

            $nombre = trim($_POST["nombre"] ?? "");
            $telefono = trim($_POST["telefono"] ?? "");
            $email = mb_strtolower(trim($_POST["email"] ?? ""));
            $token = $_SESSION["tokenUsuario"];

            if (
                !preg_match('/^[a-zA-ZñÑáéíóúÁÉÍÓÚ ]+$/', $nombre) ||
                !preg_match('/^[0-9]+$/', $telefono) ||
                !filter_var($email, FILTER_VALIDATE_EMAIL)
            ) {
                echo "<div class='alert alert-danger mt-3'>Datos inválidos. Verifica el nombre, teléfono y correo electrónico.</div>";
                return 0;
            }

            $actualizados = ModeloFormularios::actualizarUsuarios([$nombre, $telefono, $email, $token]);
            if ($actualizados >= 1) {
                $_SESSION["nombre"] = $nombre;
                $_SESSION["telefono"] = $telefono;
                $_SESSION["email"] = $email;
            }

            // Comprobar si se desea cambiar contraseña
            if (!empty($_POST["actual"]) && !empty($_POST["nueva"]) && !empty($_POST["repetir"])) {

                // Validar que las nuevas coincidan
                if ($_POST["nueva"] !== $_POST["repetir"]) {
                    echo "<div class='alert alert-danger mt-3'>Las nuevas contraseñas no coinciden.</div>";
                    return 0;
                }

                if (!preg_match('/^[0-9a-zA-Z@#\-_$%^&+=§!? ]{6,50}$/', $_POST["nueva"])) {
                    echo "<div class='alert alert-danger mt-3'>La nueva contraseña debe tener entre 6 y 50 caracteres válidos.</div>";
                    return 0;
                }

                // Traer contraseña actual desde BD
                $datosUsuario = ModeloFormularios::verificarUsuarios([$_SESSION["email"]]);

                if (!$datosUsuario || !password_verify($_POST["actual"], $datosUsuario["contrasena"])) {
                    echo "<div class='alert alert-danger mt-3'>La contraseña actual no es correcta.</div>";
                    return 0;
                }

                // Nueva contraseña encriptada
                $nuevaHash = password_hash($_POST["nueva"], PASSWORD_DEFAULT);
                $actualizadoPass = ModeloFormularios::actualizarContrasena($token, $nuevaHash);

                if ($actualizadoPass) {
                    echo "<div class='alert alert-success mt-3'>Contraseña actualizada correctamente.</div>";
                } else {
                    echo "<div class='alert alert-danger mt-3'>Error al actualizar la contraseña.</div>";
                }
            }

            return $actualizados;
        }

        return 0;
    }




    public static function crearCarrera($nombre, $fecha, $categorias)
    {
        if (!isset($_SESSION['privilegios']) || $_SESSION['privilegios'] !== 'admin') {
            return "error";
        }
        return ModeloFormularios::crearCarrera($nombre, $fecha, $categorias);
    }




    static public function registrarPiloto($nombre)
    {
        if (!isset($_SESSION['privilegios']) || $_SESSION['privilegios'] !== 'admin') {
            return "error";
        }
        return ModeloFormularios::registrarPiloto($nombre);
    }





    static public function obtenerPilotos()
    {
        return ModeloFormularios::obtenerPilotos();
    }




    static public function asignarPilotos($carreraId, $pilotos)
    {
        if (!isset($_SESSION['privilegios']) || $_SESSION['privilegios'] !== 'admin') {
            return ['exito' => false, 'yaAsignados' => []];
        }
        return ModeloFormularios::asignarPilotos($carreraId, $pilotos);
    }




    static public function obtenerCarrerasProgramadas()
    {
        return ModeloFormularios::carrerasPorEstado('pendiente');
    }




    static public function obtenerPilotosPorCarrera($idCarrera)
    {
        return ModeloFormularios::pilotosDeCarrera($idCarrera);
    }




    public static function registrarApuesta($id_usuario, $id_carrera, $id_piloto, $tipo_apuesta, $monto, $categoria, $ganancia_esperada)
    {
        return ModeloFormularios::registrarApuesta($id_usuario, $id_carrera, $id_piloto, $tipo_apuesta, $monto, $categoria, $ganancia_esperada);
    }


    static public function obtenerCarrerasFinalizadas()
    {
        $stmt = (new Conexion())->conectar()->prepare("SELECT * FROM carreras WHERE estado = 'finalizada' ORDER BY fecha DESC");
        $stmt->execute();
        return $stmt->fetchAll();
    }

    static public function obtenerGanadoresCarrera($idCarrera)
    {
        $stmt = (new Conexion())->conectar()->prepare("
        SELECT p.nombre, r.posicion
        FROM resultados_carrera r
        JOIN pilotos p ON p.id = r.id_piloto
        WHERE r.id_carrera = :id
        ORDER BY r.posicion ASC
    ");
        $stmt->bindParam(":id", $idCarrera, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }


    public static function obtenerSaldoUsuario($id_usuario)
    {
        return ModeloFormularios::obtenerSaldo($id_usuario);
    }

    public static function actualizarSaldoUsuario($id_usuario, $nuevoSaldo)
    {
        return ModeloFormularios::actualizarSaldo($id_usuario, $nuevoSaldo);
    }

    // Registrar movimiento de apuestas en Movimientos
    static public function registrarMovimiento($descripcion, $fecha, $egreso, $token, $gestor)
    {
        return ModeloFormularios::insertarMovimiento($descripcion, $fecha, $egreso, 0, $token, $gestor);
    }


    public static function obtenerCarreraPorId($id)
    {
        return ModeloFormularios::obtenerCarreraPorId($id);
    }


    public static function obtenerCarrerasConResultados()
    {
        return ModeloFormularios::obtenerCarrerasConResultados();
    }


    public static function obtenerResultadosPorCarreraYCategorias($id_carrera)
    {
        return ModeloFormularios::obtenerResultadosPorCarreraYCategorias($id_carrera);
    }

















}
