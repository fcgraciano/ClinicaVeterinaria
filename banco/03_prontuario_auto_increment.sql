-- Atualiza as tabelas de registros do prontuário já existentes em patas_db.
-- Execute uma vez pelo phpMyAdmin. As colunas de alergia e consulta são
-- referenciadas por outras tabelas; suas chaves estrangeiras são recriadas.

ALTER TABLE `animal_alergia`
    DROP FOREIGN KEY `fk_animal_alergia_alergia`;

ALTER TABLE `alergia`
    MODIFY `id_alergia` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `animal_alergia`
    ADD CONSTRAINT `fk_animal_alergia_alergia`
        FOREIGN KEY (`id_alergia`) REFERENCES `alergia` (`id_alergia`);

ALTER TABLE `log_alteracao_consulta`
    DROP FOREIGN KEY `fk_log_consulta`;

ALTER TABLE `consulta`
    MODIFY `id_consulta` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `log_alteracao_consulta`
    ADD CONSTRAINT `fk_log_consulta`
        FOREIGN KEY (`id_consulta`) REFERENCES `consulta` (`id_consulta`);

ALTER TABLE `peso`
    MODIFY `id_peso` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `vacinacao`
    MODIFY `id_vacinacao` int(11) NOT NULL AUTO_INCREMENT;
