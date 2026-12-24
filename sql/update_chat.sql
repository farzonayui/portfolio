-- Обновление базы: регистрация заказчиков. Выполнить один раз.
USE portfolio;

ALTER TABLE clients
  ADD email VARCHAR(190) NULL UNIQUE AFTER contact,
  ADD password_hash VARCHAR(255) NULL AFTER email;