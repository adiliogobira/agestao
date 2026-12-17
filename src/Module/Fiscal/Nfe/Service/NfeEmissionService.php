<?php
declare(strict_types=1);

namespace App\Module\Fiscal\Nfe\Service;

use App\Module\Establishment\Entity\EstablishmentSetting;
use App\Module\Fiscal\Entity\FiscalDocument;
use App\Module\Fiscal\Nfe\Dto\NfeResult;
use App\Module\Fiscal\Nfe\Dto\NfeStatus;
use App\Module\Fiscal\Nfe\Exception\NfeValidationException;
use App\Module\Sales\Entity\Sale;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Orquestra emissão, consulta e cancelamento de NF-e (55) e NFC-e (65).
 *
 * - Numeração sequencial por estabelecimento, modelo e série, com lock de linha.
 * - Validação e numeração na mesma transação: pedido inválido não consome número.
 * - O XML autorizado fica em diretório privado, acessível só pelo próprio estabelecimento.
 */
final class NfeEmissionService
{
    private const SERIE_PADRAO = 1;
    private const MODELOS = [55, 65];

    private readonly int $ambiente;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly NfeRequestBuilder $builder,
        private readonly NfeGatewayResolver $resolver,
        private readonly LoggerInterface $logger,
        #[Autowire('%private_storage_dir%')] private readonly string $privateDir,
        #[Autowire('%nfe_ambiente%')] string $ambiente,
    ) {
        $this->ambiente = (int) $ambiente === 1 ? 1 : 2;
    }

    /** @throws NfeValidationException quando faltam dados fiscais */
    public function emitir(Sale $sale, int $tenant, int $modelo = 55): FiscalDocument
    {
        if (!in_array($modelo, self::MODELOS, true)) {
            throw new \DomainException('Modelo de documento inválido. Use 55 (NF-e) ou 65 (NFC-e).');
        }
        if ($sale->getStatus() !== 'CONCLUIDA') {
            throw new \DomainException('Só é possível emitir nota de venda concluída.');
        }
        if ($sale->getTipoOperacao() !== 'VENDA') {
            throw new \DomainException('Consumo interno não gera documento fiscal.');
        }
        $autorizada = $this->em->getRepository(FiscalDocument::class)->findOneBy([
            'estabelecimentoId' => $tenant, 'vendaId' => $sale->getId(), 'status' => NfeStatus::AUTORIZADA->value,
        ]);
        if ($autorizada !== null) {
            throw new \DomainException('Esta venda já possui documento fiscal autorizado.');
        }

        $emitente = $this->em->find(EstablishmentSetting::class, $tenant);
        if ($emitente === null) {
            throw new NfeValidationException('Configure os dados do emitente antes de emitir.', ['emitente' => 'Dados do emitente não configurados.']);
        }

        $doc = null;
        $request = null;
        $this->em->wrapInTransaction(function () use ($sale, $tenant, $emitente, $modelo, &$doc, &$request): void {
            $this->em->getConnection()->executeQuery(
                'SELECT estabelecimento_id FROM estabelecimento_configuracao WHERE estabelecimento_id = ? FOR UPDATE',
                [$tenant]
            );
            $ultimo = (int) $this->em->getConnection()->fetchOne(
                'SELECT COALESCE(MAX(numero), 0) FROM documento_fiscal WHERE estabelecimento_id = ? AND modelo = ? AND serie = ?',
                [$tenant, (string) $modelo, self::SERIE_PADRAO]
            );
            $numero = $ultimo + 1;

            $request = $this->builder->build($sale, $emitente, $tenant, $this->ambiente, self::SERIE_PADRAO, $numero, $modelo);

            $doc = (new FiscalDocument())
                ->setEstabelecimentoId($tenant)
                ->setVendaId($sale->getId())
                ->setModelo((string) $modelo)
                ->setStatus(NfeStatus::EM_PROCESSAMENTO->value)
                ->setNumero($numero)
                ->setSerie(self::SERIE_PADRAO)
                ->setAmbiente($this->ambiente);
            $this->em->persist($doc);
        });

        try {
            $resultado = $this->resolver->atual()->emitir($request);
        } catch (\Throwable $e) {
            $this->logger->error('Falha ao emitir documento fiscal.', ['exception' => $e, 'venda' => $sale->getNumero(), 'modelo' => $modelo]);
            $resultado = NfeResult::erro($e instanceof \DomainException ? $e->getMessage() : 'Falha ao comunicar com o emissor: '.$e->getMessage());
        }

        return $this->aplicar($doc, $resultado, true);
    }

    public function consultar(FiscalDocument $doc): FiscalDocument
    {
        if ($doc->getChave() === null) {
            throw new \DomainException('Esta nota ainda não tem chave de acesso para consulta.');
        }
        try {
            $resultado = $this->resolver->atual()->consultar($doc->getEstabelecimentoId(), $doc->getAmbiente(), $doc->getChave());
        } catch (\Throwable $e) {
            $this->logger->error('Falha ao consultar documento fiscal.', ['exception' => $e, 'nota' => $doc->getId()]);
            $resultado = NfeResult::erro('Falha ao consultar o emissor: '.$e->getMessage());
        }

        return $this->aplicar($doc, $resultado, false);
    }

    public function cancelar(FiscalDocument $doc, string $justificativa): FiscalDocument
    {
        if ($doc->getStatus() !== NfeStatus::AUTORIZADA->value) {
            throw new \DomainException('Só é possível cancelar nota autorizada.');
        }
        if ($doc->getChave() === null || $doc->getProtocolo() === null) {
            throw new \DomainException('A nota não tem chave ou protocolo de autorização.');
        }
        $justificativa = trim($justificativa);
        if (mb_strlen($justificativa) < 15) {
            throw new \DomainException('A justificativa do cancelamento deve ter pelo menos 15 caracteres.');
        }

        try {
            $resultado = $this->resolver->atual()->cancelar(
                $doc->getEstabelecimentoId(), $doc->getAmbiente(), $doc->getChave(), $doc->getProtocolo(), $justificativa
            );
        } catch (\Throwable $e) {
            $this->logger->error('Falha ao cancelar documento fiscal.', ['exception' => $e, 'nota' => $doc->getId()]);
            $resultado = NfeResult::erro('Falha ao comunicar o cancelamento: '.$e->getMessage());
        }

        return $this->aplicar($doc, $resultado, false);
    }

    /** Vendas concluídas que ainda não têm nota autorizada, em andamento ou simulada. */
    private const SQL_PENDENTES = "SELECT v.id FROM venda v WHERE v.estabelecimento_id = ? AND v.status = 'CONCLUIDA' AND v.tipo_operacao = 'VENDA'
        AND NOT EXISTS (SELECT 1 FROM documento_fiscal d WHERE d.estabelecimento_id = v.estabelecimento_id
            AND d.venda_id = v.id AND d.status IN ('AUTORIZADA', 'EM_PROCESSAMENTO', 'SIMULADA'))";

    public function contarPendentes(int $tenant): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM (' . self::SQL_PENDENTES . ') p', [$tenant]);
    }

    /**
     * Emite uma nota por venda pendente, em lotes de até $limite vendas por chamada.
     *
     * @param callable(int): bool $permite recebe o modelo e diz se o plano permite emiti-lo
     * @return array{processadas: int, emitidas: int, erros: list<string>, restantes: int}
     */
    public function emitirPendentes(int $tenant, int $modeloEscolhido, int $limite, callable $permite): array
    {
        $ids = $this->em->getConnection()->fetchFirstColumn(
            self::SQL_PENDENTES . ' ORDER BY v.id LIMIT ' . max(1, $limite),
            [$tenant]
        );

        $emitidas = 0;
        $erros = [];
        foreach ($ids as $id) {
            $venda = $this->em->find(Sale::class, (int) $id);
            if ($venda === null) {
                continue;
            }
            $modelo = ModeloNotaPdv::modelo($venda->getTipoAtendimento() === 'ENTREGA', $modeloEscolhido);
            $nomeDoc = $modelo === 55 ? 'NF-e' : 'NFC-e';
            if (!$permite($modelo)) {
                $erros[] = "Venda {$venda->getNumero()}: seu plano não inclui {$nomeDoc}.";
                continue;
            }
            try {
                $doc = $this->emitir($venda, $tenant, $modelo);
                if (in_array($doc->getStatus(), [NfeStatus::AUTORIZADA->value, NfeStatus::EM_PROCESSAMENTO->value, NfeStatus::SIMULADA->value], true)) {
                    $emitidas++;
                } else {
                    $erros[] = "Venda {$venda->getNumero()}: " . ($doc->getMensagem() ?? $doc->getStatus());
                }
            } catch (\Throwable $e) {
                $erros[] = "Venda {$venda->getNumero()}: " . $e->getMessage();
            }
        }

        return [
            'processadas' => count($ids),
            'emitidas' => $emitidas,
            'erros' => $erros,
            'restantes' => $this->contarPendentes($tenant),
        ];
    }

    /** Conteúdo do XML guardado, ou null. Só lê arquivos do próprio estabelecimento. */
    public function lerXml(FiscalDocument $doc): ?string
    {
        if ($doc->getXmlPath() === null) {
            return null;
        }
        $prefixo = 'nfe/'.$doc->getEstabelecimentoId().'/';
        if (!str_starts_with($doc->getXmlPath(), $prefixo) || str_contains($doc->getXmlPath(), '..')) {
            return null;
        }
        $arquivo = rtrim($this->privateDir, '/').'/'.$doc->getXmlPath();

        return is_file($arquivo) ? (string) file_get_contents($arquivo) : null;
    }

    /**
     * Em erro de consulta ou cancelamento, o status anterior é preservado: falha de comunicação
     * não altera a situação real da nota.
     */
    private function aplicar(FiscalDocument $doc, NfeResult $r, bool $novaEmissao): FiscalDocument
    {
        if ($r->status === NfeStatus::ERRO && !$novaEmissao) {
            $doc->setMensagem($r->mensagem);
            $this->em->flush();

            return $doc;
        }

        $doc->setStatus($r->status->value)->setMensagem($r->mensagem);
        if ($r->chave !== null) {
            $doc->setChave($r->chave);
        }
        if ($r->protocolo !== null) {
            $doc->setProtocolo($r->protocolo);
        }
        if (in_array($r->status, [NfeStatus::AUTORIZADA, NfeStatus::REJEITADA, NfeStatus::SIMULADA], true)) {
            $doc->setEmitidoEm(new \DateTimeImmutable());
        }
        if ($r->xml !== null) {
            $doc->setXmlPath($this->guardarXml($doc, $r->xml));
        }

        $this->em->flush();

        return $doc;
    }

    private function guardarXml(FiscalDocument $doc, string $xml): string
    {
        $pastaRelativa = 'nfe/'.$doc->getEstabelecimentoId();
        $pasta = rtrim($this->privateDir, '/').'/'.$pastaRelativa;
        if (!is_dir($pasta) && !mkdir($pasta, 0700, true) && !is_dir($pasta)) {
            throw new \RuntimeException('Não foi possível criar o diretório privado de documentos fiscais.');
        }

        $nome = ($doc->getChave() ?? 'doc-'.$doc->getId()).'-'.bin2hex(random_bytes(4)).'.xml';
        file_put_contents($pasta.'/'.$nome, $xml);
        chmod($pasta.'/'.$nome, 0600);

        return $pastaRelativa.'/'.$nome;
    }
}
