<?php

declare(strict_types=1);

/**
 * ==========================================================
 * Testes: pagamento direto à loja (marketplace)
 * PagamentoDireto + regras de quem atende o pedido
 * ==========================================================
 */

echo "\n--- Testando pagamento direto à loja ---\n";

if (!function_exists('pixLerCampos')) {
    function pixLerCampos(string $payload): array
    {
        $campos = [];
        $i = 0;
        $n = strlen($payload);
        while ($i + 4 <= $n) {
            $campos[substr($payload, $i, 2)] = substr($payload, $i + 4, (int) substr($payload, $i + 2, 2));
            $i += 4 + (int) substr($payload, $i + 2, 2);
        }

        return $campos;
    }
}

TestKit::run('blocos: pedido de uma loja gera um bloco com o valor total, contatos e PIX da loja', function () {
    $pedido = ['id' => 77, 'valor_produtos' => 100.0, 'valor_total' => 100.0, 'itens' => [
        ['empresa_id' => 7, 'subtotal' => 60.0], ['empresa_id' => 7, 'subtotal' => 40.0],
    ]];
    $empresas = [7 => ['nome_fantasia' => 'Loja A', 'telefone' => '(31) 3333-4444', 'whatsapp' => '(31) 99999-8888', 'email' => 'a@loja.com',
        'chave_pix' => '79146708634', 'pix_beneficiario' => 'LOJA A', 'pix_cidade' => 'OURO BRANCO']];

    $b = PagamentoDireto::calcularBlocos($pedido, $empresas);
    TestKit::assertEquals(1, count($b));
    TestKit::assertEquals(100.0, $b[0]['valor']);
    TestKit::assertEquals('Loja A', $b[0]['nome']);
    TestKit::assertEquals('https://wa.me/5531999998888', $b[0]['whatsapp']);
    TestKit::assertEquals('PED77L7', $b[0]['txid']);

    $campos = pixLerCampos($b[0]['pix']);
    TestKit::assertEquals('100.00', $campos['54']);
    TestKit::assertEquals('79146708634', pixLerCampos($campos['26'])['01']);
    TestKit::assertEquals('PED77L7', pixLerCampos($campos['62'])['05']);
    TestKit::assertEquals(substr($b[0]['pix'], -4), PixBrCode::crc16(substr($b[0]['pix'], 0, -4)), 'CRC do PIX da loja');
});

TestKit::run('blocos: loja sem PIX cadastrado mostra só os contatos (pix = null)', function () {
    $pedido = ['id' => 1, 'valor_produtos' => 50.0, 'valor_total' => 50.0, 'itens' => [['empresa_id' => 9, 'subtotal' => 50.0]]];
    $b = PagamentoDireto::calcularBlocos($pedido, [9 => ['nome_fantasia' => 'Loja B', 'telefone' => '31 3333-0000', 'chave_pix' => '', 'pix_beneficiario' => '', 'pix_cidade' => '']]);
    TestKit::assertNull($b[0]['pix']);
    TestKit::assertEquals('31 3333-0000', $b[0]['telefone']);
});

TestKit::run('blocos: pedido com duas lojas e cupom rateia o desconto e fecha o total no centavo', function () {
    $pedido = ['id' => 5, 'valor_produtos' => 100.0, 'valor_total' => 90.0, 'itens' => [
        ['empresa_id' => 1, 'subtotal' => 33.33], ['empresa_id' => 2, 'subtotal' => 66.67],
    ]];
    $b = PagamentoDireto::calcularBlocos($pedido, []);
    TestKit::assertEquals(2, count($b));
    TestKit::assertEquals(90.0, round($b[0]['valor'] + $b[1]['valor'], 2), 'a soma dos blocos precisa ser o total do pedido');
    TestKit::assertEquals(30.0, $b[0]['valor']);
    TestKit::assertEquals(60.0, $b[1]['valor']);
    TestKit::assertEquals('PED5L1', $b[0]['txid']);
    TestKit::assertNull($b[0]['pix'], 'sem dados da loja não há PIX');
});

TestKit::run('blocos: pedido vazio não gera nada e whatsapp inválido vira vazio', function () {
    TestKit::assertEquals([], PagamentoDireto::calcularBlocos(['id' => 1, 'itens' => []], []));
    TestKit::assertEquals('', PagamentoDireto::linkWhatsapp('123'));
    TestKit::assertEquals('https://wa.me/5531988887777', PagamentoDireto::linkWhatsapp('31 98888-7777'));
    TestKit::assertEquals('https://wa.me/5531988887777', PagamentoDireto::linkWhatsapp('+55 31 98888-7777'));
});

