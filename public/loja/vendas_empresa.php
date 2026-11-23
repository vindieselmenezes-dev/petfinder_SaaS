<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';

if (!isset($_SESSION["usuario_id"])) {
    header('Location: ' . Url::pagina('login.php'));
    exit;
}

require_once "../../app/Controllers/EmpresaController.php";
require_once "../../app/Helpers/EmpresaAcesso.php";
require_once "../../app/Models/Pedido.php";
require_once "../../app/Helpers/PagamentoDireto.php";
require_once "../../app/Helpers/Csrf.php";

$empresaController = new EmpresaController();
$pedidoModel = new Pedido();
$pdo = Database::conectar();

$usuarioId = (int) $_SESSION["usuario_id"];
$empresaId = (int) ($_GET["empresa_id"] ?? 0);

$empresa = $empresaController->buscarPorId($empresaId);

if ($empresa === null || !EmpresaAcesso::temAcesso($pdo, $empresaId, $usuarioId)) {
    Flash::erro("Empresa não encontrada.");
    header('Location: ' . Url::pagina('minhas_empresas.php'));
    exit;
}

$vendas = $pedidoModel->listarVendasPorEmpresa($empresaId);
$pedidosLoja = $pedidoModel->listarPedidosDaLoja($empresaId);
$recebimento = PagamentoDireto::lerRecebimento($empresaId);
$podeAtender = EmpresaAcesso::temAcesso($pdo, $empresaId, $usuarioId, ['proprietario', 'administrador', 'financeiro', 'atendente']);
$urlStatus = Url::pagina('atualizar_status_pedido.php');

$totalVendido = 0.0;
$totalComissao = 0.0;
$totalRepasse = 0.0;
foreach ($vendas as $venda) {
    $totalVendido += (float) $venda['subtotal'];
    $totalComissao += (float) $venda['valor_comissao'];
    $totalRepasse += (float) $venda['valor_repasse'];
}

$corStatus = [
    'Aguardando Pagamento' => 'warning text-dark',
    'Pago' => 'success',
    'Separação' => 'info text-dark',
    'Enviado' => 'primary',
    'Entregue' => 'success',
    'Cancelado' => 'danger',
];

require_once "../../app/Includes/header.php";
require_once "../../app/Includes/menu.php";
?>

