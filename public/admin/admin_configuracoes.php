<?php

declare(strict_types=1);

/**
 * ==========================================================
 * PETFINDER BRASIL — Configurações gerais (admin)
 * ==========================================================
 * Tela pequena e propositalmente simples: hoje só liga/desliga a
 * moderação de campanhas por parceiro (antes só dava pra mudar
 * editando a tabela `configuracoes` direto no banco). Se no futuro
 * mais chaves de `configuracoes` precisarem de uma tela, esse é o
 * lugar natural pra crescer — mas comecei só com o que foi pedido,
 * pra não criar um "gerenciador genérico de config" que ninguém usa.
 */

require_once __DIR__ . '/../../app/bootstrap.php';

Middleware::exigirTipo(Auth::TIPO_ADMINISTRADOR);

$pdo = Database::conectar();

const CHAVE_MODERACAO_CAMPANHAS = 'moderacao_campanhas_ativa';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    Middleware::exigirCsrfValido();

    // Segundo formulário desta página: chave PIX que recebe os pagamentos dos planos.
    if (($_POST['form'] ?? '') === 'pix') {
        $erroPix = (new AssinaturaPixController())->salvarConfigPix(
            (string) ($_POST['pix_chave'] ?? ''),
            (string) ($_POST['pix_beneficiario'] ?? ''),
            (string) ($_POST['pix_cidade'] ?? '')
        );
        if ($erroPix === null) {
            Flash::sucesso('Chave PIX salva. Os pedidos de plano novos já usam esses dados.');
        } else {
            Flash::erro($erroPix);
        }
        header('Location: ' . Url::pagina('admin_configuracoes.php'));
        exit;
    }

    $novoValor = ($_POST['moderacao_campanhas_ativa'] ?? '0') === '1' ? '1' : '0';

    // Cria a chave se ainda não existir (migration_026 não aplicada) ou só atualiza o valor.
    // Não dá para depender de rowCount(): salvar o MESMO valor devolve 0 linhas alteradas, e o
    // INSERT que vinha depois estourava erro de chave duplicada (HTTP 500).
    $pdo->prepare("
        INSERT INTO configuracoes (chave_config, valor_config, descricao)
        VALUES (:chave, :valor, 'Se \"1\", toda campanha/evento/doação nova de um parceiro entra como pendente até um administrador aprovar.')
        ON DUPLICATE KEY UPDATE valor_config = VALUES(valor_config)
    ")->execute([':chave' => CHAVE_MODERACAO_CAMPANHAS, ':valor' => $novoValor]);

    Flash::sucesso($novoValor === '1' ? 'Moderação de campanhas ativada.' : 'Moderação de campanhas desativada.');
    header('Location: ' . Url::pagina('admin_configuracoes.php'));
    exit;
}

$stmt = $pdo->prepare("SELECT valor_config FROM configuracoes WHERE chave_config = :chave");
$stmt->execute([':chave' => CHAVE_MODERACAO_CAMPANHAS]);
$valorAtual = $stmt->fetchColumn();

// false = a linha nem existe ainda (migration_026 não aplicada nesse banco)
$migrationAplicada = $valorAtual !== false;
$moderacaoAtiva = $migrationAplicada && (string) $valorAtual === '1';

$stmtPix = $pdo->query("SELECT chave_config, valor_config FROM configuracoes WHERE chave_config IN ('pix_chave','pix_beneficiario','pix_cidade')");
$pix = $stmtPix->fetchAll(PDO::FETCH_KEY_PAIR);

$tituloPagina = 'Configurações gerais';

require_once __DIR__ . '/../../app/Includes/header.php';
require_once __DIR__ . '/../../app/Includes/menu.php';

?>

