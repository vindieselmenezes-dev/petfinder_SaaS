<?php declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';

// Só administrador global: aqui se confirma (ou recusa) dinheiro que entrou.
if (!isset($_SESSION['usuario_id']) || ($_SESSION['perfil_tipo'] ?? '') !== 'administrador') {
    header('Location: ' . Url::pagina('login.php'));
    exit;
}

require_once '../../app/Controllers/AssinaturaPixController.php';
require_once '../../app/Helpers/Csrf.php';

$ctrl = new AssinaturaPixController();
$h = static fn (?string $s): string => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');

const FILTRO_PADRAO = 'Aguardando';
$statusValidos = ['Aguardando', 'Confirmada', 'Recusada', 'Cancelada'];
$filtro = (string) ($_GET['status'] ?? $_POST['filtro'] ?? FILTRO_PADRAO);
if ($filtro !== 'todos' && !in_array($filtro, $statusValidos, true)) {
    $filtro = FILTRO_PADRAO;
}
$voltarPara = Url::pagina('admin_assinaturas.php') . '?status=' . rawurlencode($filtro);

/*
|--------------------------------------------------------------------------
| Ações: confirmar recebimento / recusar (só POST + CSRF)
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Middleware::exigirCsrfValido();

    $id = (int) ($_POST['id'] ?? 0);
    $acao = (string) ($_POST['acao'] ?? '');
    $adminId = (int) Auth::id();

    if ($acao === 'confirmar' && $ctrl->confirmar($id, $adminId)) {
        Flash::sucesso('Pagamento confirmado: o plano foi ativado por ' . AssinaturaPix::PERIODO_DIAS . ' dias e o cliente foi avisado.');
    } elseif ($acao === 'recusar' && $ctrl->recusar($id, $adminId, (string) ($_POST['motivo'] ?? ''))) {
        Flash::sucesso('Pedido recusado e o cliente foi avisado.');
    } else {
        Flash::erro('Não foi possível concluir. Talvez o pedido já tenha sido resolvido.');
    }

    Url::redirecionar($voltarPara);
    exit;
}

$pedidos = $ctrl->listar($filtro === 'todos' ? null : $filtro);
$pendentes = $ctrl->contarAguardando();
$cfgPix = $ctrl->configPix();
$cores = ['Aguardando' => '#f39c12', 'Confirmada' => '#27ae60', 'Recusada' => '#e74c3c', 'Cancelada' => '#7f8c8d'];

$tituloPagina = 'Assinaturas de planos';
require_once '../../app/Includes/header.php';
require_once '../../app/Includes/menu.php';
?>

<main class="conteudo">
<div class="container">

    <div style="background: white; padding: 30px; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); width: 100%; max-width: 1200px; margin: 0 auto;">

        <h1 style="color: #2c3e50; margin-bottom: 5px;">💳 Assinaturas de planos</h1>
        <p style="color: #7f8c8d; margin-bottom: 20px;">
            Pedidos de plano pagos por PIX. Confira o recebimento no extrato (o <strong>código do pedido</strong> vai dentro do PIX)
            e clique em <strong>Confirmar pagamento</strong>: o plano é ativado por <?= (int) AssinaturaPix::PERIODO_DIAS ?> dias e o cliente é avisado.
        </p>

        <?php if ($cfgPix === null): ?>
            <div style="background:#fdecea; border-left:4px solid #e74c3c; padding:12px 16px; border-radius:6px; margin-bottom:20px;">
                A <strong>chave PIX</strong> ainda não está configurada: ninguém consegue gerar o pagamento.
                <a href="<?= $h(Url::pagina('admin_configuracoes.php')) ?>">Configurar agora</a>.
            </div>
        <?php endif; ?>

        <div style="background:#fff8e1; border-left:4px solid #f39c12; padding:12px 16px; border-radius:6px; margin-bottom:20px;">
            <strong><?= (int) $pendentes ?></strong> pedido(s) aguardando conferência de pagamento.
        </div>

        <form method="get" style="margin-bottom: 20px; display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
            <label for="status" style="font-weight:bold; color:#2c3e50;">Mostrar:</label>
            <select name="status" id="status" onchange="this.form.submit()" style="padding:8px; border-radius:6px; border:1px solid #ccd1d9;">
                <?php foreach (array_merge(['todos'], $statusValidos) as $opcao): ?>
                    <option value="<?= $h($opcao) ?>" <?= $opcao === $filtro ? 'selected' : '' ?>><?= $opcao === 'todos' ? 'Todos os pedidos' : $h($opcao) ?></option>
                <?php endforeach; ?>
            </select>
            <noscript><button type="submit" class="btn-acao" style="background:#2563eb; color:white; border:none;">Filtrar</button></noscript>
        </form>

        <table class="tabela-pets tabela-cartao-mobile">
            <thead>
                <tr>
                    <th>Pedido</th>
                    <th>Cadastro</th>
                    <th>Plano</th>
                    <th>Valor</th>
                    <th>Status</th>
                    <th style="text-align: center;">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($pedidos)): ?>
                    <?php foreach ($pedidos as $p): ?>
                        <?php $alvo = $p['empresa_id'] !== null ? '🏢 ' . (string) $p['empresa_nome'] : '🐕 ' . (string) $p['prestador_nome']; ?>
                        <tr>
                            <td data-col="nome" style="font-weight: bold;">
                                <?= $h($p['codigo']) ?>
                                <br><small style="font-weight:normal; color:#7f8c8d;"><?= $h(date('d/m/Y H:i', strtotime((string) $p['criado_em']))) ?></small>
                            </td>
                            <td data-th="Cadastro">
                                <?= $h($alvo) ?>
                                <br><small style="color:#7f8c8d;"><?= $h($p['solicitante_nome']) ?> · <?= $h($p['solicitante_email']) ?></small>
                                <?php if (!empty($p['observacao_cliente'])): ?>
                                    <br><small style="color:#2c3e50;">Pago por: <?= $h($p['observacao_cliente']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td data-th="Plano"><?= $h($p['plano_nome']) ?></td>
                            <td data-th="Valor" style="white-space:nowrap;">R$ <?= number_format((float) $p['valor'], 2, ',', '.') ?></td>
                            <td data-th="Status">
                                <span style="background: <?= $cores[$p['status']] ?? '#7f8c8d' ?>; color: white; padding: 3px 8px; border-radius: 4px; font-size: 13px; font-weight: bold;"><?= $h($p['status']) ?></span>
                                <?php if (!empty($p['motivo_admin'])): ?><br><small style="color:#7f8c8d;"><?= $h($p['motivo_admin']) ?></small><?php endif; ?>
                            </td>
                            <td data-col="acoes" style="text-align: center;">
                                <?php if ($p['status'] === 'Aguardando'): ?>
                                    <form method="post" style="display:inline" onsubmit="return confirm('Confirmar que o PIX deste pedido (<?= $h($p['codigo']) ?>, R$ <?= number_format((float) $p['valor'], 2, ',', '.') ?>) foi recebido?');">
                                        <?= Csrf::campoHtml() ?>
                                        <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                        <input type="hidden" name="acao" value="confirmar">
                                        <input type="hidden" name="filtro" value="<?= $h($filtro) ?>">
                                        <button type="submit" class="btn-acao" style="background:#27ae60; color:white; border:none; cursor:pointer;">✅ Confirmar pagamento</button>
                                    </form>
                                    <form method="post" style="display:inline-flex; gap:4px; margin-top:6px;" onsubmit="return confirm('Recusar este pedido?');">
                                        <?= Csrf::campoHtml() ?>
                                        <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                        <input type="hidden" name="acao" value="recusar">
                                        <input type="hidden" name="filtro" value="<?= $h($filtro) ?>">
                                        <input type="text" name="motivo" placeholder="Motivo (opcional)" maxlength="255" style="padding:4px 6px; border:1px solid #ccd1d9; border-radius:4px; width:150px;">
                                        <button type="submit" class="btn-acao" style="background:#e74c3c; color:white; border:none; cursor:pointer;">✖ Recusar</button>
                                    </form>
                                <?php else: ?>
                                    <span style="color:#95a5a6;">&mdash;</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" style="padding: 20px; text-align: center; color: #95a5a6; font-style: italic;">Nenhum pedido neste filtro.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <p style="color:#95a5a6; font-size:13px; margin-top:15px;">Mostrando até os 200 pedidos mais recentes do filtro.</p>
    </div>
</div>
</main>

<?php require_once '../../app/Includes/footer.php'; ?>
