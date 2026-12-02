
USE patas_db;

CREATE TABLE IF NOT EXISTS pagamentos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    descricao VARCHAR(150) NOT NULL,
    categoria VARCHAR(60) NOT NULL,
    valor DECIMAL(10, 2) NOT NULL,
    data_pagamento DATE NOT NULL,
    status ENUM('pago', 'anulado') NOT NULL DEFAULT 'pago',
    motivo_anulacao VARCHAR(255) NULL,
    anulado_em DATETIME NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_pagamentos_data (data_pagamento),
    INDEX idx_pagamentos_categoria (categoria),
    INDEX idx_pagamentos_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

<<<<<<< HEAD
-- Registros de exemplo 
=======

>>>>>>> 26462313c13ae0a816f2524267da28e504510c70
INSERT INTO pagamentos (descricao, categoria, valor, data_pagamento, status) VALUES
('Consulta clínica - Thor', 'Consulta', 150.00, '2026-11-25', 'pago'),
('Vacina V10 - Mel', 'Vacina', 120.00, '2026-11-26', 'pago'),
('Exame de sangue - Bob', 'Exame', 180.50, '2026-11-27', 'pago'),
('Lançamento duplicado - Luna', 'Consulta', 150.00, '2026-11-28', 'anulado');