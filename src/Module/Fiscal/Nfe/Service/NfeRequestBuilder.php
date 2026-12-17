<?php
declare(strict_types=1);

namespace App\Module\Fiscal\Nfe\Service;

use App\Module\Customer\Entity\CustomerAddress;
use App\Module\Establishment\Entity\EstablishmentSetting;
use App\Module\Fiscal\Nfe\Dto\NfeRequest;
use App\Module\Fiscal\Nfe\Exception\NfeValidationException;
use App\Module\Fiscal\Service\DocumentoRules;
use App\Module\Fiscal\Service\TributacaoRules;
use App\Module\Payment\Entity\Payment;
use App\Module\Product\Entity\Product;
use App\Module\Sales\Entity\Sale;
use App\Module\Sales\Entity\SaleItem;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Converte uma venda concluída no modelo fiscal de NF-e (NfeRequest).
 *
 * Valida tudo antes de devolver: emitente completo, cada produto com dados fiscais e
 * pagamentos iguais ao total. Se algo faltar, lança NfeValidationException com a lista de pendências.
 */
final class NfeRequestBuilder
{
    /** Código tPag da NF-e por forma de pagamento do PDV. */
    private const TPAG = ['DINHEIRO' => '01', 'CREDITO' => '03', 'DEBITO' => '04', 'PIX' => '17'];

    public function __construct(private readonly EntityManagerInterface $em) {}

    /** @return array<string, string> pendências do emitente; vazio quando completo */
    public function validarEmitente(EstablishmentSetting $e): array
    {
        $erros = [];
        if (!DocumentoRules::cnpjValido((string) preg_replace('/\D/', '', (string) $e->getCnpj()))) {
            $erros['cnpj'] = 'CNPJ do emitente inválido.';
        }
        if (trim((string) $e->getRazaoSocial()) === '') {
            $erros['razao_social'] = 'Informe a razão social do emitente.';
        }
        $ie = trim((string) $e->getInscricaoEstadual());
        if ($ie === '' || !preg_match('/^(\d{2,14}|ISENTO)$/i', $ie)) {
            $erros['inscricao_estadual'] = 'Informe a inscrição estadual (somente dígitos, ou ISENTO).';
        }
        if (!in_array($e->getRegimeTributario(), [1, 2, 3], true)) {
            $erros['regime_tributario'] = 'Informe o regime tributário do emitente.';
        }
        if (trim((string) $e->getLogradouro()) === '') {
            $erros['logradouro'] = 'Informe o logradouro do emitente.';
        }
        if (trim((string) $e->getNumeroEndereco()) === '') {
            $erros['numero_endereco'] = 'Informe o número do endereço do emitente.';
        }
        if (trim((string) $e->getBairro()) === '') {
            $erros['bairro'] = 'Informe o bairro do emitente.';
        }
        if (trim((string) $e->getCidade()) === '') {
            $erros['cidade'] = 'Informe a cidade do emitente.';
        }
        if (!preg_match('/^[A-Z]{2}$/', (string) $e->getUf())) {
            $erros['uf'] = 'Informe a UF do emitente (2 letras).';
        }
        if (!preg_match('/^\d{8}$/', (string) $e->getCep())) {
            $erros['cep'] = 'Informe o CEP do emitente (8 dígitos).';
        }
        if (!preg_match('/^\d{7}$/', (string) $e->getCodigoMunicipio())) {
            $erros['codigo_municipio'] = 'Informe o código IBGE do município do emitente (7 dígitos).';
        }

        return $erros;
    }

