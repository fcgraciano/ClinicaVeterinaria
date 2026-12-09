<?php
header('Location: ../financeiro/index.php' . (empty($_GET) ? '' : '?' . http_build_query($_GET)));
exit;
