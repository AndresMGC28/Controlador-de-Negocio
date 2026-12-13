-- ============================================================
-- CONTROLADOR DE NEGOCIO - BASE DE DATOS COMPLETA
-- Compatible con XAMPP / MySQL 8 / MariaDB 10.4+
--
-- ADVERTENCIA: este archivo recrea las tablas del sistema.
-- Realiza un respaldo si ya tienes información importante.
-- ============================================================

CREATE DATABASE IF NOT EXISTS controlador_negocio
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE controlador_negocio;
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP VIEW IF EXISTS vista_resumen_proyectos;
DROP TABLE IF EXISTS historial_proyectos;
DROP TABLE IF EXISTS archivos_proyecto;
DROP TABLE IF EXISTS pagos;
DROP TABLE IF EXISTS tareas;
DROP TABLE IF EXISTS proyecto_colaboradores;
DROP TABLE IF EXISTS proyectos;
DROP TABLE IF EXISTS clientes;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- USUARIOS
-- ============================================================
CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombres VARCHAR(80) NOT NULL,
    apellidos VARCHAR(100) NOT NULL,
    correo VARCHAR(150) NOT NULL,
    password VARCHAR(255) NOT NULL,
    telefono VARCHAR(25) NULL,
    descripcion VARCHAR(500) NULL,
    profile_image VARCHAR(255) NULL,
    role ENUM('admin', 'user') NOT NULL DEFAULT 'user',
    estado ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
    ultimo_acceso DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY uq_users_correo (correo),
    KEY idx_users_role_estado (role, estado)
) ENGINE=InnoDB;

-- ============================================================
-- CLIENTES / EMPRESAS
-- ============================================================
CREATE TABLE clientes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_creador_id BIGINT UNSIGNED NOT NULL,
    empresa VARCHAR(160) NOT NULL,
    nombre_contacto VARCHAR(140) NOT NULL,
    puesto_contacto VARCHAR(120) NULL,
    correo_contacto VARCHAR(150) NULL,
    telefono_contacto VARCHAR(25) NULL,
    rfc VARCHAR(20) NULL,
    direccion VARCHAR(255) NULL,
    ciudad VARCHAR(100) NULL,
    estado_provincia VARCHAR(100) NULL,
    codigo_postal VARCHAR(12) NULL,
    origen_cliente VARCHAR(150) NULL,
    notas TEXT NULL,
    estado ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_clientes_creador
        FOREIGN KEY (usuario_creador_id) REFERENCES users(id)
        ON UPDATE CASCADE ON DELETE RESTRICT,

    KEY idx_clientes_empresa (empresa),
    KEY idx_clientes_contacto (nombre_contacto),
    KEY idx_clientes_estado (estado)
) ENGINE=InnoDB;

