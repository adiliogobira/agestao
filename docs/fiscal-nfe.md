# Emissão de NF-e e NFC-e

Este documento descreve a emissão fiscal do sistema: a abstração, o driver `sped` (emissor local
com a biblioteca `nfephp-org/sped-nfe`), o cofre do certificado A1 e a operação.

## 1. Visão geral

Telas, venda e documento fiscal falam só com `NfeGatewayInterface`:

| Método | Faz o quê |
|---|---|
| `emitir(NfeRequest)` | Envia a nota (NF-e 55 ou NFC-e 65) |
| `consultar(tenant, ambiente, chave)` | Consulta a situação pela chave de 44 dígitos |
| `cancelar(tenant, ambiente, chave, protocolo, justificativa)` | Cancela nota autorizada (justificativa ≥ 15 caracteres) |

Drivers disponíveis (variável `NFE_DRIVER`):

| Driver | Comportamento |
|---|---|
| `simulacao` (padrão) | Gera XML de conferência e marca **SIMULADA**. Nunca autoriza. |
| `sped` | Assina com o certificado A1 do estabelecimento e envia à SEFAZ com `sped-nfe`. |
| `http` | Cliente REST genérico para um provedor (ver seção 7). |

```
Venda (PDV) ─► NfeEmissionService ─► NfeRequestBuilder (valida e converte)
                     │
                     ▼
              NfeGatewayResolver ─► SimulacaoGateway | SpedNfeGateway | HttpNfeGateway
                     │                     │
                     │             SpedToolsFactory ─► CertificateVault (decifra só no uso)
                     │                     │                 │
                     │             SpedXmlMapper (XML)   CertificateCipher (AES-256-GCM)
                     ▼
              documento_fiscal (status, chave, protocolo, número, modelo, série) + XML privado
```

## 2. Configuração

```dotenv
NFE_DRIVER=sped                 # simulacao | sped | http
NFE_AMBIENTE=2                  # 2 = homologação (use sempre até validar), 1 = produção
APP_CERT_KEY=                   # 32 bytes em base64: openssl rand -base64 32
```

`APP_CERT_KEY` é a chave que protege o certificado e o CSC. **Não grave essa chave no banco nem
no repositório.** Guarde-a no cofre de segredos do servidor. Se ela se perder, os certificados
cadastrados ficam ilegíveis e precisam ser enviados de novo. Se ela vazar, troque-a e reenvie os
certificados.

Em desenvolvimento, use um valor próprio para `APP_CERT_KEY`, diferente do de produção.

## 3. Certificado A1 e CSC

Em **Configurações › Certificado digital e CSC** (perfil administrador):

- **Envio do PFX/P12 com a senha.** Antes de guardar, o sistema confere: senha correta, certificado
  não vencido, CNPJ presente (padrão ICP-Brasil) e igual ao CNPJ do emitente configurado.
- **Cifragem.** O arquivo e a senha são cifrados com AES-256-GCM. A autenticação usa o
  estabelecimento como dado associado: um registro copiado para outro estabelecimento não decifra.
- **Uso.** Na emissão, o certificado é decifrado, usado para assinar e enviar, e a referência é
  descartada. Nada é gravado em disco ou em log. O PHP não consegue apagar a memória de forma
  garantida; a proteção principal é a cifragem e o curto tempo de vida do dado em memória.
- **Sem download.** O certificado não pode ser baixado pela tela. Só é possível substituir ou remover.
- **CSC.** O código CSC (necessário para o QR Code da NFC-e) é cifrado do mesmo jeito. O ID do CSC
  aparece na tela; o código, nunca.

## 4. Fluxo de emissão

1. A venda precisa estar **concluída** e não pode ter documento **autorizado**.
2. O emitente precisa estar completo (CNPJ, IE, regime, endereço e código IBGE).
3. Cada produto precisa de NCM, CFOP, unidade, origem, situação do ICMS, CST de PIS e de COFINS.
4. Os pagamentos precisam somar exatamente o total.
5. A numeração é reservada numa transação com `SELECT … FOR UPDATE`, por **estabelecimento, modelo e série**.
   NF-e (55) e NFC-e (65) têm sequências separadas.
6. O XML é montado pelo `sped-nfe`, assinado e validado contra o XSD da versão 4.00. Depois é enviado
   de forma síncrona (uma nota por envio).
7. A resposta atualiza o documento. Em **autorizada**, o `procNFe` é guardado em diretório privado
   (`var/private/nfe/<estabelecimento>/`) e baixado só pelo próprio estabelecimento.

Se a validação falhar, nenhum número é consumido. Se o envio falhar depois da numeração, o documento
fica em **ERRO** e o número fica reservado (ver "Limitações").

## 5. Escopo fiscal suportado pelo driver `sped`

| Grupo | Suportado |
|---|---|
| ICMS (regime normal) | CST 00, 40, 41, 50 |
| ICMS (Simples Nacional) | CSOSN 102, 103, 300, 400 |
| PIS e COFINS | CST 01, 02, 04, 06, 07, 08, 09, 49, 99 |
| IPI | CST 01 a 05, 49, 50, 51 a 55, 99 (com `cEnq` 999) |
| NFC-e (65) | Sem entrega; `tpImp` 4; QR Code com CSC |
| NF-e (55) | Com ou sem destinatário; entrega com código IBGE |

