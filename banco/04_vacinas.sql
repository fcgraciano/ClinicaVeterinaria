-- Criação da tabela do módulo de Vacinas
USE patas_db;

CREATE TABLE IF NOT EXISTS vacinas_aplicadas (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    animal_id INT UNSIGNED NOT NULL,
    nome_vacina VARCHAR(120) NOT NULL,
    dose VARCHAR(50) NULL,
    lote VARCHAR(60) NULL,
    fabricante VARCHAR(80) NULL,
    data_aplicacao DATE NOT NULL,
    data_proxima_dose DATE NULL,
    veterinario_nome VARCHAR(120) NULL,
    observacoes TEXT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_vacinas_animal (animal_id),
    INDEX idx_vacinas_aplicacao (data_aplicacao),
    INDEX idx_vacinas_proxima (data_proxima_dose),
    CONSTRAINT fk_vacinas_animal FOREIGN KEY (animal_id) REFERENCES animais(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
