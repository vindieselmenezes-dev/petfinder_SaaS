<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';



if (!isset($_SESSION['usuario_id'])) {
    header('Location: ' . Url::pagina('login.php'));
    exit;
}

require_once "../../app/Models/Pedido.php";
require_once "../../app/Helpers/PagamentoDireto.php";

$pedidoModel = new Pedido();
$pedidoId = (int) ($_GET['id'] ?? 0);
$pedido = $pedidoModel->buscarPorId($pedidoId, (int) $_SESSION['usuario_id']);
$statusHistorico = $pedido ? $pedidoModel->listarStatusHistorico($pedidoId, (int) $_SESSION['usuario_id']) : [];
$aguardandoPagamento = $pedido && ($pedido['status'] ?? '') === 'Aguardando Pagamento';
$blocosPagamento = $aguardandoPagamento ? PagamentoDireto::blocos($pedido) : [];

?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pedido Confirmado - EcoSistemPet</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-LN+7fdVzj6u52u30Kp6M/trliBMCMKTyK833zpbD+pXdCLuTusPj697FH4R/5mcr" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css" integrity="sha384-CK2SzKma4jA5H/MXDUU7i1TqZlCFaD4T01vtyDFvPlD97JQyS+IsSh1nI2EFbpyk" crossorigin="anonymous">
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>