<main class="container" style="margin-top:100px; margin-left:240px; padding:20px; max-width:800px;">

    <div style="background:#fff; padding:30px; border-radius:12px; box-shadow:0 4px 6px rgba(0,0,0,0.05);">

        <h1 class="fw-bold" style="font-size:26px; margin-bottom:6px;">⚙️ Configurações gerais</h1>
        <p style="color:#7f8c8d; margin-bottom:30px;">
            Chaves globais do site (tabela <code>configuracoes</code>).
        </p>

        <?php if (!$migrationAplicada): ?>
            <div class="alert alert-warning">
                A <code>migration_026_moderacao_campanhas.sql</code> ainda não foi aplicada neste banco.
                Salvar aqui já cria a chave <code>moderacao_campanhas_ativa</code>, mas o restante da
                moderação (colunas <code>status_moderacao</code> em <code>parceiro_campanhas</code>) só
                funciona depois que a migration rodar.
            </div>
        <?php endif; ?>

        <hr>

        <h2 class="h5 fw-bold">Moderação de campanhas por parceiro</h2>
        <p class="small text-muted">
            Desligada (padrão): uma campanha/evento/doação nova já publica na hora, assim que o parceiro
            que a criou estiver aprovado. Ligada: toda publicação nova (e toda edição de uma já aprovada)
            entra como pendente e só fica visível no site depois que um administrador aprovar em
            <a href="<?= Url::pagina('admin_campanhas.php') ?>">Moderação de Campanhas</a>.
        </p>

        <form method="POST">
            <?= Csrf::campoHtml() ?>

            <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" role="switch"
                    id="moderacao_campanhas_ativa" name="moderacao_campanhas_ativa" value="1"
                    <?= $moderacaoAtiva ? 'checked' : '' ?>>
                <label class="form-check-label" for="moderacao_campanhas_ativa">
                    Exigir aprovação de admin para campanhas
                </label>
            </div>

            <button type="submit" class="btn btn-primary">Salvar</button>
        </form>

        <hr class="my-4">

        <h2 class="h5 fw-bold">Chave PIX dos planos</h2>
        <p class="small text-muted">
            É para essa chave que empresas e prestadores pagam a assinatura. O pedido gera um PIX com o valor do plano e um
            código de identificação, e você confirma o recebimento em
            <a href="<?= Url::pagina('admin_assinaturas.php') ?>">Assinaturas de Planos</a>.
            Sem os três campos preenchidos, o botão de assinar fica indisponível.
        </p>

        <form method="POST">
            <?= Csrf::campoHtml() ?>
            <input type="hidden" name="form" value="pix">

            <div class="mb-3">
                <label for="pix_chave" class="form-label fw-semibold">Chave PIX</label>
                <input type="text" class="form-control" id="pix_chave" name="pix_chave" maxlength="77"
                    value="<?= htmlspecialchars((string) ($pix['pix_chave'] ?? '')) ?>" autocomplete="off">
                <div class="form-text">CPF ou CNPJ (só números), e-mail, celular no formato +5511999999999 ou chave aleatória.</div>
            </div>
            <div class="row">
                <div class="col-md-7 mb-3">
                    <label for="pix_beneficiario" class="form-label fw-semibold">Nome do recebedor</label>
                    <input type="text" class="form-control" id="pix_beneficiario" name="pix_beneficiario" maxlength="25"
                        value="<?= htmlspecialchars((string) ($pix['pix_beneficiario'] ?? '')) ?>">
                    <div class="form-text">Como aparece para quem paga. Até 25 letras, sem acento.</div>
                </div>
                <div class="col-md-5 mb-3">
                    <label for="pix_cidade" class="form-label fw-semibold">Cidade</label>
                    <input type="text" class="form-control" id="pix_cidade" name="pix_cidade" maxlength="15"
                        value="<?= htmlspecialchars((string) ($pix['pix_cidade'] ?? '')) ?>">
                    <div class="form-text">Até 15 letras.</div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">Salvar chave PIX</button>
        </form>

    </div>

</main>

<?php require_once __DIR__ . '/../../app/Includes/footer.php'; ?>

</div>

</body>

</html>
