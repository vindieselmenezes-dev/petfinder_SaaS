/*
   MIGRACAO 034 - Assinatura de planos por PIX (confirmacao manual)

   Enquanto nao ha gateway de pagamento, a empresa/prestador solicita o
   plano, paga por PIX e o administrador confirma o recebimento. Cada
   solicitacao guarda um codigo (usado como identificador do PIX) para o
   administrador achar o pagamento no extrato.

   Tambem cria as 3 configuracoes da chave PIX da plataforma (preenchidas
   em Administracao > Configuracoes).
*/

CREATE TABLE IF NOT EXISTS assinaturas_solicitacoes (
    id INT NOT NULL AUTO_INCREMENT,
    usuario_id INT NOT NULL,
    empresa_id INT DEFAULT NULL,
    prestador_id INT DEFAULT NULL,
    plano_id INT NOT NULL,
    valor DECIMAL(10,2) NOT NULL,
    codigo VARCHAR(25) NOT NULL,
    status ENUM('Aguardando','Confirmada','Recusada','Cancelada') NOT NULL DEFAULT 'Aguardando',
    observacao_cliente VARCHAR(255) DEFAULT NULL,
    motivo_admin VARCHAR(255) DEFAULT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolvido_em DATETIME DEFAULT NULL,
    resolvido_por INT DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_assinatura_codigo (codigo),
    KEY idx_assinatura_status (status, criado_em),
    KEY idx_assinatura_empresa (empresa_id),
    KEY idx_assinatura_prestador (prestador_id),
    KEY idx_assinatura_usuario (usuario_id),
    CONSTRAINT fk_assinatura_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
    CONSTRAINT fk_assinatura_plano FOREIGN KEY (plano_id) REFERENCES planos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO configuracoes (chave_config, valor_config, descricao) VALUES
    ('pix_chave', '', 'Chave PIX que recebe os pagamentos dos planos'),
    ('pix_beneficiario', '', 'Nome do recebedor mostrado no PIX (ate 25 caracteres)'),
    ('pix_cidade', '', 'Cidade do recebedor mostrada no PIX (ate 15 caracteres)');