TestKit::run('statusPermitidoParaLoja: loja avança o pedido, mas não reabre nem volta para "Aguardando"', function () {
    TestKit::assertTrue(Pedido::statusPermitidoParaLoja('Aguardando Pagamento', 'Pago'));
    TestKit::assertTrue(Pedido::statusPermitidoParaLoja('Aguardando Pagamento', 'Cancelado'));
    TestKit::assertTrue(Pedido::statusPermitidoParaLoja('Pago', 'Separação'));
    TestKit::assertTrue(Pedido::statusPermitidoParaLoja('Enviado', 'Entregue'));
    TestKit::assertFalse(Pedido::statusPermitidoParaLoja('Pago', 'Aguardando Pagamento'), 'não volta para aguardando');
    TestKit::assertFalse(Pedido::statusPermitidoParaLoja('Entregue', 'Cancelado'), 'pedido entregue não muda');
    TestKit::assertFalse(Pedido::statusPermitidoParaLoja('Cancelado', 'Pago'), 'pedido cancelado não volta');
    TestKit::assertFalse(Pedido::statusPermitidoParaLoja('Pago', 'Pago'), 'mesmo status');
    TestKit::assertFalse(Pedido::statusPermitidoParaLoja('Pago', 'Inventado'), 'status inexistente');
});

TestKit::run('salvarRecebimento: valida, limpa a máscara do CPF e permite remover o PIX', function () {
    $dono = $GLOBALS['TESTE_USUARIO_ID'];
    $empresaId = (new EmpresaController())->cadastrar([
        'usuario_id' => $dono, 'categoria_id' => 1,
        'nome_fantasia' => TESTE_MARCADOR . '_LojaDireta', 'cidade' => TESTE_MARCADOR . '_Cid', 'estado' => 'MG',
    ]);
    TestKit::assertTrue(is_int($empresaId) && $empresaId > 0, 'empresa de teste');
    $GLOBALS['TESTE_DIRETO_EMPRESA_A'] = $empresaId;

    TestKit::assertNotNull(PagamentoDireto::salvarRecebimento($empresaId, '', 'Loja', 'Cidade'), 'sem chave não salva');
    TestKit::assertNotNull(PagamentoDireto::salvarRecebimento($empresaId, '79146708634', '', 'Cidade'), 'sem nome não salva');
    TestKit::assertEquals('', PagamentoDireto::lerRecebimento($empresaId)['chave_pix'], 'nada deveria ter sido gravado');

    TestKit::assertNull(PagamentoDireto::salvarRecebimento($empresaId, '791.467.086-34', 'Sérgio de Souza Menezes', 'Ouro Branco'));
    $r = PagamentoDireto::lerRecebimento($empresaId);
    TestKit::assertEquals('79146708634', $r['chave_pix']);
    TestKit::assertEquals('SERGIO DE SOUZA MENEZES', $r['pix_beneficiario']);
    TestKit::assertEquals('OURO BRANCO', $r['pix_cidade']);
});

