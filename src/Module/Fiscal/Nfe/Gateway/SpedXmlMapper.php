<?php
declare(strict_types=1);

namespace App\Module\Fiscal\Nfe\Gateway;

use App\Module\Fiscal\Nfe\Dto\NfeRequest;
use NFePHP\Common\UFList;
use NFePHP\NFe\Make;

/**
 * Converte o NfeRequest no XML do sped-nfe (classe Make).
 *
 * Sem banco e sem rede: testável offline. Os campos dos stdClass seguem os traits de
 * NFePHP\NFe\Traits (tagide, tagEmit, tagprod, tagICMS, tagICMSSN, tagPIS, tagCOFINS, tagIPI, tagdetPag...).
 * Totais (ICMSTot) são calculados pelo próprio Make a partir dos itens.
 *
 * Escopo suportado, em vez de cobrir o layout inteiro:
 *   ICMS CST 00, 40, 41, 50 e CSOSN 102, 103, 300, 400
 *   PIS e COFINS: CST 01, 02, 04, 06, 07, 08, 09, 49, 99
 *   IPI: CST 01 a 05, 49, 50, 51 a 55, 99
 *   NFC-e (65) sem entrega. Situações fora desta lista são recusadas com a lista de pendências.
 */
final class SpedXmlMapper
{
    private const ICMS_CST = ['00', '40', '41', '50'];
    private const ICMS_CSOSN = ['102', '103', '300', '400'];
    private const PIS_COFINS_COM_VALOR = ['01', '02', '49', '99'];
    private const PIS_COFINS_SEM_VALOR = ['04', '06', '07', '08', '09'];
    private const IPI_COM_VALOR = ['49', '50', '99'];
    private const IPI_SEM_VALOR = ['01', '02', '03', '04', '05', '51', '52', '53', '54', '55'];

    /** @return list<string> pendências que impedem a montagem; vazio quando é possível montar */
    public function pendencias(NfeRequest $r): array
    {
        $erros = [];
        $modelo = (int) ($r->identificacao['modelo'] ?? 55);

        foreach ($r->itens as $item) {
            $n = $item['numero'];
            $icms = $item['icms'];
            if ($icms['tipo'] === 'CST' && !in_array($icms['situacao'], self::ICMS_CST, true)) {
                $erros[] = "Item {$n}: CST {$icms['situacao']} não é suportado pelo emissor (use 00, 40, 41 ou 50).";
            }
            if ($icms['tipo'] === 'CSOSN' && !in_array($icms['situacao'], self::ICMS_CSOSN, true)) {
                $erros[] = "Item {$n}: CSOSN {$icms['situacao']} não é suportado pelo emissor (use 102, 103, 300 ou 400).";
            }
            $pisCst = (string) ($item['pis']['cst'] ?? '');
            if (!in_array($pisCst, array_merge(self::PIS_COFINS_COM_VALOR, self::PIS_COFINS_SEM_VALOR), true)) {
                $erros[] = "Item {$n}: CST do PIS {$pisCst} não é suportado.";
            }
            $cofinsCst = (string) ($item['cofins']['cst'] ?? '');
            if (!in_array($cofinsCst, array_merge(self::PIS_COFINS_COM_VALOR, self::PIS_COFINS_SEM_VALOR), true)) {
                $erros[] = "Item {$n}: CST da COFINS {$cofinsCst} não é suportado.";
            }
            $ipiCst = (string) ($item['ipi']['cst'] ?? '');
            if ($ipiCst !== '' && !in_array($ipiCst, array_merge(self::IPI_COM_VALOR, self::IPI_SEM_VALOR), true)) {
                $erros[] = "Item {$n}: CST do IPI {$ipiCst} não é suportado.";
            }
        }

        if ($modelo === 65 && $r->entrega !== null) {
            $erros[] = 'NFC-e não aceita endereço de entrega. Emita NF-e para vendas com entrega.';
        }
        if ($modelo === 55 && $r->entrega !== null) {
            if ($r->destinatario === null) {
                $erros[] = 'Entrega exige destinatário identificado (CPF ou CNPJ).';
            }
            if (empty($r->entrega['codigo_municipio'])) {
                $erros[] = 'Endereço de entrega sem código IBGE do município. Cadastre o código no endereço do cliente.';
            }
        }

        return $erros;
    }

