<?php
header('Location: ../tutores.php' . (empty($_GET) ? '' : '?' . http_build_query($_GET)));
exit;
