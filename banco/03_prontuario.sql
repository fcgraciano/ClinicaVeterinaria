-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Tempo de geração: 30/11/2026 às 17:44
-- Versão do servidor: 10.4.32-MariaDB
-- Versão do PHP: 8.2.12

USE patas_db;

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Banco de dados: `patas_db`
--

-- --------------------------------------------------------

--
-- Estrutura para tabela `alergia`
--

CREATE TABLE IF NOT EXISTS `alergia` (
  `id_alergia` int(11) NOT NULL,
  `descricao_alergia` varchar(120) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `animal`
--

CREATE TABLE IF NOT EXISTS `animal` (
  `id_animal` int(11) NOT NULL,
  `nome` varchar(80) NOT NULL,
  `especie` varchar(40) NOT NULL,
  `raca` varchar(40) DEFAULT NULL,
  `data_nascimento` date DEFAULT NULL,
  `nome_tutor` varchar(80) NOT NULL,
  `telefone_tutor` varchar(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `animal_alergia`
--

CREATE TABLE IF NOT EXISTS `animal_alergia` (
  `id_animal` int(11) NOT NULL,
  `id_alergia` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `animal_medicamento`
--

CREATE TABLE IF NOT EXISTS `animal_medicamento` (
  `id_animal` int(11) NOT NULL,
  `id_medicamento` int(11) NOT NULL,
  `data_uso` date NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `consulta`
--

CREATE TABLE IF NOT EXISTS `consulta` (
  `id_consulta` int(11) NOT NULL,
  `id_animal` int(11) NOT NULL,
  `id_veterinario` int(11) NOT NULL,
  `data_consulta` datetime NOT NULL,
  `diagnostico` varchar(500) DEFAULT NULL,
  `procedimento` varchar(300) DEFAULT NULL,
  `local_atendimento` varchar(80) NOT NULL DEFAULT 'Clínica'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `log_alteracao_consulta`
--

CREATE TABLE IF NOT EXISTS `log_alteracao_consulta` (
  `id_log` int(11) NOT NULL,
  `id_consulta` int(11) NOT NULL,
  `id_veterinario` int(11) NOT NULL,
  `data_alteracao` datetime NOT NULL,
  `tipo_alteracao` varchar(120) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `medicamento`
--

CREATE TABLE IF NOT EXISTS `medicamento` (
  `id_medicamento` int(11) NOT NULL,
  `nome_medicamento` varchar(80) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `peso`
--

CREATE TABLE IF NOT EXISTS `peso` (
  `id_peso` int(11) NOT NULL,
  `id_animal` int(11) NOT NULL,
  `peso_kg` decimal(6,2) NOT NULL,
  `data_peso` date NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `vacinacao`
--

CREATE TABLE IF NOT EXISTS `vacinacao` (
  `id_vacinacao` int(11) NOT NULL,
  `id_animal` int(11) NOT NULL,
  `nome_vacina` varchar(80) NOT NULL,
  `data_vacina` date NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `veterinario`
--

CREATE TABLE IF NOT EXISTS `veterinario` (
  `id_veterinario` int(11) NOT NULL,
  `nome` varchar(80) NOT NULL,
  `login` varchar(30) NOT NULL,
  `senha` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Índices para tabelas despejadas
--

--
-- Índices de tabela `alergia`
--
ALTER TABLE `alergia`
  ADD PRIMARY KEY IF NOT EXISTS (`id_alergia`),
  ADD UNIQUE KEY IF NOT EXISTS `descricao_alergia` (`descricao_alergia`);

--
-- Índices de tabela `animal`
--
ALTER TABLE `animal`
  ADD PRIMARY KEY IF NOT EXISTS (`id_animal`);

--
-- Índices de tabela `animal_alergia`
--
ALTER TABLE `animal_alergia`
  ADD PRIMARY KEY IF NOT EXISTS (`id_animal`,`id_alergia`),
  ADD KEY IF NOT EXISTS `fk_animal_alergia_alergia` (`id_alergia`);

--
-- Índices de tabela `animal_medicamento`
--
ALTER TABLE `animal_medicamento`
  ADD PRIMARY KEY IF NOT EXISTS (`id_animal`,`id_medicamento`,`data_uso`),
  ADD KEY IF NOT EXISTS `fk_animal_medicamento_medicamento` (`id_medicamento`);

--
-- Índices de tabela `consulta`
--
ALTER TABLE `consulta`
  ADD PRIMARY KEY IF NOT EXISTS (`id_consulta`),
  ADD KEY IF NOT EXISTS `fk_consulta_animal` (`id_animal`),
  ADD KEY IF NOT EXISTS `fk_consulta_veterinario` (`id_veterinario`);

--
-- Índices de tabela `log_alteracao_consulta`
--
ALTER TABLE `log_alteracao_consulta`
  ADD PRIMARY KEY IF NOT EXISTS (`id_log`),
  ADD KEY IF NOT EXISTS `fk_log_consulta` (`id_consulta`),
  ADD KEY IF NOT EXISTS `fk_log_veterinario` (`id_veterinario`);

--
-- Índices de tabela `medicamento`
--
ALTER TABLE `medicamento`
  ADD PRIMARY KEY IF NOT EXISTS (`id_medicamento`),
  ADD UNIQUE KEY IF NOT EXISTS `nome_medicamento` (`nome_medicamento`);

--
-- Índices de tabela `peso`
--
ALTER TABLE `peso`
  ADD PRIMARY KEY IF NOT EXISTS (`id_peso`),
  ADD KEY IF NOT EXISTS `fk_peso_animal` (`id_animal`);

--
-- Índices de tabela `vacinacao`
--
ALTER TABLE `vacinacao`
  ADD PRIMARY KEY IF NOT EXISTS (`id_vacinacao`),
  ADD KEY IF NOT EXISTS `fk_vacinacao_animal` (`id_animal`);

--
-- Índices de tabela `veterinario`
--
ALTER TABLE `veterinario`
  ADD PRIMARY KEY IF NOT EXISTS (`id_veterinario`),
  ADD UNIQUE KEY IF NOT EXISTS `login` (`login`);

--
-- Restrições para tabelas despejadas
--

--
-- IDs gerados ao inserir registros pelo prontuário
--
ALTER TABLE `alergia`
  MODIFY `id_alergia` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `consulta`
  MODIFY `id_consulta` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `peso`
  MODIFY `id_peso` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `vacinacao`
  MODIFY `id_vacinacao` int(11) NOT NULL AUTO_INCREMENT;

--
-- Restrições para tabelas `animal_alergia`
--
ALTER TABLE `animal_alergia`
  ADD CONSTRAINT `fk_animal_alergia_alergia` FOREIGN KEY IF NOT EXISTS `fk_animal_alergia_alergia` (`id_alergia`) REFERENCES `alergia` (`id_alergia`),
  ADD CONSTRAINT `fk_animal_alergia_animal` FOREIGN KEY IF NOT EXISTS `fk_animal_alergia_animal` (`id_animal`) REFERENCES `animal` (`id_animal`);

--
-- Restrições para tabelas `animal_medicamento`
--
ALTER TABLE `animal_medicamento`
  ADD CONSTRAINT `fk_animal_medicamento_animal` FOREIGN KEY IF NOT EXISTS `fk_animal_medicamento_animal` (`id_animal`) REFERENCES `animal` (`id_animal`),
  ADD CONSTRAINT `fk_animal_medicamento_medicamento` FOREIGN KEY IF NOT EXISTS `fk_animal_medicamento_medicamento` (`id_medicamento`) REFERENCES `medicamento` (`id_medicamento`);

--
-- Restrições para tabelas `consulta`
--
ALTER TABLE `consulta`
  ADD CONSTRAINT `fk_consulta_animal` FOREIGN KEY IF NOT EXISTS `fk_consulta_animal` (`id_animal`) REFERENCES `animal` (`id_animal`),
  ADD CONSTRAINT `fk_consulta_veterinario` FOREIGN KEY IF NOT EXISTS `fk_consulta_veterinario` (`id_veterinario`) REFERENCES `veterinario` (`id_veterinario`);

--
-- Restrições para tabelas `log_alteracao_consulta`
--
ALTER TABLE `log_alteracao_consulta`
  ADD CONSTRAINT `fk_log_consulta` FOREIGN KEY IF NOT EXISTS `fk_log_consulta` (`id_consulta`) REFERENCES `consulta` (`id_consulta`),
  ADD CONSTRAINT `fk_log_veterinario` FOREIGN KEY IF NOT EXISTS `fk_log_veterinario` (`id_veterinario`) REFERENCES `veterinario` (`id_veterinario`);

--
-- Restrições para tabelas `peso`
--
ALTER TABLE `peso`
  ADD CONSTRAINT `fk_peso_animal` FOREIGN KEY IF NOT EXISTS `fk_peso_animal` (`id_animal`) REFERENCES `animal` (`id_animal`);

--
-- Restrições para tabelas `vacinacao`
--
ALTER TABLE `vacinacao`
  ADD CONSTRAINT `fk_vacinacao_animal` FOREIGN KEY IF NOT EXISTS `fk_vacinacao_animal` (`id_animal`) REFERENCES `animal` (`id_animal`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
