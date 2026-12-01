<?php

declare(strict_types=1);

/**
 * ==========================================================
 * Testes: assinatura de planos por PIX (confirmação manual)
 * PixBrCode, AssinaturaPix e AssinaturaPixController
 * ==========================================================
 */

echo "\n--- Testando assinatura de planos por PIX ---\n";

/** Lê o BR Code como lista de campos (id => valor) para conferir a estrutura. */
function pixLerCampos(string $payload): array
{
    $campos = [];
    $i = 0;
    $n = strlen($payload);
    while ($i + 4 <= $n) {
        $id = substr($payload, $i, 2);
        $tam = (int) substr($payload, $i + 2, 2);
        $campos[$id] = substr($payload, $i + 4, $tam);
        $i += 4 + $tam;
    }

    return $campos;
}

TestKit::run('PixBrCode: CRC16 bate com o valor de referência do padrão', function () {
    TestKit::assertEquals('29B1', PixBrCode::crc16('123456789'));
});

TestKit::run('PixBrCode::gerar monta um BR Code com os campos, o valor e o CRC corretos', function () {
    $p = PixBrCode::gerar('pix@ecosistempet.com.br', 'EcoSistemPet Ltda', 'São Paulo', 49.9, 'EPABC123');
    $c = pixLerCampos($p);

    TestKit::assertEquals('01', $c['00']);
    TestKit::assertEquals('986', $c['53']);
    TestKit::assertEquals('49.90', $c['54']);
    TestKit::assertEquals('BR', $c['58']);
    TestKit::assertEquals('ECOSISTEMPET LTDA', $c['59']);
    TestKit::assertEquals('SAO PAULO', $c['60']);
    $conta = pixLerCampos($c['26']);
    TestKit::assertEquals('br.gov.bcb.pix', $conta['00']);
    TestKit::assertEquals('pix@ecosistempet.com.br', $conta['01']);
    TestKit::assertEquals('EPABC123', pixLerCampos($c['62'])['05']);
    TestKit::assertEquals(substr($p, -4), PixBrCode::crc16(substr($p, 0, -4)), 'CRC16 do final deveria conferir');
    TestKit::assertEquals('6304', substr($p, -8, 4), 'o CRC vem logo depois do campo 63');
});

TestKit::run('PixBrCode limpa texto, rejeita dados incompletos e valor zero', function () {
    TestKit::assertEquals('SAO JOAO ACAI CIA', PixBrCode::limparTexto('  São João — Açaí & Cia! ', 25));
    TestKit::assertEquals(15, strlen(PixBrCode::limparTexto('Ribeirão Preto do Norte', 15)));
    TestKit::assertEquals('EP12ab', PixBrCode::limparTxid('EP-12 ab'));

    $falhas = 0;
    foreach ([['', 'Nome', 'Cidade', 10.0], ['chave', '', 'Cidade', 10.0], ['chave', 'Nome', '', 10.0], ['chave', 'Nome', 'Cidade', 0.0]] as $args) {
        try {
            PixBrCode::gerar($args[0], $args[1], $args[2], $args[3], 'EP1');
        } catch (InvalidArgumentException $e) {
            $falhas++;
        }
    }
    TestKit::assertEquals(4, $falhas, 'os 4 casos inválidos deveriam ser recusados');
});

TestKit::run('PixBrCode::normalizarChave tira a máscara de CPF, CNPJ e celular e preserva o resto', function () {
    TestKit::assertEquals('79146708634', PixBrCode::normalizarChave('791.467.086-34'));
    TestKit::assertEquals('12345678000199', PixBrCode::normalizarChave('12.345.678/0001-99'));
    TestKit::assertEquals('+5531999998888', PixBrCode::normalizarChave('(31) 99999-8888'));
    TestKit::assertEquals('+5531999998888', PixBrCode::normalizarChave('+55 31 99999-8888'));
    TestKit::assertEquals('+5555999998888', PixBrCode::normalizarChave('(55) 99999-8888'), 'DDD 55 não pode ser confundido com o código do país');
    TestKit::assertEquals('79146708634', PixBrCode::normalizarChave('79146708634'), 'número puro não muda (pode ser CPF)');
    TestKit::assertEquals('pix@ecosistempet.com.br', PixBrCode::normalizarChave('  pix@ecosistempet.com.br '));
    TestKit::assertEquals('123e4567-e12b-12d1-a456-426655440000', PixBrCode::normalizarChave('123e4567-e12b-12d1-a456-426655440000'));
    TestKit::assertEquals('+5511999999999', PixBrCode::normalizarChave('+5511999999999'));
});

