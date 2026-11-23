<?php

declare(strict_types=1);

/**
 * ==========================================================
 * ECOSISTEMPET
 * Helper: PagamentoDireto
 * O cliente paga direto à loja (PIX da própria empresa). A plataforma
 * não recebe nem repassa dinheiro: só mostra como pagar e deixa a
 * loja confirmar o recebimento.
 * ==========================================================
 */

require_once __DIR__ . '/PixBrCode.php';
require_once __DIR__ . '/../../config/database.php';

class PagamentoDireto
{
    /**
     * Um bloco de pagamento por loja do pedido (com valor, contatos e PIX se a loja cadastrou).
     *
     * @param array<string,mixed> $pedido resultado de Pedido::buscarPorId (com 'itens' trazendo empresa_id)
     * @return array<int,array<string,mixed>>
     */
    public static function blocos(array $pedido): array
    {
        $ids = [];
        foreach ((array) ($pedido['itens'] ?? []) as $item) {
            $ids[(int) ($item['empresa_id'] ?? 0)] = true;
        }
        unset($ids[0]);

        $empresas = [];
        if ($ids) {
            $lista = array_keys($ids);
            $marcas = implode(',', array_fill(0, count($lista), '?'));
            $stmt = Database::conectar()->prepare(
                "SELECT id, nome_fantasia, telefone, whatsapp, email, cidade, chave_pix, pix_beneficiario, pix_cidade
                 FROM empresas WHERE id IN ({$marcas})"
            );
            $stmt->execute($lista);
            foreach ($stmt->fetchAll() as $linha) {
                $empresas[(int) $linha['id']] = $linha;
            }
        }

        return self::calcularBlocos($pedido, $empresas);
    }

    /**
     * Parte pura (sem banco): agrupa os itens por loja, rateia desconto/frete e monta o PIX de cada loja.
     *
     * @param array<string,mixed> $pedido
     * @param array<int,array<string,mixed>> $empresas dados das lojas, indexados por id
     * @return array<int,array<string,mixed>>
     */
    public static function calcularBlocos(array $pedido, array $empresas): array
    {
        $subtotais = [];
        foreach ((array) ($pedido['itens'] ?? []) as $item) {
            $id = (int) ($item['empresa_id'] ?? 0);
            $subtotais[$id] = ($subtotais[$id] ?? 0.0) + (float) $item['subtotal'];
        }
        if (!$subtotais) {
            return [];
        }

        $valorProdutos = (float) ($pedido['valor_produtos'] ?? array_sum($subtotais));
        $valorTotal = (float) ($pedido['valor_total'] ?? $valorProdutos);
        $fator = $valorProdutos > 0 ? $valorTotal / $valorProdutos : 1.0;

        $blocos = [];
        $acumulado = 0.0;
        $ultimo = array_key_last($subtotais);
        foreach ($subtotais as $empresaId => $subtotal) {
            // O desconto do cupom é dividido na proporção de cada loja; a última fecha a conta no centavo.
            $valor = $empresaId === $ultimo ? round($valorTotal - $acumulado, 2) : round($subtotal * $fator, 2);
            $acumulado += $valor;

            $e = $empresas[$empresaId] ?? [];
            $txid = 'PED' . (int) ($pedido['id'] ?? 0) . 'L' . $empresaId;

            $blocos[] = [
                'empresa_id' => $empresaId,
                'nome' => (string) ($e['nome_fantasia'] ?? 'Loja'),
                'valor' => $valor,
                'telefone' => (string) ($e['telefone'] ?? ''),
                'whatsapp' => self::linkWhatsapp((string) ($e['whatsapp'] ?? '')),
                'whatsapp_texto' => (string) ($e['whatsapp'] ?? ''),
                'email' => (string) ($e['email'] ?? ''),
                'cidade' => (string) ($e['cidade'] ?? ''),
                'txid' => PixBrCode::limparTxid($txid),
                'pix' => self::pixDaLoja($e, $valor, $txid),
            ];
        }

        return $blocos;
    }

    /** PIX Copia e Cola da loja para o valor do pedido, ou null se a loja ainda não cadastrou a chave. */
    private static function pixDaLoja(array $empresa, float $valor, string $txid): ?string
    {
        $chave = trim((string) ($empresa['chave_pix'] ?? ''));
        $nome = trim((string) ($empresa['pix_beneficiario'] ?? ''));
        $cidade = trim((string) ($empresa['pix_cidade'] ?? ''));
        if ($chave === '' || $nome === '' || $cidade === '' || $valor <= 0) {
            return null;
        }

        try {
            return PixBrCode::gerar($chave, $nome, $cidade, $valor, $txid);
        } catch (InvalidArgumentException $e) {
            return null;
        }
    }

    /** wa.me só com números, com DDI 55 quando faltar. Vazio se não parecer um telefone. */
    public static function linkWhatsapp(string $numero): string
    {
        $d = (string) preg_replace('/\D/', '', $numero);
        if (strlen($d) < 10 || strlen($d) > 13) {
            return '';
        }
        if (strlen($d) <= 11) {
            $d = '55' . $d;
        }

        return 'https://wa.me/' . $d;
    }

    /** @return array{chave_pix:string,pix_beneficiario:string,pix_cidade:string} */
    public static function lerRecebimento(int $empresaId): array
    {
        $stmt = Database::conectar()->prepare('SELECT chave_pix, pix_beneficiario, pix_cidade FROM empresas WHERE id = :id');
        $stmt->execute([':id' => $empresaId]);
        $l = $stmt->fetch() ?: [];

        return [
            'chave_pix' => (string) ($l['chave_pix'] ?? ''),
            'pix_beneficiario' => (string) ($l['pix_beneficiario'] ?? ''),
            'pix_cidade' => (string) ($l['pix_cidade'] ?? ''),
        ];
    }

    /**
     * Valida e grava a chave PIX da loja. Os três campos vazios limpam o cadastro.
     * Retorna null se deu certo, ou a mensagem de erro.
     */
    public static function salvarRecebimento(int $empresaId, string $chave, string $beneficiario, string $cidade): ?string
    {
        $chave = PixBrCode::normalizarChave($chave);
        $nome = PixBrCode::limparTexto($beneficiario, 25);
        $cid = PixBrCode::limparTexto($cidade, 15);

        $todosVazios = $chave === '' && trim($beneficiario) === '' && trim($cidade) === '';
        if (!$todosVazios) {
            if ($chave === '' || strlen($chave) > 77) {
                return 'Informe a chave PIX (até 77 caracteres).';
            }
            if ($nome === '' || $cid === '') {
                return 'Informe o nome do recebedor e a cidade (apenas letras e números).';
            }
        }

        $stmt = Database::conectar()->prepare(
            'UPDATE empresas SET chave_pix = :c, pix_beneficiario = :n, pix_cidade = :d WHERE id = :id'
        );
        $ok = $stmt->execute([
            ':c' => $todosVazios ? null : $chave,
            ':n' => $todosVazios ? null : $nome,
            ':d' => $todosVazios ? null : $cid,
            ':id' => $empresaId,
        ]);

        return $ok ? null : 'Não foi possível salvar agora.';
    }
}