<main class="conteudo">

    <h1>💰 Vendas - <?= htmlspecialchars($empresa["nome_fantasia"]) ?></h1>

    <p><a href="<?= Url::pagina('meus_produtos.php') ?>?empresa_id=<?= $empresaId ?>">← Voltar para Produtos</a></p>

    <p class="text-muted" style="max-width: 680px;">
        O cliente <strong>paga direto para a sua loja</strong> (PIX). A plataforma não recebe nem repassa
        dinheiro das vendas: quando o valor cair na sua conta, confirme o recebimento em
        <strong>Pedidos para atender</strong> e o pedido segue para separação e entrega.
        <?php if ($totalVendido > 0 && $totalComissao == 0.0): ?>
            No momento não há comissão: você fica com o valor integral.
        <?php endif; ?>
    </p>

    <?php if ($recebimento['chave_pix'] === ''): ?>
        <div class="alert alert-warning" style="max-width: 680px;">
            Você ainda não cadastrou a <strong>chave PIX da loja</strong>. Sem ela, o cliente só vê os seus
            contatos para combinar o pagamento.
            <a href="<?= Url::pagina('recebimento_empresa.php') ?>?empresa_id=<?= $empresaId ?>">Cadastrar agora</a>
        </div>
    <?php endif; ?>

    <h2 class="h5" style="margin-top: 24px;">Pedidos para atender</h2>
    <table class="tabela-pets tabela-cartao-mobile" style="margin-bottom: 30px;">
        <thead>
            <tr>
                <th>Pedido</th>
                <th>Data</th>
                <th>Cliente</th>
                <th>Total da loja</th>
                <th>Status</th>
                <th>Ação</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($pedidosLoja)): ?>
                <?php foreach ($pedidosLoja as $pl): ?>
                    <?php
                    $unico = (int) $pl['qtd_lojas'] === 1;
                    $encerrado = in_array($pl['status'], ['Entregue', 'Cancelado'], true);
                    $proximos = array_values(array_filter(['Separação', 'Enviado', 'Entregue', 'Cancelado'], static fn ($s) => $s !== $pl['status']));
                    ?>
                    <tr>
                        <td data-col="nome"><?= htmlspecialchars((string) ($pl['numero_pedido'] ?? ('#' . $pl['id']))) ?></td>
                        <td data-th="Data"><?= date('d/m/Y', strtotime((string) $pl['criado_em'])) ?></td>
                        <td data-th="Cliente">
                            <?= htmlspecialchars((string) $pl['cliente_nome']) ?>
                            <?php if (!empty($pl['cliente_telefone'])): ?><br><small class="text-muted"><?= htmlspecialchars((string) $pl['cliente_telefone']) ?></small><?php endif; ?>
                        </td>
                        <td data-th="Total da loja">R$ <?= number_format((float) $pl['total_loja'], 2, ',', '.') ?></td>
                        <td data-th="Status"><span class="badge bg-<?= $corStatus[$pl['status']] ?? 'secondary' ?>"><?= htmlspecialchars((string) $pl['status']) ?></span></td>
                        <td data-th="Ação">
                            <?php if (!$unico): ?>
                                <small class="text-muted">Pedido com várias lojas: a plataforma atualiza o status.</small>
                            <?php elseif (!$podeAtender || $encerrado): ?>
                                <span class="text-muted">&mdash;</span>
                            <?php elseif ($pl['status'] === 'Aguardando Pagamento'): ?>
                                <form method="post" action="<?= htmlspecialchars($urlStatus) ?>" style="display:inline" onsubmit="return confirm('Confirmar que você recebeu o pagamento deste pedido?');">
                                    <?= Csrf::campoHtml() ?>
                                    <input type="hidden" name="pedido_id" value="<?= (int) $pl['id'] ?>">
                                    <input type="hidden" name="status" value="Pago">
                                    <button type="submit" class="btn btn-sm btn-success">✅ Recebi o pagamento</button>
                                </form>
                                <form method="post" action="<?= htmlspecialchars($urlStatus) ?>" style="display:inline" onsubmit="return confirm('Cancelar este pedido? O estoque volta ao catálogo.');">
                                    <?= Csrf::campoHtml() ?>
                                    <input type="hidden" name="pedido_id" value="<?= (int) $pl['id'] ?>">
                                    <input type="hidden" name="status" value="Cancelado">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Cancelar</button>
                                </form>
                            <?php else: ?>
                                <form method="post" action="<?= htmlspecialchars($urlStatus) ?>" style="display:inline-flex; gap:4px;">
                                    <?= Csrf::campoHtml() ?>
                                    <input type="hidden" name="pedido_id" value="<?= (int) $pl['id'] ?>">
                                    <select name="status" class="form-select form-select-sm" style="width:auto;">
                                        <?php foreach ($proximos as $s): ?><option value="<?= htmlspecialchars($s) ?>"><?= htmlspecialchars($s) ?></option><?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn btn-sm btn-primary">Atualizar</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="6">Nenhum pedido ainda.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <h2 class="h5">Itens vendidos</h2>

    <div class="row mb-4" style="display:flex; gap:16px; flex-wrap:wrap;">
        <div class="card" style="padding:16px; min-width:min(200px,100%);">
            <div class="text-muted" style="font-size:.85rem;">Total vendido</div>
            <div style="font-size:1.4rem; font-weight:700;">R$ <?= number_format($totalVendido, 2, ',', '.') ?></div>
        </div>
        <div class="card" style="padding:16px; min-width:min(200px,100%);">
            <div class="text-muted" style="font-size:.85rem;">Comissão da plataforma</div>
            <div style="font-size:1.4rem; font-weight:700; color:#e67e22;">R$ <?= number_format($totalComissao, 2, ',', '.') ?></div>
        </div>
        <div class="card" style="padding:16px; min-width:min(200px,100%);">
            <div class="text-muted" style="font-size:.85rem;">Você receberia</div>
            <div style="font-size:1.4rem; font-weight:700; color:#27ae60;">R$ <?= number_format($totalRepasse, 2, ',', '.') ?></div>
        </div>
    </div>

    <table class="tabela-pets tabela-cartao-mobile">
        <thead>
            <tr>
                <th>Pedido</th>
                <th>Data</th>
                <th>Produto</th>
                <th>Qtd.</th>
                <th>Subtotal</th>
                <th>Comissão</th>
                <th>Você recebe</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>

            <?php if (!empty($vendas)): ?>

                <?php foreach ($vendas as $venda): ?>
                    <tr>
                        <td data-col="nome"><?= htmlspecialchars($venda['numero_pedido'] ?? ('#' . $venda['pedido_id'])) ?></td>
                        <td data-th="Data"><?= date('d/m/Y', strtotime($venda['criado_em'])) ?></td>
                        <td data-th="Produto"><?= htmlspecialchars($venda['produto_nome']) ?></td>
                        <td data-th="Qtd."><?= (int) $venda['quantidade'] ?></td>
                        <td data-th="Subtotal">R$ <?= number_format((float) $venda['subtotal'], 2, ',', '.') ?></td>
                        <td data-th="Comissão">R$ <?= number_format((float) $venda['valor_comissao'], 2, ',', '.') ?></td>
                        <td data-th="Você recebe">R$ <?= number_format((float) $venda['valor_repasse'], 2, ',', '.') ?></td>
                        <td data-th="Status"><span class="badge bg-<?= $corStatus[$venda['status']] ?? 'secondary' ?>"><?= htmlspecialchars($venda['status']) ?></span></td>
                    </tr>
                <?php endforeach; ?>

            <?php else: ?>

                <tr>
                    <td colspan="8">Nenhuma venda registrada ainda.</td>
                </tr>

            <?php endif; ?>

        </tbody>
    </table>

</main>

<?php
require_once "../../app/Includes/footer.php";
