<?php
declare(strict_types=1);

namespace App\Module\Establishment\Controller;

use App\Module\Establishment\Entity\EstablishmentSetting;
use App\Module\Fiscal\Service\DocumentoRules;
use App\Module\Shared\Http\AjaxResponder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class SettingController extends AbstractController
{
    private const CSRF_EXPIRADO = 'Sua sessão de formulário expirou. Recarregue a página e tente novamente.';

    #[Route('/configuracoes', name: 'settings_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, EntityManagerInterface $em): Response
    {
        $tenant = $this->getUser()->getEstabelecimentoId();
        $setting = $em->find(EstablishmentSetting::class, $tenant) ?? (new EstablishmentSetting())->setEstabelecimentoId($tenant);
        $errors = [];

        if ($request->isMethod('POST')) {
            $ajax = AjaxResponder::isAjax($request);
            if (!$this->isCsrfTokenValid('settings_form', (string) $request->request->get('_token'))) {
                if ($ajax) return AjaxResponder::error(self::CSRF_EXPIRADO, 403);
                throw $this->createAccessDeniedException();
            }

            $v = $this->lerEntrada($request);
            $errors = $this->validar($v);

            if ($errors === []) {
                $setting->setAliquotaGlobal($v['aliquota_global'] === '' ? null : $v['aliquota_global'])
                    ->setCnpj($v['cnpj'] === '' ? null : $v['cnpj'])
                    ->setRazaoSocial($v['razao_social'] === '' ? null : $v['razao_social'])
                    ->setInscricaoEstadual($v['inscricao_estadual'] === '' ? null : $v['inscricao_estadual'])
                    ->setRegimeTributario($v['regime_tributario'] === '' ? null : (int) $v['regime_tributario'])
                    ->setEmailContabilidade($v['email_contabilidade'] === '' ? null : $v['email_contabilidade'])
                    ->setLogradouro($this->nulo($v['logradouro']))
                    ->setNumeroEndereco($this->nulo($v['numero_endereco']))
                    ->setComplementoEndereco($this->nulo($v['complemento_endereco']))
                    ->setBairro($this->nulo($v['bairro']))
                    ->setCidade($this->nulo($v['cidade']))
                    ->setUf($this->nulo($v['uf']))
                    ->setCep($this->nulo($v['cep']))
                    ->setCodigoMunicipio($this->nulo($v['codigo_municipio']))
                    ->setEmitirNfePdv($v['emitir_nfe_pdv'])
                    ->setModeloNotaPdv(in_array((int) $v['modelo_nota_pdv'], [55, 65], true) ? (int) $v['modelo_nota_pdv'] : 65)
                    ->setConsumoInternoHabilitado($v['consumo_habilitado'])
                    ->setConsumoPolitica((int) $v['consumo_politica'])
                    ->setConsumoDescontoPercentual(number_format((float) $v['consumo_desconto'], 2, '.', ''));

                $em->persist($setting);
                $em->flush();

                if ($ajax) return AjaxResponder::success('Configurações salvas com sucesso.');
                $this->addFlash('success', 'Configurações salvas.');
                return $this->redirectToRoute('settings_edit');
            }

            if ($ajax) return AjaxResponder::error('Revise os campos destacados.', 422, $errors);
            return $this->render('settings/edit.html.twig', ['setting' => $setting, 'values' => $v, 'errors' => $errors, 'error' => 'Revise os campos destacados.']);
        }

        return $this->render('settings/edit.html.twig', ['setting' => $setting, 'values' => $this->valoresDe($setting), 'errors' => [], 'error' => null]);
    }

    private function lerEntrada(Request $r): array
    {
        $texto = static fn (string $k): string => trim((string) $r->request->get($k, ''));
        $digitos = static fn (string $k): string => preg_replace('/\D+/', '', (string) $r->request->get($k, '')) ?? '';

        return [
            'aliquota_global'      => str_replace(',', '.', $texto('aliquota_global')),
            'cnpj'                 => $digitos('cnpj'),
            'razao_social'         => $texto('razao_social'),
            'inscricao_estadual'   => mb_strtoupper($texto('inscricao_estadual')),
            'regime_tributario'    => $texto('regime_tributario'),
            'email_contabilidade'  => $texto('email_contabilidade'),
            'logradouro'           => $texto('logradouro'),
            'numero_endereco'      => $texto('numero_endereco'),
            'complemento_endereco' => $texto('complemento_endereco'),
            'bairro'               => $texto('bairro'),
            'cidade'               => $texto('cidade'),
            'uf'                   => mb_strtoupper($texto('uf')),
            'cep'                  => $digitos('cep'),
            'codigo_municipio'     => $digitos('codigo_municipio'),
            'emitir_nfe_pdv'       => $r->request->getBoolean('emitir_nfe_pdv'),
            'modelo_nota_pdv'      => (string) $r->request->get('modelo_nota_pdv', '65'),
            'consumo_habilitado'   => $r->request->getBoolean('consumo_interno_habilitado'),
            'consumo_politica'     => (string) $r->request->get('consumo_politica', '1'),
            'consumo_desconto'     => str_replace(',', '.', trim((string) $r->request->get('consumo_desconto_percentual', '0'))),
        ];
    }

    private function validar(array $v): array
    {
        $e = [];
        if ($v['aliquota_global'] !== '' && (!is_numeric($v['aliquota_global']) || (float) $v['aliquota_global'] < 0 || (float) $v['aliquota_global'] > 100)) {
            $e['aliquota_global'] = 'Alíquota deve estar entre 0 e 100%.';
        }
        if ($v['cnpj'] !== '' && !DocumentoRules::cnpjValido($v['cnpj'])) {
            $e['cnpj'] = 'CNPJ inválido. Confira os dígitos.';
        }
        if ($v['inscricao_estadual'] !== '' && !preg_match('/^(\d{2,14}|ISENTO)$/', $v['inscricao_estadual'])) {
            $e['inscricao_estadual'] = 'Use somente dígitos, ou ISENTO.';
        }
        if ($v['regime_tributario'] !== '' && !in_array($v['regime_tributario'], ['1', '2', '3'], true)) {
            $e['regime_tributario'] = 'Selecione um regime tributário.';
        }
        if (!in_array($v['consumo_politica'], ['1', '2', '3', '4'], true)) {
            $e['consumo_politica'] = 'Selecione a política de cobrança do consumo interno.';
        }
        if (!preg_match('/^\d{1,2}(\.\d{1,2})?$/', $v['consumo_desconto']) || (float) $v['consumo_desconto'] > 100) {
            $e['consumo_desconto_percentual'] = 'Desconto padrão entre 0 e 100%.';
        }
        if ($v['uf'] !== '' && !preg_match('/^[A-Z]{2}$/', $v['uf'])) {
            $e['uf'] = 'UF deve ter 2 letras.';
        }
        if ($v['cep'] !== '' && !preg_match('/^\d{8}$/', $v['cep'])) {
            $e['cep'] = 'CEP deve ter 8 dígitos.';
        }
        if ($v['codigo_municipio'] !== '' && !preg_match('/^\d{7}$/', $v['codigo_municipio'])) {
            $e['codigo_municipio'] = 'Código IBGE do município deve ter 7 dígitos.';
        }

        return $e;
    }

    private function valoresDe(EstablishmentSetting $s): array
    {
        return [
            'aliquota_global' => $s->getAliquotaGlobal() ?? '',
            'cnpj' => $s->getCnpj() ?? '',
            'razao_social' => $s->getRazaoSocial() ?? '',
            'inscricao_estadual' => $s->getInscricaoEstadual() ?? '',
            'regime_tributario' => (string) ($s->getRegimeTributario() ?? ''),
            'email_contabilidade' => $s->getEmailContabilidade() ?? '',
            'logradouro' => $s->getLogradouro() ?? '',
            'numero_endereco' => $s->getNumeroEndereco() ?? '',
            'complemento_endereco' => $s->getComplementoEndereco() ?? '',
            'bairro' => $s->getBairro() ?? '',
            'cidade' => $s->getCidade() ?? '',
            'uf' => $s->getUf() ?? '',
            'cep' => $s->getCep() ?? '',
            'codigo_municipio' => $s->getCodigoMunicipio() ?? '',
            'emitir_nfe_pdv' => $s->isEmitirNfePdv(),
            'modelo_nota_pdv' => (string) $s->getModeloNotaPdv(),
            'consumo_interno_habilitado' => $s->isConsumoInternoHabilitado(),
            'consumo_politica' => (string) $s->getConsumoPolitica(),
            'consumo_desconto_percentual' => $s->getConsumoDescontoPercentual(),
        ];
    }

    private function nulo(string $v): ?string
    {
        return $v === '' ? null : $v;
    }
}
