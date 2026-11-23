/*
   MIGRACAO 035 - Pagamento direto a loja (marketplace)

   A plataforma nao recebe nem repassa dinheiro das vendas: o cliente paga
   direto a loja (PIX da propria loja) e a loja confirma o recebimento.
   Cada empresa cadastra a sua chave PIX em Painel > Recebimento de vendas.

   Como a plataforma nao retem valor, a comissao do marketplace passa a 0%.
   Para voltar a cobrar no futuro, basta alterar o valor desta configuracao.
*/

ALTER TABLE empresas
    ADD COLUMN chave_pix VARCHAR(100) DEFAULT NULL,
    ADD COLUMN pix_beneficiario VARCHAR(25) DEFAULT NULL,
    ADD COLUMN pix_cidade VARCHAR(15) DEFAULT NULL;

UPDATE configuracoes SET valor_config = '0' WHERE chave_config = 'comissao_marketplace_percentual';