TestKit::run('PixBrCode::gerar com CPF mascarado gera o mesmo código que com CPF só em números', function () {
    $a = PixBrCode::gerar('791.467.086-34', 'Sergio de Souza Menezes', 'Ouro Branco', 49.9, 'EPTESTE1');
    $b = PixBrCode::gerar('79146708634', 'Sergio de Souza Menezes', 'Ouro Branco', 49.9, 'EPTESTE1');
    TestKit::assertEquals($b, $a);
    TestKit::assertEquals('79146708634', pixLerCampos(pixLerCampos($a)['26'])['01']);
});

/** Atalhos de consulta ao banco usados nos testes de integração abaixo. */
function assinTesteDias(string $tabela, int $id): int
{
    $stmt = Database::conectar()->prepare("SELECT DATEDIFF(plano_expira_em, CURDATE()) FROM {$tabela} WHERE id = ?");
    $stmt->execute([$id]);

    return (int) $stmt->fetchColumn();
}

function assinTesteLinha(string $tabela, int $id): array
{
    $stmt = Database::conectar()->prepare("SELECT * FROM {$tabela} WHERE id = ?");
    $stmt->execute([$id]);

    return $stmt->fetch() ?: [];
}

function assinTestePlanoId(string $slug): int
{
    $stmt = Database::conectar()->prepare('SELECT id FROM planos WHERE slug = ?');
    $stmt->execute([$slug]);

    return (int) $stmt->fetchColumn();
}

TestKit::run('solicitar() exige PIX configurado, plano pago e ser o responsável pelo cadastro', function () {
    $pdo = Database::conectar();
    $stmt = $pdo->query("SELECT chave_config, valor_config FROM configuracoes WHERE chave_config IN ('pix_chave','pix_beneficiario','pix_cidade')");
    $GLOBALS['TESTE_PIX_ORIGINAL'] = $stmt->fetchAll(PDO::FETCH_KEY_PAIR); // devolvido no último teste desta seção

    $empresaId = (new EmpresaController())->cadastrar([
        'usuario_id' => $GLOBALS['TESTE_USUARIO_ID'],
        'categoria_id' => 1,
        'nome_fantasia' => TESTE_MARCADOR . '_EmpresaPix',
        'cidade' => TESTE_MARCADOR . '_CidadePix',
        'estado' => 'MG',
    ]);
    TestKit::assertTrue(is_int($empresaId) && $empresaId > 0, 'empresa de teste deveria ser criada');
    $GLOBALS['TESTE_ASSIN_EMPRESA'] = $empresaId;

    $ctrl = new AssinaturaPixController();
    $prof = assinTestePlanoId('profissional');
    $dono = $GLOBALS['TESTE_USUARIO_ID'];

    (new AssinaturaPix())->salvarConfigPix('', '', '');
    $r = $ctrl->solicitar($dono, $empresaId, null, $prof);
    TestKit::assertFalse($r['ok'], 'sem PIX configurado não deveria criar pedido');

    TestKit::assertNull($ctrl->salvarConfigPix('pix@ecosistempet.com.br', 'EcoSistemPet', 'Sao Paulo'), 'config válida deveria salvar');
    TestKit::assertNotNull($ctrl->salvarConfigPix('', 'x', 'y'), 'chave vazia deveria ser recusada');

    TestKit::assertFalse($ctrl->solicitar($GLOBALS['TESTE_USUARIO2_ID'], $empresaId, null, $prof)['ok'], 'quem não é responsável não pode pedir plano');
    TestKit::assertFalse($ctrl->solicitar($dono, $empresaId, null, assinTestePlanoId('gratis'))['ok'], 'plano Grátis não é contratável por PIX');
    TestKit::assertFalse($ctrl->solicitar($dono, $empresaId, null, 999999)['ok'], 'plano inexistente');
    TestKit::assertFalse($ctrl->solicitar($dono, null, null, $prof)['ok'], 'sem empresa nem prestador');
    TestKit::assertFalse($ctrl->solicitar($dono, $empresaId, 1, $prof)['ok'], 'não pode misturar empresa e prestador');
});

TestKit::run('solicitar() cria o pedido com o valor do plano e reaproveita o pedido em aberto', function () {
    $ctrl = new AssinaturaPixController();
    $empresaId = $GLOBALS['TESTE_ASSIN_EMPRESA'];
    $prof = assinTestePlanoId('profissional');

    $r1 = $ctrl->solicitar($GLOBALS['TESTE_USUARIO_ID'], $empresaId, null, $prof);
    TestKit::assertTrue($r1['ok'], 'deveria criar o pedido');
    $s = $ctrl->buscarPorId($r1['id']);
    TestKit::assertEquals('Aguardando', $s['status']);
    TestKit::assertEquals('49.90', $s['valor']);
    TestKit::assertTrue((bool) preg_match('/^EP[0-9A-F]{10}$/', $s['codigo']), 'código do pedido fora do formato');

    $r2 = $ctrl->solicitar($GLOBALS['TESTE_USUARIO_ID'], $empresaId, null, $prof);
    TestKit::assertEquals($r1['id'], $r2['id'], 'segundo pedido igual deveria reaproveitar o primeiro');

    $pix = $ctrl->codigoPix($s);
    TestKit::assertNotNull($pix);
    TestKit::assertEquals(substr($pix, -4), PixBrCode::crc16(substr($pix, 0, -4)), 'CRC do PIX do pedido');
    TestKit::assertEquals($s['codigo'], pixLerCampos(pixLerCampos($pix)['62'])['05'], 'o código do pedido deveria ir como identificador do PIX');
    TestKit::assertEquals('49.90', pixLerCampos($pix)['54']);

    $GLOBALS['TESTE_ASSIN_PEDIDO'] = $r1['id'];
});

