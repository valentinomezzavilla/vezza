-- VEZZA · Acceso automático del sistema de un cliente al portal (spec 2026-12-03-acceso-desde-el-sistema-design)
-- Aditiva: no renombra ni borra nada existente. Se aplica desde /admin/migraciones.
-- Cada fila es un link de un solo uso que VEZZA le dio al sistema de un cliente (POST /api/sistema-acceso) y que abre la sesión del
-- portal de ese cliente en /clientes/entrar. Del token se guarda solo el hash (sha256). `usado_en` lo gasta y `expira_en` lo vence
-- a los 10 minutos. Las filas también son el rastro de quién entró y cuándo, y el límite de pedidos por minuto de cada sistema.

CREATE TABLE accesos_sistema (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  sistema_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expira_en DATETIME NOT NULL,
  usado_en DATETIME NULL,
  ip_uso VARCHAR(45) NULL,
  UNIQUE KEY uk_accesos_sistema_token (token_hash),
  KEY idx_accesos_sistema_sistema (sistema_id, creado_en),
  CONSTRAINT fk_accesos_sistema_sistema FOREIGN KEY (sistema_id) REFERENCES sistemas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
