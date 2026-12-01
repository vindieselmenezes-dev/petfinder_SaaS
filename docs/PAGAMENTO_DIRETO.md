# Pagamento direto à loja (marketplace)

A plataforma **não recebe nem repassa dinheiro das vendas**. O cliente paga direto à loja e a loja confirma.

## Fluxo

1. **Loja:** *Painel → Recebimento (PIX)* cadastra chave PIX, nome do recebedor (até 25 letras) e cidade (até 15).
   Sem a chave, o cliente só vê telefone, WhatsApp e e-mail da loja.
2. **Cliente:** no checkout vê o aviso de pagamento direto. Ao confirmar, a página do pedido mostra **Como pagar**:
   um bloco por loja, com valor (desconto de cupom rateado), QR code, PIX Copia e Cola e contatos.
   O identificador do PIX é `PED<pedido>L<loja>`.
3. **Loja:** é avisada do pedido novo (notificação) e, em *Vendas → Pedidos para atender*, clica em
   **Recebi o pagamento** (Aguardando Pagamento → Pago) e depois leva o pedido a Separação, Enviado e Entregue.
   O cliente é avisado a cada mudança de status.

## Regras

- A loja só atende pedido que é **inteiro dela**. Pedido com produtos de mais de uma loja continua só com o
  administrador (cada loja é paga separadamente pelo cliente).
- A loja não volta o pedido para "Aguardando Pagamento" e não altera pedido Entregue ou Cancelado.
- Papéis que atendem: proprietário, administrador, financeiro e atendente. A chave PIX só é alterada por
  proprietário, administrador ou financeiro.
- Cancelar um pedido ainda não pago devolve o estoque.
- A migração 035 coloca a **comissão do marketplace em 0%** (`comissao_marketplace_percentual`). Para voltar a
  cobrar, altere esse valor em `configuracoes` e defina como o repasse será feito.
- Em ambiente local/demonstração (`APP_ENV=local` ou `PAGAMENTO_SIMULADO=true`) o pedido nasce "Pago" como antes.

## Próximo passo possível

Gateway com divisão automática (a plataforma retém a comissão e repassa à loja). Exige hospedagem que aceite
webhooks (a InfinityFree gratuita bloqueia).
