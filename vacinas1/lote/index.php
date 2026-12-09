<?php
header('Location: ../../vacinas/lote/index.php' . (empty($_GET) ? '' : '?' . http_build_query($_GET)));
exit;