    /** @throws \DomainException quando o pedido não pode ser montado */
    public function montar(NfeRequest $r): Make
    {
        $pendencias = $this->pendencias($r);
        if ($pendencias !== []) {
            throw new \DomainException(implode(' ', $pendencias));
        }

        $ide = $r->identificacao;
        $emit = $r->emitente;
        $modelo = (int) $ide['modelo'];
        $nfce = $modelo === 65;
        $ufEmitente = (string) $emit['endereco']['uf'];
        $ufDestinatario = (string) ($r->destinatario['endereco']['uf'] ?? $ufEmitente);

        $make = new Make();

        $inf = new \stdClass();
        $inf->versao = '4.00';
        $inf->Id = null;
        $inf->pk_nItem = null;
        $make->taginfNFe($inf);

        $id = new \stdClass();
        $id->cUF = (int) UFList::getCodeByUF($ufEmitente);
        $id->cNF = (string) random_int(10000000, 99999999);
        $id->natOp = (string) $ide['natureza'];
        $id->mod = $modelo;
        $id->serie = (int) $ide['serie'];
        $id->nNF = (int) $ide['numero'];
        $id->dhEmi = (new \DateTimeImmutable((string) $ide['data_emissao']))->format('Y-m-d\TH:i:sP');
        $id->tpNF = 1;
        $id->idDest = ($nfce || $ufDestinatario === $ufEmitente) ? 1 : 2;
        $id->cMunFG = (string) $emit['endereco']['codigo_municipio'];
        $id->tpImp = $nfce ? 4 : 1;
        $id->tpEmis = 1;
        $id->cDV = 0; // calculado pelo Make
        $id->tpAmb = (int) $ide['ambiente'];
        $id->finNFe = 1;
        $id->indFinal = 1; // venda ao consumidor final
        $id->indPres = 1;  // operação presencial
        $id->procEmi = 0;
        $id->verProc = 'AG-Gestao-1.0';
        $make->tagide($id);

        $e = new \stdClass();
        $e->CNPJ = (string) $emit['cnpj'];
        $e->xNome = (string) $emit['razao_social'];
        $e->IE = (string) $emit['inscricao_estadual'];
        $e->CRT = (int) $emit['regime_tributario'];
        $make->tagEmit($e);

        $make->tagenderEmit($this->endereco($emit['endereco']));

        if ($r->destinatario !== null) {
            $d = new \stdClass();
            if (($r->destinatario['tipo_documento'] ?? '') === 'CNPJ') {
                $d->CNPJ = (string) $r->destinatario['documento'];
            } elseif (!empty($r->destinatario['documento'])) {
                $d->CPF = (string) $r->destinatario['documento'];
            }
            if (!empty($r->destinatario['nome'])) {
                $d->xNome = mb_substr((string) $r->destinatario['nome'], 0, 60);
            }
            $d->indIEDest = 9; // não contribuinte
            if (!empty($r->destinatario['email'])) {
                $d->email = (string) $r->destinatario['email'];
            }
            $make->tagdest($d);

            // NFC-e não leva endereço do destinatário; na NF-e só entra com código IBGE válido.
            if (!$nfce && !empty($r->destinatario['endereco']['codigo_municipio'])) {
                $make->tagenderDest($this->endereco($r->destinatario['endereco']));
            }
        }

        if ($r->entrega !== null && !$nfce) {
            $en = $this->endereco($r->entrega);
            $en->CPF = $r->destinatario['tipo_documento'] === 'CPF' ? (string) $r->destinatario['documento'] : null;
            $en->CNPJ = $r->destinatario['tipo_documento'] === 'CNPJ' ? (string) $r->destinatario['documento'] : null;
            $en = (object) array_filter((array) $en, static fn ($v) => $v !== null);
            $make->tagentrega($en);
        }

        foreach ($r->itens as $item) {
            $n = (int) $item['numero'];
            $p = new \stdClass();
            $p->item = $n;
            $p->cProd = (string) $item['codigo'];
            $p->cEAN = (string) $item['ean'];
            $p->xProd = mb_substr((string) $item['descricao'], 0, 120);
            $p->NCM = (string) $item['ncm'];
            if (!empty($item['cest'])) {
                $p->CEST = (string) $item['cest'];
            }
            $p->CFOP = (string) $item['cfop'];
            $p->uCom = (string) $item['unidade'];
            $p->qCom = number_format((float) $item['quantidade'], 4, '.', '');
            $p->vUnCom = number_format((float) $item['valor_unitario'], 4, '.', '');
            $p->vProd = (string) $item['valor_bruto'];
            $p->cEANTrib = (string) $item['ean'];
            $p->uTrib = (string) $item['unidade'];
            $p->qTrib = $p->qCom;
            $p->vUnTrib = $p->vUnCom;
            $p->indTot = 1;
            if ((float) $item['desconto'] > 0) {
                $p->vDesc = (string) $item['desconto'];
            }
            $make->tagprod($p);

            $icms = $item['icms'];
            $g = new \stdClass();
            $g->item = $n;
            $g->orig = (int) $item['origem'];
            if ($icms['tipo'] === 'CST') {
                $g->CST = (string) $icms['situacao'];
                if ($g->CST === '00') {
                    $g->modBC = 3;
                    $g->vBC = (string) $icms['base'];
                    $g->pICMS = number_format((float) $icms['aliquota'], 4, '.', '');
                    $g->vICMS = (string) $icms['valor'];
                }
                $make->tagICMS($g);
            } else {
                $g->CSOSN = (string) $icms['situacao'];
                $make->tagICMSSN($g);
            }

            $make->tagPIS($this->pisCofins($n, $item['pis'], 'PIS'));
            $make->tagCOFINS($this->pisCofins($n, $item['cofins'], 'COFINS'));

            if (!empty($item['ipi']['cst'])) {
                $ipi = $item['ipi'];
                $g = new \stdClass();
                $g->item = $n;
                $g->cEnq = '999';
                $g->CST = (string) $ipi['cst'];
                if (in_array($g->CST, self::IPI_COM_VALOR, true)) {
                    $g->vBC = (string) $ipi['base'];
                    $g->pIPI = number_format((float) $ipi['aliquota'], 4, '.', '');
                    $g->vIPI = (string) $ipi['valor'];
                }
                $make->tagIPI($g);
            }
        }

        $transp = new \stdClass();
        $transp->modFrete = 9;
        $make->tagtransp($transp);

        $pag = new \stdClass();
        $pag->vTroco = '0.00';
        $make->tagpag($pag);
        foreach ($r->pagamentos as $pagamento) {
            $dp = new \stdClass();
            $dp->indPag = 0;
            $dp->tPag = (string) $pagamento['tipo'];
            $dp->vPag = (string) $pagamento['valor'];
            $make->tagdetPag($dp);
        }

        return $make;
    }

