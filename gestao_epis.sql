-- =====================================================================
-- EpiSafe — estrutura do banco de dados (instalação nova)
-- Banco: gestao_epis · MySQL 8 / MariaDB 10.4+
--
-- Importe este arquivo no phpMyAdmin ou execute:
--   mysql -u root < gestao_epis.sql
--
-- Usuário inicial criado no final do arquivo.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS gestao_epis
    DEFAULT CHARACTER SET utf8mb4
    DEFAULT COLLATE utf8mb4_unicode_ci;

USE gestao_epis;

-- ---------------------------------------------------------------------
-- USUÁRIOS
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS usuarios (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    nome          VARCHAR(100) NOT NULL,
    email         VARCHAR(100) NOT NULL,
    senha         VARCHAR(255) NOT NULL,
    tipo_acesso   ENUM('Administrador', 'Almoxarifado', 'Gestor')
                  NOT NULL DEFAULT 'Almoxarifado',
    funcao        VARCHAR(20) NOT NULL,
    setor         VARCHAR(100) DEFAULT NULL,
    telefone      VARCHAR(20) DEFAULT NULL,
    status        VARCHAR(20) NOT NULL DEFAULT 'Ativo',
    ultimo_acesso DATETIME DEFAULT NULL,
    ultimo_ip     VARCHAR(45) DEFAULT NULL,
    criado_em     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_usuarios_email (email),
    KEY idx_usuarios_status (status),
    KEY idx_usuarios_tipo (tipo_acesso)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- CÓDIGOS DE AUTORIZAÇÃO (gerados pelo administrador)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS convites (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    codigo       VARCHAR(32) NOT NULL,
    perfil       ENUM('Administrador', 'Almoxarifado', 'Gestor')
                 NOT NULL DEFAULT 'Almoxarifado',
    criado_por   INT NOT NULL,
    criado_em    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expira_em    DATETIME DEFAULT NULL,
    usado_em     DATETIME DEFAULT NULL,
    usado_por    INT DEFAULT NULL,
    revogado_em  DATETIME DEFAULT NULL,
    UNIQUE KEY uq_convites_codigo (codigo),
    KEY idx_convites_perfil (perfil),
    CONSTRAINT fk_convites_criado_por FOREIGN KEY (criado_por)
        REFERENCES usuarios(id) ON DELETE CASCADE,
    CONSTRAINT fk_convites_usado_por FOREIGN KEY (usado_por)
        REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- FUNCIONÁRIOS
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS funcionarios (
    id    INT AUTO_INCREMENT PRIMARY KEY,
    nome  VARCHAR(100) NOT NULL,
    cpf   VARCHAR(14) DEFAULT NULL,
    setor VARCHAR(100) DEFAULT NULL,
    cargo VARCHAR(100) DEFAULT NULL,
    email VARCHAR(100) DEFAULT NULL,
    UNIQUE KEY uq_funcionarios_cpf (cpf),
    KEY idx_funcionarios_setor (setor)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- EPIS
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS epis (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    nome      VARCHAR(100) NOT NULL,
    descricao TEXT DEFAULT NULL,
    numero_ca VARCHAR(30) DEFAULT NULL,
    validade  DATE DEFAULT NULL,
    KEY idx_epis_validade (validade)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- ESTOQUE (uma linha por EPI)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS estoque (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    id_epi            INT NOT NULL,
    quantidade        INT NOT NULL DEFAULT 0,
    quantidade_minima INT NOT NULL DEFAULT 5,
    UNIQUE KEY uq_estoque_epi (id_epi),
    CONSTRAINT fk_estoque_epi FOREIGN KEY (id_epi) REFERENCES epis (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- ENTREGAS
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS entregas (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    id_funcionario INT NOT NULL,
    id_epi         INT NOT NULL,
    id_usuario     INT DEFAULT NULL,
    quantidade     INT NOT NULL DEFAULT 1,
    data_entrega   DATE NOT NULL,
    observacao     TEXT DEFAULT NULL,
    KEY idx_entregas_data (data_entrega),
    CONSTRAINT fk_entregas_funcionario FOREIGN KEY (id_funcionario)
        REFERENCES funcionarios (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_entregas_epi FOREIGN KEY (id_epi)
        REFERENCES epis (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_entregas_usuario FOREIGN KEY (id_usuario)
        REFERENCES usuarios (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- DEVOLUÇÕES
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS devolucoes (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    id_entrega     INT NOT NULL,
    data_devolucao DATE NOT NULL,
    quantidade     INT NOT NULL DEFAULT 1,
    estado         VARCHAR(50) DEFAULT NULL,
    observacao     TEXT DEFAULT NULL,
    KEY idx_devolucoes_data (data_devolucao),
    CONSTRAINT fk_devolucoes_entrega FOREIGN KEY (id_entrega)
        REFERENCES entregas (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- MOVIMENTAÇÕES
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS movimentacoes (
    id                 INT AUTO_INCREMENT PRIMARY KEY,
    id_epi             INT NOT NULL,
    tipo               ENUM('Entrada', 'Saida', 'Devolucao') NOT NULL,
    quantidade         INT NOT NULL,
    data_movimentacao  DATETIME DEFAULT CURRENT_TIMESTAMP,
    observacao         TEXT DEFAULT NULL,
    KEY idx_movimentacoes_data (data_movimentacao),
    CONSTRAINT fk_movimentacoes_epi FOREIGN KEY (id_epi)
        REFERENCES epis (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- HISTÓRICO DE AÇÕES (auditoria)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS historico (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario     INT DEFAULT NULL,
    usuario_nome   VARCHAR(100) NOT NULL,
    usuario_email  VARCHAR(100) DEFAULT NULL,
    usuario_perfil VARCHAR(30) NOT NULL DEFAULT 'Sistema',
    acao           VARCHAR(30) NOT NULL,
    modulo         VARCHAR(50) NOT NULL,
    entidade       VARCHAR(150) DEFAULT NULL,
    entidade_id    INT DEFAULT NULL,
    descricao      TEXT NOT NULL,
    ip             VARCHAR(45) DEFAULT NULL,
    criado_em      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_historico_data (criado_em),
    KEY idx_historico_usuario (id_usuario),
    KEY idx_historico_modulo (modulo),
    KEY idx_historico_acao (acao),
    CONSTRAINT fk_historico_usuario FOREIGN KEY (id_usuario)
        REFERENCES usuarios (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- SOLICITAÇÕES DE REPOSIÇÃO (almoxarifado → gestor)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS solicitacoes_reposicao (
    id                    INT AUTO_INCREMENT PRIMARY KEY,
    id_epi                INT NOT NULL,
    id_solicitante        INT DEFAULT NULL,
    solicitante_nome      VARCHAR(100) NOT NULL,
    solicitante_email     VARCHAR(100) DEFAULT NULL,
    solicitante_perfil    VARCHAR(30) NOT NULL DEFAULT 'Almoxarifado',
    quantidade_solicitada INT NOT NULL DEFAULT 1,
    quantidade_estoque    INT NOT NULL DEFAULT 0,
    quantidade_minima     INT NOT NULL DEFAULT 5,
    prioridade            VARCHAR(20) NOT NULL DEFAULT 'Média',
    observacao            TEXT DEFAULT NULL,
    status                VARCHAR(20) NOT NULL DEFAULT 'Aberta',
    resposta              TEXT DEFAULT NULL,
    atendido_por          INT DEFAULT NULL,
    atendido_por_nome     VARCHAR(100) DEFAULT NULL,
    atendido_em           DATETIME DEFAULT NULL,
    criado_em             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em         DATETIME DEFAULT NULL,
    KEY idx_solic_data (criado_em),
    KEY idx_solic_status (status),
    KEY idx_solic_epi (id_epi),
    CONSTRAINT fk_solic_epi FOREIGN KEY (id_epi)
        REFERENCES epis (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_solic_solicitante FOREIGN KEY (id_solicitante)
        REFERENCES usuarios (id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_solic_atendido FOREIGN KEY (atendido_por)
        REFERENCES usuarios (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- ACESSO INICIAL
-- E-mail: emanuelle.email@episafe.com
-- Senha:  Mf/1426**   (TROQUE NO PRIMEIRO ACESSO em Meu perfil)
-- ---------------------------------------------------------------------
INSERT IGNORE INTO usuarios
    (nome, email, senha, tipo_acesso, funcao, setor, status)
VALUES (
    'Emanuelle',
    'emanuelle.email@episafe.com',
    '$2y$10$.7kVAM253gU0EB91aAz.3.dZO7fcTMLTuH5afHKVljn1wK58mJnh.',
    'Administrador',
    'Administrador',
    'Administração',
    'Ativo'
);
