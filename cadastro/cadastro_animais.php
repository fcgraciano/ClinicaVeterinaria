<?php
header('Location: animais/index.php' . (empty($_GET) ? '' : '?' . http_build_query($_GET)));
exit;
