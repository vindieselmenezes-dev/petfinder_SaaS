<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/../../app/Controllers/AssinaturaPixController.php';
require_once __DIR__ . '/../../app/Helpers/Csrf.php';

Middleware::exigirLogin();

$usuarioId = (int) Auth::id();
$ctrl = new AssinaturaPixController();
$h = static fn (?string $s): string => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$brl = static fn (float $v): string => 'R$ ' . number_format($v, 2, ',', '.');
$paginaAtual = Url::pagina('assinar_plano.php');

/*
|--------------------------------------------------------------------------
| 1) Acompanhar um pedido existente (?id=) — ações: salvar observação / cancelar
|--------------------------------------------------------------------------
*/
$pedidoId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

if ($pedidoId > 0) {
    $pedido = $ctrl->buscarPorId($pedidoId);

    // Só quem pediu (ou o administrador) vê o pedido; para os outros é como se não existisse.
    if (!$pedido || ((int) $pedido['usuario_id'] !== $usuarioId && !Auth::ehAdministrador())) {
        Flash::erro('Pedido não encontrado.');
        Url::redirecionar(Url::pagina('dashboard.php'));
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        Middleware::exigirCsrfValido();
        $acao = (string) ($_POST['acao'] ?? '');

        if ($acao === 'observacao' && $ctrl->enviarObservacao($pedidoId, $usuarioId, (string) ($_POST['observacao'] ?? ''))) {
            Flash::sucesso('Anotação salva. Ela ajuda a equipe a encontrar o seu pagamento.');
        } elseif ($acao === 'cancelar' && $ctrl->cancelar($pedidoId, $usuarioId)) {
            Flash::sucesso('Pedido cancelado.');
        } else {
            Flash::erro('Não foi possível concluir essa ação.');
        }
        Url::redirecionar($paginaAtual . '?id=' . $pedidoId);
        exit;
    }

    $codigoPix = $pedido['status'] === 'Aguardando' ? $ctrl->codigoPix($pedido) : null;
    $cfgPix = $ctrl->configPix();
    $nomeAlvo = $pedido['empresa_id'] !== null ? (string) $pedido['empresa_nome'] : (string) $pedido['prestador_nome'];
    $linkPainel = $pedido['empresa_id'] !== null
        ? Url::pagina('painel_b2b.php') . '?empresa_id=' . (int) $pedido['empresa_id']
        : Url::pagina('prestador.php') . '?id=' . (int) $pedido['prestador_id'] . '&voce=1';
    $linkPlanos = Url::pagina('planos.php') . '?' . ($pedido['empresa_id'] !== null ? 'empresa_id=' . (int) $pedido['empresa_id'] : 'prestador_id=' . (int) $pedido['prestador_id']);
    $coresStatus = ['Aguardando' => '#f39c12', 'Confirmada' => '#27ae60', 'Recusada' => '#e74c3c', 'Cancelada' => '#7f8c8d'];

    $tituloPagina = 'Pagamento do plano';
    require_once '../../app/Includes/header.php';
    require_once '../../app/Includes/menu.php';
    ?>
    <main class="conteudo">
        <div class="container" style="max-width:720px; margin:0 auto;">
            <div style="background:#fff; padding:28px; border-radius:12px; box-shadow:0 4px 6px rgba(0,0,0,.05);">

                <h1 style="color:#2c3e50; margin-bottom:4px;">💳 Plano <?= $h($pedido['plano_nome']) ?></h1>
                <p style="color:#7f8c8d; margin-bottom:18px;">
                    Para <strong><?= $h($nomeAlvo) ?></strong> ·
                    <span style="background:<?= $coresStatus[$pedido['status']] ?? '#7f8c8d' ?>; color:#fff; padding:2px 8px; border-radius:4px; font-size:13px; font-weight:bold;"><?= $h($pedido['status']) ?></span>
                </p>

                <?php if ($pedido['status'] === 'Aguardando'): ?>
                    <?php if ($codigoPix === null): ?>
                        <div style="background:#fdecea; border-left:4px solid #e74c3c; padding:12px 16px; border-radius:6px;">
                            O pagamento por PIX ainda não está configurado. Fale com o suporte.
                        </div>
                    <?php else: ?>
                        <p style="margin-bottom:6px;"><strong>Valor:</strong> <?= $brl((float) $pedido['valor']) ?> (30 dias de plano)</p>
                        <ol style="color:#34495e; padding-left:20px; margin-bottom:18px;">
                            <li>Abra o app do seu banco e escolha <strong>Pix → Ler QR Code</strong> (ou <strong>Pix Copia e Cola</strong>).</li>
                            <li>Confira o valor e o recebedor e conclua o pagamento.</li>
                            <li>Aguarde: a nossa equipe confere o recebimento, ativa o plano e avisa você aqui no site.</li>
                        </ol>

                        <div style="text-align:center; margin-bottom:14px;">
                            <img src="https://api.qrserver.com/v1/create-qr-code/?size=240x240&margin=8&data=<?= rawurlencode($codigoPix) ?>"
                                alt="QR Code PIX no valor de <?= $h($brl((float) $pedido['valor'])) ?>" width="240" height="240"
                                style="border:1px solid #e5e5e5; border-radius:8px; background:#fff;">
                            <?php if ($cfgPix): ?>
                                <div style="color:#7f8c8d; font-size:13px; margin-top:6px;">Recebedor: <?= $h($cfgPix['beneficiario']) ?></div>
                            <?php endif; ?>
                        </div>

                        <label for="pixCopiaCola" style="font-weight:bold; color:#2c3e50;">PIX Copia e Cola</label>
                        <textarea id="pixCopiaCola" readonly rows="4" style="width:100%; font-family:monospace; font-size:12px; padding:8px; border:1px solid #ccd1d9; border-radius:6px;"><?= $h($codigoPix) ?></textarea>
                        <button type="button" id="btnCopiar" class="btn-acao" style="background:#2563eb; color:#fff; border:none; cursor:pointer; margin:8px 0 18px;">📋 Copiar código</button>

                        <p style="color:#7f8c8d; font-size:13px; margin-bottom:18px;">
                            Código do pedido: <strong><?= $h($pedido['codigo']) ?></strong> — ele já vai dentro do PIX para a equipe localizar o seu pagamento.
                        </p>

                        <form method="post" style="margin-bottom:14px;">
                            <?= Csrf::campoHtml() ?>
                            <input type="hidden" name="id" value="<?= $pedidoId ?>">
                            <input type="hidden" name="acao" value="observacao">
                            <label for="observacao" style="font-weight:bold; color:#2c3e50;">Nome de quem pagou (se for diferente do seu)</label>
                            <div style="display:flex; gap:8px; flex-wrap:wrap; margin-top:4px;">
                                <input type="text" id="observacao" name="observacao" maxlength="255" value="<?= $h($pedido['observacao_cliente']) ?>"
                                    style="flex:1; min-width:200px; padding:8px; border:1px solid #ccd1d9; border-radius:6px;">
                                <button type="submit" class="btn-acao" style="background:#27ae60; color:#fff; border:none; cursor:pointer;">Salvar</button>
                            </div>
                        </form>

                        <form method="post" onsubmit="return confirm('Cancelar este pedido? Se você já pagou, não cancele: fale com o suporte.');">
                            <?= Csrf::campoHtml() ?>
                            <input type="hidden" name="id" value="<?= $pedidoId ?>">
                            <input type="hidden" name="acao" value="cancelar">
                            <button type="submit" style="background:none; border:none; color:#e74c3c; cursor:pointer; text-decoration:underline; padding:0;">Cancelar pedido</button>
                        </form>
                    <?php endif; ?>

                <?php elseif ($pedido['status'] === 'Confirmada'): ?>
                    <div style="background:#e8f8f0; border-left:4px solid #27ae60; padding:12px 16px; border-radius:6px; margin-bottom:16px;">
                        Pagamento confirmado! O plano <strong><?= $h($pedido['plano_nome']) ?></strong> está ativo.
                    </div>
                    <a href="<?= $h($linkPainel) ?>" class="btn-acao" style="background:#27ae60; color:#fff; text-decoration:none; display:inline-block;">Ir para o meu painel</a>

                <?php elseif ($pedido['status'] === 'Recusada'): ?>
                    <div style="background:#fdecea; border-left:4px solid #e74c3c; padding:12px 16px; border-radius:6px; margin-bottom:16px;">
                        Não conseguimos confirmar este pagamento.
                        <?php if (!empty($pedido['motivo_admin'])): ?><br><strong>Motivo:</strong> <?= $h($pedido['motivo_admin']) ?><?php endif; ?>
                    </div>
                    <a href="<?= $h($linkPlanos) ?>" class="btn-acao" style="background:#2563eb; color:#fff; text-decoration:none; display:inline-block;">Fazer um novo pedido</a>

                <?php else: ?>
                    <p style="color:#7f8c8d;">Este pedido foi cancelado.</p>
                    <a href="<?= $h($linkPlanos) ?>" class="btn-acao" style="background:#2563eb; color:#fff; text-decoration:none; display:inline-block;">Ver os planos</a>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <script>
        (function () {
            var b = document.getElementById('btnCopiar'), t = document.getElementById('pixCopiaCola');
            if (!b || !t) { return; }
            b.addEventListener('click', function () {
                t.select();
                var ok = function () { var x = b.textContent; b.textContent = '✅ Copiado!'; setTimeout(function () { b.textContent = x; }, 1800); };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(t.value).then(ok, function () { document.execCommand('copy'); ok(); });
                } else { document.execCommand('copy'); ok(); }
            });
        })();
    </script>
    <?php
    require_once '../../app/Includes/footer.php';
    exit;
}

