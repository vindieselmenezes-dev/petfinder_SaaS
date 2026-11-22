<?php

declare(strict_types=1);

/**
 * Testes de regressão: tela de Configurações gerais e aviso de confirmação.
 */

echo "\n--- Testando Configurações gerais e avisos de confirmação ---\n";

TestKit::run('configuracoes: salvar o MESMO valor duas vezes não dá erro (era HTTP 500)', function () {
    $pdo = Database::conectar();
    $chave = 'teste_cfg_' . uniqid();
    // Mesmo SQL da tela admin_configuracoes.php
    $sql = "INSERT INTO configuracoes (chave_config, valor_config, descricao) VALUES (:c, :v, 'teste')
            ON DUPLICATE KEY UPDATE valor_config = VALUES(valor_config)";
    $stmt = $pdo->prepare($sql);

    $stmt->execute([':c' => $chave, ':v' => '1']);
    $stmt->execute([':c' => $chave, ':v' => '1']); // mesmo valor: antes quebrava
    $stmt->execute([':c' => $chave, ':v' => '0']);

    $ler = $pdo->prepare('SELECT valor_config FROM configuracoes WHERE chave_config = ?');
    $ler->execute([$chave]);
    TestKit::assertEquals('0', (string) $ler->fetchColumn());

    $pdo->prepare('DELETE FROM configuracoes WHERE chave_config = ?')->execute([$chave]);
});

TestKit::run('admin_configuracoes.php não decide "inserir" pelo rowCount() do UPDATE', function () {
    $fonte = (string) file_get_contents(__DIR__ . '/../public/admin/admin_configuracoes.php');
    TestKit::assertTrue(str_contains($fonte, 'ON DUPLICATE KEY UPDATE'), 'deveria usar upsert');
    TestKit::assertFalse(str_contains($fonte, 'rowCount() === 0'), 'rowCount()===0 volta a causar erro 500 ao salvar o mesmo valor');
});

TestKit::run('dashboard.css deixa o aviso de confirmação visível (o topo fixo o escondia)', function () {
    $css = (string) file_get_contents(__DIR__ . '/../assets/css/dashboard.css');
    TestKit::assertTrue(str_contains($css, '.wrapper > .alert.alert-dismissible'), 'faltou a regra do aviso');
    TestKit::assertTrue((bool) preg_match('/\\.wrapper > \\.alert\\.alert-dismissible\\s*\\{[^}]*position:\\s*fixed[^}]*z-index:\\s*1[1-9]\\d\\d/s', $css), 'o aviso precisa ficar acima do topo (z-index maior que 1000)');
});