-- ============================================================
-- PROYECTOS
-- ============================================================
CREATE TABLE proyectos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cliente_id BIGINT UNSIGNED NOT NULL,
    responsable_id BIGINT UNSIGNED NULL,
    creado_por_id BIGINT UNSIGNED NOT NULL,
    nombre VARCHAR(180) NOT NULL,
    descripcion TEXT NULL,
    relacionado_por VARCHAR(150) NULL,
    fecha_recepcion DATE NOT NULL,
    fecha_inicio DATE NULL,
    fecha_limite DATE NULL,
    fecha_entrega_real DATE NULL,
    costo_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    prioridad ENUM('baja', 'media', 'alta', 'urgente') NOT NULL DEFAULT 'media',
    estado ENUM('recibido', 'planificado', 'en_proceso', 'pausado', 'completado', 'cancelado') NOT NULL DEFAULT 'recibido',
    comentarios TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_proyectos_cliente
        FOREIGN KEY (cliente_id) REFERENCES clientes(id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_proyectos_responsable
        FOREIGN KEY (responsable_id) REFERENCES users(id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_proyectos_creador
        FOREIGN KEY (creado_por_id) REFERENCES users(id)
        ON UPDATE CASCADE ON DELETE RESTRICT,

    KEY idx_proyectos_cliente (cliente_id),
    KEY idx_proyectos_responsable (responsable_id),
    KEY idx_proyectos_estado (estado),
    KEY idx_proyectos_prioridad (prioridad),
    KEY idx_proyectos_fecha_limite (fecha_limite),
    KEY idx_proyectos_fecha_recepcion (fecha_recepcion)
) ENGINE=InnoDB;

-- ============================================================
-- COLABORADORES / PARTICIPANTES DEL PROYECTO
-- ============================================================
CREATE TABLE proyecto_colaboradores (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    proyecto_id BIGINT UNSIGNED NOT NULL,
    usuario_id BIGINT UNSIGNED NOT NULL,
    funcion VARCHAR(120) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_colaboradores_proyecto
        FOREIGN KEY (proyecto_id) REFERENCES proyectos(id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_colaboradores_usuario
        FOREIGN KEY (usuario_id) REFERENCES users(id)
        ON UPDATE CASCADE ON DELETE CASCADE,

    UNIQUE KEY uq_proyecto_colaborador (proyecto_id, usuario_id),
    KEY idx_colaboradores_usuario (usuario_id)
) ENGINE=InnoDB;

-- ============================================================
-- TAREAS
-- ============================================================
CREATE TABLE tareas (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    proyecto_id BIGINT UNSIGNED NOT NULL,
    responsable_id BIGINT UNSIGNED NULL,
    creado_por_id BIGINT UNSIGNED NOT NULL,
    titulo VARCHAR(180) NOT NULL,
    descripcion TEXT NULL,
    prioridad ENUM('baja', 'media', 'alta', 'urgente') NOT NULL DEFAULT 'media',
    estado ENUM('pendiente', 'en_proceso', 'completada', 'cancelada') NOT NULL DEFAULT 'pendiente',
    fecha_inicio DATE NULL,
    fecha_limite DATE NULL,
    fecha_completada DATETIME NULL,
    horas_estimadas DECIMAL(7,2) NULL,
    horas_reales DECIMAL(7,2) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_tareas_proyecto
        FOREIGN KEY (proyecto_id) REFERENCES proyectos(id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_tareas_responsable
        FOREIGN KEY (responsable_id) REFERENCES users(id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tareas_creador
        FOREIGN KEY (creado_por_id) REFERENCES users(id)
        ON UPDATE CASCADE ON DELETE RESTRICT,

    KEY idx_tareas_proyecto (proyecto_id),
    KEY idx_tareas_responsable (responsable_id),
    KEY idx_tareas_estado (estado),
    KEY idx_tareas_fecha_limite (fecha_limite)
) ENGINE=InnoDB;

-- ============================================================
-- PAGOS
-- ============================================================
CREATE TABLE pagos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    proyecto_id BIGINT UNSIGNED NOT NULL,
    creado_por_id BIGINT UNSIGNED NOT NULL,
    monto DECIMAL(12,2) NOT NULL,
    fecha_pago DATE NOT NULL,
    metodo_pago ENUM('efectivo', 'transferencia', 'tarjeta', 'deposito', 'otro') NOT NULL DEFAULT 'transferencia',
    referencia VARCHAR(120) NULL,
    comentario VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_pagos_proyecto
        FOREIGN KEY (proyecto_id) REFERENCES proyectos(id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_pagos_creador
        FOREIGN KEY (creado_por_id) REFERENCES users(id)
        ON UPDATE CASCADE ON DELETE RESTRICT,

    KEY idx_pagos_proyecto (proyecto_id),
    KEY idx_pagos_fecha (fecha_pago)
) ENGINE=InnoDB;

-- ============================================================
-- ARCHIVOS DE PROYECTOS
-- ============================================================
CREATE TABLE archivos_proyecto (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    proyecto_id BIGINT UNSIGNED NOT NULL,
    usuario_id BIGINT UNSIGNED NOT NULL,
    nombre_original VARCHAR(255) NOT NULL,
    nombre_guardado VARCHAR(255) NOT NULL,
    ruta VARCHAR(500) NOT NULL,
    tipo_mime VARCHAR(120) NULL,
    tamano_bytes BIGINT UNSIGNED NULL,
    comentario VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_archivos_proyecto
        FOREIGN KEY (proyecto_id) REFERENCES proyectos(id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_archivos_usuario
        FOREIGN KEY (usuario_id) REFERENCES users(id)
        ON UPDATE CASCADE ON DELETE RESTRICT,

    UNIQUE KEY uq_archivos_nombre_guardado (nombre_guardado),
    KEY idx_archivos_proyecto (proyecto_id)
) ENGINE=InnoDB;

-- ============================================================
-- HISTORIAL DE CAMBIOS
-- ============================================================
CREATE TABLE historial_proyectos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    proyecto_id BIGINT UNSIGNED NOT NULL,
    usuario_id BIGINT UNSIGNED NOT NULL,
    tipo VARCHAR(60) NOT NULL,
    descripcion VARCHAR(700) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_historial_proyecto
        FOREIGN KEY (proyecto_id) REFERENCES proyectos(id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_historial_usuario
        FOREIGN KEY (usuario_id) REFERENCES users(id)
        ON UPDATE CASCADE ON DELETE RESTRICT,

    KEY idx_historial_proyecto (proyecto_id),
    KEY idx_historial_fecha (created_at)
) ENGINE=InnoDB;

-- ============================================================
-- VISTA FINANCIERA DE PROYECTOS
-- ============================================================
CREATE VIEW vista_resumen_proyectos AS
SELECT
    p.id,
    p.cliente_id,
    p.responsable_id,
    p.nombre,
    p.fecha_recepcion,
    p.fecha_limite,
    p.fecha_entrega_real,
    p.costo_total,
    p.prioridad,
    p.estado,
    COALESCE(SUM(pg.monto), 0.00) AS monto_pagado,
    GREATEST(p.costo_total - COALESCE(SUM(pg.monto), 0.00), 0.00) AS saldo_pendiente,
    CASE
        WHEN COALESCE(SUM(pg.monto), 0.00) <= 0 THEN 'pendiente'
        WHEN COALESCE(SUM(pg.monto), 0.00) < p.costo_total THEN 'parcial'
        ELSE 'pagado'
    END AS estado_pago
FROM proyectos p
LEFT JOIN pagos pg ON pg.proyecto_id = p.id
GROUP BY
    p.id, p.cliente_id, p.responsable_id, p.nombre,
    p.fecha_recepcion, p.fecha_limite, p.fecha_entrega_real,
    p.costo_total, p.prioridad, p.estado;

-- ============================================================
-- ADMINISTRADOR INICIAL
-- Correo: admin@controlador.com
-- Contraseña temporal: Admin123*
-- ============================================================
INSERT INTO users (
    nombres, apellidos, correo, password, telefono,
    descripcion, role, estado
) VALUES (
    'Administrador',
    'Principal',
    'admin@controlador.com',
    '$2y$12$D0MPwYuOsU2b0UmpSgupzetZFt3MdO3AglIuElTEaqvsTxSd31216',
    NULL,
    'Cuenta administrativa principal.',
    'admin',
    'activo'
);