Situações fora desta lista (por exemplo, CST 10, 20, 60, 70, 90 ou CSOSN 101, 201, 500, 900) são
**recusadas antes do envio**, com a lista do que falta. Não são enviadas com dados incompletos.

Valores fixos usados na emissão: `indFinal` = 1 (consumidor final), `indPres` = 1 (presencial),
`modFrete` = 9 (sem frete), `finNFe` = 1 (normal), `procEmi` = 0 (emissão própria). Vendas com
entrega usam NF-e e continuam presenciais; se o cenário real for venda por telefone ou internet,
ajuste `indPres` no `SpedXmlMapper`.

## 6. Status

| Status | Significado |
|---|---|
| `EM_PROCESSAMENTO` | Enviada ou pendente (ex.: SEFAZ indisponível, código 108/109) |
| `AUTORIZADA` | Autorizada; tem chave, protocolo e XML |
| `REJEITADA` | Rejeitada pela SEFAZ (a mensagem traz o código) |
| `CANCELADA` | Cancelada após autorização (código 135 ou 155) |
| `ERRO` | Falha de comunicação ou de dados |
| `SIMULADA` | Modo simulação; nada foi enviado |

Consulta e cancelamento com erro **não mudam** o status da nota: uma falha de comunicação não altera
a situação real.

## 7. Contrato HTTP (driver `http`)

Só use se optar por um provedor REST. Os caminhos e campos estão concentrados no `HttpNfeGateway`:

```
POST {base}/nfe                          corpo: NfeRequest::toArray()
GET  {base}/nfe/{chave}
POST {base}/nfe/{chave}/cancelamento     corpo: {protocolo, justificativa}
Resposta: {status, chave, protocolo, xml, mensagem}
```

Para outro provedor, crie uma classe que implemente `NfeGatewayInterface`, acrescente o nome do
driver no `NfeGatewayResolver` e configure as variáveis em `services.yaml`.

## 8. Verificação

| Teste | Comando | Cobre |
|---|---|---|
| Regras puras | `php tests/fiscal/run.php` | Rateio, impostos, CNPJ, status do provedor, CST/CSOSN, NCM, CFOP, EAN |
| Emissor offline | `php tests/fiscal/sped_offline.php` | NF-e 55 e NFC-e 65 montadas, assinadas, validadas pelo XSD; QR Code; recusas |
| Cofre do certificado | `php tests/fiscal/cipher_offline.php` | Roundtrip AES-256-GCM, IV aleatório, bloqueio por contexto, adulteração e chave errada |

O teste offline não acessa a SEFAZ. Ele usa um certificado gerado na hora, com CNPJ de teste.

### O que foi verificado e o que falta

**Verificado offline:** montagem do XML, cálculo da chave de acesso, assinatura com certificado A1,
validação contra o XSD da biblioteca, QR Code do NFC-e, recusa de situações sem suporte e de NFC-e
com entrega, cifragem do certificado (roundtrip e bloqueio por contexto).

**Não verificado — precisa de homologação:**

- Envio, consulta e cancelamento contra os webservices da SEFAZ do seu estado.
- Leitura das respostas (`Standardize`) e geração do `procNFe` (`Complements::toAuthorize`) com
  respostas reais.
- Os códigos de status tratados (100, 150, 101, 108, 109, 110, 135, 155).
- Certificado A1 e CSC reais, emitidos para o seu CNPJ.

Antes de emitir nota real, faça ao menos uma NF-e e uma NFC-e em homologação, consulte e cancele
uma delas.

## 9. Limitações conhecidas

- **ICMS-ST, redução de base, crédito do Simples (CSOSN 101) e demais situações fora da seção 5**
  não são montados. Produtos desses casos precisam de implementação própria antes da emissão.
- **Endereço do cliente sem código IBGE.** O destinatário sem código do município não recebe
  `enderDest` (na NF-e). Para entrega, a NF-e é recusada até o código ser cadastrado.
- **Numeração em falhas.** Uma emissão que falha depois de reservar o número deixa um buraco na
  sequência. Regularizar exige inutilização da faixa na SEFAZ (`sefazInutiliza`), que ainda não tem
  tela.
- **Envio síncrono.** Uma nota por requisição. Se a SEFAZ responder com recibo (lote assíncrono), o
  documento fica em EM_PROCESSAMENTO e não há consulta automática do recibo ainda.
- **Sem NFC-e em contingência.** Modos offline (SVC-AN, SVC-RS, contingência de NFC-e) não estão
  implementados.
- **Sem DANFE/DANFCE em PDF.** O XML é guardado; a impressão precisa do `sped-da`.
- **Sem eventos além do cancelamento.** Carta de correção (CC-e), manifestação e outros eventos não estão
  implementados.

## 10. Dependências e instalação

Dependências declaradas para o driver `sped`: `nfephp-org/sped-nfe` (^5), e as extensões PHP
`soap`, `dom`, `openssl`, `json`, `simplexml`, `libxml`, `zlib` e `curl`.

```bash
composer require nfephp-org/sped-nfe:^5.0
```
