<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
$planoGratis = 'Grátis';
$naoInformado = 'Não informado';

require_once __DIR__ . '/../../app/Models/Usuario.php';
require_once __DIR__ . '/../../app/Models/MetricaEmpresa.php';
require_once __DIR__ . '/../../app/Controllers/EmpresaController.php';
$pdo = Database::conectar();


// 2. SEGURANÇA E VALIDAÇÃO DE ACESSO
if (!isset($_SESSION['usuario_id']) || !isset($_GET['empresa_id'])) {
    header('Location: ' . Url::pagina('login.php'));
    exit();
}

$empresaId = (int) ($_GET['empresa_id'] ?? 0);
$usuarioId = (int) $_SESSION['usuario_id'];

$authorized = false;
$empresaData = null;

// ====== VALIDAÇÃO DE ACESSO VIA EMPRESA_EQUIPE ======
$stmtAcesso = $pdo->prepare("
    SELECT e.id AS empresa_id, e.nome_fantasia, e.ativo, e.status_pagamento, e.plano_id, p.nome AS plano_nome, p.destaque AS plano_destaque, ee.papel
    FROM empresa_equipe ee
    JOIN empresas e ON e.id = ee.empresa_id
    LEFT JOIN planos p ON p.id = e.plano_id
    WHERE ee.empresa_id = ? AND ee.usuario_id = ? AND ee.status = 'ativo'
");
$stmtAcesso->execute([$empresaId, $usuarioId]);
$empresaData = $stmtAcesso->fetch();

if ($empresaData) {
    $authorized = true;
} elseif (isset($_SESSION['is_impersonating']) && $_SESSION['is_impersonating'] === true && (int) ($_SESSION['impersonated_empresa_id'] ?? 0) === $empresaId) {
    $stmtEmpCheck = $pdo->prepare("
        SELECT e.id AS empresa_id, e.nome_fantasia, e.ativo, e.status_pagamento, e.plano_id, p.nome AS plano_nome, p.destaque AS plano_destaque
        FROM empresas e
        LEFT JOIN planos p ON p.id = e.plano_id
        WHERE e.id = ?
    ");
    $stmtEmpCheck->execute([$empresaId]);
    $dbEmp = $stmtEmpCheck->fetch();
    if ($dbEmp) {
        $authorized = true;
        $empresaData = [
            'empresa_id' => $dbEmp['empresa_id'],
            'nome_fantasia' => $dbEmp['nome_fantasia'],
            'ativo' => $dbEmp['ativo'],
            'status_pagamento' => $dbEmp['status_pagamento'],
            'plano_id' => $dbEmp['plano_id'],
            'plano_nome' => $dbEmp['plano_nome'],
            'plano_destaque' => $dbEmp['plano_destaque'],
            'papel' => 'suporte técnico (via impersonate)'
        ];
    }
}
// ========================================================

if (!$authorized) {
    die("<h1 style='color:red; text-align:center; margin-top:50px;'>🚨 Erro de Segurança: Você não tem permissão para acessar os dados desta empresa.</h1>");
}

// Empresa fica em modo somente-leitura se estiver inativa, com o
// faturamento atrasado/suspenso (empresas.status_pagamento), OU se o
// período de teste do plano já venceu sem assinar um plano pago.
$statusPagamento = $empresaData['status_pagamento'] ?? 'Ativo';
$trialVencido = (new EmpresaController())->trialVencido($empresaId);
$readOnly = empty($empresaData['ativo']) || $statusPagamento !== 'Ativo' || $trialVencido;
$papelUsuario = $empresaData['papel'] ?? '';
$podeGerenciarFaturamento = in_array($papelUsuario, ['proprietario', 'administrador', 'suporte técnico (via impersonate)'], true);
$metricas = (new MetricaEmpresa())->resumo($empresaId);

// 3. INCLUI O CABEÇALHO E MENU DO PROJETO 1
include_once __DIR__ . '/../../app/Includes/header.php';
include_once __DIR__ . '/../../app/Includes/menu.php';
?>

<!-- CONTEÚDO DO PAINEL B2B -->
<main class="container"
    style="margin-top: 100px !important; margin-bottom: 50px; margin-left: 240px; padding: 20px; display: block !important;">

    <h2>Painel Corporativo B2B</h2>
    <p>
        Empresa: <strong><?php echo htmlspecialchars($empresaData['nome_fantasia'] ?? 'Minha Empresa'); ?></strong>
        (Perfil: <?php echo htmlspecialchars(ucfirst($empresaData['papel'] ?? 'colaborador')); ?>)
        <?php
        $corStatus = ['Ativo' => '#2ecc71', 'Atrasado' => '#f39c12', 'Suspenso' => '#e74c3c'][$statusPagamento] ?? '#95a5a6';
        ?>
        <span
            style="background: <?php echo $corStatus; ?>; color: white; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; margin-left: 8px;">
            💳 <?php echo htmlspecialchars($statusPagamento); ?>
        </span>
        <span
            style="background: <?php echo !empty($empresaData['plano_destaque']) ? '#f39c12' : '#3498db'; ?>; color: white; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; margin-left: 8px;">
            📦 Plano <?php echo htmlspecialchars($empresaData['plano_nome'] ?? $planoGratis); ?>
        </span>
    </p>

    <?php if ($trialVencido): ?>
        <div class="mensagem erro" style="margin-bottom: 20px;">
            ⏰ O período de teste do seu plano <strong><?php echo htmlspecialchars($empresaData['plano_nome'] ?? $planoGratis); ?></strong> venceu.
            Sua empresa também parou de aparecer nas buscas públicas. Escolha um plano pago pra reativar.
            <br>
            <a href="planos.php?empresa_id=<?php echo $empresaId; ?>" class="btn-acao" style="background:#015C1E; color:white; display:inline-block; margin-top:8px;">📈 Ver planos</a>
        </div>
    <?php elseif ($readOnly): ?>
        <div class="mensagem erro" style="margin-bottom: 20px;">
            ⚠️ Esta empresa está em modo somente-leitura porque o faturamento está
            <strong><?php echo htmlspecialchars($statusPagamento); ?></strong>.
            Novos registros clínicos ficam bloqueados até a situação ser regularizada.
        </div>
    <?php endif; ?>

    <?php if ($podeGerenciarFaturamento): ?>
        <?php if (PagamentoSimulado::usuarioPodeSimular((int) $empresaId)): ?>
        <div class="org-item" style="margin-bottom: 25px;">
            <strong style="display:block; margin-bottom:10px;">💳 Simulador de Faturamento (teste)</strong>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <a <?= AcaoPost::atributos(Url::pagina('simular_faturamento.php'), ['empresa_id' => (int) $empresaId, 'status' => 'Ativo']) ?> class="btn-acao"
                    style="background:#2ecc71; color:white;">Marcar Ativo</a>
                <a <?= AcaoPost::atributos(Url::pagina('simular_faturamento.php'), ['empresa_id' => (int) $empresaId, 'status' => 'Atrasado']) ?> class="btn-acao"
                    style="background:#f39c12; color:white;">Marcar Atrasado</a>
                <a <?= AcaoPost::atributos(Url::pagina('simular_faturamento.php'), ['empresa_id' => (int) $empresaId, 'status' => 'Suspenso']) ?> class="btn-acao"
                    style="background:#e74c3c; color:white;">Marcar Suspenso</a>
            </div>
        </div>
        <?php endif; ?>

        <div class="org-item" style="margin-bottom: 25px;">
            <strong style="display:block; margin-bottom:10px;">📦 Plano da Empresa</strong>
            <p style="margin: 0 0 10px 0;">
                Plano atual: <strong><?php echo htmlspecialchars($empresaData['plano_nome'] ?? $planoGratis); ?></strong>
            </p>
            <?php
            // Validade do plano, pedido de PIX em aberto e renovação. Qualquer falha aqui (ex.: migração 034 ainda
            // não aplicada) apenas esconde este bloco: o painel continua funcionando.
            $vencimentoTxt = '';
            $vencimentoCor = '#7f8c8d';
            $pedidoAberto = null;
            $podeRenovarPix = false;
            try {
                $stmtPlano = $pdo->prepare('SELECT e.plano_expira_em, e.plano_id, p.preco_mensal FROM empresas e LEFT JOIN planos p ON p.id = e.plano_id WHERE e.id = ?');
                $stmtPlano->execute([$empresaId]);
                $infoPlano = $stmtPlano->fetch() ?: [];

                if (!empty($infoPlano['plano_expira_em'])) {
                    $diff = (new DateTime('today'))->diff(new DateTime((string) $infoPlano['plano_expira_em']));
                    $diasRestantes = $diff->invert ? -$diff->days : $diff->days;
                    $dataBr = date('d/m/Y', strtotime((string) $infoPlano['plano_expira_em']));
                    if ($diasRestantes < 0) {
                        $vencimentoTxt = 'Vencido em ' . $dataBr . ' — sua empresa deixou de aparecer nas buscas.';
                        $vencimentoCor = '#e74c3c';
                    } elseif ($diasRestantes <= 7) {
                        $vencimentoTxt = 'Vence em ' . $diasRestantes . ' dia(s) (' . $dataBr . ').';
                        $vencimentoCor = '#e67e22';
                    } else {
                        $vencimentoTxt = 'Ativo até ' . $dataBr . ' (' . $diasRestantes . ' dias).';
                        $vencimentoCor = '#27ae60';
                    }
                }

                $stmtAberto = $pdo->prepare("SELECT id FROM assinaturas_solicitacoes WHERE empresa_id = ? AND status = 'Aguardando' ORDER BY id DESC LIMIT 1");
                $stmtAberto->execute([$empresaId]);
                $pedidoAberto = $stmtAberto->fetchColumn() ?: null;

                require_once __DIR__ . '/../../app/Controllers/AssinaturaPixController.php';
                $pixPainel = new AssinaturaPixController();
                $podeRenovarPix = (float) ($infoPlano['preco_mensal'] ?? 0) > 0
                    && $pixPainel->configPix() !== null
                    && $pixPainel->usuarioPodeAssinar($usuarioId, $empresaId, null);
            } catch (Throwable $e) {
                error_log('[painel_b2b] bloco de plano: ' . $e->getMessage());
            }
            ?>
            <?php if ($vencimentoTxt !== ''): ?>
                <p style="margin: 0 0 10px 0; color: <?php echo $vencimentoCor; ?>; font-weight: bold;"><?php echo htmlspecialchars($vencimentoTxt); ?></p>
            <?php endif; ?>
            <?php if ($pedidoAberto): ?>
                <p style="margin: 0 0 10px 0; background:#fff8e1; border-left:4px solid #f39c12; padding:8px 12px; border-radius:6px;">
                    Você tem um pagamento por PIX aguardando confirmação.
                    <a href="assinar_plano.php?id=<?php echo (int) $pedidoAberto; ?>">Ver o PIX</a>
                </p>
            <?php endif; ?>
            <a href="planos.php?empresa_id=<?php echo $empresaId; ?>" class="btn-acao"
                style="background:#015C1E; color:white;">Ver planos e trocar</a>
            <?php if ($podeRenovarPix && !$pedidoAberto): ?>
                <a href="assinar_plano.php?empresa_id=<?php echo $empresaId; ?>&plano_id=<?php echo (int) $infoPlano['plano_id']; ?>" class="btn-acao"
                    style="background:#27ae60; color:white;">Renovar com PIX</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <section class="org-item" style="margin-bottom:25px;">
        <strong style="display:block; margin-bottom:10px;">Desempenho dos últimos 30 dias</strong>
        <div style="display:flex; gap:12px; flex-wrap:wrap;">
            <span>Visualizações: <strong><?= $metricas['visualizacao'] ?></strong></span>
            <span>Cliques: <strong><?= $metricas['clique'] ?></strong></span>
            <span>Conversões: <strong><?= $metricas['conversao'] ?></strong></span>
            <span>Conversão: <strong><?= number_format($metricas['taxa_conversao'], 2, ',', '.') ?>%</strong></span>
            <span>Usuários únicos: <strong><?= $metricas['usuarios_unicos'] ?? 0 ?></strong></span>
            <span>Pedidos: <strong><?= $metricas['pedidos'] ?? 0 ?></strong></span>
            <span>Receita: <strong>R$ <?= number_format($metricas['receita'] ?? 0, 2, ',', '.') ?></strong></span>
        </div>
    </section>

    <!-- BOTÃO NOVO ATENDIMENTO -->
    <div style="margin-bottom: 30px;">
        <?php if ($readOnly): ?>
            <button type="button" class="btn btn-disabled"
                style="background: #ccc; color: #666; cursor: not-allowed; padding: 10px 20px; border: 0; font: inherit; border-radius: 4px;"
                onclick="alert('Empresa inativa no momento.')">➕ Novo Registro Clínico</button>
        <?php else: ?>
            <a href="<?= Url::pagina('novo_prontuario.php') ?>?empresa_id=<?php echo $empresaId; ?>" class="btn"
                style="background: #3498db; color: white; padding: 10px 20px; text-decoration: none; border-radius: 4px; display: inline-block; margin-right: 10px;">➕
                Novo Registro Clínico</a>
        <?php endif; ?>
        <a href="<?= Url::pagina('meus_produtos.php') ?>?empresa_id=<?php echo $empresaId; ?>" class="btn"
            style="background: #2ecc71; color: white; padding: 10px 20px; text-decoration: none; border-radius: 4px; display: inline-block;">🛒
            Catálogo de Produtos/Serviços</a>
        <a href="<?= Url::pagina('consultas_empresa.php') ?>?empresa_id=<?php echo $empresaId; ?>" class="btn"
            style="background: #015C1E; color: white; padding: 10px 20px; text-decoration: none; border-radius: 4px; display: inline-block; margin-left: 10px;">🩺
            Consultas Agendadas</a>
        <a href="<?= Url::pagina('vendas_empresa.php') ?>?empresa_id=<?php echo $empresaId; ?>" class="btn"
            style="background: #e67e22; color: white; padding: 10px 20px; text-decoration: none; border-radius: 4px; display: inline-block; margin-left: 10px;">💰
            Vendas</a>
        <a href="<?= Url::pagina('recebimento_empresa.php') ?>?empresa_id=<?php echo $empresaId; ?>" class="btn"
            style="background: #2563eb; color: white; padding: 10px 20px; text-decoration: none; border-radius: 4px; display: inline-block; margin-left: 10px;">🏦
            Recebimento (PIX)</a>
    </div>

    <!-- HISTÓRICO EM FORMATO DE CARDS MOBILE -->
    <h3 class="section-title">📋 Prontuários (Append-Only)</h3>

    <?php
    // Prontuário se liga à empresa através da consulta (consultas.empresa_id),
    // não mais pela coluna legada prontuarios.organizacao_id.
    //
    // Mostra só a VERSÃO ATUAL de cada prontuário: exclui qualquer linha que
    // já tenha sido retificada (ou seja, que apareça como retificacao_de_id
    // de outra linha mais nova). O original nunca é apagado, só deixa de
    // aparecer na lista principal — dá pra ver o histórico completo clicando.
    $stmtHistory = $pdo->prepare("
    SELECT pr.*
    FROM prontuarios pr
    JOIN consultas c ON c.id = pr.consulta_id
    WHERE c.empresa_id = ?
    AND pr.id NOT IN (
        SELECT retificacao_de_id FROM prontuarios WHERE retificacao_de_id IS NOT NULL
    )
    ORDER BY pr.id DESC
");
    $stmtHistory->execute([$empresaId]);
    $historicos = $stmtHistory->fetchAll();


    if (!empty($historicos)):
        foreach ($historicos as $reg):
            ?>
            <div class="record-card"
                style="background: white; border: 1px solid #eee; padding: 15px; border-radius: 8px; margin-bottom: 15px; box-shadow: 0 2px 4px rgba(0,0,0,0.05);">
                <div class="record-header"
                    style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #eee; padding-bottom: 8px; margin-bottom: 10px;">
                    <h4 style="margin: 0;">📋 <strong>Atendimento #<?php echo $reg['id']; ?></strong> (Consulta:
                        #<?php echo $reg['consulta_id']; ?>)
                        <?php if (!empty($reg['retificacao_de_id'])): ?>
                            <span class="badge-status" style="background:#f39c12; margin-left:6px;">retificado</span>
                        <?php endif; ?>
                    </h4>
                </div>
                <div class="record-body">
                    <p style="margin: 5px 0;"><strong>Diagnóstico:</strong>
                        <?php echo htmlspecialchars($reg['diagnostico'] ?? $naoInformado); ?></p>
                    <p style="margin: 5px 0;"><strong>Tratamento:</strong>
                        <?php echo htmlspecialchars($reg['tratamento'] ?? $naoInformado); ?></p>
                    <p style="margin: 5px 0;"><strong>Medicamentos:</strong>
                        <?php echo htmlspecialchars($reg['medicamentos'] ?? $naoInformado); ?></p>
                    <?php if (!empty($reg['recomendacoes'])): ?>
                        <p style="margin: 5px 0; font-size: 13px; color: #777;"><strong>Recomendações:</strong>
                            <?php echo htmlspecialchars($reg['recomendacoes']); ?></p>
                    <?php endif; ?>
                    <?php if (!empty($reg['retificacao_de_id'])): ?>
                        <a href="<?= Url::pagina('historico_prontuario.php') ?>?empresa_id=<?php echo $empresaId; ?>&prontuario_id=<?php echo $reg['id']; ?>"
                            style="color:#7f8c8d; text-decoration:none; font-size:13px; display:inline-block; margin-top:8px;">🕒
                            Ver histórico de versões</a>
                    <?php endif; ?>
                    <?php if (!$readOnly): ?>
                        <a href="<?= Url::pagina('retificar_prontuario.php') ?>?prontuario_id=<?php echo $reg['id']; ?>&empresa_id=<?php echo $empresaId; ?>"
                            class="btn-rectify"
                            style="color: #e67e22; text-decoration: none; font-size: 14px; display: inline-block; margin-top: 10px; margin-left: 12px;">✏️
                            Retificar Registro</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php
        endforeach;
    else:
        ?>
        <p style="color: #777; font-style: italic;">Nenhum prontuário registrado para esta empresa ainda.</p>
        <?php
    endif;
    ?>

</main>

<?php
// 4. INCLUI O RODAPÉ DO PROJETO 1
include_once __DIR__ . '/../../app/Includes/footer.php';
?>
