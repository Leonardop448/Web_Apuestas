<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
session_unset();
session_destroy();
echo "<script>
  alert('Sesión cerrada correctamente');
  window.location.href = 'index.php?pagina=Inicio';
</script>";
exit;