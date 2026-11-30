<?php
require_once __DIR__ . '/../includes/autenticacao.php';
exigir_role(array('veterinario'));
require_once __DIR__ . '/../includes/conexao.php';
function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function pront_header($title='Prontuário') { include __DIR__.'/header.php'; }
function pront_footer(){ include __DIR__.'/footer.php'; }
function get_animal($id){ global $conexao; $st=mysqli_prepare($conexao,'SELECT * FROM animal WHERE id_animal=?'); mysqli_stmt_bind_param($st,'i',$id); mysqli_stmt_execute($st); $r=mysqli_stmt_get_result($st); return mysqli_fetch_assoc($r); }
?>