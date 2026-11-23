<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/../../app/Controllers/EmpresaController.php';
require_once __DIR__ . '/../../app/Helpers/EmpresaAcesso.php';
require_once __DIR__ . '/../../app/Helpers/PagamentoDireto.php';
require_once __DIR__ . '/../../app/Helpers/Csrf.php';

Middleware::exigirLogin();

$usuarioId = (int) Auth::id();
$empresaId = (int) ($_GET['empresa_id'] ?? $_POST['empresa_id'] ?? 0);
$pdo = Database::conectar();
$empresa = (new EmpresaController())->buscarPorId($empresaId);

// Quem mexe na chave PIX (para onde vai o dinheiro das vendas) é só dono, administrador ou financeiro.
if ($empresa === null || !EmpresaAcesso::temAcesso($pdo, $empresaId, $usuarioId, ['proprietario', 'administrador', 'financeiro'])) {
    Flash::erro('Empresa não encontrada.');
    Url::redirecionar(Url::pagina('minhas_empresas.php'));
    exit;
}

$h = static fn (?string $s): string => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$aqui = Url::pagina('recebimento_empresa.php') . '?empresa_id=' . $empresaId;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Middleware::exigirCsrfValido();

    $erro = PagamentoDireto::salvarRecebimento(
        $empresaId,
        (string) ($_POST['chave_pix'] ?? ''),
        (string) ($_POST['pix_beneficiario'] ?? ''),
        (string) ($_POST['pix_cidade'] ?? '')
    );

    if ($erro === null) {
        Flash::sucesso('Dados de recebimento salvos. Os pedidos novos já mostram o seu PIX ao cliente.');
    } else {
        Flash::erro($erro);
    }
    Url::redirecionar($aqui);
    exit;
}

$r = PagamentoDireto::lerRecebimento($empresaId);

$tituloPagina = 'Recebimento de vendas';
require_once '../../app/Includes/header.php';
require_once '../../app/Includes/menu.php';
?>
<main class="conteudo">
    <div class="container" style="max-width:680px; margin:0 auto;">
        <p><a href="<?= $h(Url::pagina('painel_b2b.php') . '?empresa_id=' . $empresaId) ?>" style="color:#7f8c8d; text-decoration:none;">⬅ Voltar ao painel</a></p>

        <div style="background:#fff; padding:28px; border-radius:12px; box-shadow:0 4px 6px rgba(0,0,0,.05);">
            <h1 style="color:#2c3e50; margin-bottom:6px;">💰 Recebimento de vendas</h1>
            <p style="color:#7f8c8d;"><?= $h($empresa['nome_fantasia']) ?></p>

            <div style="background:#e8f4fd; border-left:4px solid #2563eb; padding:12px 16px; border-radius:6px; margin:16px 0;">
                O cliente paga <strong>direto para a sua loja</strong>. A plataforma não recebe nem repassa dinheiro das vendas.
                Cadastre a sua chave PIX e, em cada pedido, o cliente vê o QR code e o "Copia e Cola" com o valor certo.
                Quando o dinheiro cair na sua conta, você confirma o recebimento em <strong>Vendas</strong>.
            </div>

            <form method="post">
                <?= Csrf::campoHtml() ?>
                <input type="hidden" name="empresa_id" value="<?= $empresaId ?>">

                <label for="chave_pix" class="form-label fw-semibold">Chave PIX da loja</label>
                <input type="text" class="form-control" id="chave_pix" name="chave_pix" maxlength="77" autocomplete="off" value="<?= $h($r['chave_pix']) ?>">
                <div class="form-text mb-3">CPF ou CNPJ, e-mail, celular no formato +5511999999999 ou chave aleatória.</div>

                <div class="row">
                    <div class="col-md-7 mb-3">
                        <label for="pix_beneficiario" class="form-label fw-semibold">Nome do recebedor</label>
                        <input type="text" class="form-control" id="pix_beneficiario" name="pix_beneficiario" maxlength="25" value="<?= $h($r['pix_beneficiario']) ?>">
                        <div class="form-text">Como aparece no banco de quem paga. Até 25 letras.</div>
                    </div>
                    <div class="col-md-5 mb-3">
                        <label for="pix_cidade" class="form-label fw-semibold">Cidade</label>
                        <input type="text" class="form-control" id="pix_cidade" name="pix_cidade" maxlength="15" value="<?= $h($r['pix_cidade']) ?>">
                        <div class="form-text">Até 15 letras.</div>
                    </div>
                </div>

                <button type="submit" class="btn btn-success">Salvar</button>
                <span class="text-muted small ms-2">Deixe tudo em branco e salve para remover o PIX.</span>
            </form>

            <p class="small text-muted mt-4 mb-0">
                Sem a chave PIX, o cliente vê só o telefone, o WhatsApp e o e-mail da loja para combinar o pagamento.
            </p>
        </div>
    </div>
</main>
<?php require_once '../../app/Includes/footer.php'; ?>
