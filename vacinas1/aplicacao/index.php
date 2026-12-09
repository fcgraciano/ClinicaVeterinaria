<?php
header('Location: ../../vacinas/aplicacao.php' . (empty($_GET) ? '' : '?' . http_build_query($_GET)));
exit;
