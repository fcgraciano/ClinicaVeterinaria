<?php
header('Location: ../vacinas/index.php' . (empty($_GET) ? '' : '?' . http_build_query($_GET)));
exit;
