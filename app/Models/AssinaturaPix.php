<?php

declare(strict_types=1);

/**
 * ==========================================================
 * ECOSISTEMPET
 * Model: AssinaturaPix
 * Solicitações de plano pagas por PIX, confirmadas à mão
 * pelo administrador (enquanto não há gateway de pagamento).
 * ==========================================================
 */

require_once __DIR__ . '/../../config/database.php';

class AssinaturaPix
{
    /** Quanto tempo cada pagamento confirmado libera o plano. */
    public const PERIODO_DIAS = 30;

    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::conectar();
    }

    /** Lê a chave PIX da plataforma. Devolve null se algum dos três campos estiver vazio. */
    public function lerConfigPix(): ?array
    {
        $stmt = $this->pdo->query("
            SELECT chave_config, valor_config FROM configuracoes
            WHERE chave_config IN ('pix_chave','pix_beneficiario','pix_cidade')
        ");
        $c = [];
        foreach ($stmt->fetchAll() as $linha) {
            $c[$linha['chave_config']] = trim((string) $linha['valor_config']);
        }

        if (empty($c['pix_chave']) || empty($c['pix_beneficiario']) || empty($c['pix_cidade'])) {
            return null;
        }

        return ['chave' => $c['pix_chave'], 'beneficiario' => $c['pix_beneficiario'], 'cidade' => $c['pix_cidade']];
    }

    public function salvarConfigPix(string $chave, string $beneficiario, string $cidade): bool
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO configuracoes (chave_config, valor_config) VALUES (:k, :v)
            ON DUPLICATE KEY UPDATE valor_config = VALUES(valor_config)
        ");
        foreach (['pix_chave' => $chave, 'pix_beneficiario' => $beneficiario, 'pix_cidade' => $cidade] as $k => $v) {
            if (!$stmt->execute([':k' => $k, ':v' => $v])) {
                return false;
            }
        }

        return true;
    }

    public function criar(int $usuarioId, ?int $empresaId, ?int $prestadorId, int $planoId, float $valor): int|false
    {
        for ($tentativa = 0; $tentativa < 3; $tentativa++) {
            $codigo = 'EP' . strtoupper(bin2hex(random_bytes(5)));
            try {
                $stmt = $this->pdo->prepare('
                    INSERT INTO assinaturas_solicitacoes (usuario_id, empresa_id, prestador_id, plano_id, valor, codigo)
                    VALUES (:u, :e, :p, :pl, :v, :c)
                ');
                $stmt->execute([':u' => $usuarioId, ':e' => $empresaId, ':p' => $prestadorId, ':pl' => $planoId, ':v' => $valor, ':c' => $codigo]);

                return (int) $this->pdo->lastInsertId();
            } catch (PDOException $e) {
                if ($e->getCode() !== '23000') { // só repete se o código aleatório colidir
                    throw $e;
                }
            }
        }

        return false;
    }

    private const SELECT_BASE = "
        SELECT s.*, pl.nome AS plano_nome, pl.slug AS plano_slug,
               e.nome_fantasia AS empresa_nome,
               CONCAT(u.nome, ' ', u.sobrenome) AS prestador_nome,
               CONCAT(sol.nome, ' ', sol.sobrenome) AS solicitante_nome, sol.email AS solicitante_email
        FROM assinaturas_solicitacoes s
        INNER JOIN planos pl ON pl.id = s.plano_id
        INNER JOIN usuarios sol ON sol.id = s.usuario_id
        LEFT JOIN empresas e ON e.id = s.empresa_id
        LEFT JOIN prestadores_servico ps ON ps.id = s.prestador_id
        LEFT JOIN usuarios u ON u.id = ps.usuario_id
    ";

    public function buscarPorId(int $id): ?array
    {
        $stmt = $this->pdo->prepare(self::SELECT_BASE . ' WHERE s.id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);

        return $stmt->fetch() ?: null;
    }

    /** Pedido ainda em aberto do mesmo plano para a mesma empresa/prestador (evita duplicar). */
    public function buscarAguardando(?int $empresaId, ?int $prestadorId, int $planoId): ?array
    {
        $stmt = $this->pdo->prepare(self::SELECT_BASE . "
            WHERE s.status = 'Aguardando' AND s.plano_id = :pl
              AND ((:e1 IS NOT NULL AND s.empresa_id = :e2) OR (:p1 IS NOT NULL AND s.prestador_id = :p2))
            ORDER BY s.id DESC LIMIT 1
        ");
        $stmt->execute([':pl' => $planoId, ':e1' => $empresaId, ':e2' => $empresaId, ':p1' => $prestadorId, ':p2' => $prestadorId]);

        return $stmt->fetch() ?: null;
    }

    /** @return array<int,array<string,mixed>> */
    public function listar(?string $status, int $limite = 200): array
    {
        $limite = max(1, min(500, $limite));
        $sql = self::SELECT_BASE . ($status !== null ? ' WHERE s.status = :st' : '') . " ORDER BY s.id DESC LIMIT {$limite}";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($status !== null ? [':st' => $status] : []);

        return $stmt->fetchAll();
    }

    public function contarAguardando(): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM assinaturas_solicitacoes WHERE status = 'Aguardando'")->fetchColumn();
    }

    public function atualizarObservacao(int $id, int $usuarioId, string $texto): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE assinaturas_solicitacoes SET observacao_cliente = :t
            WHERE id = :id AND usuario_id = :u AND status = 'Aguardando'
        ");
        $stmt->execute([':t' => mb_substr(trim($texto), 0, 255) ?: null, ':id' => $id, ':u' => $usuarioId]);

        return $stmt->rowCount() > 0;
    }

    public function cancelar(int $id, int $usuarioId): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE assinaturas_solicitacoes SET status = 'Cancelada', resolvido_em = NOW()
            WHERE id = :id AND usuario_id = :u AND status = 'Aguardando'
        ");
        $stmt->execute([':id' => $id, ':u' => $usuarioId]);

        return $stmt->rowCount() > 0;
    }

    public function recusar(int $id, int $adminId, string $motivo): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE assinaturas_solicitacoes
            SET status = 'Recusada', motivo_admin = :m, resolvido_em = NOW(), resolvido_por = :a
            WHERE id = :id AND status = 'Aguardando'
        ");
        $stmt->execute([':m' => mb_substr(trim($motivo), 0, 255) ?: null, ':a' => $adminId, ':id' => $id]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Confirma o pagamento e ativa o plano, tudo ou nada.
     * Se for o mesmo plano ainda dentro do prazo, soma os dias ao vencimento atual;
     * se for plano diferente (ou já vencido), conta a partir de hoje.
     */
    public function confirmar(int $id, int $adminId): bool
    {
        $dias = (int) self::PERIODO_DIAS;

        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare('SELECT * FROM assinaturas_solicitacoes WHERE id = :id FOR UPDATE');
            $stmt->execute([':id' => $id]);
            $s = $stmt->fetch();

            if (!$s || $s['status'] !== 'Aguardando') {
                $this->pdo->rollBack();

                return false;
            }

            $plano = (int) $s['plano_id'];

            // A ordem dos campos importa: plano_id vem por último porque os anteriores comparam com o plano antigo.
            if ($s['empresa_id'] !== null) {
                $sql = "UPDATE empresas SET
                            plano_expira_em = DATE_ADD(IF(plano_id = :p1, GREATEST(COALESCE(plano_expira_em, CURDATE()), CURDATE()), CURDATE()), INTERVAL {$dias} DAY),
                            plano_iniciado_em = IF(plano_id = :p2 AND plano_iniciado_em IS NOT NULL, plano_iniciado_em, CURDATE()),
                            plano_id = :p3,
                            status_pagamento = 'Ativo'
                        WHERE id = :alvo";
                $alvo = (int) $s['empresa_id'];
                $tabela = 'empresas';
            } else {
                $sql = "UPDATE prestadores_servico SET
                            plano_expira_em = DATE_ADD(IF(plano_id = :p1, GREATEST(COALESCE(plano_expira_em, CURDATE()), CURDATE()), CURDATE()), INTERVAL {$dias} DAY),
                            plano_iniciado_em = IF(plano_id = :p2 AND plano_iniciado_em IS NOT NULL, plano_iniciado_em, CURDATE()),
                            plano_id = :p3
                        WHERE id = :alvo";
                $alvo = (int) $s['prestador_id'];
                $tabela = 'prestadores_servico';
            }

            $upd = $this->pdo->prepare($sql);
            $upd->execute([':p1' => $plano, ':p2' => $plano, ':p3' => $plano, ':alvo' => $alvo]);

            $this->pdo->prepare("
                UPDATE assinaturas_solicitacoes SET status = 'Confirmada', resolvido_em = NOW(), resolvido_por = :a WHERE id = :id
            ")->execute([':a' => $adminId, ':id' => $id]);

            $this->pdo->prepare("
                INSERT INTO auditoria (usuario_id, tabela, acao, registro_id, detalhes) VALUES (:u, :t, 'UPDATE', :r, :d)
            ")->execute([
                ':u' => $adminId,
                ':t' => $tabela,
                ':r' => $alvo,
                ':d' => json_encode([
                    'motivo' => 'Pagamento de plano confirmado manualmente (PIX)',
                    'solicitacao_id' => $id,
                    'codigo' => $s['codigo'],
                    'plano_id' => $plano,
                    'valor' => $s['valor'],
                ], JSON_UNESCAPED_UNICODE),
            ]);

            $this->pdo->commit();

            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('[AssinaturaPix::confirmar] ' . $e->getMessage());

            return false;
        }
    }
}