<body style="padding-top:38px;">
    <div style="position:fixed;top:0;left:0;right:0;z-index:2000;background:#f8f9fa;border-bottom:1px solid #dee2e6;padding:8px 20px;height:38px;box-sizing:border-box;"><button type="button" onclick="if(window.history.length>1){history.back();}else{window.location.href='../../index.html';}" style="background:none;border:none;color:#1B365D;cursor:pointer;font-size:14px;padding:0;" aria-label="← Voltar para a página anterior">← Voltar</button></div>

    <header class="border-bottom py-3 mb-4">
        <div class="container d-flex align-items-center justify-content-between">
            <a href="../../index.html" class="d-flex align-items-center text-decoration-none">
                <img src="../../assets/img/logo.png" alt="EcoSistemPet" height="40" class="me-2">
                <div>
                    <div class="fw-bold text-dark">EcoSistemPet</div>
                    <small class="text-muted">Tudo para seu pet em um só lugar</small>
                </div>
            </a>
            <a href="produtos.php" class="btn btn-outline-primary">
                <i class="bi bi-shop"></i>
                Continuar comprando
            </a>
        </div>
    </header>

    <main class="container mb-5">

        <?php if (!$pedido): ?>

            <div class="alert alert-warning text-center py-5">
                <h2>Pedido não encontrado.</h2>
                <p class="mb-0">Verifique se o link está correto ou consulte seus pedidos.</p>
                <a href="meus_pedidos.php" class="btn btn-primary mt-3">Ver meus pedidos</a>
            </div>

        <?php else: ?>

            <div class="text-center mb-4">
                <i class="bi <?= $aguardandoPagamento ? 'bi-hourglass-split text-warning' : 'bi-check-circle-fill text-success' ?>" style="font-size:4rem;"></i>
                <h1 class="fw-bold mt-3"><?= $aguardandoPagamento ? 'Pedido registrado!' : 'Pedido confirmado!' ?></h1>
                <p class="text-muted">
                    Número do pedido: <strong>#<?= htmlspecialchars($pedido['numero_pedido']) ?></strong>
                </p>
                <span class="badge <?= $aguardandoPagamento ? 'bg-warning text-dark' : 'bg-success' ?> fs-6">
                    <i class="bi bi-check2"></i>
                    <?= htmlspecialchars($pedido['status']) ?>
                </span>
            </div>

            <div class="row justify-content-center">
                <div class="col-lg-7">

                    <?php if ($aguardandoPagamento && $blocosPagamento): ?>
                        <div class="card mb-4 border-warning">
                            <div class="card-header fw-bold bg-warning-subtle">
                                <i class="bi bi-wallet2"></i> Como pagar
                            </div>
                            <div class="card-body">
                                <p class="small text-muted">
                                    O pagamento é feito <strong>direto à loja</strong>: a EcoSistemPet não recebe nem repassa o dinheiro.
                                    Depois de pagar, a loja confirma o recebimento aqui e o seu pedido segue.
                                    <?php if (count($blocosPagamento) > 1): ?>
                                        Como o pedido tem produtos de <strong><?= count($blocosPagamento) ?> lojas</strong>, pague cada loja separadamente.
                                    <?php endif; ?>
                                </p>

                                <?php foreach ($blocosPagamento as $b): ?>
                                    <div class="border rounded p-3 mb-3">
                                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                            <strong><?= htmlspecialchars($b['nome']) ?></strong>
                                            <span class="fs-5 fw-bold text-success">R$ <?= number_format((float) $b['valor'], 2, ',', '.') ?></span>
                                        </div>

                                        <?php if ($b['pix'] !== null): ?>
                                            <div class="text-center my-3">
                                                <img src="https://api.qrserver.com/v1/create-qr-code/?size=200x200&margin=8&data=<?= rawurlencode($b['pix']) ?>"
                                                    alt="QR Code PIX de <?= htmlspecialchars($b['nome']) ?>" width="200" height="200" class="border rounded bg-white">
                                            </div>
                                            <label class="form-label small fw-semibold mb-1" for="pix<?= (int) $b['empresa_id'] ?>">PIX Copia e Cola</label>
                                            <textarea id="pix<?= (int) $b['empresa_id'] ?>" class="form-control form-control-sm font-monospace" rows="3" readonly><?= htmlspecialchars($b['pix']) ?></textarea>
                                            <button type="button" class="btn btn-sm btn-outline-primary mt-2" data-copiar="pix<?= (int) $b['empresa_id'] ?>">
                                                <i class="bi bi-clipboard"></i> Copiar código
                                            </button>
                                        <?php else: ?>
                                            <p class="small mt-2 mb-1">Esta loja ainda não cadastrou o PIX. Combine o pagamento pelos contatos abaixo.</p>
                                        <?php endif; ?>

                                        <div class="small mt-3">
                                            <?php if ($b['telefone'] !== ''): ?><div><i class="bi bi-telephone"></i> <?= htmlspecialchars($b['telefone']) ?></div><?php endif; ?>
                                            <?php if ($b['whatsapp'] !== ''): ?><div><i class="bi bi-whatsapp"></i> <a href="<?= htmlspecialchars($b['whatsapp']) ?>" target="_blank" rel="noopener">Falar no WhatsApp</a></div><?php endif; ?>
                                            <?php if ($b['email'] !== ''): ?><div><i class="bi bi-envelope"></i> <?= htmlspecialchars($b['email']) ?></div><?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>

                                <p class="small text-muted mb-0">Informe o número do pedido (<strong><?= htmlspecialchars((string) ($pedido['numero_pedido'] ?? '')) ?></strong>) à loja ao pagar.</p>
                            </div>
                        </div>
                        <script>
                            document.querySelectorAll('[data-copiar]').forEach(function (b) {
                                b.addEventListener('click', function () {
                                    var t = document.getElementById(b.dataset.copiar);
                                    t.select();
                                    var ok = function () { var x = b.innerHTML; b.textContent = 'Copiado!'; setTimeout(function () { b.innerHTML = x; }, 1800); };
                                    if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(t.value).then(ok, function () { document.execCommand('copy'); ok(); }); }
                                    else { document.execCommand('copy'); ok(); }
                                });
                            });
                        </script>
                    <?php endif; ?>

                    <div class="card mb-4">
                        <div class="card-header fw-bold">
                            <i class="bi bi-truck"></i> Acompanhamento da entrega
                        </div>
                        <div class="card-body">
                            <?php if (!empty($statusHistorico)): ?>
                                <div class="list-group list-group-flush">
                                    <?php foreach ($statusHistorico as $evento): ?>
                                        <div class="list-group-item px-0 d-flex justify-content-between">
                                            <span><strong><?= htmlspecialchars($evento['status']) ?></strong><br><small
                                                    class="text-muted"><?= htmlspecialchars($evento['observacao'] ?? '') ?></small></span>
                                            <small
                                                class="text-muted"><?= date('d/m/Y H:i', strtotime($evento['criado_em'])) ?></small>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($pedido['transportadora']) || !empty($pedido['codigo_rastreio'])): ?>
                                <p class="mb-0 mt-2">Transportadora: <?= htmlspecialchars($pedido['transportadora'] ?? '-') ?> ·
                                    Rastreio: <strong><?= htmlspecialchars($pedido['codigo_rastreio'] ?? '-') ?></strong></p>
                            <?php else: ?>
                                <p class="text-muted mb-0">O código de rastreio será informado quando o pedido for enviado.</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="card mb-4">
                        <div class="card-header fw-bold">
                            <i class="bi bi-geo-alt"></i>
                            Entrega
                        </div>
                        <div class="card-body">
                            <?php if (!empty($pedido['logradouro'])): ?>
                                <p class="mb-1">
                                    <?= htmlspecialchars($pedido['logradouro']) ?>,
                                    <?= htmlspecialchars($pedido['numero'] ?? '') ?>
                                    <?php if (!empty($pedido['complemento'])): ?> -
                                        <?= htmlspecialchars($pedido['complemento']) ?>        <?php endif; ?>
                                </p>
                                <p class="mb-1 text-muted">
                                    <?= htmlspecialchars($pedido['bairro'] ?? '') ?> -
                                    <?= htmlspecialchars($pedido['cidade'] ?? '') ?>/<?= htmlspecialchars($pedido['estado'] ?? '') ?>
                                    <?php if (!empty($pedido['cep'])): ?> - CEP
                                        <?= htmlspecialchars($pedido['cep']) ?>        <?php endif; ?>
                                </p>
                                <?php if (!empty($pedido['referencia'])): ?>
                                    <p class="mb-1 text-muted small">
                                        <i class="bi bi-signpost"></i>
                                        Referência: <?= htmlspecialchars($pedido['referencia']) ?>
                                    </p>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php if (!empty($pedido['previsao_entrega'])): ?>
                                <p class="mb-0 mt-2">
                                    <i class="bi bi-truck text-success"></i>
                                    Previsão de entrega:
                                    <strong><?= date('d/m/Y', strtotime($pedido['previsao_entrega'])) ?></strong>
                                </p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="card mb-4">
                        <div class="card-header fw-bold">Itens</div>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($pedido['itens'] as $item): ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center">
                                    <div>
                                        <strong><?= htmlspecialchars($item['produto_nome']) ?></strong>
                                        <div class="text-muted small">
                                            Vendido por <?= htmlspecialchars($item['empresa_nome'] ?? '') ?>
                                            &middot; <?= (int) $item['quantidade'] ?>x R$
                                            <?= number_format((float) $item['preco_unitario'], 2, ',', '.') ?>
                                        </div>
                                    </div>
                                    <span>R$ <?= number_format((float) $item['subtotal'], 2, ',', '.') ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>

                    <div class="card mb-4">
                        <div class="card-body">
                            <div class="d-flex justify-content-between">
                                <span>Subtotal</span>
                                <span>R$ <?= number_format((float) $pedido['valor_produtos'], 2, ',', '.') ?></span>
                            </div>
                            <?php if ((float) $pedido['valor_desconto'] > 0): ?>
                                <div class="d-flex justify-content-between text-success">
                                    <span>Desconto</span>
                                    <span>- R$ <?= number_format((float) $pedido['valor_desconto'], 2, ',', '.') ?></span>
                                </div>
                            <?php endif; ?>
                            <div class="d-flex justify-content-between text-muted small">
                                <span>Frete</span>
                                <span>Grátis</span>
                            </div>
                            <hr>
                            <div class="d-flex justify-content-between fs-5 fw-bold">
                                <span><?= $aguardandoPagamento ? 'Total a pagar' : 'Total pago' ?></span>
                                <span>R$ <?= number_format((float) $pedido['valor_total'], 2, ',', '.') ?></span>
                            </div>
                            <p class="text-muted small mb-0 mt-2">
                                Forma de pagamento: <?= htmlspecialchars($pedido['forma_pagamento_nome'] ?? '') ?>
                            </p>
                        </div>
                    </div>

                    <div class="text-center">
                        <a href="meus_pedidos.php" class="btn btn-outline-primary">
                            <i class="bi bi-receipt"></i>
                            Ver meus pedidos
                        </a>
                    </div>

                </div>
            </div>

        <?php endif; ?>

    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/js/bootstrap.bundle.min.js" integrity="sha384-ndDqU0Gzau9qJ1lfW4pNLlhNTkCfHzAVBReH9diLvGRem5+R9g2FzA8ZGN954O5Q" crossorigin="anonymous"></script>

<?php require_once __DIR__ . '/../../app/Includes/latido.php'; ?>
</body>

</html>
