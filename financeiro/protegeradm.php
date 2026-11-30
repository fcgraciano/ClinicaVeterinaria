
<?php

require_once __DIR__ . "/proteger.php";

if (($_SESSION['usuario_tipo'] ?? '') !== 'admin') {

    http_response_code(403);

    exit("Acesso restrito ao administrador!");

}

?>