/*
|--------------------------------------------------------------------------
| 2) Novo pedido (?empresa_id= ou ?prestador_id= e plano_id=) — confirma e gera o PIX
|--------------------------------------------------------------------------
*/
$empresaId = (int) ($_GET['empresa_id'] ?? $_POST['empresa_id'] ?? 0);
$prestadorId = (int) ($_GET['prestador_id'] ?? $_POST['prestador_id'] ?? 0);
$planoId = (int) ($_GET['plano_id'] ?? $_POST['plano_id'] ?? 0);
$voltarPlanos = Url::pagina('planos.php') . '?' . ($empresaId > 0 ? 'empresa_id=' . $empresaId : 'prestador_id=' . $prestadorId);

if ($planoId <= 0 || ($empresaId <= 0 && $prestadorId <= 0)) {
    Url::redirecionar(Url::raiz('index.html'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Middleware::exigirCsrfValido();
    $r = $ctrl->solicitar($usuarioId, $empresaId ?: null, $prestadorId ?: null, $planoId);

    if ($r['ok']) {
        Url::redirecionar($paginaAtual . '?id=' . (int) $r['id']);
    } else {
        Flash::erro($r['erro'] ?? 'Não foi possível gerar o pedido.');
        Url::redirecionar($voltarPlanos);
    }
    exit;
}

// Tela de confirmação (GET): se já existe pedido em aberto desse plano, vai direto para ele.
if (!$ctrl->usuarioPodeAssinar($usuarioId, $empresaId ?: null, $prestadorId ?: null)) {
    Flash::erro('Você não tem permissão para contratar plano para este cadastro.');
    Url::redirecionar(Url::pagina('dashboard.php'));
    exit;
}

$plano = (new Plano())->buscarPorId($planoId);
if (!$plano || !(int) $plano['ativo'] || (float) $plano['preco_mensal'] <= 0) {
    Flash::erro('Plano indisponível para contratação.');
    Url::redirecionar($voltarPlanos);
    exit;
}

$tituloPagina = 'Assinar plano';
require_once '../../app/Includes/header.php';
require_once '../../app/Includes/menu.php';
?>
<main class="conteudo">
    <div class="container" style="max-width:620px; margin:0 auto;">
        <div style="background:#fff; padding:28px; border-radius:12px; box-shadow:0 4px 6px rgba(0,0,0,.05);">
            <h1 style="color:#2c3e50; margin-bottom:6px;">Assinar o plano <?= $h($plano['nome']) ?></h1>
            <p style="font-size:22px; font-weight:bold; color:#27ae60; margin-bottom:12px;">
                <?= $brl((float) $plano['preco_mensal']) ?> <small style="font-size:14px; color:#7f8c8d; font-weight:normal;">por 30 dias</small>
            </p>
            <p style="color:#34495e;">
                O pagamento é feito por <strong>PIX</strong>. Depois de gerar o código, você paga no app do seu banco e a nossa equipe
                confere o recebimento e ativa o plano. Você acompanha o andamento aqui no site.
            </p>
            <form method="post" style="margin-top:20px;">
                <?= Csrf::campoHtml() ?>
                <input type="hidden" name="empresa_id" value="<?= $empresaId ?>">
                <input type="hidden" name="prestador_id" value="<?= $prestadorId ?>">
                <input type="hidden" name="plano_id" value="<?= $planoId ?>">
                <button type="submit" class="btn-acao" style="background:#27ae60; color:#fff; border:none; cursor:pointer; padding:10px 18px; font-size:16px;">Gerar PIX</button>
                <a href="<?= $h($voltarPlanos) ?>" style="margin-left:12px; color:#7f8c8d;">Voltar aos planos</a>
            </form>
        </div>
    </div>
</main>
<?php require_once '../../app/Includes/footer.php'; ?>