TestKit::run('pedido de uma loja: só a equipe dela atende; pedido com duas lojas só o administrador', function () {
    $pdo = Database::conectar();
    $dono = $GLOBALS['TESTE_USUARIO_ID'];
    $comprador = $GLOBALS['TESTE_USUARIO2_ID'];
    $empresaA = $GLOBALS['TESTE_DIRETO_EMPRESA_A'];
    $empresaB = (new EmpresaController())->cadastrar([
        'usuario_id' => $comprador, 'categoria_id' => 1,
        'nome_fantasia' => TESTE_MARCADOR . '_LojaDiretaB', 'cidade' => TESTE_MARCADOR . '_Cid', 'estado' => 'MG',
    ]);
    $produtos = new ProdutoController();
    $prodA = $produtos->cadastrar(['empresa_id' => $empresaA, 'nome' => TESTE_MARCADOR . '_ProdA', 'preco_venda' => '40.00']);
    $prodB = $produtos->cadastrar(['empresa_id' => $empresaB, 'nome' => TESTE_MARCADOR . '_ProdB', 'preco_venda' => '60.00']);
    TestKit::assertTrue(is_int($prodA) && is_int($prodB), 'produtos de teste');
    foreach ([$prodA, $prodB] as $pid) {
        $pdo->prepare('DELETE FROM estoque WHERE produto_id = ?')->execute([$pid]);
        $pdo->prepare('INSERT INTO estoque (produto_id, quantidade) VALUES (?, 50)')->execute([$pid]);
    }
    $GLOBALS['TESTE_DIRETO_PRODUTOS'] = [$prodA, $prodB];

    $pm = new Pedido();
    $r1 = $pm->criar($comprador, [['produto_id' => $prodA, 'quantidade' => 2]], 1);
    $r2 = $pm->criar($comprador, [['produto_id' => $prodA, 'quantidade' => 1], ['produto_id' => $prodB, 'quantidade' => 1]], 1);
    TestKit::assertTrue($r1['sucesso'] && $r2['sucesso'], 'pedidos de teste deveriam ser criados');
    $GLOBALS['TESTE_DIRETO_PEDIDOS'] = [$r1['pedido_id'], $r2['pedido_id']];

    TestKit::assertEquals($empresaA, $pm->lojaUnicaDoPedido($r1['pedido_id']));
    TestKit::assertNull($pm->lojaUnicaDoPedido($r2['pedido_id']), 'pedido com duas lojas não tem loja única');
    TestKit::assertTrue($pm->usuarioPodeAtenderComoLoja($r1['pedido_id'], $dono), 'dono da loja atende o próprio pedido');
    TestKit::assertFalse($pm->usuarioPodeAtenderComoLoja($r1['pedido_id'], $comprador), 'o comprador não atende pedido de outra loja');
    TestKit::assertFalse($pm->usuarioPodeAtenderComoLoja($r2['pedido_id'], $dono), 'pedido misto não pode ser atendido por uma loja só');

    $lista = $pm->listarPedidosDaLoja($empresaA);
    $porId = array_column($lista, null, 'id');
    TestKit::assertEquals(1, (int) $porId[$r1['pedido_id']]['qtd_lojas']);
    TestKit::assertEquals(2, (int) $porId[$r2['pedido_id']]['qtd_lojas']);
    TestKit::assertEquals('80.00', number_format((float) $porId[$r1['pedido_id']]['total_loja'], 2, '.', ''), 'a loja vê só a parte dela');
    TestKit::assertEquals('40.00', number_format((float) $porId[$r2['pedido_id']]['total_loja'], 2, '.', ''));

    // o aviso de pedido novo chegou à equipe da loja A
    $stmtN = $pdo->prepare("SELECT COUNT(*) FROM notificacoes WHERE usuario_id = ? AND titulo = 'Novo pedido na sua loja'");
    $stmtN->execute([$dono]);
    TestKit::assertTrue((int) $stmtN->fetchColumn() >= 2, 'a loja deveria ser avisada de cada pedido');

    // blocos do pedido misto: duas lojas, soma = total do pedido
    $pedido = $pm->buscarPorId($r2['pedido_id'], $comprador);
    $blocos = PagamentoDireto::blocos($pedido);
    TestKit::assertEquals(2, count($blocos));
    TestKit::assertEquals(round((float) $pedido['valor_total'], 2), round($blocos[0]['valor'] + $blocos[1]['valor'], 2));
    $porLoja = array_column($blocos, null, 'empresa_id');
    TestKit::assertEquals(40.0, $porLoja[$empresaA]['valor']);
    TestKit::assertNotNull($porLoja[$empresaA]['pix'], 'a loja A cadastrou o PIX');
    TestKit::assertNull($porLoja[$empresaB]['pix'], 'a loja B não cadastrou o PIX');
});

TestKit::run('limpa os pedidos e produtos criados por esta seção', function () {
    $pdo = Database::conectar();
    foreach ($GLOBALS['TESTE_DIRETO_PEDIDOS'] ?? [] as $pedidoId) {
        foreach (['pedido_itens', 'pagamentos', 'pedido_status_historico'] as $tabela) {
            try {
                $pdo->prepare("DELETE FROM {$tabela} WHERE pedido_id = ?")->execute([$pedidoId]);
            } catch (Throwable $e) {
                // tabela sem essa coluna/estrutura: segue, a limpeza geral cuida do resto
            }
        }
        $pdo->prepare('DELETE FROM pedidos WHERE id = ?')->execute([$pedidoId]);
    }
    foreach ($GLOBALS['TESTE_DIRETO_PRODUTOS'] ?? [] as $pid) {
        $pdo->prepare('DELETE FROM estoque WHERE produto_id = ?')->execute([$pid]);
    }
    TestKit::assertTrue(true);
});