TestKit::run('confirmar() ativa o plano por 30 dias, registra auditoria e não repete', function () {
    $ctrl = new AssinaturaPixController();
    $empresaId = $GLOBALS['TESTE_ASSIN_EMPRESA'];
    $pedido = $GLOBALS['TESTE_ASSIN_PEDIDO'];
    $prof = assinTestePlanoId('profissional');

    TestKit::assertTrue($ctrl->confirmar($pedido, $GLOBALS['TESTE_USUARIO2_ID']), 'confirmação deveria funcionar');

    $e = assinTesteLinha('empresas', $empresaId);
    TestKit::assertEquals($prof, (int) $e['plano_id'], 'empresa deveria estar no plano contratado');
    TestKit::assertEquals('Ativo', $e['status_pagamento']);
    TestKit::assertEquals(30, assinTesteDias('empresas', $empresaId), 'plano deveria vencer em 30 dias');
    TestKit::assertEquals('Confirmada', $ctrl->buscarPorId($pedido)['status']);

    $stmtN = Database::conectar()->prepare("SELECT COUNT(*) FROM notificacoes WHERE usuario_id = ? AND titulo = 'Plano ativado'");
    $stmtN->execute([$GLOBALS['TESTE_USUARIO_ID']]);
    TestKit::assertTrue((int) $stmtN->fetchColumn() >= 1, 'o responsável deveria ser avisado da ativação');

    $stmt = Database::conectar()->prepare("SELECT COUNT(*) FROM auditoria WHERE tabela = 'empresas' AND registro_id = ? AND detalhes LIKE '%PIX%'");
    $stmt->execute([$empresaId]);
    TestKit::assertTrue((int) $stmt->fetchColumn() >= 1, 'deveria registrar a confirmação na auditoria');

    TestKit::assertFalse($ctrl->confirmar($pedido, $GLOBALS['TESTE_USUARIO2_ID']), 'confirmar de novo não pode estender o plano');
    TestKit::assertEquals(30, assinTesteDias('empresas', $empresaId), 'vencimento não pode mudar na 2ª tentativa');
});

TestKit::run('renovação: mesmo plano ainda válido soma 30 dias ao vencimento; vencido conta de hoje', function () {
    $ctrl = new AssinaturaPixController();
    $pdo = Database::conectar();
    $empresaId = $GLOBALS['TESTE_ASSIN_EMPRESA'];
    $dono = $GLOBALS['TESTE_USUARIO_ID'];
    $prof = assinTestePlanoId('profissional');

    $pdo->prepare('UPDATE empresas SET plano_expira_em = DATE_ADD(CURDATE(), INTERVAL 10 DAY) WHERE id = ?')->execute([$empresaId]);
    $r = $ctrl->solicitar($dono, $empresaId, null, $prof);
    TestKit::assertTrue($ctrl->confirmar($r['id'], $GLOBALS['TESTE_USUARIO2_ID']));
    TestKit::assertEquals(40, assinTesteDias('empresas', $empresaId), 'faltavam 10 dias + 30 = 40');

    $pdo->prepare('UPDATE empresas SET plano_expira_em = DATE_SUB(CURDATE(), INTERVAL 5 DAY) WHERE id = ?')->execute([$empresaId]);
    $r = $ctrl->solicitar($dono, $empresaId, null, $prof);
    TestKit::assertTrue($ctrl->confirmar($r['id'], $GLOBALS['TESTE_USUARIO2_ID']));
    TestKit::assertEquals(30, assinTesteDias('empresas', $empresaId), 'plano vencido conta 30 dias a partir de hoje');
});