    /** @param array<string, mixed> $ap */
    private function pisCofins(int $n, array $ap, string $imposto): \stdClass
    {
        $g = new \stdClass();
        $g->item = $n;
        $g->CST = (string) $ap['cst'];
        if (in_array($g->CST, self::PIS_COFINS_COM_VALOR, true)) {
            $g->vBC = (string) $ap['base'];
            $g->{$imposto === 'PIS' ? 'pPIS' : 'pCOFINS'} = number_format((float) $ap['aliquota'], 4, '.', '');
            $g->{$imposto === 'PIS' ? 'vPIS' : 'vCOFINS'} = (string) $ap['valor'];
        }

        return $g;
    }

    /** @param array<string, mixed> $end */
    private function endereco(array $end): \stdClass
    {
        $o = new \stdClass();
        $o->xLgr = mb_substr((string) $end['logradouro'], 0, 60);
        $o->nro = (string) $end['numero'];
        if (!empty($end['complemento'])) {
            $o->xCpl = mb_substr((string) $end['complemento'], 0, 60);
        }
        $o->xBairro = mb_substr((string) ($end['bairro'] ?? ''), 0, 60);
        $o->cMun = (string) ($end['codigo_municipio'] ?? '');
        $o->xMun = mb_substr((string) $end['cidade'], 0, 60);
        $o->UF = (string) $end['uf'];
        $o->CEP = (string) $end['cep'];
        $o->cPais = '1058';
        $o->xPais = 'BRASIL';

        return $o;
    }
}
