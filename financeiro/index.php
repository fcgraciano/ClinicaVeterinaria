<?php
// Funções compartilhadas pelas páginas do módulo Financeiro.
if (session_status() === PHP_SESSION_NONE) { session_start(); }

// Login: quando o grupo de Segurança entregar, ative a linha abaixo para exigir usuário admin/financeiro.
// require_once __DIR__ . '/proteger_financeiro.php';

// Conexão padrão do projeto (define $servidor, $usuario, $senha e $banco) e o $pdo usado nestas páginas.
require_once __DIR__ . '/../includes/conexao.php';
$pdo = new PDO("mysql:host=$servidor;dbname=$banco;charset=utf8mb4", $usuario, $senha, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

const MESES = ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho',
               'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

function h($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function reais($v): string { return 'R$ ' . number_format((float) $v, 2, ',', '.'); }
function dmy(string $d): string { return date('d/m/Y', strtotime($d)); }
function nomeMes(string $comp): string { return MESES[(int) substr($comp, 5, 2)] . ' de ' . substr($comp, 0, 4); }
function mesValido(string $m): bool { return (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m); }

function csrf(): string {
    if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
    return $_SESSION['csrf'];
}
function csrf_campo(): string { return '<input type="hidden" name="csrf" value="' . h(csrf()) . '">'; }
function csrf_ok(): bool { return hash_equals(csrf(), $_POST['csrf'] ?? ''); }

/** Mensagem que sobrevive a um redirecionamento. flash('texto') grava; flash() lê e apaga. */
function flash(?string $msg = null): ?string {
    if ($msg !== null) { $_SESSION['flash'] = $msg; return null; }
    $m = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $m;
}

function mesFechado(PDO $pdo, string $competencia): bool {
    $st = $pdo->prepare('SELECT 1 FROM fechamento_mensal WHERE competencia = ?');
    $st->execute([$competencia]);
    return (bool) $st->fetchColumn();
}

/** Previsto (vencimentos), recebido (entradas) e em aberto do período. */
function totaisMes(PDO $pdo, string $ini, string $fim): array {
    $st = $pdo->prepare(
        "SELECT
           COALESCE(SUM(CASE WHEN vencimento BETWEEN ? AND ? THEN valor END), 0) AS previsto,
           COALESCE(SUM(CASE WHEN recebido_em BETWEEN ? AND ? THEN valor END), 0) AS recebido,
           COALESCE(SUM(CASE WHEN vencimento BETWEEN ? AND ? AND recebido_em IS NULL THEN valor END), 0) AS aberto,
           COALESCE(SUM(CASE WHEN vencimento BETWEEN ? AND ? THEN 1 END), 0) AS qtd
         FROM contas_receber"
    );
    $st->execute([$ini, $fim, $ini, $fim, $ini, $fim, $ini, $fim]);
    return $st->fetch();
}