TestKit::run('trocar para outro plano pago conta 30 dias a partir de hoje', function () {
    $ctrl = new AssinaturaPixController();
    $pdo = Database::conectar();
    $empresaId = $GLOBALS['TESTE_ASSIN_EMPRESA'];
    $destaque = assinTestePlanoId('destaque');

    $pdo->prepare('UPDATE empresas SET plano_expira_em = DATE_ADD(CURDATE(), INTERVAL 10 DAY) WHERE id = ?')->execute([$empresaId]);
    $r = $ctrl->solicitar($GLOBALS['TESTE_USUARIO_ID'], $empresaId, null, $destaque);
    TestKit::assertEquals('99.90', $ctrl->buscarPorId($r['id'])['valor']);
    TestKit::assertTrue($ctrl->confirmar($r['id'], $GLOBALS['TESTE_USUARIO2_ID']));

    $e = assinTesteLinha('empresas', $empresaId);
    TestKit::assertEquals($destaque, (int) $e['plano_id']);
    TestKit::assertEquals(30, assinTesteDias('empresas', $empresaId), 'plano diferente começa hoje (sem somar os dias do anterior)');
});

TestKit::run('recusar() não mexe no plano e só vale uma vez; cancelar() só pelo dono', function () {
    $ctrl = new AssinaturaPixController();
    $empresaId = $GLOBALS['TESTE_ASSIN_EMPRESA'];
    $dono = $GLOBALS['TESTE_USUARIO_ID'];
    $outro = $GLOBALS['TESTE_USUARIO2_ID'];
    $prof = assinTestePlanoId('profissional');

    $planoAntes = (int) assinTesteLinha('empresas', $empresaId)['plano_id'];
    $diasAntes = assinTesteDias('empresas', $empresaId);

    $r = $ctrl->solicitar($dono, $empresaId, null, $prof);
    TestKit::assertTrue($ctrl->recusar($r['id'], $outro, 'Pagamento não localizado'));
    $s = $ctrl->buscarPorId($r['id']);
    TestKit::assertEquals('Recusada', $s['status']);
    TestKit::assertEquals('Pagamento não localizado', $s['motivo_admin']);
    TestKit::assertFalse($ctrl->recusar($r['id'], $outro, 'de novo'), 'recusa repetida');
    TestKit::assertFalse($ctrl->confirmar($r['id'], $outro), 'pedido recusado não pode ser confirmado');
    TestKit::assertEquals($planoAntes, (int) assinTesteLinha('empresas', $empresaId)['plano_id'], 'recusar não pode mudar o plano');
    TestKit::assertEquals($diasAntes, assinTesteDias('empresas', $empresaId), 'recusar não pode mudar o vencimento');

    $r2 = $ctrl->solicitar($dono, $empresaId, null, $prof);
    TestKit::assertFalse($ctrl->cancelar($r2['id'], $outro), 'outra pessoa não cancela o pedido');
    TestKit::assertTrue($ctrl->enviarObservacao($r2['id'], $dono, 'Pago por Maria Silva'));
    TestKit::assertEquals('Pago por Maria Silva', $ctrl->buscarPorId($r2['id'])['observacao_cliente']);
    TestKit::assertTrue($ctrl->cancelar($r2['id'], $dono), 'o responsável cancela o próprio pedido');
    TestKit::assertFalse($ctrl->enviarObservacao($r2['id'], $dono, 'tarde demais'), 'pedido cancelado não aceita observação');
});

TestKit::run('prestador autônomo: pedido e confirmação ativam o plano do perfil', function () {
    if (empty($GLOBALS['TESTE_PRESTADOR_ID'])) {
        return; // o perfil de teste vem do PrestadorTest; sem ele não há o que conferir aqui
    }
    $ctrl = new AssinaturaPixController();
    $prestadorId = (int) $GLOBALS['TESTE_PRESTADOR_ID'];
    $prof = assinTestePlanoId('profissional');

    TestKit::assertFalse($ctrl->solicitar($GLOBALS['TESTE_USUARIO2_ID'], null, $prestadorId, $prof)['ok'], 'só o dono do perfil pede plano');

    $r = $ctrl->solicitar($GLOBALS['TESTE_USUARIO_ID'], null, $prestadorId, $prof);
    TestKit::assertTrue($r['ok'], 'dono do perfil deveria conseguir pedir');
    TestKit::assertTrue($ctrl->confirmar($r['id'], $GLOBALS['TESTE_USUARIO2_ID']));

    TestKit::assertEquals($prof, (int) assinTesteLinha('prestadores_servico', $prestadorId)['plano_id']);
    TestKit::assertEquals(30, assinTesteDias('prestadores_servico', $prestadorId));
});

TestKit::run('devolve a chave PIX original ao banco (o teste não deixa dados de teste na configuração)', function () {
    $stmt = Database::conectar()->prepare("
        INSERT INTO configuracoes (chave_config, valor_config) VALUES (?, ?)
        ON DUPLICATE KEY UPDATE valor_config = VALUES(valor_config)
    ");
    foreach (['pix_chave', 'pix_beneficiario', 'pix_cidade'] as $k) {
        $stmt->execute([$k, $GLOBALS['TESTE_PIX_ORIGINAL'][$k] ?? '']);
    }
    TestKit::assertTrue(true);
});