    /** @throws NfeValidationException */
    public function build(Sale $sale, EstablishmentSetting $emitente, int $tenant, int $ambiente, int $serie, int $numero, int $modelo = 55): NfeRequest
    {
        $erros = $this->validarEmitente($emitente);
        $simples = in_array($emitente->getRegimeTributario(), [1, 2], true);

        $itensVenda = $this->em->getRepository(SaleItem::class)->findBy(['venda' => $sale], ['id' => 'ASC']);
        if ($itensVenda === []) {
            $erros['itens'] = 'A venda não tem itens.';
        }

        $pares = [];
        foreach ($itensVenda as $i => $item) {
            $rotulo = sprintf('Item %d (%s)', $i + 1, $item->getDescricao());
            $produto = $this->em->getRepository(Product::class)->find($item->getProdutoId());
            if ($produto === null) {
                $erros['item_'.$i] = $rotulo.': produto não encontrado.';
                continue;
            }
            foreach ($this->validarProduto($produto, $rotulo, $simples) as $chave => $msg) {
                $erros[$chave] = $msg;
            }
            $pares[] = [$item, $produto];
        }

        if ($erros !== []) {
            throw new NfeValidationException('Não é possível emitir a nota. Revise as pendências.', $erros);
        }

        $brutos = array_map(static fn (array $par): int => NfeCalculator::centavos($par[0]->getTotal()), $pares);
        $descontos = NfeCalculator::ratearDesconto($brutos, NfeCalculator::centavos($sale->getDesconto()));

        $itens = [];
        $soma = ['produtos' => 0, 'desconto' => 0, 'icms_base' => 0, 'icms' => 0, 'ipi' => 0, 'pis' => 0, 'cofins' => 0];
        foreach ($pares as $i => [$item, $p]) {
            $bruto = $brutos[$i];
            $desc = $descontos[$i];
            $liq = $bruto - $desc;

            $icmsBase = $this->baseSe($liq, $p->getAliquotaIcms(), TributacaoRules::semIcms($p->getSituacaoIcms() ?? ''));
            $ipiBase = $this->baseSe($liq, $p->getAliquotaIpi(), false);
            $pisBase = $this->baseSe($liq, $p->getAliquotaPis(), false);
            $cofinsBase = $this->baseSe($liq, $p->getAliquotaCofins(), false);

            $icmsValor = NfeCalculator::imposto($icmsBase, $p->getAliquotaIcms());
            $ipiValor = NfeCalculator::imposto($ipiBase, $p->getAliquotaIpi());
            $pisValor = NfeCalculator::imposto($pisBase, $p->getAliquotaPis());
            $cofinsValor = NfeCalculator::imposto($cofinsBase, $p->getAliquotaCofins());

            $descricao = $item->getDescricao();
            if ($p->getRegistroAnvisa() !== null) {
                $descricao .= ' ANVISA: '.$p->getRegistroAnvisa();
            }

            $situacao = (string) $p->getSituacaoIcms();
            $itens[] = [
                'numero'         => $i + 1,
                'codigo'         => $p->getSku() ?: 'P'.$p->getId(),
                'descricao'      => $descricao,
                'ean'            => $p->getEan() ?: 'SEM GTIN',
                'ncm'            => $p->getNcm(),
                'cest'           => $p->getCest(),
                'cfop'           => $p->getCfop(),
                'unidade'        => $p->getUnidade(),
                'origem'         => $p->getOrigem(),
                'quantidade'     => $item->getQuantidade(),
                'valor_unitario' => $item->getPrecoUnitario(),
                'valor_bruto'    => NfeCalculator::reais($bruto),
                'desconto'       => NfeCalculator::reais($desc),
                'valor_liquido'  => NfeCalculator::reais($liq),
                'icms'           => ['tipo' => strlen($situacao) === 2 ? 'CST' : 'CSOSN', 'situacao' => $situacao,
                                     'aliquota' => $p->getAliquotaIcms(), 'base' => NfeCalculator::reais($icmsBase), 'valor' => NfeCalculator::reais($icmsValor)],
                'ipi'            => ['cst' => $p->getCstIpi(), 'aliquota' => $p->getAliquotaIpi(), 'base' => NfeCalculator::reais($ipiBase), 'valor' => NfeCalculator::reais($ipiValor)],
                'pis'            => ['cst' => $p->getCstPis(), 'aliquota' => $p->getAliquotaPis(), 'base' => NfeCalculator::reais($pisBase), 'valor' => NfeCalculator::reais($pisValor)],
                'cofins'         => ['cst' => $p->getCstCofins(), 'aliquota' => $p->getAliquotaCofins(), 'base' => NfeCalculator::reais($cofinsBase), 'valor' => NfeCalculator::reais($cofinsValor)],
            ];

            $soma['produtos'] += $bruto;
            $soma['desconto'] += $desc;
            $soma['icms_base'] += $icmsBase;
            $soma['icms'] += $icmsValor;
            $soma['ipi'] += $ipiValor;
            $soma['pis'] += $pisValor;
            $soma['cofins'] += $cofinsValor;
        }

        $totalCentavos = $soma['produtos'] - $soma['desconto'];
        $pagamentos = $this->pagamentos($sale);
        $somaPagos = array_sum(array_map(static fn (array $p): int => NfeCalculator::centavos($p['valor']), $pagamentos));
        if ($somaPagos !== $totalCentavos) {
            throw new NfeValidationException('Os pagamentos não conferem com o total da venda.', [
                'pagamentos' => sprintf('Pagamentos somam R$ %s e o total é R$ %s.', NfeCalculator::reais($somaPagos), NfeCalculator::reais($totalCentavos)),
            ]);
        }

        $cliente = $sale->getCliente();
        $enderecoCliente = $cliente?->getEnderecoEntrega();
        $destinatario = $cliente === null ? null : [
            'nome'          => $sale->getClienteNome(),
            'tipo_documento'=> 'CPF',
            'documento'     => preg_replace('/\D/', '', (string) $sale->getClienteCpf()),
            'email'         => $sale->getClienteEmail(),
            'endereco'      => $enderecoCliente ? $this->endereco($enderecoCliente) : null,
        ];
        $entrega = $sale->getTipoAtendimento() === 'ENTREGA' && $enderecoCliente ? $this->endereco($enderecoCliente) : null;

        return new NfeRequest(
            identificacao: [
                'ambiente' => $ambiente, 'serie' => $serie, 'numero' => $numero, 'modelo' => $modelo,
                'natureza' => 'Venda de mercadoria', 'finalidade' => 1, 'consumidor_final' => 1,
                'data_emissao' => (new \DateTimeImmutable())->format(DATE_ATOM),
                'identificador_local' => $sale->getNumero(),
            ],
            emitente: [
                'cnpj' => preg_replace('/\D/', '', (string) $emitente->getCnpj()),
                'razao_social' => $emitente->getRazaoSocial(),
                'inscricao_estadual' => $emitente->getInscricaoEstadual(),
                'regime_tributario' => $emitente->getRegimeTributario(),
                'endereco' => [
                    'logradouro' => $emitente->getLogradouro(), 'numero' => $emitente->getNumeroEndereco(),
                    'complemento' => $emitente->getComplementoEndereco(), 'bairro' => $emitente->getBairro(),
                    'cidade' => $emitente->getCidade(), 'uf' => $emitente->getUf(),
                    'cep' => $emitente->getCep(), 'codigo_municipio' => $emitente->getCodigoMunicipio(),
                ],
            ],
            destinatario: $destinatario,
            itens: $itens,
            pagamentos: $pagamentos,
            totais: [
                'produtos' => NfeCalculator::reais($soma['produtos']),
                'desconto' => NfeCalculator::reais($soma['desconto']),
                'icms_base' => NfeCalculator::reais($soma['icms_base']),
                'icms' => NfeCalculator::reais($soma['icms']),
                'ipi' => NfeCalculator::reais($soma['ipi']),
                'pis' => NfeCalculator::reais($soma['pis']),
                'cofins' => NfeCalculator::reais($soma['cofins']),
                'total' => NfeCalculator::reais($totalCentavos),
            ],
            entrega: $entrega,
            estabelecimentoId: $tenant,
        );
    }

