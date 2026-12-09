USE patas_db;

CREATE TABLE IF NOT EXISTS `alergia` (
  `id_alergia` int(11) NOT NULL AUTO_INCREMENT,
  `descricao_alergia` varchar(120) NOT NULL,
  PRIMARY KEY (`id_alergia`),
  UNIQUE KEY `descricao_alergia` (`descricao_alergia`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `animal_alergia` (
  `id_animal` int(11) NOT NULL,
  `id_alergia` int(11) NOT NULL,
  PRIMARY KEY (`id_animal`,`id_alergia`),
  KEY `fk_animal_alergia_alergia` (`id_alergia`),
  CONSTRAINT `fk_animal_alergia_alergia` FOREIGN KEY (`id_alergia`) REFERENCES `alergia` (`id_alergia`),
  CONSTRAINT `fk_animal_alergia_animal` FOREIGN KEY (`id_animal`) REFERENCES `animais` (`Animalid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `medicamento` (
  `id_medicamento` int(11) NOT NULL,
  `nome_medicamento` varchar(80) NOT NULL,
  PRIMARY KEY (`id_medicamento`),
  UNIQUE KEY `nome_medicamento` (`nome_medicamento`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `animal_medicamento` (
  `id_animal` int(11) NOT NULL,
  `id_medicamento` int(11) NOT NULL,
  `data_uso` date NOT NULL,
  PRIMARY KEY (`id_animal`,`id_medicamento`,`data_uso`),
  KEY `fk_animal_medicamento_medicamento` (`id_medicamento`),
  CONSTRAINT `fk_animal_medicamento_animal` FOREIGN KEY (`id_animal`) REFERENCES `animais` (`Animalid`),
  CONSTRAINT `fk_animal_medicamento_medicamento` FOREIGN KEY (`id_medicamento`) REFERENCES `medicamento` (`id_medicamento`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `consulta` (
  `id_consulta` int(11) NOT NULL AUTO_INCREMENT,
  `id_animal` int(11) NOT NULL,
  `id_veterinario` INT UNSIGNED NOT NULL,
  `data_consulta` datetime NOT NULL,
  `diagnostico` varchar(500) DEFAULT NULL,
  `procedimento` varchar(300) DEFAULT NULL,
  `local_atendimento` varchar(80) NOT NULL DEFAULT 'Clínica',
  PRIMARY KEY (`id_consulta`),
  KEY `fk_consulta_animal` (`id_animal`),
  KEY `fk_consulta_veterinario` (`id_veterinario`),
  CONSTRAINT `fk_consulta_animal` FOREIGN KEY (`id_animal`) REFERENCES `animais` (`Animalid`),
  CONSTRAINT `fk_consulta_veterinario` FOREIGN KEY (`id_veterinario`) REFERENCES `usuarios` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `log_alteracao_consulta` (
  `id_log` int(11) NOT NULL,
  `id_consulta` int(11) NOT NULL,
  `id_veterinario` INT UNSIGNED NOT NULL,
  `data_alteracao` datetime NOT NULL,
  `tipo_alteracao` varchar(120) NOT NULL,
  PRIMARY KEY (`id_log`),
  KEY `fk_log_consulta` (`id_consulta`),
  KEY `fk_log_veterinario` (`id_veterinario`),
  CONSTRAINT `fk_log_consulta` FOREIGN KEY (`id_consulta`) REFERENCES `consulta` (`id_consulta`),
  CONSTRAINT `fk_log_veterinario` FOREIGN KEY (`id_veterinario`) REFERENCES `usuarios` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `peso` (
  `id_peso` int(11) NOT NULL AUTO_INCREMENT,
  `id_animal` int(11) NOT NULL,
  `peso_kg` decimal(6,2) NOT NULL,
  `data_peso` date NOT NULL,
  PRIMARY KEY (`id_peso`),
  KEY `fk_peso_animal` (`id_animal`),
  CONSTRAINT `fk_peso_animal` FOREIGN KEY (`id_animal`) REFERENCES `animais` (`Animalid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `vacinacao` (
  `id_vacinacao` int(11) NOT NULL AUTO_INCREMENT,
  `id_animal` int(11) NOT NULL,
  `nome_vacina` varchar(80) NOT NULL,
  `data_vacina` date NOT NULL,
  PRIMARY KEY (`id_vacinacao`),
  KEY `fk_vacinacao_animal` (`id_animal`),
  CONSTRAINT `fk_vacinacao_animal` FOREIGN KEY (`id_animal`) REFERENCES `animais` (`Animalid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
