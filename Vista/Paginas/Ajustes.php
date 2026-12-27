<title>Ajustes de Usuario</title>
<?php
$actualizarusuario = FormularioControlador::actualizarUsuario();
?>

<div class="container mt-5">
	<div class="card tarjeta-carreras shadow-lg rounded-4">
		<div class="card-header encabezado-carreras text-center">
			<h2 class="fw-bold">Ajustes de Usuario</h2>
		</div>

		<div class="card-body p-4">
			<form method="POST" class="text-center">
				<?= FormularioControlador::campoCsrf() ?>
				<div class="mb-3">
					<label class="form-label fw-bold" for="documento">Documento:</label>
					<input type="text" id="documento" name="documento" class="form-control text-center"
						value="<?= htmlspecialchars($_SESSION['cedula'] ?? '', ENT_QUOTES, 'UTF-8') ?>" readonly>
				</div>

				<div class="mb-3">
					<label class="form-label fw-bold" for="nombre">Nombre:</label>
					<input type="text" id="nombre" name="nombre" class="form-control text-center"
						value="<?= htmlspecialchars($_SESSION['nombre'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required>
				</div>

				<div class="mb-3">
					<label class="form-label fw-bold" for="email">Correo Electrónico:</label>
					<input type="email" id="email" name="email" class="form-control text-center"
						value="<?= htmlspecialchars($_SESSION['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
				</div>

				<div class="mb-4">
					<label class="form-label fw-bold" for="telefono">Teléfono:</label>
					<input type="number" id="telefono" name="telefono" class="form-control text-center"
						value="<?= htmlspecialchars($_SESSION['telefono'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required>
				</div>
				<hr class="my-4">
				<h5 class="card-header encabezado-carreras text-center fw-bold">Cambiar Contraseña</h5>

				<div class="mb-3">
					<label class="form-label fw-bold" for="actual">Contraseña Actual:</label>
					<input type="password" id="actual" name="actual" class="form-control text-center">
				</div>

				<div class="mb-3">
					<label class="form-label fw-bold" for="nueva">Nueva Contraseña:</label>
					<input type="password" id="nueva" name="nueva" class="form-control text-center">
				</div>

				<div class="mb-3">
					<label class="form-label fw-bold" for="repetir">Repetir Nueva Contraseña:</label>
					<input type="password" id="repetir" name="repetir" class="form-control text-center">
				</div>
				<label class="form-label" for="">* Documento o cedula no esta permitido
					cambiarse</label><br>
				<button type="submit" class="btn btn-apuesta fw-bold px-4">Actualizar</button>

				<?php
				if ($actualizarusuario >= 1) {
					echo "<script>
						if (window.confirm('Se han actualizado los datos, inicia sesión nuevamente')) {
							window.location.replace('index.php?pagina=Salir');
						}
					</script>";
				}
				?>
			</form>
		</div>
	</div>
</div>
<script>
	document.querySelector("form").addEventListener("submit", function (e) {
		const nueva = document.getElementById("nueva").value;
		const repetir = document.getElementById("repetir").value;

		if (nueva && nueva !== repetir) {
			e.preventDefault();
			alert("Las nuevas contraseñas no coinciden.");
		}
	});
</script>