<?php
/**
 * Conexão com o banco de dados (MySQL/MariaDB) usando PDO.
 * Ajuste as constantes abaixo com os dados do seu servidor.
 */
const DB_HOST = 'localhost';
const DB_PORT = '3306';
const DB_NAME = 'clinica_veterinaria';
const DB_USER = 'root';
const DB_PASS = '';

function conectar(): PDO
{
    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';

    return new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
}
