# Assinatura de planos por PIX (confirmação manual)

Enquanto não há gateway de pagamento, empresas e prestadores contratam planos pagos assim:

1. **Quem paga** abre *Planos* → **Assinar com PIX** → **Gerar PIX**. O sistema cria um pedido com o valor do plano
   (sempre o do banco, nunca o da tela) e um código (`EP` + 10 caracteres) que vai dentro do PIX.
2. A pessoa paga pelo QR code ou pelo "Copia e Cola" e pode anotar o nome de quem pagou.
3. **O administrador** abre *Administração → Assinaturas de Planos*, confere o recebimento no extrato (pelo código)
   e clica em **Confirmar pagamento**. O plano fica ativo por 30 dias e o cliente recebe uma notificação.
   Se o pagamento não chegou, **Recusar** (com motivo opcional).

## Configuração (uma vez)

*Administração → Configurações gerais → Chave PIX dos planos*: chave, nome do recebedor (até 25 letras) e cidade (até 15).
Sem os três campos, o botão "Assinar com PIX" não aparece. Rode `database/migration_034_assinaturas_pix.sql` no banco.

## Regras de prazo (ao confirmar)

- Mesmo plano ainda dentro do prazo: **soma 30 dias** ao vencimento atual (renovação antecipada não perde dias).
- Plano diferente, ou vencido: conta **30 dias a partir de hoje**.
- Confirmar o mesmo pedido duas vezes não estende o plano (a confirmação é uma transação e só vale para "Aguardando").
- Toda confirmação grava uma linha na `auditoria` (quem confirmou, pedido, valor, plano).

## Segurança

- Só o responsável pela empresa (proprietário/administrador) ou o dono do perfil de prestador cria o pedido.
- Só quem pediu (ou o administrador) vê o pedido; o `POST` exige token CSRF.
- Só administrador confirma ou recusa.
- Em ambiente local/demonstração (`APP_ENV=local` ou `PAGAMENTO_SIMULADO=true`) continua valendo a simulação antiga.

## Quando migrar para um gateway

O fluxo foi feito para ser trocado depois: o pedido (`assinaturas_solicitacoes`) e a ativação do plano
(`AssinaturaPix::confirmar`) continuam os mesmos; muda apenas quem chama a confirmação (o gateway, em vez do administrador).
Webhooks não funcionam na InfinityFree gratuita; veja a alternativa de consultar a API do gateway sob demanda.