    /** @return array<string, string> pendências do produto, com a chave identificando o produto */
    private function validarProduto(Product $p, string $rotulo, bool $simples): array
    {
        $erros = [];
        $pre = 'produto_'.$p->getId().'_';
        $add = static function (string $campo, string $msg) use (&$erros, $pre, $rotulo): void {
            $erros[$pre.$campo] = $rotulo.': '.$msg;
        };

        if (!TributacaoRules::ncmValido((string) $p->getNcm())) $add('ncm', 'NCM ausente ou inválido.');
        if (!TributacaoRules::cfopValido((string) $p->getCfop())) $add('cfop', 'CFOP ausente ou inválido.');
        if (!TributacaoRules::unidadeValida($p->getUnidade())) $add('unidade', 'unidade comercial inválida.');
        if (!TributacaoRules::origemValida((string) $p->getOrigem())) $add('origem', 'origem da mercadoria inválida.');

        $situacao = (string) $p->getSituacaoIcms();
        if (!TributacaoRules::situacaoValida($situacao)) {
            $add('situacao_icms', 'situação tributária do ICMS ausente.');
        } elseif ($simples && strlen($situacao) !== 3) {
            $add('situacao_icms', 'emitente é Simples Nacional: informe CSOSN, não CST.');
        } elseif (!$simples && strlen($situacao) !== 2) {
            $add('situacao_icms', 'emitente é regime normal: informe CST, não CSOSN.');
        }

        // PIS e COFINS sempre têm CST na NF-e; IPI só quando há alíquota.
        foreach (['pis' => $p->getCstPis(), 'cofins' => $p->getCstCofins()] as $imposto => $cst) {
            if ($cst === null || $cst === '') {
                $add('cst_'.$imposto, 'informe o CST do '.strtoupper($imposto).'.');
            }
        }
        if ((float) $p->getAliquotaIpi() > 0 && ($p->getCstIpi() === null || $p->getCstIpi() === '')) {
            $add('cst_ipi', 'informe o CST do IPI (há alíquota).');
        }

        return $erros;
    }

    /** Base de cálculo = valor líquido do item, quando há alíquota e tributação. */
    private function baseSe(int $liquido, string $aliquota, bool $semIncidencia): int
    {
        return ($semIncidencia || (float) $aliquota <= 0) ? 0 : $liquido;
    }

    /** @return list<array{tipo: string, valor: string}> */
    private function pagamentos(Sale $sale): array
    {
        $lista = [];
        foreach ($this->em->getRepository(Payment::class)->findBy(['venda' => $sale], ['id' => 'ASC']) as $pagamento) {
            $lista[] = [
                'tipo'  => self::TPAG[$pagamento->getForma()] ?? '99',
                'valor' => NfeCalculator::reais(NfeCalculator::centavos($pagamento->getValor())),
            ];
        }

        return $lista;
    }

    /** @return array<string, ?string> */
    private function endereco(CustomerAddress $c): array
    {
        return [
            'logradouro' => $c->getLogradouro(), 'numero' => $c->getNumero(), 'complemento' => $c->getComplemento(),
            'bairro' => $c->getBairro(), 'cidade' => $c->getCidade(), 'uf' => $c->getUf(), 'cep' => $c->getCep(),
            // O endereço do cliente ainda não guarda o código IBGE do município (ver documentação).
            'codigo_municipio' => null,
        ];
    }
}
