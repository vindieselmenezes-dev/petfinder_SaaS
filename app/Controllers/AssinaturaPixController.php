<?php

declare(strict_types=1);

/**
 * ==========================================================
 * ECOSISTEMPET
 * Controller: AssinaturaPixController
 * Regras da assinatura de planos por PIX com confirmação manual.
 * ==========================================================
 */

require_once __DIR__ . '/../Models/AssinaturaPix.php';
require_once __DIR__ . '/../Models/Plano.php';
require_once __DIR__ . '/../Helpers/PixBrCode.php';
require_once __DIR__ . '/../Helpers/EmpresaAcesso.php';

class AssinaturaPixController
{
    private AssinaturaPix $modelo;

    public function __construct()
    {
        $this->modelo = new AssinaturaPix();
    }

    public function configPix(): ?array
    {
        return $this->modelo->lerConfigPix();
    }

    public function salvarConfigPix(string $chave, string $beneficiario, string $cidade): ?string
    {
        $chave = PixBrCode::normalizarChave($chave);
        $nome = PixBrCode::limparTexto($beneficiario, 25);
        $cid = PixBrCode::limparTexto($cidade, 15);

        if ($chave === '' || strlen($chave) > 77) {
            return 'Informe a chave PIX (até 77 caracteres).';
        }
        if ($nome === '' || $cid === '') {
            return 'Informe o nome do recebedor e a cidade (apenas letras e números).';
        }

        return $this->modelo->salvarConfigPix($chave, $nome, $cid) ? null : 'Não foi possível salvar a configuração.';
    }

    /** Quem pode pedir plano para a empresa/prestador? Só o responsável. */
    public function usuarioPodeAssinar(int $usuarioId, ?int $empresaId, ?int $prestadorId): bool
    {
        if ($usuarioId <= 0) {
            return false;
        }

        if ($empresaId !== null && $empresaId > 0) {
            return EmpresaAcesso::temAcesso(Database::conectar(), $empresaId, $usuarioId, ['proprietario', 'administrador']);
        }

        if ($prestadorId !== null && $prestadorId > 0) {
            $stmt = Database::conectar()->prepare('SELECT usuario_id FROM prestadores_servico WHERE id = :id');
            $stmt->execute([':id' => $prestadorId]);
            $dono = $stmt->fetchColumn();

            return $dono !== false && (int) $dono === $usuarioId;
        }

        return false;
    }

    /**
     * Cria (ou reaproveita) o pedido de plano.
     * @return array{ok:bool,id?:int,erro?:string}
     */
    public function solicitar(int $usuarioId, ?int $empresaId, ?int $prestadorId, int $planoId): array
    {
        $empresaId = $empresaId > 0 ? $empresaId : null;
        $prestadorId = $prestadorId > 0 ? $prestadorId : null;

        if (($empresaId === null) === ($prestadorId === null)) {
            return ['ok' => false, 'erro' => 'Informe a empresa ou o perfil de prestador.'];
        }
        if (!$this->usuarioPodeAssinar($usuarioId, $empresaId, $prestadorId)) {
            return ['ok' => false, 'erro' => 'Você não tem permissão para contratar plano para este cadastro.'];
        }
        if ($this->modelo->lerConfigPix() === null) {
            return ['ok' => false, 'erro' => 'O pagamento por PIX ainda não está configurado. Fale com o suporte.'];
        }

        $plano = (new Plano())->buscarPorId($planoId);
        if (!$plano || !(int) $plano['ativo'] || (float) $plano['preco_mensal'] <= 0) {
            return ['ok' => false, 'erro' => 'Plano indisponível para contratação.'];
        }

        $aberto = $this->modelo->buscarAguardando($empresaId, $prestadorId, $planoId);
        if ($aberto) {
            return ['ok' => true, 'id' => (int) $aberto['id']];
        }

        // O valor é sempre o do plano no banco, nunca um número vindo da tela.
        $id = $this->modelo->criar($usuarioId, $empresaId, $prestadorId, $planoId, (float) $plano['preco_mensal']);

        return $id === false ? ['ok' => false, 'erro' => 'Não foi possível criar o pedido agora.'] : ['ok' => true, 'id' => $id];
    }

    public function buscarPorId(int $id): ?array
    {
        return $this->modelo->buscarPorId($id);
    }

    public function listar(?string $status): array
    {
        return $this->modelo->listar($status);
    }

    public function contarAguardando(): int
    {
        return $this->modelo->contarAguardando();
    }

    /** Texto "PIX copia e cola" do pedido, ou null se o PIX não estiver configurado. */
    public function codigoPix(array $solicitacao): ?string
    {
        $cfg = $this->modelo->lerConfigPix();
        if ($cfg === null) {
            return null;
        }

        return PixBrCode::gerar($cfg['chave'], $cfg['beneficiario'], $cfg['cidade'], (float) $solicitacao['valor'], (string) $solicitacao['codigo']);
    }

    public function enviarObservacao(int $id, int $usuarioId, string $texto): bool
    {
        return $this->modelo->atualizarObservacao($id, $usuarioId, $texto);
    }

    public function cancelar(int $id, int $usuarioId): bool
    {
        return $this->modelo->cancelar($id, $usuarioId);
    }

    public function confirmar(int $id, int $adminId): bool
    {
        $s = $this->modelo->buscarPorId($id);
        if (!$s || !$this->modelo->confirmar($id, $adminId)) {
            return false;
        }

        $this->avisar((int) $s['usuario_id'], 'Plano ativado', 'Recebemos seu pagamento e o plano ' . $s['plano_nome'] . ' está ativo por ' . AssinaturaPix::PERIODO_DIAS . ' dias. Obrigado!', $s);

        return true;
    }

    public function recusar(int $id, int $adminId, string $motivo): bool
    {
        $s = $this->modelo->buscarPorId($id);
        if (!$s || !$this->modelo->recusar($id, $adminId, $motivo)) {
            return false;
        }

        $texto = 'Não conseguimos confirmar o pagamento do plano ' . $s['plano_nome'] . '.';
        if (trim($motivo) !== '') {
            $texto .= ' Motivo: ' . trim($motivo);
        }
        $this->avisar((int) $s['usuario_id'], 'Pagamento não confirmado', $texto, $s);

        return true;
    }

    private function avisar(int $usuarioId, string $titulo, string $mensagem, array $s): void
    {
        try {
            (new NotificacaoController())->criar($usuarioId, $titulo, $mensagem, 'Sistema', Url::pagina('assinar_plano.php') . '?id=' . (int) $s['id']);
        } catch (Throwable $e) {
            error_log('[AssinaturaPix::avisar] ' . $e->getMessage()); // o aviso é só conforto: não derruba a confirmação
        }
    }
}
