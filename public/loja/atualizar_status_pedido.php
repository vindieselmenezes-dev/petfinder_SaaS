<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';


require_once __DIR__ . '/../../app/Models/Pedido.php';
require_once __DIR__ . '/../../app/Helpers/Csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['usuario_id']) || !Csrf::validar($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('Ação não autorizada.');
}

$pedidoModel = new Pedido();
$pedidoId = (int) ($_POST['pedido_id'] ?? 0);
$novoStatus = (string) ($_POST['status'] ?? '');
$observacao = trim((string) ($_POST['observacao'] ?? ''));

$ehAdmin = in_array($_SESSION['perfil_tipo'] ?? '', ['administrador', 'admin'], true);

// A loja atende o pedido quando ele é inteiro dela (o cliente paga direto à loja).
// Pedido com mais de uma loja continua só com o administrador.
$ehLoja = !$ehAdmin
    && $pedidoModel->usuarioPodeAtenderComoLoja($pedidoId, (int) $_SESSION['usuario_id'])
    && Pedido::statusPermitidoParaLoja((string) $pedidoModel->statusAtual($pedidoId), $novoStatus);

if (!$ehAdmin && !$ehLoja) {
    http_response_code(403);
    exit('Ação não autorizada.');
}

if ($ehLoja && $observacao === '') {
    $observacao = 'Status atualizado pela loja.';
}

$ok = $pedidoModel->atualizarStatus($pedidoId, $novoStatus, $observacao);
if ($ok) {
    Flash::sucesso('Status do pedido atualizado para "' . $novoStatus . '".');
}
$destino = $_SERVER['HTTP_REFERER'] ?? 'meus_pedidos.php';
if (!$ok) {
    $destino .= (str_contains($destino, '?') ? '&' : '?') . 'erro_status=1';
}
header('Location: ' . $destino);
exit;
